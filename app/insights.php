<?php
// What the site learns from a student's work: weak topics, mistakes, progress, and suggested tasks.
declare(strict_types=1);

require_once __DIR__ . '/quizzes.php';

/** A topic is judged by the last few attempts that asked about it... */
const RECENT_ATTEMPTS = 3;
/** ...and is weak when at least this many of them had a mistake in it. */
const REPEATED_MISTAKES = 2;
/** A subject with a lower average than this needs attention. */
const GOOD_SCORE = 75;

/** Every question of the student's finished attempts in the subjects of their branch, newest attempt first. */
function answer_history(array $student): array
{
    return rows(
        'SELECT r.result_id, r.submitted_at, z.quiz_title, z.lesson_id, s.subject_id, s.subject_name, q.*, a.chosen_option,
            COALESCE(a.chosen_option = q.correct_option, 0) AS is_right
         FROM results r
         JOIN quizzes z ON z.quiz_id = r.quiz_id
         JOIN subjects s ON s.subject_id = z.subject_id
         JOIN quiz_questions v ON v.version_id = r.version_id
         JOIN questions q ON q.question_id = v.question_id
         LEFT JOIN result_answers a ON a.result_id = r.result_id AND a.question_id = q.question_id
         WHERE r.student_id = ? AND r.submitted_at IS NOT NULL AND (s.branch IS NULL OR s.branch = ?)
         ORDER BY r.submitted_at DESC, r.result_id DESC, v.position',
        [$student['id'], $student['branch']],
    );
}

/**
 * UC-13: the topics with repeated mistakes, weakest first. Null when there is too little to judge by:
 * no topic has come up in more than one attempt yet.
 */
function weak_topics(array $student): ?array
{
    $topics = [];
    foreach (answer_history($student) as $answer) {
        $key = $answer['subject_id'] . '|' . mb_strtolower($answer['topic']);
        $topics[$key] ??= ['topic' => $answer['topic'], 'subject_id' => $answer['subject_id'], 'subject_name' => $answer['subject_name'], 'attempts' => [], 'lessons' => []];
        $attempts = &$topics[$key]['attempts'];
        if (!isset($attempts[$answer['result_id']]) && count($attempts) === RECENT_ATTEMPTS) {
            continue;
        }
        $attempts[$answer['result_id']] ??= ['wrong' => 0, 'total' => 0];
        $attempts[$answer['result_id']]['total']++;
        if (!$answer['is_right']) {
            $attempts[$answer['result_id']]['wrong']++;
            if ($answer['lesson_id']) {
                $topics[$key]['lessons'][$answer['lesson_id']] = true;
            }
        }
        unset($attempts);
    }
    $enough = array_filter($topics, fn ($topic) => count($topic['attempts']) >= REPEATED_MISTAKES);
    if (!$enough) {
        return null;
    }
    $weak = [];
    foreach ($enough as $topic) {
        $withMistakes = count(array_filter($topic['attempts'], fn ($attempt) => $attempt['wrong'] > 0));
        if ($withMistakes >= REPEATED_MISTAKES) {
            $weak[] = [
                'with_mistakes' => $withMistakes,
                'attempt_count' => count($topic['attempts']),
                'wrong' => array_sum(array_column($topic['attempts'], 'wrong')),
                'total' => array_sum(array_column($topic['attempts'], 'total')),
                'lessons' => array_keys($topic['lessons']),
            ] + $topic;
        }
    }
    usort($weak, fn ($a, $b) => $b['wrong'] / $b['total'] <=> $a['wrong'] / $a['total']);
    return $weak;
}

/** UC-14: each question that was answered wrongly, once, with the latest mistake first. */
function mistakes(array $student): array
{
    $mistakes = [];
    $latestIsRight = [];
    foreach (answer_history($student) as $answer) {
        $id = $answer['question_id'];
        // The newest attempt comes first.
        $latestIsRight[$id] ??= (bool) $answer['is_right'];
        if (!$answer['is_right']) {
            $mistakes[$id] ??= $answer + ['times' => 0, 'fixed' => $latestIsRight[$id]];
            $mistakes[$id]['times']++;
        }
    }
    return array_values($mistakes);
}

/** UC-12: lessons and quiz results of each subject in the student's branch, with a status from SUBJECT_STATUSES. */
const SUBJECT_STATUSES = ['completed' => 'Completed', 'attention' => 'Needs attention', 'in-progress' => 'In progress', 'not-started' => 'Not started'];

function subject_progress(array $student): array
{
    $subjects = rows(
        "SELECT s.subject_id, s.subject_name,
            (SELECT COUNT(*) FROM lessons WHERE subject_id = s.subject_id) AS lessons,
            (SELECT COUNT(*) FROM progress p JOIN lessons l USING (lesson_id) WHERE l.subject_id = s.subject_id AND p.student_id = :s1 AND p.status = 'completed') AS completed,
            (SELECT COUNT(*) FROM progress p JOIN lessons l USING (lesson_id) WHERE l.subject_id = s.subject_id AND p.student_id = :s2) AS opened,
            -- Only the last attempt of each quiz, so practice raises the average.
            (SELECT AVG(r.score) FROM results r JOIN quizzes q USING (quiz_id) WHERE q.subject_id = s.subject_id AND r.student_id = :s3 AND r.submitted_at IS NOT NULL
                AND NOT EXISTS (SELECT 1 FROM results n WHERE n.student_id = r.student_id AND n.quiz_id = r.quiz_id AND n.submitted_at IS NOT NULL
                    AND (n.submitted_at > r.submitted_at OR (n.submitted_at = r.submitted_at AND n.result_id > r.result_id)))) AS average
         FROM subjects s WHERE s.branch IS NULL OR s.branch = :branch ORDER BY s.position, s.subject_id",
        ['s1' => $student['id'], 's2' => $student['id'], 's3' => $student['id'], 'branch' => $student['branch']],
    );
    $weak = array_column(weak_topics($student) ?? [], 'subject_id');
    foreach ($subjects as &$subject) {
        $subject['status'] = match (true) {
            ($subject['average'] !== null && $subject['average'] < GOOD_SCORE) || in_array($subject['subject_id'], $weak, true) => 'attention',
            $subject['lessons'] > 0 && $subject['completed'] === $subject['lessons'] => 'completed',
            $subject['opened'] > 0 || $subject['average'] !== null => 'in-progress',
            default => 'not-started',
        };
    }
    return $subjects;
}

/** How many days in a row the student studied, up to today, or up to yesterday while today is still open. */
function study_streak(int $studentId): array
{
    $days = query('SELECT study_date FROM study_days WHERE student_id = ? AND study_date <= CURDATE() ORDER BY study_date DESC', [$studentId])->fetchAll(PDO::FETCH_COLUMN);
    $today = new DateTimeImmutable('today');
    $studiedToday = ($days[0] ?? null) === $today->format('Y-m-d');
    $expected = $studiedToday ? $today : $today->modify('-1 day');
    $count = 0;
    foreach ($days as $day) {
        if ($day !== $expected->format('Y-m-d')) {
            break;
        }
        $count++;
        $expected = $expected->modify('-1 day');
    }
    return ['days' => $count, 'today' => $studiedToday];
}

/** The average of the last attempt of each quiz in the student's branch, and the number of quizzes. */
function average_score(array $student): array
{
    return row(
        'SELECT AVG(r.score) AS average, COUNT(*) AS quizzes FROM results r JOIN quizzes q USING (quiz_id) JOIN subjects s USING (subject_id)
         WHERE r.student_id = ? AND r.submitted_at IS NOT NULL AND (s.branch IS NULL OR s.branch = ?)
            AND NOT EXISTS (SELECT 1 FROM results n WHERE n.student_id = r.student_id AND n.quiz_id = r.quiz_id AND n.submitted_at IS NOT NULL
                AND (n.submitted_at > r.submitted_at OR (n.submitted_at = r.submitted_at AND n.result_id > r.result_id)))',
        [$student['id'], $student['branch']],
    );
}

/** The quizzes the student hasn't finished yet: those they started, then those of lessons they opened, then the others. */
function upcoming_quizzes(array $student): array
{
    $opened = query('SELECT lesson_id FROM progress WHERE student_id = ?', [$student['id']])->fetchAll(PDO::FETCH_COLUMN);
    $rank = fn ($quiz) => $quiz['open_id'] ? 0 : (in_array($quiz['lesson_id'], $opened, true) ? 1 : 2);
    $quizzes = array_values(array_filter(quizzes_for($student), fn ($quiz) => $quiz['open_id'] || !$quiz['last_id']));
    usort($quizzes, fn ($a, $b) => $rank($a) <=> $rank($b));
    return $quizzes;
}

/** The latest lessons, files and quizzes, as ['title', 'about', 'href' or null, 'happened_at']. */
function recent_activity(int $studentId, int $limit): array
{
    $items = [];
    foreach (rows("SELECT * FROM activities WHERE student_id = ? ORDER BY happened_at DESC LIMIT $limit", [$studentId]) as $activity) {
        $items[] = [
            'title' => $activity['title'],
            'about' => $activity['lesson_id'] ? 'Lesson' : ($activity['resource_id'] ? 'PDF file' : 'No longer available'),
            'href' => $activity['lesson_id'] ? 'lesson.php?id=' . $activity['lesson_id'] : ($activity['resource_id'] ? 'file.php?id=' . $activity['resource_id'] : null),
            'happened_at' => $activity['happened_at'],
        ];
    }
    $results = rows("SELECT r.result_id, r.score, r.submitted_at, q.quiz_title FROM results r JOIN quizzes q USING (quiz_id) WHERE r.student_id = ? AND r.submitted_at IS NOT NULL ORDER BY r.submitted_at DESC LIMIT $limit", [$studentId]);
    foreach ($results as $result) {
        $items[] = ['title' => $result['quiz_title'], 'about' => 'Quiz, ' . score_label($result['score']), 'href' => 'result.php?id=' . $result['result_id'], 'happened_at' => $result['submitted_at']];
    }
    usort($items, fn ($a, $b) => $b['happened_at'] <=> $a['happened_at']);
    return array_slice($items, 0, $limit);
}

/**
 * UC-15: the last lesson or file that can still be opened, and the title of a newer one that was removed.
 * Things of the other branch are skipped.
 */
function continue_learning(array $student): array
{
    $activities = rows(
        'SELECT a.*, COALESCE(l.subject_id, r.subject_id) AS in_subject, s.subject_name, s.branch FROM activities a
         LEFT JOIN lessons l ON l.lesson_id = a.lesson_id LEFT JOIN resources r ON r.resource_id = a.resource_id
         LEFT JOIN subjects s ON s.subject_id = COALESCE(l.subject_id, r.subject_id)
         WHERE a.student_id = ? AND (s.branch IS NULL OR s.branch = ?) ORDER BY a.happened_at DESC',
        [$student['id'], $student['branch']],
    );
    $removed = null;
    foreach ($activities as $activity) {
        if ($activity['in_subject']) {
            $activity['href'] = $activity['lesson_id'] ? 'lesson.php?id=' . $activity['lesson_id'] : 'file.php?id=' . $activity['resource_id'];
            return [$activity, $removed];
        }
        $removed ??= $activity['title'];
    }
    return [null, $removed];
}

/** Tasks to offer the student: their weak topics, then the next lesson of each subject. Those already planned are left out. */
function suggested_tasks(array $student): array
{
    $suggestions = [];
    foreach (array_slice(weak_topics($student) ?? [], 0, 3) as $topic) {
        $suggestions[] = [
            'title' => mb_substr('Review: ' . $topic['topic'], 0, 150), 'why' => 'Weak topic',
            'subject_id' => $topic['subject_id'], 'subject_name' => $topic['subject_name'], 'lesson_id' => $topic['lessons'][0] ?? null,
        ];
    }
    foreach (subjects_for_branch($student['branch']) as $subject) {
        foreach (lessons_of($subject['subject_id'], $student['id']) as $lesson) {
            if ($lesson['status'] !== 'completed') {
                $suggestions[] = [
                    'title' => mb_substr('Study: ' . $lesson['lesson_title'], 0, 150), 'why' => $lesson['status'] === 'in_progress' ? 'You started this lesson' : 'Next lesson',
                    'subject_id' => $subject['subject_id'], 'subject_name' => $subject['subject_name'], 'lesson_id' => $lesson['lesson_id'],
                ];
                break;
            }
        }
    }
    $planned = query("SELECT CONCAT(subject_id, '|', task_title) FROM study_plans WHERE student_id = ? AND status = 'pending'", [$student['id']])->fetchAll(PDO::FETCH_COLUMN);
    return array_values(array_filter($suggestions, fn ($task) => !in_array($task['subject_id'] . '|' . $task['title'], $planned, true)));
}

/* Tasks */

/** The student's tasks in the subjects of their branch between two dates; $also adds a condition. */
function tasks_of(array $student, string $also, array $params): array
{
    return rows(
        "SELECT t.*, s.subject_name FROM study_plans t JOIN subjects s USING (subject_id)
         WHERE t.student_id = ? AND (s.branch IS NULL OR s.branch = ?) AND $also ORDER BY t.planned_date, t.status, t.plan_id",
        [$student['id'], $student['branch'], ...$params],
    );
}

/** Tasks with a checkbox button. They are sent to plan.php, which returns to $back. */
function task_list(array $tasks, string $back, bool $showDate = false, bool $canEdit = true): void
{
    echo '<ul class="items tasks">';
    foreach ($tasks as $task) {
        $done = $task['status'] === 'done';
        $id = $task['plan_id'];
        $label = ($done ? 'Mark as not done: ' : 'Mark as done: ') . $task['task_title'];
        echo '<li' . ($done ? ' class="is-done"' : '') . '><form method="post" action="plan.php">' . token_field()
            . '<input type="hidden" name="action" value="' . ($done ? 'undo' : 'done') . '"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="back" value="' . e($back) . '">'
            . '<button class="tick" role="checkbox" aria-checked="' . ($done ? 'true' : 'false') . '" aria-label="' . e($label) . '" title="' . e($label) . '">' . ($done ? icon('check') : '') . '</button></form>'
            . '<div class="item"><strong><bdi>' . e($task['task_title']) . '</bdi></strong><small>' . ($showDate ? date('D j M', strtotime($task['planned_date'])) . ' · ' : '') . '<bdi>' . e($task['subject_name']) . '</bdi>'
            . ($task['lesson_id'] ? ' · <a class="link" href="lesson.php?id=' . $task['lesson_id'] . '">Open lesson</a>' : '') . '</small></div>';
        if ($canEdit) {
            echo '<div class="item-actions"><a class="btn btn-outline btn-icon" href="plan.php?edit=' . $id . '" title="Edit" aria-label="Edit ' . e($task['task_title']) . '">' . icon('pencil') . '</a>'
                . '<form method="post" action="plan.php" data-confirm="' . e('Delete the task "' . $task['task_title'] . '"?') . '">' . token_field()
                . '<input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="back" value="' . e($back) . '">'
                . '<button class="btn btn-outline btn-icon btn-delete" title="Delete" aria-label="Delete ' . e($task['task_title']) . '">' . icon('trash-2') . '</button></form></div>';
        }
        echo '</li>';
    }
    echo '</ul>';
}

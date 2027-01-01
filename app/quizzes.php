<?php
// Quizzes: versions, attempts, marking and results.
declare(strict_types=1);

require_once __DIR__ . '/subjects.php';

const QUESTION_TYPES = ['multiple_choice' => 'Multiple choice', 'true_false' => 'True or false'];
/** Answers that were sent just before the time ended may arrive a little later. */
const GRACE_SECONDS = 15;

/** The newest version of a quiz, as an SQL expression for the quiz "q". */
const NEWEST_VERSION = '(SELECT MAX(version_id) FROM quiz_versions WHERE quiz_id = q.quiz_id)';

/** The choices of a question, as ['A' => text, ...]. */
function choices(array $question): array
{
    return array_filter(
        ['A' => $question['option_a'], 'B' => $question['option_b'], 'C' => $question['option_c'], 'D' => $question['option_d']],
        fn ($text) => $text !== null,
    );
}

function questions_of_version(int $versionId): array
{
    return rows('SELECT q.* FROM quiz_questions v JOIN questions q USING (question_id) WHERE v.version_id = ? ORDER BY v.position', [$versionId]);
}

/* Changing a quiz without touching earlier attempts */

/** Attempts can't start while the quizzes of this subject are being changed. Call it inside a transaction. */
function lock_quizzes(int $subjectId): void
{
    query('SELECT quiz_id FROM quizzes WHERE subject_id = ? ORDER BY quiz_id FOR UPDATE', [$subjectId])->fetchAll();
}

/** Sets the questions of a quiz. A version that a student has already opened stays, and a new one is made. */
function set_quiz_questions(int $quizId, array $questionIds): void
{
    $versionId = value('SELECT MAX(version_id) FROM quiz_versions WHERE quiz_id = ?', [$quizId]);
    if ($versionId) {
        $current = query('SELECT question_id FROM quiz_questions WHERE version_id = ? ORDER BY position', [$versionId])->fetchAll(PDO::FETCH_COLUMN);
        if ($current === $questionIds) {
            return;
        }
    }
    if (!$versionId || value('SELECT COUNT(*) FROM results WHERE version_id = ?', [$versionId])) {
        query('INSERT INTO quiz_versions (quiz_id) VALUES (?)', [$quizId]);
        $versionId = (int) db()->lastInsertId();
    }
    query('DELETE FROM quiz_questions WHERE version_id = ?', [$versionId]);
    foreach ($questionIds as $position => $questionId) {
        query('INSERT INTO quiz_questions (version_id, question_id, position) VALUES (?, ?, ?)', [$versionId, $questionId, $position + 1]);
    }
}

function question_was_seen(int $questionId): bool
{
    return (bool) value('SELECT COUNT(*) FROM quiz_questions JOIN results USING (version_id) WHERE question_id = ?', [$questionId]);
}

/** Puts another question in its place in every quiz that uses it now, or takes it out when $newId is null. */
function replace_in_quizzes(int $questionId, ?int $newId): void
{
    $quizIds = query(
        'SELECT q.quiz_id FROM quizzes q JOIN quiz_questions v ON v.version_id = ' . NEWEST_VERSION . ' WHERE v.question_id = ?',
        [$questionId],
    )->fetchAll(PDO::FETCH_COLUMN);
    foreach ($quizIds as $quizId) {
        $ids = array_column(questions_of_version(value('SELECT MAX(version_id) FROM quiz_versions WHERE quiz_id = ?', [$quizId])), 'question_id');
        $ids = $newId === null
            ? array_values(array_diff($ids, [$questionId]))
            : array_map(fn ($id) => $id === $questionId ? $newId : $id, $ids);
        set_quiz_questions($quizId, $ids);
    }
}

/** $fields has a value for each column in QUESTION_COLUMNS. $questionId is 0 for a new question. */
const QUESTION_COLUMNS = ['question_type', 'topic', 'question_text', 'option_a', 'option_b', 'option_c', 'option_d', 'correct_option', 'explanation'];

function save_question(int $subjectId, int $questionId, array $fields): void
{
    $values = array_map(fn ($column) => $fields[$column], QUESTION_COLUMNS);
    transaction(function () use ($subjectId, $questionId, $values) {
        lock_quizzes($subjectId);
        if ($questionId && !question_was_seen($questionId)) {
            query('UPDATE questions SET ' . implode(' = ?, ', QUESTION_COLUMNS) . ' = ? WHERE question_id = ?', [...$values, $questionId]);
            return;
        }
        query(
            'INSERT INTO questions (subject_id, ' . implode(', ', QUESTION_COLUMNS) . ') VALUES (?' . str_repeat(', ?', count($values)) . ')',
            [$subjectId, ...$values],
        );
        $newId = (int) db()->lastInsertId();
        if ($questionId) {
            replace_in_quizzes($questionId, $newId);
            query('UPDATE questions SET archived = 1 WHERE question_id = ?', [$questionId]);
        }
    });
}

function delete_question(int $subjectId, int $questionId): void
{
    transaction(function () use ($subjectId, $questionId) {
        lock_quizzes($subjectId);
        $seen = question_was_seen($questionId);
        replace_in_quizzes($questionId, null);
        query($seen ? 'UPDATE questions SET archived = 1 WHERE question_id = ?' : 'DELETE FROM questions WHERE question_id = ?', [$questionId]);
    });
}

function delete_quiz(int $subjectId, int $quizId): void
{
    transaction(function () use ($subjectId, $quizId) {
        lock_quizzes($subjectId);
        $hasResults = value('SELECT COUNT(*) FROM results WHERE quiz_id = ?', [$quizId]);
        query($hasResults ? 'UPDATE quizzes SET deleted = 1 WHERE quiz_id = ?' : 'DELETE FROM quizzes WHERE quiz_id = ?', [$quizId]);
    });
}

/* Taking a quiz */

/** The quizzes that a student can take now, with their last result and any attempt they left open. */
function quizzes_for(array $student): array
{
    return rows(
        'SELECT q.*, s.subject_name, l.lesson_title,
            (SELECT COUNT(*) FROM quiz_questions WHERE version_id = ' . NEWEST_VERSION . ') AS question_count,
            (SELECT result_id FROM results WHERE quiz_id = q.quiz_id AND student_id = :s1 AND submitted_at IS NULL LIMIT 1) AS open_id,
            (SELECT result_id FROM results WHERE quiz_id = q.quiz_id AND student_id = :s2 AND submitted_at IS NOT NULL ORDER BY submitted_at DESC, result_id DESC LIMIT 1) AS last_id,
            (SELECT score FROM results WHERE result_id = last_id) AS last_score
         FROM quizzes q JOIN subjects s ON s.subject_id = q.subject_id LEFT JOIN lessons l ON l.lesson_id = q.lesson_id
         WHERE q.published = 1 AND q.deleted = 0 AND (s.branch IS NULL OR s.branch = :branch)
         HAVING question_count > 0
         ORDER BY s.position, s.subject_id, l.position IS NULL, l.position, q.quiz_id',
        ['s1' => $student['id'], 's2' => $student['id'], 'branch' => $student['branch']],
    );
}

/** Starts an attempt, or returns the one that is still open. Null when the quiz can't be taken. */
function start_attempt(array $student, int $quizId): ?int
{
    finish_expired($student['id']);
    return transaction(function () use ($student, $quizId) {
        // One at a time for each student, so two clicks don't make two attempts.
        query('SELECT student_id FROM students WHERE student_id = ? FOR UPDATE', [$student['id']])->fetchAll();
        $quiz = row(
            'SELECT q.*, s.branch FROM quizzes q JOIN subjects s USING (subject_id) WHERE q.quiz_id = ? AND q.published = 1 AND q.deleted = 0 FOR UPDATE',
            [$quizId],
        );
        if (!$quiz || !can_open($student, $quiz)) {
            return null;
        }
        $open = value('SELECT result_id FROM results WHERE student_id = ? AND quiz_id = ? AND submitted_at IS NULL', [$student['id'], $quizId]);
        if ($open) {
            return $open;
        }
        $versionId = value('SELECT MAX(version_id) FROM quiz_versions WHERE quiz_id = ?', [$quizId]);
        $count = (int) value('SELECT COUNT(*) FROM quiz_questions WHERE version_id = ?', [$versionId]);
        if (!$count) {
            return null;
        }
        // Without a limit, the minutes are NULL and so is the deadline.
        query(
            'INSERT INTO results (student_id, quiz_id, version_id, total_questions, deadline_at) VALUES (?, ?, ?, ?, NOW() + INTERVAL ? MINUTE)',
            [$student['id'], $quizId, $versionId, $count, $quiz['duration_minutes']],
        );
        $resultId = (int) db()->lastInsertId();
        record_study_day($student['id']);
        return $resultId;
    });
}

/** An attempt of this student, or null. */
function find_attempt(int $studentId, int $resultId): ?array
{
    return row(
        'SELECT r.*, q.quiz_title, q.published, q.deleted, q.lesson_id, s.subject_id, s.subject_name,
            GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), r.deadline_at)) AS seconds_left
         FROM results r JOIN quizzes q USING (quiz_id) JOIN subjects s USING (subject_id)
         WHERE r.result_id = ? AND r.student_id = ?',
        [$resultId, $studentId],
    );
}

/** The saved answers of an attempt, as [question id => letter]. */
function saved_answers(int $resultId): array
{
    return query('SELECT question_id, chosen_option FROM result_answers WHERE result_id = ?', [$resultId])->fetchAll(PDO::FETCH_KEY_PAIR);
}

/**
 * Saves answers while the attempt is open and in time. Anything that isn't a choice of a question in
 * this attempt is ignored. Returns 'saved', 'late' or 'closed'.
 */
function save_answers(int $studentId, int $resultId, array $answers): string
{
    return transaction(function () use ($studentId, $resultId, $answers) {
        $attempt = row(
            'SELECT version_id, submitted_at, COALESCE(deadline_at + INTERVAL ' . GRACE_SECONDS . ' SECOND < NOW(), 0) AS late
             FROM results WHERE result_id = ? AND student_id = ? FOR UPDATE',
            [$resultId, $studentId],
        );
        if (!$attempt || $attempt['submitted_at']) {
            return 'closed';
        }
        if ($attempt['late']) {
            return 'late';
        }
        foreach (questions_of_version($attempt['version_id']) as $question) {
            $letter = $answers[$question['question_id']] ?? null;
            if (is_string($letter) && isset(choices($question)[$letter])) {
                query(
                    'INSERT INTO result_answers (result_id, question_id, chosen_option) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE chosen_option = VALUES(chosen_option)',
                    [$resultId, $question['question_id'], $letter],
                );
            }
        }
        record_study_day($studentId);
        return 'saved';
    });
}

/**
 * Marks an attempt from its saved answers. Marking it again changes nothing, so a repeated request is safe.
 * Returns false when questions are unanswered and there is still time.
 */
function submit_attempt(int $resultId): bool
{
    return transaction(function () use ($resultId) {
        $attempt = row('SELECT *, COALESCE(deadline_at <= NOW(), 0) AS time_is_up FROM results WHERE result_id = ? FOR UPDATE', [$resultId]);
        if ($attempt['submitted_at']) {
            return true;
        }
        $answers = saved_answers($resultId);
        if (count($answers) < $attempt['total_questions'] && !$attempt['time_is_up']) {
            return false;
        }
        $correct = 0;
        foreach (questions_of_version($attempt['version_id']) as $question) {
            $correct += (int) (($answers[$question['question_id']] ?? null) === $question['correct_option']);
        }
        query(
            // An attempt that was left open ended at its deadline, not when it was found.
            'UPDATE results SET submitted_at = LEAST(NOW(), COALESCE(deadline_at, NOW())), correct_answers = ?, score = ? WHERE result_id = ?',
            [$correct, round(100 * $correct / $attempt['total_questions'], 2), $resultId],
        );
        return true;
    });
}

/** Marks the attempts whose time ended while the student was away. */
function finish_expired(int $studentId): void
{
    $expired = query(
        'SELECT result_id FROM results WHERE student_id = ? AND submitted_at IS NULL AND deadline_at + INTERVAL ' . GRACE_SECONDS . ' SECOND < NOW()',
        [$studentId],
    )->fetchAll(PDO::FETCH_COLUMN);
    foreach ($expired as $resultId) {
        submit_attempt($resultId);
    }
}

/* Showing them */

function score_label(string $score): string
{
    return round((float) $score) . '%';
}

function duration_label(?int $minutes): string
{
    return $minutes === null ? 'No time limit' : count_label($minutes, 'minute', 'minutes');
}

function date_label(string $time): string
{
    return date('j M Y, H:i', strtotime($time));
}

/** The quizzes with their buttons. $showLesson is off on the lesson's own page; $showSubject is for lists of several subjects. */
function quiz_list(array $quizzes, bool $showLesson = true, bool $showSubject = false): void
{
    echo '<ul class="items">';
    foreach ($quizzes as $quiz) {
        $about = [count_label($quiz['question_count'], 'question', 'questions'), duration_label($quiz['duration_minutes'])];
        if ($showLesson && $quiz['lesson_title']) {
            array_unshift($about, '<bdi>' . e($quiz['lesson_title']) . '</bdi>');
        }
        if ($showSubject) {
            array_unshift($about, '<bdi>' . e($quiz['subject_name']) . '</bdi>');
        }
        echo '<li class="quiz"><div class="item"><strong><bdi>' . e($quiz['quiz_title']) . '</bdi></strong><small>' . implode(' · ', $about) . '</small>';
        if ($quiz['last_id']) {
            echo '<small><a class="link" href="result.php?id=' . $quiz['last_id'] . '">Last score: ' . score_label($quiz['last_score']) . '</a></small>';
        }
        echo '</div><form method="post" action="start-quiz.php">' . token_field() . '<input type="hidden" name="quiz" value="' . $quiz['quiz_id'] . '">'
            . '<button class="btn ' . ($quiz['last_id'] && !$quiz['open_id'] ? 'btn-outline' : 'btn-primary') . '">'
            . ($quiz['open_id'] ? 'Continue' : ($quiz['last_id'] ? 'Take again' : 'Start')) . '</button></form></li>';
    }
    echo '</ul>';
}

/** A question after marking: the choices, what the student chose, and the right answer. */
function question_review(array $question, ?string $chosen): void
{
    echo '<p class="question-text" dir="auto">' . e($question['question_text']) . '</p><ul class="answers">';
    foreach (choices($question) as $letter => $text) {
        $isCorrect = $letter === $question['correct_option'];
        $notes = array_filter([$letter === $chosen ? 'Your answer' : '', $isCorrect ? 'Correct answer' : '']);
        echo '<li' . ($isCorrect ? ' class="right"' : ($letter === $chosen ? ' class="wrong"' : '')) . '><span dir="auto">' . e($text) . '</span>'
            . ($notes ? '<b>' . implode(' · ', $notes) . '</b>' : '') . '</li>';
    }
    echo '</ul>' . ($chosen === null ? '<p class="error">You did not answer this question.</p>' : '');
    if ($question['explanation']) {
        echo '<p class="text muted" dir="auto">' . e($question['explanation']) . '</p>';
    }
}

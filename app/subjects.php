<?php
// Subjects, lessons and files as students see them, and what each student has opened.
declare(strict_types=1);

const RESOURCE_KINDS = [
    'study_material' => 'Study material',
    'worksheet' => 'Worksheet',
    'summary' => 'Summary',
    'past_exam' => 'Past ministerial exam',
];
const LESSON_STATUSES = ['not_started' => 'Not started', 'in_progress' => 'In progress', 'completed' => 'Completed'];

/** The subjects of a branch, including those for both branches. */
function subjects_for_branch(string $branch): array
{
    return rows(
        'SELECT s.*, COUNT(l.lesson_id) AS lesson_count FROM subjects s LEFT JOIN lessons l ON l.subject_id = s.subject_id
         WHERE s.branch IS NULL OR s.branch = ? GROUP BY s.subject_id ORDER BY s.position, s.subject_id',
        [$branch],
    );
}

/** The lessons in order, with the student's status when $studentId is given. */
function lessons_of(int $subjectId, int $studentId = 0): array
{
    return rows(
        "SELECT l.lesson_id, l.lesson_title, l.unit_id, u.unit_title, COALESCE(p.status, 'not_started') AS status
         FROM lessons l
         LEFT JOIN units u ON u.unit_id = l.unit_id
         LEFT JOIN progress p ON p.lesson_id = l.lesson_id AND p.student_id = ?
         WHERE l.subject_id = ?
         ORDER BY u.unit_id IS NULL, u.position, u.unit_id, l.position, l.lesson_id",
        [$studentId, $subjectId],
    );
}

/** Groups lessons as [unit id => lessons]; lessons without a unit are under 0. */
function by_unit(array $lessons): array
{
    $units = [];
    foreach ($lessons as $lesson) {
        $units[(int) $lesson['unit_id']][] = $lesson;
    }
    return $units;
}

/** The files of one lesson, or those of the whole subject when $lessonId is null. */
function resources_of(int $subjectId, ?int $lessonId): array
{
    return rows(
        'SELECT * FROM resources WHERE subject_id = ? AND lesson_id <=> ? ORDER BY kind, exam_year DESC, resource_title',
        [$subjectId, $lessonId],
    );
}

/** Whether this account may see the subject: students by branch, admins always. */
function can_open(array $user, array $subject): bool
{
    return $user['type'] === 'admin' || $subject['branch'] === null || $subject['branch'] === $user['branch'];
}

/* What the student did */

/** Counts today for the study streak. Called when a student opens a lesson or file, completes a lesson or works on a quiz. */
function record_study_day(int $studentId): void
{
    query('INSERT IGNORE INTO study_days (student_id, study_date) VALUES (?, CURDATE())', [$studentId]);
}

function record_activity(int $studentId, string $title, ?int $lessonId, ?int $resourceId): void
{
    query(
        'INSERT INTO activities (student_id, title, lesson_id, resource_id) VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE title = VALUES(title), happened_at = CURRENT_TIMESTAMP(3)',
        [$studentId, $title, $lessonId, $resourceId],
    );
    record_study_day($studentId);
}

function start_lesson(int $studentId, array $lesson): void
{
    query(
        "INSERT INTO progress (student_id, lesson_id, status) VALUES (?, ?, 'in_progress')
         ON DUPLICATE KEY UPDATE status = IF(status = 'not_started', 'in_progress', status)",
        [$studentId, $lesson['lesson_id']],
    );
    record_activity($studentId, $lesson['lesson_title'], $lesson['lesson_id'], null);
}

function set_lesson_status(int $studentId, int $lessonId, string $status): void
{
    query(
        'INSERT INTO progress (student_id, lesson_id, status) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE status = VALUES(status)',
        [$studentId, $lessonId, $status],
    );
    if ($status === 'completed') {
        record_study_day($studentId);
    }
}

/* Showing them */

function count_label(int $count, string $one, string $many): string
{
    return $count . ' ' . ($count === 1 ? $one : $many);
}

function file_size_label(int $bytes): string
{
    return $bytes < 1024 * 1024 ? max(1, (int) round($bytes / 1024)) . ' KB' : round($bytes / 1024 / 1024, 1) . ' MB';
}

function status_pill(string $status): string
{
    return '<span class="pill pill-' . str_replace('_', '-', $status) . '">' . LESSON_STATUSES[$status] . '</span>';
}

function subject_cards(array $subjects, ?int $selected = null): void
{
    echo '<nav class="grid four" aria-label="Subjects">';
    foreach ($subjects as $subject) {
        $id = $subject['subject_id'];
        echo '<a class="card subject" href="subjects.php?id=' . $id . '"' . ($id === $selected ? ' aria-current="page"' : '') . '>'
            . '<div class="icon-box">' . subject_icon($subject['subject_name']) . '</div>'
            . '<h2><bdi>' . e($subject['subject_name']) . '</bdi></h2>'
            . '<p class="muted small">' . count_label($subject['lesson_count'], 'lesson', 'lessons') . '</p></a>';
    }
    echo '</nav>';
}

function resource_about(array $resource): string
{
    return RESOURCE_KINDS[$resource['kind']] . ($resource['exam_year'] ? ' ' . $resource['exam_year'] : '')
        . ' · PDF, ' . file_size_label($resource['file_size']);
}

function resource_list(array $resources): void
{
    echo '<ul class="files">';
    foreach ($resources as $resource) {
        $href = 'file.php?id=' . $resource['resource_id'];
        echo '<li><a class="file" href="' . $href . '" target="_blank">' . icon('file-text')
            . '<span><strong><bdi>' . e($resource['resource_title']) . '</bdi></strong>'
            . '<small>' . resource_about($resource) . '</small></span></a>'
            . '<a class="btn btn-outline btn-icon" href="' . $href . '&amp;download=1" title="Download" aria-label="Download ' . e($resource['resource_title']) . '">' . icon('download') . '</a></li>';
    }
    echo '</ul>';
}

/**
 * How to show a video link: ['kind' => 'frame' or 'file', 'src' => address], or null when the link
 * is not supported. YouTube, Vimeo and direct links to video files work.
 */
function parse_video(string $url): ?array
{
    $parts = parse_url($url);
    if (!$parts || !in_array($parts['scheme'] ?? '', ['https', 'http'], true) || empty($parts['host'])) {
        return null;
    }
    $host = preg_replace('/^(www|m)\./', '', strtolower($parts['host']));
    $path = $parts['path'] ?? '/';
    parse_str($parts['query'] ?? '', $query);

    if (in_array($host, ['youtube.com', 'youtu.be', 'youtube-nocookie.com'], true)) {
        $id = match (true) {
            $host === 'youtu.be' => substr($path, 1),
            $path === '/watch' => $query['v'] ?? '',
            (bool) preg_match('#^/(?:embed|shorts|live)/([^/]+)#', $path, $match) => $match[1],
            default => '',
        };
        return is_string($id) && preg_match('/^[\w-]{11}$/D', $id)
            ? ['kind' => 'frame', 'src' => "https://www.youtube-nocookie.com/embed/$id"]
            : null;
    }
    if ($host === 'vimeo.com' && preg_match('#^/(\d+)(?:/(\w+))?$#D', $path, $match)) {
        return ['kind' => 'frame', 'src' => "https://player.vimeo.com/video/{$match[1]}" . (isset($match[2]) ? "?h={$match[2]}" : '')];
    }
    if ($parts['scheme'] === 'https' && preg_match('/\.(mp4|webm|ogv)$/i', $path)) {
        return ['kind' => 'file', 'src' => $url];
    }
    return null;
}

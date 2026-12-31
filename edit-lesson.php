<?php
// UC-16: adds a lesson, or changes its text and video.
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/content.php';

$user = require_role(...STAFF);
$subject = managed_subject($user, query_id('subject'));
$subjectId = $subject['subject_id'];
$id = query_id();
$lesson = isset($_GET['id'])
    ? managed_item($subject, 'lessons', 'lesson_id', $id)
    : ['lesson_title' => '', 'unit_id' => null, 'summary' => '', 'content' => '', 'video_url' => ''];
$units = array_column(rows('SELECT unit_id, unit_title FROM units WHERE subject_id = ? ORDER BY position, unit_id', [$subjectId]), 'unit_title', 'unit_id');
$errors = [];

if (is_post()) {
    $oldUnit = $lesson['unit_id'];
    $lesson = [
        'lesson_title' => input('title'),
        'unit_id' => input('unit') === '' ? null : (int) input('unit'),
        'summary' => input('summary'),
        'content' => input('content'),
        'video_url' => input('video'),
    ];
    $errors = array_filter([
        'title' => check_title($lesson['lesson_title']),
        'unit' => $lesson['unit_id'] !== null && !isset($units[$lesson['unit_id']]) ? 'Choose a unit from the list' : null,
        'summary' => check_text($lesson['summary'], 5_000),
        'content' => check_text($lesson['content'], 100_000),
        'video' => match (true) {
            $lesson['video_url'] === '' => null,
            strlen($lesson['video_url']) > 255 => 'This link is too long',
            parse_video($lesson['video_url']) === null => 'Use a YouTube or Vimeo link, or a direct https link to an MP4 or WebM file',
            default => null,
        },
    ]);
    if (!$errors) {
        $values = [$lesson['lesson_title'], $lesson['unit_id'], $lesson['summary'] ?: null, $lesson['content'] ?: null, $lesson['video_url'] ?: null];
        if ($id) {
            query('UPDATE lessons SET lesson_title = ?, unit_id = ?, summary = ?, content = ?, video_url = ? WHERE lesson_id = ?', [...$values, $id]);
            if ($oldUnit !== $lesson['unit_id']) {
                // It becomes the last lesson of its new unit.
                query('UPDATE lessons SET position = ? WHERE lesson_id = ?', [next_position('lessons', $subjectId), $id]);
            }
        } else {
            query('INSERT INTO lessons (lesson_title, unit_id, summary, content, video_url, subject_id, position) VALUES (?, ?, ?, ?, ?, ?, ?)', [...$values, $subjectId, next_position('lessons', $subjectId)]);
            $id = (int) db()->lastInsertId();
        }
        flash('Lesson saved');
        redirect("edit-lesson.php?subject=$subjectId&id=$id");
    }
    http_response_code(422);
}

page_start($id ? 'Edit lesson' : 'New lesson', 'content.php');
?>
<div class="stack editor">
  <form class="card form" method="post" novalidate>
    <a class="link small" href="manage-subject.php?id=<?= $subjectId ?>">Back to <bdi><?= e($subject['subject_name']) ?></bdi></a>
    <h1><?= $id ? 'Edit lesson' : 'New lesson' ?></h1>
    <?= token_field() ?>
    <?php
    field('Title', 'title', ['value' => $lesson['lesson_title'], 'error' => $errors['title'] ?? null, 'autocomplete' => 'off']);
    select_field('Unit', 'unit', ['' => 'No unit'] + $units, $lesson['unit_id'], $errors['unit'] ?? null);
    field('Video link', 'video', ['type' => 'url', 'value' => $lesson['video_url'], 'error' => $errors['video'] ?? null, 'hint' => 'Optional. YouTube, Vimeo, or a direct link to a video file', 'autocomplete' => 'off']);
    text_area('Summary', 'summary', (string) $lesson['summary'], 4, $errors['summary'] ?? null, 'Optional');
    text_area('Explanation', 'content', (string) $lesson['content'], 14, $errors['content'] ?? null, 'Optional. Lines and empty lines appear to students as you type them.');
    ?>
    <div class="buttons">
      <button class="btn btn-primary">Save lesson</button>
      <?php if ($id): ?><a class="btn btn-outline" href="lesson.php?id=<?= $id ?>">See it as a student</a><?php endif ?>
    </div>
  </form>
  <?php if ($id): $files = resources_of($subjectId, $id); ?>
  <section class="card">
    <div class="page-head">
      <h2>Files of this lesson</h2>
      <a class="btn btn-outline" href="edit-file.php?subject=<?= $subjectId ?>&amp;lesson=<?= $id ?>"><?= icon('plus') ?>Upload a file</a>
    </div>
    <?php if ($files) {
        resource_list($files);
    } else {
        echo '<p class="muted small">No files yet.</p>';
    } ?>
  </section>
  <?php endif ?>
</div>
<?php page_end();

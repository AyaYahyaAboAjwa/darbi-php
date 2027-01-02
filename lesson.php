<?php
// UC-07 and UC-08: a lesson with its video, summary, explanation and files.
// Admins open it too, to see what students see; nothing is recorded for them.
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/quizzes.php';

$user = require_role('student', 'admin');
$isStudent = $user['type'] === 'student';
$id = query_id();
$lesson = row(
    'SELECT l.*, s.subject_name, s.branch, u.unit_title FROM lessons l
     JOIN subjects s ON s.subject_id = l.subject_id LEFT JOIN units u ON u.unit_id = l.unit_id WHERE l.lesson_id = ?',
    [$id],
);
if (!$lesson || !can_open($user, $lesson)) {
    message_page(404, 'Lesson not found', "It may have been removed, or it isn't in your branch.", $isStudent ? 'subjects.php' : 'content.php', $isStudent ? 'See your subjects' : 'Back to content');
}

if ($isStudent && is_post()) {
    $done = input('done') === '1';
    set_lesson_status($user['id'], $id, $done ? 'completed' : 'in_progress');
    flash($done ? 'Well done! The lesson is marked as completed.' : 'The lesson is marked as not completed.');
    redirect('lesson.php?id=' . $id);
}
if ($isStudent) {
    start_lesson($user['id'], $lesson);
}

$lessons = lessons_of($lesson['subject_id'], $isStudent ? $user['id'] : 0);
$ids = array_column($lessons, 'lesson_id');
$place = array_search($id, $ids, true);
$status = $lessons[$place]['status'];
$completed = count(array_filter($lessons, fn ($other) => $other['status'] === 'completed'));
$files = resources_of($lesson['subject_id'], $id);
$materials = array_filter($files, fn ($file) => $file['kind'] !== 'past_exam');
$exams = array_filter($files, fn ($file) => $file['kind'] === 'past_exam');
$quizzes = $isStudent ? array_filter(quizzes_for($user), fn ($quiz) => $quiz['lesson_id'] === $id) : [];
$video = $lesson['video_url'] ? parse_video($lesson['video_url']) : null;

page_start($lesson['lesson_title'], $isStudent ? 'subjects.php' : 'content.php');
?>
<div class="lesson">
  <div class="stack">
    <div>
      <a class="pill" href="<?= $isStudent ? 'subjects.php' : 'manage-subject.php' ?>?id=<?= $lesson['subject_id'] ?>"><bdi><?= e($lesson['subject_name']) ?></bdi><?= $lesson['unit_title'] ? ' › <bdi>' . e($lesson['unit_title']) . '</bdi>' : '' ?></a>
      <h1 class="lesson-title" dir="auto"><?= e($lesson['lesson_title']) ?></h1>
    </div>
    <?php if ($video && $video['kind'] === 'frame'): ?>
    <iframe class="video" src="<?= e($video['src']) ?>" title="Video: <?= e($lesson['lesson_title']) ?>" allow="fullscreen; picture-in-picture; encrypted-media" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
    <?php elseif ($video): ?>
    <video class="video" src="<?= e($video['src']) ?>" controls preload="metadata" data-video></video>
    <p class="error" hidden data-video-error>The video didn't load. Check your connection and try again.</p>
    <?php endif ?>
    <?php if ($lesson['summary']): ?>
    <section class="card">
      <h2>Lesson summary</h2>
      <p class="text muted" dir="auto"><?= e($lesson['summary']) ?></p>
    </section>
    <?php endif ?>
    <?php if ($lesson['content']): ?>
    <section class="card">
      <h2>Explanation</h2>
      <p class="text" dir="auto"><?= e($lesson['content']) ?></p>
    </section>
    <?php endif ?>
    <?php if (!$video && !$lesson['summary'] && !$lesson['content'] && !$files): ?>
    <p class="card muted">This lesson is being prepared. Check back soon.</p>
    <?php endif ?>
    <div class="buttons lesson-buttons">
      <?php if ($place > 0): ?><a class="btn btn-outline" href="lesson.php?id=<?= $ids[$place - 1] ?>">Previous lesson</a><?php endif ?>
      <?php if (isset($ids[$place + 1])): ?><a class="btn btn-outline" href="lesson.php?id=<?= $ids[$place + 1] ?>">Next lesson</a><?php endif ?>
    </div>
  </div>
  <aside class="stack">
    <?php if ($isStudent): ?>
    <section class="card form">
      <h2>Your progress</h2>
      <?php meter('Lessons completed in this subject', $completed, count($lessons)) ?>
      <form method="post">
        <?= token_field() ?>
        <?php if ($status === 'completed'): ?>
        <p class="done"><?= icon('circle-check') ?>You completed this lesson</p>
        <button class="link-button" name="done" value="0">Mark as not completed</button>
        <?php else: ?>
        <button class="btn btn-primary wide" name="done" value="1">Mark as completed</button>
        <?php endif ?>
      </form>
    </section>
    <?php else: ?>
    <section class="card form">
      <h2>You see this lesson as students do</h2>
      <a class="btn btn-outline" href="edit-lesson.php?subject=<?= $lesson['subject_id'] ?>&amp;id=<?= $id ?>">Edit lesson</a>
    </section>
    <?php endif ?>
    <?php if ($isStudent && config('assistant_key') !== ''): ?>
    <section class="card form">
      <h2>Something not clear?</h2>
      <a class="btn btn-outline" href="assistant.php?lesson=<?= $id ?>">Ask the assistant</a>
    </section>
    <?php endif ?>
    <?php if ($quizzes): ?>
    <section class="card">
      <h2>Test yourself</h2>
      <?php quiz_list($quizzes, false) ?>
    </section>
    <?php endif ?>
    <?php if ($materials): ?>
    <section class="card">
      <h2>Lesson files</h2>
      <?php resource_list($materials) ?>
    </section>
    <?php endif ?>
    <?php if ($exams): ?>
    <section class="card">
      <h2>Past ministerial exams</h2>
      <?php resource_list($exams) ?>
    </section>
    <?php endif ?>
  </aside>
</div>
<?php page_end();

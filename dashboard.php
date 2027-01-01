<?php
// The student's dashboard, with UC-15, Continue learning.
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/insights.php';

$user = require_role('student');
finish_expired($user['id']);
$subjects = subjects_for_branch($user['branch']);
[$last, $removed] = continue_learning($user);
$today = date('Y-m-d');
$tasks = tasks_of($user, "(t.planned_date = ? OR (t.planned_date < ? AND t.status = 'pending'))", [$today, $today]);
$progress = subject_progress($user);
$weak = weak_topics($user) ?? [];
$streak = study_streak($user['id']);
$score = average_score($user);
$quizzes = upcoming_quizzes($user);

page_start('Dashboard', 'dashboard.php');
?>
<h1 class="page-title">Welcome, <bdi><?= e($user['full_name']) ?></bdi> <span class="pill"><?= BRANCHES[$user['branch']] ?> branch</span></h1>
<div class="grid three stats">
  <section class="card">
    <h2>Study streak</h2>
    <p class="number"><?= count_label($streak['days'], 'day', 'days') ?></p>
    <p class="muted small"><?= $streak['today'] ? 'You studied today. Come back tomorrow.' : ($streak['days'] ? 'Study today to keep it.' : 'Open a lesson or take a quiz to start one.') ?></p>
  </section>
  <section class="card">
    <h2>Average quiz score</h2>
    <p class="number"><?= $score['quizzes'] ? score_label($score['average']) : '–' ?></p>
    <p class="muted small"><?= $score['quizzes'] ? 'From the last attempt of ' . count_label($score['quizzes'], 'quiz', 'quizzes') . '.' : 'Take your first quiz to see it.' ?></p>
  </section>
  <section class="card">
    <h2>Your progress</h2>
    <?php meter('Lessons completed', array_sum(array_column($progress, 'completed')), array_sum(array_column($progress, 'lessons'))) ?>
    <?php if ($weak): ?><p class="small">You often make mistakes in <strong><bdi><?= e($weak[0]['topic']) ?></bdi></strong>. <a class="link" href="weak-topics.php">See your weak topics</a></p><?php endif ?>
    <p><a class="link small" href="progress.php">See all your progress</a></p>
  </section>
</div>
<div class="grid three dashboard">
  <section class="card form">
    <h2>Continue learning</h2>
    <?php if ($removed): ?><p class="error" role="status">"<bdi><?= e($removed) ?></bdi>" is no longer available.</p><?php endif ?>
    <?php if ($last): ?>
    <p><strong><bdi><?= e($last['title']) ?></bdi></strong><br><span class="muted small"><bdi><?= e($last['subject_name']) ?></bdi> · <?= $last['lesson_id'] ? 'Lesson' : 'PDF file' ?></span></p>
    <a class="btn btn-primary" href="<?= $last['href'] ?>">Continue</a>
    <?php else: ?>
    <p class="muted">Choose a lesson to begin. You can come back to it from here.</p>
    <a class="btn btn-primary" href="subjects.php">Browse subjects</a>
    <?php endif ?>
  </section>
  <section class="card">
    <h2>Today's tasks</h2>
    <?php if ($tasks): task_list($tasks, 'dashboard.php', true, false); else: ?><p class="muted small task-note">Nothing planned for today.</p><?php endif ?>
    <p class="task-note"><a class="link small" href="plan.php">Open your study plan</a></p>
  </section>
  <section class="card">
    <h2>Upcoming quizzes</h2>
    <?php if ($quizzes): quiz_list(array_slice($quizzes, 0, 3), true, true); else: ?><p class="muted small task-note">You have taken all the quizzes of your branch.</p><?php endif ?>
    <p class="task-note"><a class="link small" href="quizzes.php">See all quizzes</a></p>
  </section>
</div>
<h2 class="section-title">Your subjects</h2>
<?php
if ($subjects) {
    subject_cards($subjects);
} else {
    echo '<p class="card muted">No subjects have been added for your branch yet.</p>';
}
page_end();

<?php
// The staff dashboard.
require __DIR__ . '/app/bootstrap.php';

$user = require_role(...STAFF);
$isTeacher = $user['role'] === 'teacher';
$cards = $isTeacher
    ? [
        ['book-open', 'Your subjects', value('SELECT COUNT(*) FROM subjects WHERE admin_id = ?', [$user['id']])],
        ['circle-check', 'Your lessons', value('SELECT COUNT(*) FROM lessons l JOIN subjects s ON s.subject_id = l.subject_id WHERE s.admin_id = ?', [$user['id']])],
        ['chart-column', 'Your quizzes', value('SELECT COUNT(*) FROM quizzes q JOIN subjects s ON s.subject_id = q.subject_id WHERE q.deleted = 0 AND s.admin_id = ?', [$user['id']])],
    ]
    : [
        ['book-open', 'Subjects', value('SELECT COUNT(*) FROM subjects')],
        ['circle-check', 'Lessons', value('SELECT COUNT(*) FROM lessons')],
        ['chart-column', 'Quizzes', value('SELECT COUNT(*) FROM quizzes WHERE deleted = 0')],
        ['users', 'Students', value('SELECT COUNT(*) FROM students')],
    ];

page_start('Dashboard', 'admin.php');
?>
<h1 class="page-title">Welcome, <bdi><?= e($user['full_name']) ?></bdi> <span class="pill"><?= STAFF_ROLES[$user['role']] ?></span></h1>
<div class="grid <?= $isTeacher ? 'three' : 'four' ?>">
  <?php foreach ($cards as [$icon, $label, $count]): ?>
  <div class="card">
    <div class="icon-box"><?= icon($icon) ?></div>
    <h2><?= $label ?></h2>
    <p class="number"><?= $count ?></p>
  </div>
  <?php endforeach ?>
</div>
<div class="buttons"><a class="btn btn-primary" href="content.php">Manage content</a><a class="btn btn-outline" href="manage-quizzes.php">Manage quizzes</a><?php if (!$isTeacher): ?><a class="btn btn-outline" href="students.php">Manage students</a><?php endif ?></div>
<?php page_end();

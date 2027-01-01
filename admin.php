<?php
// The admin dashboard.
require __DIR__ . '/app/bootstrap.php';

$user = require_role('admin');
$cards = [
    ['book-open', 'Subjects', value('SELECT COUNT(*) FROM subjects')],
    ['circle-check', 'Lessons', value('SELECT COUNT(*) FROM lessons')],
    ['chart-column', 'Quizzes', value('SELECT COUNT(*) FROM quizzes WHERE deleted = 0')],
    ['users', 'Students', value('SELECT COUNT(*) FROM students')],
];

page_start('Dashboard', 'admin.php');
?>
<h1 class="page-title">Welcome, <bdi><?= e($user['full_name']) ?></bdi> <span class="pill">Admin</span></h1>
<div class="grid four">
  <?php foreach ($cards as [$icon, $label, $count]): ?>
  <div class="card">
    <div class="icon-box"><?= icon($icon) ?></div>
    <h2><?= $label ?></h2>
    <p class="number"><?= $count ?></p>
  </div>
  <?php endforeach ?>
</div>
<div class="buttons"><a class="btn btn-primary" href="content.php">Manage content</a><a class="btn btn-outline" href="manage-quizzes.php">Manage quizzes</a><a class="btn btn-outline" href="students.php">Manage students</a><a class="btn btn-outline" href="admins.php">Manage admins</a></div>
<?php page_end();

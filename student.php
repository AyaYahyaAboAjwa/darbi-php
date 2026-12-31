<?php
// UC-18: one student. Admins can change the details, suspend the account, or delete it for good.
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/insights.php';

require_role('admin', 'super_admin');
$id = query_id();
$student = find_account('student', $id);
if (!$student) {
    message_page(404, 'Student not found', 'The account may have been deleted.', 'students.php', 'Back to students');
}
$form = ['name' => $student['full_name'], 'email' => $student['email'], 'branch' => (string) $student['branch']];
$errors = [];
$branches = ($student['branch'] ? [] : ['' => 'Not chosen yet']) + BRANCHES;

if (is_post()) {
    switch (input('action')) {
        case 'save':
            $form = ['name' => input('name'), 'email' => input('email'), 'branch' => input('branch')];
            $errors = array_filter([
                'name' => check_name($form['name']),
                'email' => check_email($form['email']),
                'branch' => isset($branches[$form['branch']]) ? null : 'Choose a branch',
            ]);
            if (!$errors && !update_details($student, $form['name'], $form['email'], $form['branch'] ?: null)) {
                $errors['email'] = 'Another account uses this email';
            }
            if (!$errors) {
                flash('Student account saved');
                redirect('student.php?id=' . $id);
            }
            http_response_code(422);
            break;
        case 'suspend':
        case 'activate':
            $suspend = input('action') === 'suspend';
            // The new session version logs the student out everywhere.
            query('UPDATE students SET status = ?, session_version = session_version + 1 WHERE student_id = ?', [$suspend ? 'suspended' : 'active', $id]);
            flash($suspend ? 'The account is suspended. The student is logged out and can\'t log in.' : 'The account is active again.');
            redirect('student.php?id=' . $id);
        case 'delete':
            transaction(function () use ($id) {
                delete_reset_links('student', $id);
                query('DELETE FROM students WHERE student_id = ?', [$id]);
            });
            flash('The account of ' . $student['full_name'] . ' is deleted');
            redirect('students.php');
        default:
            redirect('student.php?id=' . $id);
    }
}

$joined = value('SELECT created_at FROM students WHERE student_id = ?', [$id]);
$lessons = value("SELECT COUNT(*) FROM progress WHERE student_id = ? AND status = 'completed'", [$id]);
$quizzes = row('SELECT COUNT(*) AS taken, AVG(score) AS average FROM results WHERE student_id = ? AND submitted_at IS NOT NULL', [$id]);
$recent = recent_activity($id, 5);
$suspended = $student['status'] === 'suspended';

page_start($student['full_name'], 'students.php');
?>
<div class="page-head">
  <div>
    <a class="link small" href="students.php">All students</a>
    <h1><bdi><?= e($student['full_name']) ?></bdi> <span class="pill <?= $suspended ? 'pill-wrong' : '' ?>"><?= $suspended ? 'Suspended' : 'Active' ?></span></h1>
  </div>
</div>
<div class="lesson">
  <form class="card form" method="post" novalidate>
    <h2>Account details</h2>
    <?= token_field() ?>
    <input type="hidden" name="action" value="save">
    <?php
    field('Full name', 'name', ['value' => $form['name'], 'error' => $errors['name'] ?? null, 'autocomplete' => 'off']);
    field('Email', 'email', ['type' => 'email', 'value' => $form['email'], 'error' => $errors['email'] ?? null, 'autocomplete' => 'off']);
    select_field('Academic branch', 'branch', $branches, $form['branch'], $errors['branch'] ?? null);
    ?>
    <button class="btn btn-primary">Save changes</button>
  </form>
  <aside class="stack">
    <section class="card">
      <h2>Activity</h2>
      <dl class="facts">
        <div><dt>Joined</dt><dd><?= date('j M Y', strtotime($joined)) ?></dd></div>
        <div><dt>Lessons completed</dt><dd><?= $lessons ?></dd></div>
        <div><dt>Quizzes finished</dt><dd><?= $quizzes['taken'] ?></dd></div>
        <div><dt>Average score</dt><dd><?= $quizzes['taken'] ? score_label($quizzes['average']) : 'None yet' ?></dd></div>
      </dl>
      <?php if ($recent): ?>
      <ul class="items"><?php foreach ($recent as $item): ?><li><div class="item"><strong><bdi><?= e($item['title']) ?></bdi></strong><small><?= $item['about'] ?> · <?= date_label($item['happened_at']) ?></small></div></li><?php endforeach ?></ul>
      <?php endif ?>
    </section>
    <section class="card form">
      <h2>Access</h2>
      <?php if ($suspended): ?>
      <form method="post"><?= token_field() ?><button class="btn btn-primary wide" name="action" value="activate">Activate the account</button></form>
      <?php else: ?>
      <form method="post" data-confirm="Suspend this account? The student is logged out and can't log in until you activate it again."><?= token_field() ?><input type="hidden" name="action" value="suspend"><button class="btn btn-outline wide">Suspend the account</button></form>
      <?php endif ?>
      <form method="post" data-confirm="<?= e("Delete the account of {$student['full_name']} for good, with its progress, quiz results and tasks? This can't be undone.") ?>"><?= token_field() ?><input type="hidden" name="action" value="delete"><button class="btn btn-outline btn-delete wide">Delete for good</button></form>
    </section>
  </aside>
</div>
<?php page_end();

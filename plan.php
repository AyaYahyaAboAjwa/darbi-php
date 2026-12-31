<?php
// UC-11: the week's revision tasks, late ones, and suggestions. The week starts on Saturday.
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/insights.php';

$user = require_role('student');
finish_expired($user['id']);

/** Returns the date as Y-m-d, or null when it isn't a real date from 2000 to 2100. */
function valid_date(mixed $text): ?string
{
    $date = is_string($text) ? DateTimeImmutable::createFromFormat('!Y-m-d', $text) : false;
    return $date && $date->format('Y-m-d') === $text && $text >= '2000-01-01' && $text <= '2100-12-31' ? $text : null;
}

function week_start(string $date): DateTimeImmutable
{
    $day = new DateTimeImmutable($date);
    // Saturday is day 6 of PHP's week.
    return $day->modify('-' . (((int) $day->format('w') + 1) % 7) . ' days');
}

$subjects = array_column(subjects_for_branch($user['branch']), 'subject_name', 'subject_id');
$today = date('Y-m-d');
$form = ['id' => 0, 'title' => '', 'subject' => '', 'date' => valid_date($_GET['week'] ?? null) > $today ? $_GET['week'] : $today];
$errors = [];

if (is_post()) {
    $id = (int) input('id');
    $back = safe_next(input('back')) ?? 'plan.php';
    $task = $id ? row('SELECT * FROM study_plans WHERE plan_id = ? AND student_id = ?', [$id, $user['id']]) : null;
    if ($id && !$task) {
        message_page(404, 'Task not found', 'It may have been deleted.', 'plan.php', 'Back to your plan');
    }
    switch (input('action')) {
        case 'done':
        case 'undo':
            if ($task) {
                query('UPDATE study_plans SET status = ? WHERE plan_id = ?', [input('action') === 'done' ? 'done' : 'pending', $id]);
            }
            redirect($back);
        case 'delete':
            if ($task) {
                query('DELETE FROM study_plans WHERE plan_id = ?', [$id]);
                flash('Task deleted');
            }
            redirect($back);
        case 'suggested':
            // The suggestion is made again here, so the form can't bring its own lesson.
            foreach (suggested_tasks($user) as $suggestion) {
                if ($suggestion['title'] === input('title') && $suggestion['subject_id'] === (int) input('subject')) {
                    query('INSERT INTO study_plans (student_id, subject_id, lesson_id, task_title, planned_date) VALUES (?, ?, ?, ?, ?)', [$user['id'], $suggestion['subject_id'], $suggestion['lesson_id'], $suggestion['title'], $today]);
                    flash('Added to today. Edit the task to choose another day.');
                }
            }
            redirect($back);
        case 'save':
            $form = ['id' => $id, 'title' => input('title'), 'subject' => input('subject'), 'date' => input('date')];
            $errors = array_filter([
                'title' => check_title($form['title']) === 'Enter a title' ? 'Enter what you want to do' : check_title($form['title']),
                'subject' => isset($subjects[$form['subject']]) ? null : 'Choose a subject',
                'date' => valid_date($form['date']) ? null : 'Choose a date',
            ]);
            if ($errors) {
                http_response_code(422);
                break;
            }
            if ($task) {
                // Its lesson link stays only while the subject is the same.
                $lessonId = $task['subject_id'] === (int) $form['subject'] ? $task['lesson_id'] : null;
                query('UPDATE study_plans SET task_title = ?, subject_id = ?, lesson_id = ?, planned_date = ? WHERE plan_id = ?', [$form['title'], $form['subject'], $lessonId, $form['date'], $id]);
            } else {
                query('INSERT INTO study_plans (student_id, subject_id, task_title, planned_date) VALUES (?, ?, ?, ?)', [$user['id'], $form['subject'], $form['title'], $form['date']]);
            }
            flash($task ? 'Task saved' : 'Task added');
            redirect('plan.php?week=' . $form['date']);
        default:
            redirect('plan.php');
    }
} elseif (isset($_GET['edit'])) {
    $task = row('SELECT * FROM study_plans WHERE plan_id = ? AND student_id = ?', [query_id('edit'), $user['id']]);
    if (!$task) {
        message_page(404, 'Task not found', 'It may have been deleted.', 'plan.php', 'Back to your plan');
    }
    $form = ['id' => $task['plan_id'], 'title' => $task['task_title'], 'subject' => $task['subject_id'], 'date' => $task['planned_date']];
}

$start = week_start(valid_date($_GET['week'] ?? null) ?? valid_date($form['date']) ?? $today);
$from = $start->format('Y-m-d');
$to = $start->modify('+6 days')->format('Y-m-d');
$here = 'plan.php?week=' . $from;
$tasks = tasks_of($user, 't.planned_date BETWEEN ? AND ?', [$from, $to]);
$isThisWeek = $from <= $today && $today <= $to;
$late = $isThisWeek ? tasks_of($user, "t.status = 'pending' AND t.planned_date < ?", [$from]) : [];
$days = [];
foreach ($tasks as $task) {
    $days[$task['planned_date']][] = $task;
}
$done = count(array_filter($tasks, fn ($task) => $task['status'] === 'done'));
$suggestions = $form['id'] ? [] : suggested_tasks($user);

page_start('Study plan', 'plan.php');
?>
<div class="page-head">
  <h1>Study plan <span class="pill"><?= BRANCHES[$user['branch']] ?> branch</span></h1>
  <div class="week-links">
    <a class="btn btn-outline" href="plan.php?week=<?= $start->modify('-7 days')->format('Y-m-d') ?>">Previous week</a>
    <?php if (!$isThisWeek): ?><a class="btn btn-outline" href="plan.php">This week</a><?php endif ?>
    <a class="btn btn-outline" href="plan.php?week=<?= $start->modify('+7 days')->format('Y-m-d') ?>">Next week</a>
  </div>
</div>
<div class="lesson">
  <div class="stack">
    <?php if ($late): ?>
    <section class="card">
      <h2>Late from earlier weeks</h2>
      <?php task_list($late, $here, true) ?>
    </section>
    <?php endif ?>
    <section class="card">
      <div class="question-head"><h2 class="week-title"><?= $start->format('j M') ?> to <?= $start->modify('+6 days')->format('j M Y') ?></h2></div>
      <?php if ($tasks): meter('Tasks done this week, ' . (count($tasks) - $done) . ' remaining', $done, count($tasks)); ?>
      <?php else: ?>
      <p class="muted">No tasks in this week yet. Add one<?= $suggestions ? ', or use a suggestion' : '' ?>.</p>
      <?php endif ?>
      <?php for ($i = 0; $i < 7; $i++): $day = $start->modify("+$i days"); $date = $day->format('Y-m-d'); if (!isset($days[$date])) { continue; } ?>
      <h3 class="day"><?= $day->format('l') ?> <span class="muted"><?= $day->format('j M') ?></span><?= $date === $today ? ' <span class="pill">Today</span>' : ($date < $today && in_array('pending', array_column($days[$date], 'status'), true) ? ' <span class="pill pill-wrong">Late</span>' : '') ?></h3>
      <?php task_list($days[$date], $here) ?>
      <?php endfor ?>
    </section>
  </div>
  <aside class="stack">
    <?php if ($subjects): ?>
    <form class="card form" method="post" action="plan.php" novalidate>
      <h2><?= $form['id'] ? 'Edit task' : 'Add a task' ?></h2>
      <?= token_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= $form['id'] ?>">
      <?php
      field('Task', 'title', ['value' => $form['title'], 'error' => $errors['title'] ?? null, 'autocomplete' => 'off']);
      select_field('Subject', 'subject', ($form['subject'] === '' ? ['' => 'Choose a subject'] : []) + $subjects, $form['subject'], $errors['subject'] ?? null);
      field('Day', 'date', ['type' => 'date', 'value' => $form['date'], 'error' => $errors['date'] ?? null]);
      ?>
      <button class="btn btn-primary"><?= $form['id'] ? 'Save task' : 'Add task' ?></button>
      <?php if ($form['id']): ?><a class="link small" href="<?= $here ?>">Cancel</a><?php endif ?>
    </form>
    <?php else: ?>
    <p class="card muted">No subjects have been added for your branch yet, so there is nothing to plan.</p>
    <?php endif ?>
    <?php if ($suggestions): ?>
    <section class="card">
      <h2>Suggested for you</h2>
      <ul class="items">
        <?php foreach ($suggestions as $suggestion): ?>
        <li>
          <div class="item"><strong><bdi><?= e($suggestion['title']) ?></bdi></strong><small><?= $suggestion['why'] ?> · <bdi><?= e($suggestion['subject_name']) ?></bdi></small></div>
          <form method="post" action="plan.php"><?= token_field() ?><input type="hidden" name="action" value="suggested"><input type="hidden" name="title" value="<?= e($suggestion['title']) ?>"><input type="hidden" name="subject" value="<?= $suggestion['subject_id'] ?>">
            <button class="btn btn-outline btn-icon" title="Add to today" aria-label="Add to today: <?= e($suggestion['title']) ?>"><?= icon('plus') ?></button></form>
        </li>
        <?php endforeach ?>
      </ul>
    </section>
    <?php endif ?>
  </aside>
</div>
<?php page_end();

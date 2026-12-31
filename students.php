<?php
// UC-18: the registered students, with search.
require __DIR__ . '/app/bootstrap.php';

const PER_PAGE = 25;

require_role('admin', 'super_admin');
$text = fn (string $name) => is_string($_GET[$name] ?? null) ? trim($_GET[$name]) : '';
$search = mb_check_encoding($text('q'), 'UTF-8') ? mb_substr($text('q'), 0, 100) : '';
$branch = isset(BRANCHES[$text('branch')]) ? $text('branch') : '';
$status = in_array($text('status'), ['active', 'suspended'], true) ? $text('status') : '';

$where = '(full_name LIKE ? OR email LIKE ?)';
$like = '%' . addcslashes($search, '\\%_') . '%';
$params = [$like, $like];
foreach (['branch' => $branch, 'status' => $status] as $column => $value) {
    if ($value !== '') {
        $where .= " AND $column = ?";
        $params[] = $value;
    }
}
$total = value("SELECT COUNT(*) FROM students WHERE $where", $params);
$pages = max(1, (int) ceil($total / PER_PAGE));
$page = min($pages, max(1, query_id('page')));
$students = rows("SELECT student_id, full_name, email, branch, status FROM students WHERE $where ORDER BY full_name, student_id LIMIT " . PER_PAGE . ' OFFSET ' . ($page - 1) * PER_PAGE, $params);
$filtered = $search !== '' || $branch !== '' || $status !== '';

page_start('Students', 'students.php');
?>
<h1 class="page-title">Students <span class="pill"><?= $total ?></span></h1>
<section class="card">
  <form class="search" method="get">
    <input class="input" type="search" name="q" value="<?= e($search) ?>" placeholder="Name or email" aria-label="Name or email" dir="auto">
    <select name="branch" aria-label="Branch">
      <option value="">Both branches</option>
      <?php foreach (BRANCHES as $value => $label): ?><option value="<?= $value ?>"<?= $value === $branch ? ' selected' : '' ?>><?= $label ?></option><?php endforeach ?>
    </select>
    <select name="status" aria-label="Status">
      <option value="">Any status</option>
      <?php foreach (['active' => 'Active', 'suspended' => 'Suspended'] as $value => $label): ?><option value="<?= $value ?>"<?= $value === $status ? ' selected' : '' ?>><?= $label ?></option><?php endforeach ?>
    </select>
    <button class="btn btn-primary">Search</button>
  </form>
  <?php if (!$students): ?><p class="muted search-note"><?= $filtered ? 'No students match your search.' : 'No students have signed up yet.' ?></p><?php endif ?>
  <ul class="items">
    <?php foreach ($students as $student): ?>
    <li><a class="item result-row" href="student.php?id=<?= $student['student_id'] ?>">
      <span><strong><bdi><?= e($student['full_name']) ?></bdi></strong><small><?= e($student['email']) ?> · <?= $student['branch'] ? BRANCHES[$student['branch']] . ' branch' : 'No branch yet' ?></small></span>
      <?php if ($student['status'] === 'suspended'): ?><span class="pill pill-wrong">Suspended</span><?php endif ?>
    </a></li>
    <?php endforeach ?>
  </ul>
  <?php page_links($page, $pages, 'students.php?' . http_build_query(['q' => $search, 'branch' => $branch, 'status' => $status]) . '&page=') ?>
</section>
<?php page_end();

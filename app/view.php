<?php
// The parts of the page that every screen shares.
declare(strict_types=1);

/** Icons from Lucide (lucide.dev, ISC licence). */
const ICONS = [
    'graduation-cap' => '<path d="M21.42 10.922a1 1 0 0 0-.019-1.838L12.83 5.18a2 2 0 0 0-1.66 0L2.6 9.08a1 1 0 0 0 0 1.832l8.57 3.908a2 2 0 0 0 1.66 0z"/><path d="M22 10v6"/><path d="M6 12.5V16a6 3 0 0 0 12 0v-3.5"/>',
    'moon' => '<path d="M20.985 12.486a9 9 0 1 1-9.473-9.472c.405-.022.617.46.402.803a6 6 0 0 0 8.268 8.268c.344-.215.825-.004.803.401"/>',
    'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/>',
    'book-open' => '<path d="M12 7v14"/><path d="M3 18a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h5a4 4 0 0 1 4 4 4 4 0 0 1 4-4h5a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1h-6a3 3 0 0 0-3 3 3 3 0 0 0-3-3z"/>',
    'circle-check' => '<circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/>',
    'chart-column' => '<path d="M3 3v16a2 2 0 0 0 2 2h16"/><path d="M18 17V9"/><path d="M13 17V5"/><path d="M8 17v-3"/>',
    'user' => '<path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
    'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><path d="M16 3.128a4 4 0 0 1 0 7.744"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><circle cx="9" cy="7" r="4"/>',
    'diff' => '<path d="M12 3v14"/><path d="M5 10h14"/><path d="M5 21h14"/>',
    'file-text' => '<path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"/><path d="M14 2v4a2 2 0 0 0 2 2h4"/><path d="M10 9H8"/><path d="M16 13H8"/><path d="M16 17H8"/>',
    'download' => '<path d="M12 15V3"/><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5"/>',
    'arrow-up' => '<path d="m5 12 7-7 7 7"/><path d="M12 19V5"/>',
    'arrow-down' => '<path d="M12 5v14"/><path d="m19 12-7 7-7-7"/>',
    'trash-2' => '<path d="M10 11v6"/><path d="M14 11v6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M3 6h18"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>',
    'pencil' => '<path d="M21.174 6.812a1 1 0 0 0-3.986-3.987L3.842 16.174a2 2 0 0 0-.5.83l-1.321 4.352a.5.5 0 0 0 .623.622l4.353-1.32a2 2 0 0 0 .83-.497z"/><path d="m15 5 4 4"/>',
    'plus' => '<path d="M5 12h14"/><path d="M12 5v14"/>',
    'check' => '<path d="M20 6 9 17l-5-5"/>',
    'flask' => '<path d="M14 2v6a2 2 0 0 0 .245.96l5.51 10.08A2 2 0 0 1 18 22H6a2 2 0 0 1-1.755-2.96l5.51-10.08A2 2 0 0 0 10 8V2"/><path d="M6.453 15h11.094"/><path d="M8.5 2h7"/>',
];

function icon(string $name): string
{
    return '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ICONS[$name] . '</svg>';
}

function subject_icon(string $name): string
{
    return match (mb_strtolower($name)) {
        'mathematics' => icon('diff'),
        'science' => icon('flask'),
        'arabic' => '<b aria-hidden="true">ع</b>',
        'english' => '<b aria-hidden="true">Aa</b>',
        default => icon('book-open'),
    };
}

function asset(string $file): string
{
    // The time of the last change, so browsers never keep an old copy.
    return 'assets/' . $file . '?v=' . filemtime(__DIR__ . '/../assets/' . $file);
}

/** $active is the page of the menu to highlight, such as 'subjects.php'. */
function page_start(string $title, string $active = ''): void
{
    $user = current_user();
    $links = match ($user['role'] ?? null) {
        null => ['index.php#features' => 'Features'],
        'student' => ['dashboard.php' => 'Dashboard', 'subjects.php' => 'Subjects', 'quizzes.php' => 'Quizzes', 'exams.php' => 'Past exams', 'plan.php' => 'Study plan', 'progress.php' => 'Progress', 'weak-topics.php' => 'Weak topics', 'mistakes.php' => 'Mistakes'],
        'super_admin' => ['admin.php' => 'Dashboard', 'content.php' => 'Content', 'manage-quizzes.php' => 'Quizzes', 'students.php' => 'Students', 'staff.php' => 'Staff'],
        'admin' => ['admin.php' => 'Dashboard', 'content.php' => 'Content', 'manage-quizzes.php' => 'Quizzes', 'students.php' => 'Students'],
        'teacher' => ['admin.php' => 'Dashboard', 'content.php' => 'Content', 'manage-quizzes.php' => 'Quizzes'],
    };
    // Nothing else opens until a new student has chosen a branch.
    $choosing = $user && $user['type'] === 'student' && !$user['branch'];
    if ($choosing) {
        $links = [];
    }
    $flash = take_flash();
    ?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <meta name="theme-color" content="#fafaf7">
  <title><?= e($title === 'Darbi' ? $title : "$title | Darbi") ?></title>
  <link rel="icon" href="assets/favicon.svg" type="image/svg+xml">
  <link rel="stylesheet" href="<?= asset('style.css') ?>">
  <script src="<?= asset('theme.js') ?>"></script>
  <script src="<?= asset('app.js') ?>" defer></script>
</head>
<body>
<div class="page">
  <header class="top">
    <a class="logo" href="index.php"><?= icon('graduation-cap') ?>Darbi</a>
    <nav class="menu" aria-label="Main">
      <?php foreach ($links as $href => $label): ?>
      <a href="<?= e($href) ?>"<?= $href === $active ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
      <?php endforeach ?>
    </nav>
    <div class="actions">
      <button type="button" class="theme-toggle" data-theme-toggle aria-label="Change theme"><?= icon('moon') . icon('sun') ?></button>
      <?php if ($user && !$choosing): ?>
      <a class="btn btn-primary" href="profile.php">My Account</a>
      <?php elseif (!$user): ?>
      <a class="btn btn-outline" href="login.php">Log in</a>
      <a class="btn btn-primary" href="signup.php">Sign up</a>
      <?php endif ?>
    </div>
  </header>
  <main>
    <?php if ($flash): ?>
    <p class="flash flash-<?= e($flash['kind']) ?>" role="<?= $flash['kind'] === 'error' ? 'alert' : 'status' ?>"><?= e($flash['message']) ?></p>
    <?php endif ?>
    <?php
}

function page_end(): void
{
    echo "  </main>\n</div>\n</body>\n</html>\n";
}

/** Shows only a message, and stops. */
function message_page(int $status, string $title, string $text, string $href, string $label): never
{
    http_response_code($status);
    page_start($title);
    echo '<div class="card narrow"><h1>' . e($title) . '</h1><p class="muted">' . e($text) . '</p>'
        . '<a class="btn btn-primary" href="' . e($href) . '">' . e($label) . '</a></div>';
    page_end();
    exit;
}

/**
 * A labelled input with its error or hint.
 * Options: type, value, error, hint, autocomplete, id, list (suggestions while typing).
 */
function field(string $label, string $name, array $options = []): void
{
    $id = $options['id'] ?? 'f-' . str_replace('_', '-', $name);
    $error = $options['error'] ?? null;
    $note = $error ?? $options['hint'] ?? null;
    ?>
    <div class="field">
      <label for="<?= e($id) ?>"><?= e($label) ?></label>
      <input id="<?= e($id) ?>" name="<?= e($name) ?>" type="<?= e($options['type'] ?? 'text') ?>" dir="auto" value="<?= e($options['value'] ?? '') ?>"
        <?= isset($options['autocomplete']) ? 'autocomplete="' . e($options['autocomplete']) . '"' : '' ?>
        <?= isset($options['list']) ? 'list="' . e($id) . '-list"' : '' ?>
        <?= $error ? 'aria-invalid="true"' : '' ?> <?= $note ? 'aria-describedby="' . e($id) . '-note"' : '' ?>>
      <?php if (isset($options['list'])): ?>
      <datalist id="<?= e($id) ?>-list"><?php foreach ($options['list'] as $suggestion): ?><option value="<?= e($suggestion) ?>"><?php endforeach ?></datalist>
      <?php endif ?>
      <?php if ($note): ?>
      <p id="<?= e($id) ?>-note" class="<?= $error ? 'error' : 'hint' ?>"><?= e($note) ?></p>
      <?php endif ?>
    </div>
    <?php
}

/** The two branches as large radio buttons. */
function branch_choice(?string $selected, ?string $error = null): void
{
    $about = [
        'scientific' => ['flask', 'Subjects of the scientific stream'],
        'literary' => ['book-open', 'Subjects of the literary stream'],
    ];
    ?>
    <fieldset class="branches"<?= $error ? ' aria-describedby="branch-error"' : '' ?>>
      <legend>Academic branch</legend>
      <?php foreach (BRANCHES as $value => $label): ?>
      <label class="branch">
        <input type="radio" name="branch" value="<?= $value ?>"<?= $value === $selected ? ' checked' : '' ?>>
        <span class="icon-box"><?= icon($about[$value][0]) ?></span>
        <span><strong><?= $label ?></strong><small><?= $about[$value][1] ?></small></span>
      </label>
      <?php endforeach ?>
      <?php if ($error): ?><p id="branch-error" class="error"><?= e($error) ?></p><?php endif ?>
    </fieldset>
    <?php
}

function form_error(?string $message): void
{
    if ($message) {
        echo '<p class="error" role="alert">' . e($message) . '</p>';
    }
}

/** A bar that shows how much of $total is done. */
function meter(string $label, int $done, int $total): void
{
    $percent = $total ? (int) round(100 * $done / $total) : 0;
    echo '<div class="meter"><div><span>' . e($label) . "</span><span>$done of $total</span></div>"
        . '<div class="track" role="progressbar" aria-label="' . e($label) . '" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . $percent . '">'
        . "<div style=\"width: $percent%\"></div></div></div>";
}

/* Form parts */

function text_area(string $label, string $name, string $value, int $rows, ?string $error = null, ?string $hint = null): void
{
    $note = $error ?? $hint;
    echo '<div class="field"><label for="f-' . $name . '">' . e($label) . '</label>'
        . '<textarea id="f-' . $name . '" name="' . $name . '" rows="' . $rows . '" dir="auto"' . ($error ? ' aria-invalid="true"' : '') . ($note ? ' aria-describedby="f-' . $name . '-note"' : '') . '>'
        . "\n" . e($value) . '</textarea>'
        . ($note ? '<p id="f-' . $name . '-note" class="' . ($error ? 'error' : 'hint') . '">' . e($note) . '</p>' : '') . '</div>';
}

/** $options is [value => label]. */
function select_field(string $label, string $name, array $options, string|int|null $selected, ?string $error = null): void
{
    echo '<div class="field"><label for="f-' . $name . '">' . e($label) . '</label>'
        . '<select id="f-' . $name . '" name="' . $name . '"' . ($error ? ' aria-invalid="true" aria-describedby="f-' . $name . '-note"' : '') . '>';
    foreach ($options as $value => $text) {
        echo '<option value="' . e($value) . '"' . ((string) $value === (string) $selected ? ' selected' : '') . '>' . e($text) . '</option>';
    }
    echo '</select>' . ($error ? '<p id="f-' . $name . '-note" class="error">' . e($error) . '</p>' : '') . '</div>';
}

/** A small form with one button, for moving and deleting. */
function action_button(string $action, int $id, string $icon, string $label, ?string $confirm = null): void
{
    echo '<form method="post"' . ($confirm ? ' data-confirm="' . e($confirm) . '"' : '') . '>' . token_field()
        . '<input type="hidden" name="action" value="' . $action . '"><input type="hidden" name="id" value="' . $id . '">'
        . '<button class="btn btn-outline btn-icon' . ($confirm ? ' btn-delete' : '') . '" title="' . e($label) . '" aria-label="' . e($label) . '">' . icon($icon) . '</button></form>';
}

/** Links to the other pages of a long list. $address ends where the page number goes. */
function page_links(int $page, int $pages, string $address): void
{
    if ($pages < 2) {
        return;
    }
    echo '<nav class="buttons" aria-label="Pages">';
    if ($page > 1) {
        echo '<a class="btn btn-outline" href="' . e($address . ($page - 1)) . '">Previous page</a>';
    }
    echo "<span class=\"page-number muted\">Page $page of $pages</span>";
    if ($page < $pages) {
        echo '<a class="btn btn-outline" href="' . e($address . ($page + 1)) . '">Next page</a>';
    }
    echo '</nav>';
}

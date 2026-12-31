<?php
require __DIR__ . '/app/bootstrap.php';

$user = current_user();
$features = [
    ['book-open', 'Organized lessons', 'Content grouped by subject and unit.'],
    ['circle-check', 'Instant quizzes', 'Immediate results with answer explanations.'],
    ['chart-column', 'Progress tracking', 'A study plan and charts that show your growth.'],
];
page_start('Darbi');
?>
<section class="hero">
  <div>
    <span class="pill">Learn smarter</span>
    <h1>Study with a plan, test yourself, and track your progress in one place</h1>
    <p class="muted">Lessons, quizzes and study plans for Palestinian Tawjihi students, in the scientific and literary branches.</p>
    <div class="buttons">
      <a class="btn btn-primary" href="<?= $user ? home_of($user) : 'signup.php' ?>"><?= $user ? 'Go to your dashboard' : 'Get started' ?></a>
      <?php if (!$user): ?><a class="btn btn-outline" href="login.php">I have an account</a><?php endif ?>
    </div>
  </div>
  <div class="hero-art"><?php require __DIR__ . '/app/hero-art.svg' ?></div>
</section>
<section id="features" class="grid three">
  <?php foreach ($features as [$icon, $title, $text]): ?>
  <div class="card">
    <div class="icon-box"><?= icon($icon) ?></div>
    <h2><?= $title ?></h2>
    <p class="muted small"><?= $text ?></p>
  </div>
  <?php endforeach ?>
</section>
<?php page_end();

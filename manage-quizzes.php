<?php
// UC-17: the quizzes and the question bank of each subject.
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/content.php';
require __DIR__ . '/app/quizzes.php';

$user = require_role(...STAFF);

if (!isset($_GET['subject'])) {
    $subjects = rows(
        'SELECT s.subject_id, s.subject_name, s.branch,
            (SELECT COUNT(*) FROM quizzes WHERE subject_id = s.subject_id AND deleted = 0) AS quizzes,
            (SELECT COUNT(*) FROM questions WHERE subject_id = s.subject_id AND archived = 0) AS questions
         FROM subjects s WHERE ? = 0 OR s.admin_id = ? ORDER BY s.position, s.subject_id',
        [(int) ($user['role'] === 'teacher'), $user['id']],
    );
    page_start('Quizzes', 'manage-quizzes.php');
    echo '<h1 class="page-title">Quizzes and question banks</h1><section class="card">';
    if (!$subjects) {
        echo '<p class="muted">There are no subjects yet. <a class="link" href="content.php">Add a subject first.</a></p>';
    }
    echo '<ul class="items">';
    foreach ($subjects as $subject) {
        echo '<li><a class="item" href="manage-quizzes.php?subject=' . $subject['subject_id'] . '"><strong><bdi>' . e($subject['subject_name']) . '</bdi></strong><small>'
            . ($subject['branch'] ? BRANCHES[$subject['branch']] . ' branch' : 'Both branches') . ' · ' . count_label($subject['quizzes'], 'quiz', 'quizzes')
            . ' · ' . count_label($subject['questions'], 'question', 'questions') . ' in the bank</small></a></li>';
    }
    echo '</ul></section>';
    page_end();
    exit;
}

$subject = managed_subject($user, query_id('subject'));
$id = $subject['subject_id'];

if (is_post()) {
    $itemId = (int) input('id');
    if (input('action') === 'quiz-delete') {
        $quiz = managed_item($subject, 'quizzes', 'quiz_id', $itemId);
        delete_quiz($id, $itemId);
        flash('"' . $quiz['quiz_title'] . '" is deleted. Students keep their results.');
    } elseif (input('action') === 'question-delete') {
        managed_item($subject, 'questions', 'question_id', $itemId);
        delete_question($id, $itemId);
        flash('Question deleted. Earlier results still show it.');
    }
    redirect('manage-quizzes.php?subject=' . $id);
}

$quizzes = rows(
    'SELECT q.*, l.lesson_title,
        (SELECT COUNT(*) FROM quiz_questions WHERE version_id = ' . NEWEST_VERSION . ') AS question_count,
        (SELECT COUNT(*) FROM results WHERE quiz_id = q.quiz_id AND submitted_at IS NOT NULL) AS attempts,
        (SELECT AVG(score) FROM results WHERE quiz_id = q.quiz_id) AS average
     FROM quizzes q LEFT JOIN lessons l USING (lesson_id) WHERE q.subject_id = ? AND q.deleted = 0 ORDER BY l.position IS NULL, l.position, q.quiz_id',
    [$id],
);
$questions = rows('SELECT * FROM questions WHERE subject_id = ? AND archived = 0 ORDER BY topic, question_id', [$id]);

page_start($subject['subject_name'] . ' quizzes', 'manage-quizzes.php');
?>
<div class="page-head">
  <div>
    <a class="link small" href="manage-quizzes.php">All subjects</a>
    <h1><bdi><?= e($subject['subject_name']) ?></bdi></h1>
  </div>
  <a class="btn btn-outline" href="manage-subject.php?id=<?= $id ?>">Lessons and files</a>
</div>
<div class="stack">
  <section class="card">
    <div class="page-head">
      <h2>Quizzes</h2>
      <a class="btn btn-primary" href="edit-quiz.php?subject=<?= $id ?>"><?= icon('plus') ?>New quiz</a>
    </div>
    <?php if (!$quizzes): ?><p class="muted small">No quizzes yet.</p><?php endif ?>
    <ul class="items">
      <?php foreach ($quizzes as $quiz): ?>
      <li>
        <a class="item" href="edit-quiz.php?subject=<?= $id ?>&amp;id=<?= $quiz['quiz_id'] ?>">
          <strong><bdi><?= e($quiz['quiz_title']) ?></bdi> <?php if (!$quiz['published']): ?><span class="pill pill-not-started">Hidden</span><?php elseif (!$quiz['question_count']): ?><span class="pill pill-not-started">Hidden: no questions</span><?php endif ?></strong>
          <small>
            <?= $quiz['lesson_title'] ? '<bdi>' . e($quiz['lesson_title']) . '</bdi>' : 'Whole subject' ?> ·
            <?= count_label($quiz['question_count'], 'question', 'questions') ?> · <?= duration_label($quiz['duration_minutes']) ?> ·
            <?= count_label($quiz['attempts'], 'attempt', 'attempts') ?><?= $quiz['attempts'] ? ', average ' . score_label($quiz['average']) : '' ?>
          </small>
        </a>
        <div class="item-actions">
          <?php action_button('quiz-delete', $quiz['quiz_id'], 'trash-2', 'Delete ' . $quiz['quiz_title'], "Delete the quiz \"{$quiz['quiz_title']}\"? Its questions stay in the bank, and students keep their results.") ?>
        </div>
      </li>
      <?php endforeach ?>
    </ul>
  </section>
  <section class="card">
    <div class="page-head">
      <h2>Question bank</h2>
      <a class="btn btn-primary" href="edit-question.php?subject=<?= $id ?>"><?= icon('plus') ?>New question</a>
    </div>
    <?php if (!$questions): ?><p class="muted small">No questions yet. Add some, then choose them for your quizzes.</p><?php endif ?>
    <ul class="items">
      <?php foreach ($questions as $question): ?>
      <li>
        <a class="item" href="edit-question.php?subject=<?= $id ?>&amp;id=<?= $question['question_id'] ?>">
          <strong dir="auto"><?= e($question['question_text']) ?></strong>
          <small><bdi><?= e($question['topic']) ?></bdi> · <?= QUESTION_TYPES[$question['question_type']] ?></small>
        </a>
        <div class="item-actions">
          <?php action_button('question-delete', $question['question_id'], 'trash-2', 'Delete question', 'Delete this question? It is also taken out of the quizzes that use it.') ?>
        </div>
      </li>
      <?php endforeach ?>
    </ul>
  </section>
</div>
<?php page_end();

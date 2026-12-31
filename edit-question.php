<?php
// UC-17: adds a question to the bank, or changes one.
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/content.php';
require __DIR__ . '/app/quizzes.php';

$user = require_role(...STAFF);
$subject = managed_subject($user, query_id('subject'));
$subjectId = $subject['subject_id'];
$id = query_id();
$back = 'manage-quizzes.php?subject=' . $subjectId;
$question = isset($_GET['id'])
    ? managed_item($subject, 'questions', 'question_id', $id)
    : array_fill_keys(QUESTION_COLUMNS, '') + ['archived' => 0];
if ($question['archived']) {
    message_page(404, 'This question was changed', 'A newer copy of it is in the question bank.', $back, 'Back to the question bank');
}
if (!$id) {
    $question['question_type'] = 'multiple_choice';
    // Questions are usually added several at a time for one topic.
    $question['topic'] = is_string($_GET['topic'] ?? null) ? $_GET['topic'] : '';
}
$topics = query('SELECT DISTINCT topic FROM questions WHERE subject_id = ? AND archived = 0 ORDER BY topic', [$subjectId])->fetchAll(PDO::FETCH_COLUMN);
$errors = [];

if (is_post()) {
    $isTrueFalse = input('type') === 'true_false';
    $question = [
        'question_type' => input('type'),
        'topic' => input('topic'),
        'question_text' => input('text'),
        'option_a' => $isTrueFalse ? 'True' : input('option_a'),
        'option_b' => $isTrueFalse ? 'False' : input('option_b'),
        'option_c' => $isTrueFalse ? '' : input('option_c'),
        'option_d' => $isTrueFalse ? '' : input('option_d'),
        'correct_option' => input($isTrueFalse ? 'correct_tf' : 'correct'),
        'explanation' => input('explanation'),
    ];
    $options = ['A' => $question['option_a'], 'B' => $question['option_b'], 'C' => $question['option_c'], 'D' => $question['option_d']];
    $filled = array_filter($options, fn ($text) => $text !== '');
    $errors = array_filter([
        'type' => isset(QUESTION_TYPES[$question['question_type']]) ? null : 'Choose a type from the list',
        'topic' => check_title($question['topic'], 100) ? 'Enter a topic of up to 100 characters' : null,
        'text' => $question['question_text'] === '' ? 'Enter the question' : check_text($question['question_text'], 2_000),
        'options' => match (true) {
            $options['A'] === '' || $options['B'] === '' => 'Enter at least choices A and B',
            $options['C'] === '' && $options['D'] !== '' => 'Fill choice C before choice D',
            count(array_unique($filled)) < count($filled) => 'Two choices are the same',
            (bool) array_filter($filled, fn ($text) => check_text($text, 255) !== null) => 'Use 255 characters or fewer for each choice',
            !isset($filled[$question['correct_option']]) => 'Mark the correct answer',
            default => null,
        },
        'explanation' => check_text($question['explanation'], 2_000),
    ]);
    if (!$errors) {
        foreach (['option_c', 'option_d', 'explanation'] as $optional) {
            $question[$optional] = $question[$optional] === '' ? null : $question[$optional];
        }
        save_question($subjectId, $id, $question);
        flash('Question saved');
        redirect(input('then') === 'another' ? "edit-question.php?subject=$subjectId&topic=" . rawurlencode($question['topic']) : $back);
    }
    http_response_code(422);
}

page_start($id ? 'Edit question' : 'New question', 'manage-quizzes.php');
?>
<form class="card form editor" method="post" novalidate>
  <a class="link small" href="<?= $back ?>">Back to <bdi><?= e($subject['subject_name']) ?></bdi> quizzes</a>
  <h1><?= $id ? 'Edit question' : 'New question' ?></h1>
  <?= token_field() ?>
  <?php
  select_field('Type', 'type', QUESTION_TYPES, $question['question_type'], $errors['type'] ?? null);
  text_area('Question', 'text', $question['question_text'], 3, $errors['text'] ?? null);
  ?>
  <fieldset class="choices" data-show-when="f-type=multiple_choice">
    <legend>Choices. Mark the correct one.</legend>
    <?php foreach (['A', 'B', 'C', 'D'] as $letter): $name = 'option_' . strtolower($letter); ?>
    <div class="choice-row">
      <input type="radio" name="correct" value="<?= $letter ?>" aria-label="<?= $letter ?> is correct"<?= $question['correct_option'] === $letter ? ' checked' : '' ?>>
      <input class="input" name="<?= $name ?>" value="<?= e($question[$name]) ?>" dir="auto" aria-label="Choice <?= $letter ?>" placeholder="<?= $letter ?><?= $letter > 'B' ? ' (optional)' : '' ?>">
    </div>
    <?php endforeach ?>
  </fieldset>
  <fieldset class="choices" data-show-when="f-type=true_false">
    <legend>Correct answer</legend>
    <?php foreach (['A' => 'True', 'B' => 'False'] as $letter => $label): ?>
    <label class="choice-row"><input type="radio" name="correct_tf" value="<?= $letter ?>"<?= $question['correct_option'] === $letter ? ' checked' : '' ?>> <?= $label ?></label>
    <?php endforeach ?>
  </fieldset>
  <?php form_error($errors['options'] ?? null) ?>
  <?php field('Topic', 'topic', ['value' => $question['topic'], 'error' => $errors['topic'] ?? null, 'hint' => 'For example, Fractions. Results and weak points are grouped by topic.', 'autocomplete' => 'off', 'list' => $topics]) ?>
  <?php text_area('Explanation', 'explanation', (string) $question['explanation'], 3, $errors['explanation'] ?? null, 'Optional. Students see it after they finish the quiz.') ?>
  <div class="buttons">
    <button class="btn btn-primary">Save question</button>
    <?php if (!$id): ?><button class="btn btn-outline" name="then" value="another">Save and add another</button><?php endif ?>
    <a class="btn btn-outline" href="<?= $back ?>">Cancel</a>
  </div>
</form>
<?php page_end();

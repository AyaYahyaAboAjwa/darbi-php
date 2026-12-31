<?php
// UC-16: uploads a PDF file, or changes its details or replaces it.
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/content.php';

const FIRST_EXAM_YEAR = 1990;

$user = require_role(...STAFF);
$subject = managed_subject($user, query_id('subject'));
$subjectId = $subject['subject_id'];
$id = query_id();
$file = isset($_GET['id'])
    ? managed_item($subject, 'resources', 'resource_id', $id)
    : ['resource_title' => '', 'kind' => 'study_material', 'exam_year' => null, 'lesson_id' => query_id('lesson') ?: null];
$lessons = array_column(lessons_of($subjectId), 'lesson_title', 'lesson_id');
$errors = [];

if (is_post()) {
    $oldName = $file['stored_name'] ?? null;
    $year = input('year');
    $file = [
        'resource_title' => input('title'),
        'kind' => input('kind'),
        'exam_year' => $year,
        'lesson_id' => input('lesson') === '' ? null : (int) input('lesson'),
    ];
    $isExam = $file['kind'] === 'past_exam';
    $lastYear = (int) date('Y') + 1;
    $upload = $_FILES['file'] ?? null;
    // When editing, no new file means the old one stays.
    $hasUpload = $id === 0 || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    $errors = array_filter([
        'title' => check_title($file['resource_title']),
        'kind' => isset(RESOURCE_KINDS[$file['kind']]) ? null : 'Choose a type from the list',
        'year' => $isExam && (!ctype_digit($year) || (int) $year < FIRST_EXAM_YEAR || (int) $year > $lastYear)
            ? 'Enter the year of the exam, from ' . FIRST_EXAM_YEAR . " to $lastYear" : null,
        'lesson' => $file['lesson_id'] !== null && !isset($lessons[$file['lesson_id']]) ? 'Choose a lesson from the list' : null,
        'file' => $hasUpload ? check_pdf($upload) : null,
    ]);
    if (!$errors) {
        $values = [$file['resource_title'], $file['kind'], $isExam ? (int) $year : null, $file['lesson_id']];
        $newName = $hasUpload ? store_file($upload) : null;
        try {
            if ($id) {
                query('UPDATE resources SET resource_title = ?, kind = ?, exam_year = ?, lesson_id = ? WHERE resource_id = ?', [...$values, $id]);
                if ($newName) {
                    query('UPDATE resources SET stored_name = ?, file_size = ? WHERE resource_id = ?', [$newName, $upload['size'], $id]);
                }
            } else {
                query('INSERT INTO resources (resource_title, kind, exam_year, lesson_id, subject_id, stored_name, file_size) VALUES (?, ?, ?, ?, ?, ?, ?)', [...$values, $subjectId, $newName, $upload['size']]);
            }
        } catch (Throwable $error) {
            if ($newName) {
                remove_file($newName);
            }
            throw $error;
        }
        if ($newName && $oldName) {
            remove_file($oldName);
        }
        flash($id ? 'File saved' : 'File uploaded');
        redirect('manage-subject.php?id=' . $subjectId);
    }
    if ($hasUpload && !isset($errors['file'])) {
        $errors['file'] = 'Choose the file again; browsers clear it after an error';
    }
    http_response_code(422);
}

page_start($id ? 'Edit file' : 'Upload a file', 'content.php');
?>
<form class="card form editor" method="post" enctype="multipart/form-data" novalidate>
  <a class="link small" href="manage-subject.php?id=<?= $subjectId ?>">Back to <bdi><?= e($subject['subject_name']) ?></bdi></a>
  <h1><?= $id ? 'Edit file' : 'Upload a file' ?></h1>
  <?= token_field() ?>
  <?php
  field('Title', 'title', ['value' => $file['resource_title'], 'error' => $errors['title'] ?? null, 'autocomplete' => 'off']);
  select_field('Type', 'kind', RESOURCE_KINDS, $file['kind'], $errors['kind'] ?? null);
  ?>
  <div data-show-when="f-kind=past_exam">
    <?php field('Exam year', 'year', ['type' => 'number', 'value' => $file['exam_year'], 'error' => $errors['year'] ?? null, 'hint' => 'Only for past ministerial exams']) ?>
  </div>
  <?php select_field('Lesson', 'lesson', ['' => 'Whole subject'] + $lessons, $file['lesson_id'], $errors['lesson'] ?? null) ?>
  <div class="field">
    <label for="f-file"><?= $id ? 'Replace the PDF file' : 'PDF file' ?></label>
    <input id="f-file" name="file" type="file" accept=".pdf,application/pdf" aria-describedby="f-file-note"<?= isset($errors['file']) ? ' aria-invalid="true"' : '' ?>>
    <p id="f-file-note" class="<?= isset($errors['file']) ? 'error' : 'hint' ?>"><?= e($errors['file'] ?? ($id ? 'Leave empty to keep the current file. Up to 10 MB.' : 'Up to 10 MB')) ?></p>
  </div>
  <div class="buttons">
    <button class="btn btn-primary"><?= $id ? 'Save file' : 'Upload' ?></button>
    <a class="btn btn-outline" href="manage-subject.php?id=<?= $subjectId ?>">Cancel</a>
  </div>
</form>
<?php page_end();

<?php
// Managing content (UC-16): who may change what, the order of items, and uploaded files.
declare(strict_types=1);

require_once __DIR__ . '/subjects.php';

const MAX_FILE_BYTES = 10 * 1024 * 1024;

/* Each of these stops with a "not found" page when the item is missing or belongs to someone else's subject. */

function managed_subject(array $user, int $id): array
{
    $subject = row('SELECT * FROM subjects WHERE subject_id = ?', [$id]);
    if (!$subject || !can_manage($user, $subject)) {
        message_page(404, 'Subject not found', "It may have been deleted, or you aren't in charge of it.", 'content.php', 'Back to content');
    }
    return $subject;
}

/** An item of the subject from "units", "lessons" or "resources". */
function managed_item(array $subject, string $table, string $idColumn, int $id): array
{
    return row("SELECT * FROM $table WHERE $idColumn = ? AND subject_id = ?", [$id, $subject['subject_id']])
        ?? message_page(404, 'Not found', 'It may have been deleted.', 'manage-subject.php?id=' . $subject['subject_id'], 'Back to the subject');
}

function next_position(string $table, ?int $subjectId = null): int
{
    return 1 + (int) ($subjectId === null
        ? value("SELECT MAX(position) FROM $table")
        : value("SELECT MAX(position) FROM $table WHERE subject_id = ?", [$subjectId]));
}

/** Moves an item one place up or down among the items that $where selects. */
function move_item(string $table, string $idColumn, int $id, string $direction, string $where = '1', array $params = []): void
{
    transaction(function () use ($table, $idColumn, $id, $direction, $where, $params) {
        $ids = query("SELECT $idColumn FROM $table WHERE $where ORDER BY position, $idColumn FOR UPDATE", $params)->fetchAll(PDO::FETCH_COLUMN);
        $from = array_search($id, $ids, true);
        $to = $direction === 'up' ? $from - 1 : $from + 1;
        if ($from === false || !isset($ids[$to])) {
            return;
        }
        [$ids[$from], $ids[$to]] = [$ids[$to], $ids[$from]];
        foreach ($ids as $position => $itemId) {
            query("UPDATE $table SET position = ? WHERE $idColumn = ?", [$position + 1, $itemId]);
        }
    });
}

/* Uploaded files */

function file_path(string $storedName): string
{
    return __DIR__ . '/../storage/' . config('files_folder') . '/' . $storedName;
}

/** Returns what is wrong with the uploaded file, or null. */
function check_pdf(?array $file): ?string
{
    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if (is_array($error)) {
        return 'Choose one file';
    }
    return match (true) {
        $error === UPLOAD_ERR_NO_FILE => 'Choose a PDF file',
        $error === UPLOAD_ERR_INI_SIZE, $error === UPLOAD_ERR_FORM_SIZE => 'This file is too large. The limit is 10 MB.',
        $error !== UPLOAD_ERR_OK => "The file didn't arrive completely. Try again.",
        $file['size'] > MAX_FILE_BYTES => 'This file is too large. The limit is 10 MB.',
        // The content is checked, not only the name.
        strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) !== 'pdf',
        (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) !== 'application/pdf' => 'This format is not supported. Upload a PDF file.',
        default => null,
    };
}

/** Saves a checked upload under a random name, and returns that name. */
function store_file(array $file): string
{
    $name = bin2hex(random_bytes(16)) . '.pdf';
    $path = file_path($name);
    if (!is_dir(dirname($path))) {
        mkdir(dirname($path));
    }
    if (!move_uploaded_file($file['tmp_name'], $path)) {
        throw new RuntimeException("Could not save the upload to $path");
    }
    return $name;
}

/** Deletes rows with $delete, then the files that belonged to them. */
function delete_with_files(string $where, array $params, callable $delete): void
{
    $names = query("SELECT stored_name FROM resources WHERE $where", $params)->fetchAll(PDO::FETCH_COLUMN);
    $delete();
    foreach ($names as $name) {
        remove_file($name);
    }
}

function remove_file(string $storedName): void
{
    if (is_file(file_path($storedName)) && !unlink(file_path($storedName))) {
        // For example, open in another program. Nothing points to it any more.
        error_log("Could not delete the file $storedName");
    }
}

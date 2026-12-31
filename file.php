<?php
// UC-08: opens a PDF file in the browser, or downloads it with &download=1.
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/content.php';

$user = require_role('student', ...STAFF);
$back = $user['type'] === 'student' ? ['subjects.php', 'See your subjects'] : ['content.php', 'Back to content'];
$file = row('SELECT r.*, s.branch, s.admin_id FROM resources r JOIN subjects s ON s.subject_id = r.subject_id WHERE r.resource_id = ?', [query_id()]);
if (!$file || !can_open($user, $file)) {
    message_page(404, 'File not found', "It may have been removed, or it isn't in your branch.", ...$back);
}
$path = file_path($file['stored_name']);
if (!is_readable($path)) {
    error_log("The file {$file['stored_name']} of resource {$file['resource_id']} is missing");
    message_page(404, "This file can't be opened now", 'Try again later. If it still fails, tell your teacher.', ...$back);
}
if ($user['type'] === 'student') {
    record_activity($user['id'], $file['resource_title'], null, $file['resource_id']);
}
// Other pages of this student don't have to wait until the file is sent.
session_write_close();

$name = preg_replace('/[\\\\\/:*?"<>|\x00-\x1f]+/u', ' ', $file['resource_title']) . '.pdf';
$disposition = isset($_GET['download']) ? 'attachment' : 'inline';
while (ob_get_level() > 0) {
    ob_end_clean();
}
// The page rules stop the browser's own PDF viewer.
header("Content-Security-Policy: frame-ancestors 'none'");
header('Content-Type: application/pdf');
header('Content-Length: ' . filesize($path));
header("Content-Disposition: $disposition; filename=\"darbi-{$file['resource_id']}.pdf\"; filename*=UTF-8''" . rawurlencode($name));
header('Cache-Control: private, no-cache');
readfile($path);

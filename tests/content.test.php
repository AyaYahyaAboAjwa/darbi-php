<?php
declare(strict_types=1);

/** A file to upload. */
function upload(string $name = 'notes.pdf', string $content = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n"): CURLFile
{
    $path = tempnam(sys_get_temp_dir(), 'darbi');
    file_put_contents($path, $content);
    register_shutdown_function(fn () => @unlink($path));
    return new CURLFile($path, 'application/pdf', $name);
}

function stored_files(): int
{
    return count(glob(__DIR__ . '/../storage/' . config('files_folder') . '/*.pdf'));
}

test('UC-07: subject to lesson, with the previous and next lessons', function () {
    $browser = student('lessons@example.com')->get('subjects.php?id=1');
    check($browser->sees('Algebra') && $browser->sees('Not started'), 'units or statuses are missing');
    $browser->get('lesson.php?id=2');
    check($browser->sees('Linear equations') && $browser->sees('Lesson summary') && $browser->sees('Solve 2x + 4 = 10'), 'the lesson text is missing');
    check($browser->sees('lesson.php?id=1"') && $browser->sees('lesson.php?id=3"'), 'previous or next is missing');
    check($browser->get('subjects.php?id=1')->sees('In progress'), 'opening a lesson did not start it');
    check(visitor()->get('lesson.php?id=2')->url === 'login.php?next=lesson.php%3Fid%3D2', 'a visitor opened a lesson');
});

test('UC-07: completing a lesson, undoing it, and the count', function () {
    $browser = student('complete@example.com')->get('lesson.php?id=1');
    $browser->post('lesson.php?id=1', ['done' => '1']);
    check($browser->sees('You completed this lesson') && $browser->sees('1 of 6'), 'not completed');
    check($browser->get('lesson.php?id=1')->sees('You completed this lesson'), 'opening it again undid it');
    $browser->post('lesson.php?id=1', ['done' => '0']);
    check($browser->sees('Mark as completed') && $browser->sees('0 of 6'), 'not undone');
});

test('UC-08: only YouTube, Vimeo and direct video links are shown', function () {
    require_once __DIR__ . '/../app/subjects.php';
    $youtube = ['kind' => 'frame', 'src' => 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ'];
    foreach (['https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=5', 'https://youtu.be/dQw4w9WgXcQ?si=x', 'https://m.youtube.com/shorts/dQw4w9WgXcQ'] as $url) {
        check(parse_video($url) === $youtube, $url);
    }
    check(parse_video('https://vimeo.com/76979871')['src'] === 'https://player.vimeo.com/video/76979871', 'vimeo');
    check(parse_video('https://cdn.example.com/a.mp4')['kind'] === 'file', 'mp4');
    foreach (['javascript:alert(1)', 'https://example.com/', 'https://youtube.com/watch?v=short', 'https://youtube.com.evil.example/watch?v=dQw4w9WgXcQ', 'http://cdn.example.com/a.mp4', 'nonsense', ''] as $url) {
        check(parse_video($url) === null, "accepted: $url");
    }
});

test('UC-16: only staff manage content', function () {
    $student = student('nostaff@example.com');
    foreach (['content.php', 'edit-subject.php', 'manage-subject.php?id=1', 'edit-lesson.php?subject=1', 'edit-file.php?subject=1'] as $page) {
        check($student->get($page)->status === 403, "a student opened $page");
    }
    $before = value('SELECT COUNT(*) FROM subjects');
    $student->get('profile.php')->post('content.php', ['action' => 'delete', 'id' => 1]);
    check(value('SELECT COUNT(*) FROM subjects') === $before, 'a student deleted a subject');
});

test('UC-16: an admin adds, changes, orders and deletes subjects', function () {
    $admin = staff('content-admin@example.com', 'admin');
    $admin->get('edit-subject.php')->post('edit-subject.php', ['name' => '', 'branch' => 'other', 'teacher' => '99999']);
    check($admin->status === 422 && $admin->sees('Enter a title') && $admin->sees('Choose a branch') && $admin->sees('Choose a person'), 'errors are missing');
    $admin->post('edit-subject.php', ['name' => 'Chemistry', 'branch' => 'scientific', 'description' => 'Atoms', 'teacher' => '']);
    check($admin->sees('Subject saved') && str_starts_with($admin->url, 'manage-subject.php'), $admin->url);
    $id = (int) value("SELECT subject_id FROM subjects WHERE subject_name = 'Chemistry'");
    $admin->get("edit-subject.php?id=$id")->post("edit-subject.php?id=$id", ['name' => 'Chemistry 2', 'branch' => 'both', 'description' => '', 'teacher' => '']);
    check(row('SELECT subject_name, branch, description FROM subjects WHERE subject_id = ?', [$id]) === ['subject_name' => 'Chemistry 2', 'branch' => null, 'description' => null], 'not updated');
    $order = fn () => query('SELECT subject_id FROM subjects ORDER BY position, subject_id')->fetchAll(PDO::FETCH_COLUMN);
    $place = array_search($id, $order(), true);
    $admin->get('content.php')->post('content.php', ['action' => 'up', 'id' => $id]);
    check(array_search($id, $order(), true) === $place - 1, 'not moved');
    $admin->post('content.php', ['action' => 'delete', 'id' => $id]);
    check($admin->sees('is deleted') && !value('SELECT COUNT(*) FROM subjects WHERE subject_id = ?', [$id]), 'not deleted');
});

test('UC-16: a teacher manages only their own subjects', function () {
    $teacher = staff('own@example.com', 'teacher');
    $teacherId = (int) value("SELECT admin_id FROM admins WHERE email = 'own@example.com'");
    check($teacher->get('content.php')->sees('You have no subjects yet'), 'sees other subjects');
    foreach (['manage-subject.php?id=1', 'edit-subject.php?id=1', 'edit-lesson.php?subject=1&id=1', 'edit-file.php?subject=1', 'lesson.php?id=1'] as $page) {
        check($teacher->get($page)->status === 404, "opened $page");
    }
    $teacher->get('edit-subject.php')->post('edit-subject.php', ['name' => 'My subject', 'branch' => 'literary', 'teacher' => '']);
    $mine = (int) value("SELECT subject_id FROM subjects WHERE subject_name = 'My subject'");
    check(value('SELECT admin_id FROM subjects WHERE subject_id = ?', [$mine]) === $teacherId, 'the teacher is not in charge of it');
    $teacher->post('content.php', ['action' => 'delete', 'id' => $mine]);
    check($teacher->status === 403 && value('SELECT COUNT(*) FROM subjects WHERE subject_id = ?', [$mine]) === 1, 'a teacher deleted a whole subject');
    // A lesson of another subject can't be reached through their own.
    check($teacher->get("edit-lesson.php?subject=$mine&id=1")->status === 404, 'opened the lesson of another subject');
    $teacher->get("manage-subject.php?id=$mine")->post("manage-subject.php?id=$mine", ['action' => 'lesson-delete', 'id' => 1]);
    check(value('SELECT COUNT(*) FROM lessons WHERE lesson_id = 1') === 1, 'deleted the lesson of another subject');
});

test('UC-16: units and lessons are added, changed, ordered and deleted', function () {
    $id = new_subject('Units');
    $admin = staff('units@example.com', 'admin')->get("manage-subject.php?id=$id");
    foreach (['First', 'Second'] as $title) {
        $admin->post("manage-subject.php?id=$id", ['action' => 'unit-save', 'unit_title' => $title]);
    }
    [$first, $second] = query('SELECT unit_id FROM units WHERE subject_id = ? ORDER BY position', [$id])->fetchAll(PDO::FETCH_COLUMN);
    $admin->post("manage-subject.php?id=$id", ['action' => 'unit-down', 'id' => $first]);
    check(query('SELECT unit_id FROM units WHERE subject_id = ? ORDER BY position', [$id])->fetchAll(PDO::FETCH_COLUMN) === [$second, $first], 'units not moved');
    $page = "edit-lesson.php?subject=$id";
    $admin->get($page)->post($page, ['title' => 'L', 'unit' => '1', 'video' => 'https://example.com/']);
    check($admin->status === 422 && $admin->sees('Choose a unit') && $admin->sees('Use a YouTube'), 'errors are missing');
    foreach (['One', 'Two'] as $title) {
        $admin->get($page)->post($page, ['title' => $title, 'unit' => $first, 'video' => 'https://youtu.be/dQw4w9WgXcQ', 'summary' => 'S', 'content' => "Line 1\n\n<script>x</script>"]);
        check($admin->sees('Lesson saved'), "$title was not saved");
    }
    [$one, $two] = query('SELECT lesson_id FROM lessons WHERE subject_id = ? ORDER BY position', [$id])->fetchAll(PDO::FETCH_COLUMN);
    check(str_contains($admin->get("lesson.php?id=$one")->body, 'youtube-nocookie.com/embed/dQw4w9WgXcQ') && !str_contains($admin->body, '<script>x'), 'the preview is wrong');
    $admin->get("manage-subject.php?id=$id")->post("manage-subject.php?id=$id", ['action' => 'lesson-up', 'id' => $two]);
    check(array_column(lessons_of($id), 'lesson_id') === [$two, $one], 'lessons not moved');
    $admin->post("manage-subject.php?id=$id", ['action' => 'unit-delete', 'id' => $first]);
    check(count(lessons_of($id)) === 2 && lessons_of($id)[0]['unit_id'] === null, 'deleting a unit lost its lessons');
    $admin->post("manage-subject.php?id=$id", ['action' => 'lesson-delete', 'id' => $one]);
    check(count(lessons_of($id)) === 1, 'lesson not deleted');
});

test('UC-16: only real PDF files up to 10 MB are accepted', function () {
    $id = new_subject('Bad files');
    $page = "edit-file.php?subject=$id";
    $admin = staff('badfiles@example.com', 'admin')->get($page);
    $details = ['title' => 'File', 'kind' => 'worksheet', 'year' => '', 'lesson' => ''];
    $before = stored_files();
    $cases = [
        'Choose a PDF file' => [],
        'This format is not supported' => ['file' => upload('photo.png')],
        'This format is not supported. Upload' => ['file' => upload('page.pdf', '<html><script>alert(1)</script></html>')],
        'This file is too large' => ['file' => upload('big.pdf', "%PDF-1.4\n" . str_repeat('0', 10 * 1024 * 1024))],
    ];
    foreach ($cases as $message => $file) {
        $admin->post($page, $details + $file);
        check($admin->status === 422 && $admin->sees($message), "missing: $message");
    }
    // Over PHP's own limit the whole form is lost, so the page only shows the message.
    $admin->post($page, $details + ['file' => upload('huge.pdf', "%PDF-1.4\n" . str_repeat('0', 12 * 1024 * 1024))]);
    check($admin->url === $page && $admin->sees('This file is too large'), 'no message for a huge file');
    check(stored_files() === $before && !value('SELECT COUNT(*) FROM resources WHERE subject_id = ?', [$id]), 'something was saved');
});

test('UC-08: students open and download files, only of their branch, and it is recorded', function () {
    $id = new_subject('Files', 'scientific');
    $lesson = new_lesson($id, 'With files');
    $page = "edit-file.php?subject=$id&lesson=$lesson";
    $admin = staff('files@example.com', 'admin')->get($page);
    $admin->post($page, ['title' => 'ورقة عمل 1', 'kind' => 'worksheet', 'year' => '', 'lesson' => $lesson, 'file' => upload()]);
    check($admin->sees('File uploaded'), "status {$admin->status}");
    $file = row('SELECT * FROM resources WHERE subject_id = ?', [$id]);
    $student = student('reader@example.com');
    check($student->get("lesson.php?id=$lesson")->sees('ورقة عمل 1') && $student->sees('Worksheet · PDF'), 'the lesson does not list it');
    $student->get("file.php?id={$file['resource_id']}");
    check($student->status === 200 && str_starts_with($student->body, '%PDF-') && stripos($student->headers, 'content-type: application/pdf') && stripos($student->headers, 'inline'), 'did not open');
    $student->get("file.php?id={$file['resource_id']}&download=1");
    check(stripos($student->headers, 'attachment') && str_contains($student->headers, rawurlencode('ورقة عمل 1') . '.pdf'), 'did not download');
    $recorded = query('SELECT title FROM activities a JOIN students s USING (student_id) WHERE s.email = ? ORDER BY happened_at DESC', ['reader@example.com'])->fetchAll(PDO::FETCH_COLUMN);
    check($recorded === ['ورقة عمل 1', 'With files'], 'recorded: ' . implode(', ', $recorded));
    $other = student('other-branch@example.com', 'literary');
    foreach (["file.php?id={$file['resource_id']}", "lesson.php?id=$lesson", "subjects.php?id=$id"] as $closed) {
        check($other->get($closed)->status === 404, "the other branch opened $closed");
    }
    unlink(__DIR__ . '/../storage/' . config('files_folder') . '/' . $file['stored_name']);
    check($student->get("file.php?id={$file['resource_id']}")->sees("This file can't be opened now"), 'no message for a missing file');
});

test('UC-08: past exams need a year and are listed for their branch', function () {
    $id = new_subject('Exams', 'literary');
    $page = "edit-file.php?subject=$id";
    $admin = staff('exams@example.com', 'admin')->get($page);
    $exam = ['title' => 'First session', 'kind' => 'past_exam', 'lesson' => ''];
    $admin->post($page, $exam + ['year' => '', 'file' => upload()]);
    check($admin->status === 422 && $admin->sees('Enter the year of the exam') && $admin->sees('Choose the file again'), 'saved without a year');
    $admin->post($page, $exam + ['year' => '2024', 'file' => upload()]);
    check(student('exam-l@example.com', 'literary')->get('exams.php')->sees('Past ministerial exam 2024'), 'not listed');
    check(student('exam-s@example.com')->get('exams.php')->sees('No past exams'), 'listed for the other branch');
});

test('UC-16: replacing or deleting removes the old file from the disk', function () {
    $id = new_subject('Clean');
    $lesson = new_lesson($id, 'Clean lesson');
    $page = "edit-file.php?subject=$id";
    $details = ['title' => 'File', 'kind' => 'summary', 'year' => ''];
    $before = stored_files();
    $admin = staff('clean@example.com', 'admin');
    foreach (['', '', $lesson] as $place) {
        $admin->get($page)->post($page, $details + ['lesson' => $place, 'file' => upload()]);
    }
    check(stored_files() === $before + 3, 'not stored');
    $files = rows('SELECT resource_id, stored_name FROM resources WHERE subject_id = ? ORDER BY resource_id', [$id]);
    $edit = "$page&id={$files[0]['resource_id']}";
    $admin->get($edit)->post($edit, ['title' => 'Renamed'] + $details + ['lesson' => '']);
    check(value('SELECT stored_name FROM resources WHERE resource_title = ?', ['Renamed']) === $files[0]['stored_name'], 'the file changed without an upload');
    $admin->get($edit)->post($edit, $details + ['lesson' => '', 'file' => upload()]);
    check(stored_files() === $before + 3 && value('SELECT stored_name FROM resources WHERE resource_id = ?', [$files[0]['resource_id']]) !== $files[0]['stored_name'], 'not replaced');
    $admin->get("manage-subject.php?id=$id")->post("manage-subject.php?id=$id", ['action' => 'file-delete', 'id' => $files[1]['resource_id']]);
    check(stored_files() === $before + 2, 'the deleted file is still on the disk');
    $admin->post("manage-subject.php?id=$id", ['action' => 'lesson-delete', 'id' => $lesson]);
    check(stored_files() === $before + 1, "the lesson's file is still on the disk");
    $admin->get('content.php')->post('content.php', ['action' => 'delete', 'id' => $id]);
    check(stored_files() === $before, "the subject's file is still on the disk");
});

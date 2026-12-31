<?php
declare(strict_types=1);

test('UC-18: an admin finds students by name, email, branch and status', function () {
    $admin = staff('find@example.com', 'admin')->get('students.php');
    check($admin->sees('No students have signed up yet'), 'no message without students');
    query("INSERT INTO students (full_name, email, password_hash, branch, status) VALUES ('ليان خالد', 'layan@example.com', 'x', 'scientific', 'active'), ('Omar 100%', 'omar@example.com', 'x', 'literary', 'suspended'), ('New One', 'new@example.com', 'x', NULL, 'active')");
    check($admin->get('students.php')->sees('ليان خالد') && $admin->sees('No branch yet') && $admin->sees('Suspended</span>'), 'the list is wrong');
    foreach (['q=' . rawurlencode('ليان') => 'ليان خالد', 'q=omar@' => 'Omar 100%', 'q=%25' => 'Omar 100%', 'branch=literary' => 'Omar 100%', 'status=suspended' => 'Omar 100%'] as $query => $name) {
        $admin->get("students.php?$query");
        check($admin->sees($name) && substr_count($admin->body, 'href="student.php') === 1, "wrong results for $query");
    }
    check($admin->get('students.php?q=nobody')->sees('No students match your search'), 'no message for an empty search');
    query('DELETE FROM students');
});

test('UC-18: an admin changes the details of a student', function () {
    student('details@example.com');
    student('details-taken@example.com');
    $page = 'student.php?id=' . student_id('details@example.com');
    $admin = staff('details-admin@example.com', 'admin')->get($page);
    check($admin->sees('Test Student') && $admin->sees('Quizzes finished'), 'the details are missing');
    $admin->post($page, ['action' => 'save', 'name' => '', 'email' => 'wrong', 'branch' => 'other']);
    check($admin->status === 422 && $admin->sees('Enter your full name') && $admin->sees('Enter a valid email') && $admin->sees('Choose a branch'), 'errors are missing');
    foreach (['details-taken@example.com', 'details-admin@example.com'] as $taken) {
        $admin->post($page, ['action' => 'save', 'name' => 'New name', 'email' => $taken, 'branch' => 'literary']);
        check($admin->status === 422 && $admin->sees('Another account uses this email'), "took $taken");
    }
    $admin->post($page, ['action' => 'save', 'name' => 'New name', 'email' => 'details2@example.com', 'branch' => 'literary']);
    check($admin->sees('Student account saved') && row('SELECT full_name, branch FROM students WHERE email = ?', ['details2@example.com']) === ['full_name' => 'New name', 'branch' => 'literary'], 'not saved');
});

test('UC-18: suspending logs the student out until the account is active again', function () {
    $student = student('suspend@example.com')->get('dashboard.php');
    $page = 'student.php?id=' . student_id('suspend@example.com');
    $admin = staff('suspend-admin@example.com', 'admin')->get($page)->post($page, ['action' => 'suspend']);
    check($admin->sees('The account is suspended') && str_starts_with($student->get('dashboard.php')->url, 'login.php'), 'still logged in');
    $login = ['email' => 'suspend@example.com', 'password' => PASSWORD];
    check($student->post('login.php', $login)->sees('This account is suspended'), 'a suspended student logged in');
    $admin->post($page, ['action' => 'activate']);
    check($student->post('login.php', $login)->url === 'dashboard.php', 'cannot log in again');
});

test('UC-18: deleting removes the account and everything that belongs to it', function () {
    $student = student('gone@example.com');
    $id = student_id('gone@example.com');
    $subject = new_subject('Gone');
    $q = new_question($subject, 'One?');
    $quiz = new_quiz($subject, 'Gone quiz', [$q]);
    $student->get('lesson.php?id=1');
    take_quiz($student, $quiz, [$q => 'A']);
    $student->get('plan.php')->post('plan.php', ['action' => 'save', 'title' => 'Task', 'subject' => 1, 'date' => date('Y-m-d')]);
    $admin = staff('gone-admin@example.com', 'super_admin')->get("student.php?id=$id")->post("student.php?id=$id", ['action' => 'delete']);
    check($admin->url === 'students.php' && $admin->sees('is deleted'), $admin->url);
    foreach (['students', 'progress', 'activities', 'results', 'study_plans'] as $table) {
        check((int) value("SELECT COUNT(*) FROM $table WHERE student_id = ?", [$id]) === 0, "$table still has rows");
    }
    check((int) value('SELECT COUNT(*) FROM quizzes WHERE quiz_id = ?', [$quiz]) === 1 && str_starts_with($student->get('dashboard.php')->url, 'login.php'), 'the quiz is gone, or the student is still logged in');
    check($admin->get("student.php?id=$id")->status === 404, 'the page still opens');
});

test('UC-18: teachers and students have no access to student accounts', function () {
    $victim = student('victim@example.com');
    $id = student_id('victim@example.com');
    foreach ([staff('nosy-teacher@example.com', 'teacher'), student('nosy@example.com')] as $browser) {
        check($browser->get('students.php')->status === 403 && $browser->get("student.php?id=$id")->status === 403, 'opened a student account');
        $browser->get('profile.php')->post("student.php?id=$id", ['action' => 'delete']);
    }
    check(student_id('victim@example.com') === $id, 'the account was deleted');
});

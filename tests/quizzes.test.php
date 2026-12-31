<?php
declare(strict_types=1);

function last_result(string $email): array
{
    return row('SELECT * FROM results WHERE student_id = ? ORDER BY result_id DESC LIMIT 1', [student_id($email)]);
}

test('UC-09: a quiz is taken, marked and saved, and each retake is separate', function () {
    $id = new_subject('Take');
    $lesson = new_lesson($id, 'Quiz lesson');
    $q = [new_question($id, 'First?', 'T1', 'Because.'), new_question($id, 'Second?', 'T2'), new_question($id, 'Third?', 'T2')];
    $quiz = new_quiz($id, 'My quiz', $q, ['lesson' => $lesson]);
    $browser = student('take@example.com')->get('quizzes.php');
    check($browser->sees('My quiz') && $browser->sees('3 questions · No time limit'), 'not listed');
    check($browser->get("lesson.php?id=$lesson")->sees('Test yourself') && $browser->get("subjects.php?id=$id")->sees('My quiz'), 'not on the lesson or subject');
    $browser->post('start-quiz.php', ['quiz' => $quiz]);
    check($browser->sees('Question 1 of 3') && !$browser->sees('Because.') && !$browser->sees('Correct answer'), 'the quiz page is wrong');
    $browser->post($browser->url, ['answers' => [$q[0] => 'A', $q[1] => 'B', $q[2] => 'A']]);
    check(str_starts_with($browser->url, 'result.php') && $browser->sees('67%') && $browser->sees('2 of 3 correct'), 'wrong score: ' . $browser->url);
    check(substr_count($browser->body, 'Your answer') === 3 && $browser->sees('Because.') && substr_count($browser->body, 'Incorrect</span>') === 1, 'the review is wrong');
    check(take_quiz($browser, $quiz, array_fill_keys($q, 'A'))->sees('100%'), 'the retake failed');
    check(array_column(rows('SELECT score FROM results WHERE quiz_id = ? ORDER BY result_id', [$quiz]), 'score') === ['66.67', '100.00'], 'attempts were not kept apart');
    check($browser->get('quizzes.php')->sees('Last score: 100%') && $browser->sees('Take again'), 'the last score is missing');
});

test('UC-09: an incomplete quiz is not submitted, and its answers are kept', function () {
    $id = new_subject('Incomplete');
    $q = [new_question($id, 'One?'), new_question($id, 'Two?')];
    $quiz = new_quiz($id, 'Incomplete quiz', $q);
    $browser = student('incomplete@example.com');
    take_quiz($browser, $quiz, [$q[0] => 'B']);
    check($browser->sees('Answer the remaining questions') && substr_count($browser->body, 'question missing') === 1 && $browser->sees('value="B" checked'), 'no message or lost answers');
    check(last_result('incomplete@example.com')['submitted_at'] === null, 'it was submitted');
    check($browser->get('quizzes.php')->sees('Continue'), 'cannot continue');
    $browser->post('start-quiz.php', ['quiz' => $quiz]);
    check($browser->sees('value="B" checked') && (int) value('SELECT COUNT(*) FROM results WHERE quiz_id = ?', [$quiz]) === 1, 'a second attempt started');
});

test('UC-09: answers are saved on the way, and sending twice saves one result', function () {
    $id = new_subject('Twice');
    $q = [new_question($id, 'One?')];
    $quiz = new_quiz($id, 'Twice quiz', $q);
    $browser = student('twice@example.com')->get('quizzes.php')->post('start-quiz.php', ['quiz' => $quiz]);
    $page = $browser->url;
    preg_match('/name="form_token" value="(\w+)"/', $browser->body, $token);
    $send = fn (array $fields) => $browser->post($page, $fields + ['form_token' => $token[1]]);
    check($send(['action' => 'save', 'answers' => [$q[0] => 'C', 999999 => 'A']])->body === '{"state":"saved"}', $browser->body);
    check($send(['action' => 'save', 'answers' => [$q[0] => 'D']])->status === 200, 'failed');
    check(value('SELECT GROUP_CONCAT(chosen_option) FROM result_answers JOIN results USING (result_id) WHERE quiz_id = ?', [$quiz]) === 'C', 'a wrong choice was saved');
    $send(['answers' => [$q[0] => 'A']]);
    $first = last_result('twice@example.com');
    check($first['score'] === '100.00', 'not marked');
    $send(['answers' => [$q[0] => 'B']]);
    check(last_result('twice@example.com') === $first && str_starts_with($browser->url, 'result.php'), 'the second send changed the result');
    check($send(['action' => 'save', 'answers' => []])->body === '{"state":"closed"}', 'still open');
});

test('UC-09: a time limit is kept by the server', function () {
    $id = new_subject('Timed');
    $q = [new_question($id, 'One?'), new_question($id, 'Two?')];
    $quiz = new_quiz($id, 'Timed quiz', $q, ['minutes' => 10]);
    $browser = student('timed@example.com')->get('quizzes.php');
    check($browser->sees('10 minutes'), 'the limit is not shown');
    $browser->post('start-quiz.php', ['quiz' => $quiz]);
    check((bool) preg_match('/data-seconds="(59\d|600)"/', $browser->body), 'no timer');
    $page = $browser->url;
    $result = last_result('timed@example.com')['result_id'];
    // Just after the end: what was sent counts, and missing answers are wrong.
    query('UPDATE results SET deadline_at = NOW() - INTERVAL 3 SECOND WHERE result_id = ?', [$result]);
    $browser->post($page, ['answers' => [$q[0] => 'A']]);
    check($browser->sees('50%') && $browser->sees('You did not answer this question'), 'not marked at the end');
    // Long after it: late answers don't count, and an attempt left open is closed at its deadline.
    $browser->get('quizzes.php')->post('start-quiz.php', ['quiz' => $quiz]);
    $late = last_result('timed@example.com')['result_id'];
    check($late !== $result, 'no new attempt');
    query('UPDATE results SET deadline_at = NOW() - INTERVAL 1 HOUR WHERE result_id = ?', [$late]);
    $browser->post($browser->url, ['answers' => array_fill_keys($q, 'A')]);
    $row = last_result('timed@example.com');
    check($row['score'] === '0.00' && $row['submitted_at'] === $row['deadline_at'], 'late answers counted');
});

test('UC-09 and UC-10: quizzes and results are private and by branch', function () {
    $id = new_subject('Private', 'scientific');
    $q = [new_question($id, 'One?')];
    $quiz = new_quiz($id, 'Private quiz', $q);
    $owner = take_quiz(student('owner@example.com'), $quiz, [$q[0] => 'A']);
    $result = $owner->url;
    $literary = student('literary-quiz@example.com', 'literary')->get('quizzes.php');
    check(!$literary->sees('Private quiz') && $literary->post('start-quiz.php', ['quiz' => $quiz])->status === 404, 'the other branch took it');
    $other = student('other-quiz@example.com');
    check($other->get($result)->status === 404 && $other->get(str_replace('result', 'quiz', $result))->status === 404, "opened someone else's result");
    query('UPDATE quizzes SET published = 0 WHERE quiz_id = ?', [$quiz]);
    $other->get('quizzes.php');
    check(!$other->sees('Private quiz') && $other->post('start-quiz.php', ['quiz' => $quiz])->status === 404, 'a hidden quiz was taken');
    check($owner->get($result)->sees('100%') && !$owner->sees('Take again'), 'the result of a hidden quiz is lost');
});

test('UC-10: the history lists every attempt, or asks for a quiz first', function () {
    $browser = student('history@example.com')->get('quiz-history.php');
    check($browser->sees("You haven't finished a quiz yet"), 'no message');
    $id = new_subject('History');
    $q = [new_question($id, 'One?')];
    $quiz = new_quiz($id, 'History quiz', $q);
    take_quiz($browser, $quiz, [$q[0] => 'B']);
    query('INSERT INTO results (student_id, quiz_id, version_id, submitted_at, score, total_questions, correct_answers) SELECT student_id, quiz_id, version_id, submitted_at, score, 1, 0 FROM results JOIN (SELECT 1 FROM students LIMIT 20) many WHERE quiz_id = ?', [$quiz]);
    $count = (int) value('SELECT COUNT(*) FROM results WHERE quiz_id = ?', [$quiz]);
    $browser->get('quiz-history.php');
    check(substr_count($browser->body, 'href="result.php') === min(20, $count), 'wrong list');
    check($browser->get('quiz-history.php?page=99')->status === 200, 'a page number that is too high fails');
});

test('UC-17: questions are checked and saved', function () {
    $id = new_subject('Bank');
    $page = "edit-question.php?subject=$id";
    $admin = staff('bank@example.com', 'admin')->get($page);
    $good = ['type' => 'multiple_choice', 'text' => 'ما الجواب؟', 'topic' => 'نحو', 'option_a' => 'أ', 'option_b' => 'ب', 'correct' => 'B'];
    $bad = [
        'Enter the question' => ['text' => ''],
        'Enter a topic' => ['topic' => ''],
        'Enter at least choices A and B' => ['option_b' => ''],
        'Fill choice C before choice D' => ['option_d' => 'x'],
        'Two choices are the same' => ['option_b' => 'أ'],
        'Mark the correct answer' => ['correct' => 'D'],
        'Choose a type' => ['type' => 'essay'],
    ];
    foreach ($bad as $message => $change) {
        check($admin->post($page, $change + $good)->status === 422 && $admin->sees($message), "missing: $message");
    }
    check($admin->post($page, ['then' => 'another'] + $good)->sees('Question saved') && $admin->sees('value="نحو"'), 'the topic is not kept for the next one');
    $admin->post($page, ['type' => 'true_false', 'text' => 'True?', 'topic' => 'T', 'correct_tf' => 'B']);
    $saved = rows('SELECT question_type, option_a, option_b, option_c, correct_option FROM questions WHERE subject_id = ? ORDER BY question_id', [$id]);
    check(array_values($saved[0]) === ['multiple_choice', 'أ', 'ب', null, 'B'] && array_values($saved[1]) === ['true_false', 'True', 'False', null, 'B'], json_encode($saved));
});

test('UC-17: a quiz is created, hidden, ordered and changed', function () {
    $id = new_subject('Editor');
    $q = [new_question($id, 'One?'), new_question($id, 'Two?')];
    $foreign = new_question(new_subject('Elsewhere'), 'Foreign?');
    $page = "edit-quiz.php?subject=$id";
    $admin = staff('editor@example.com', 'admin')->get($page);
    $admin->post($page, ['title' => '', 'minutes' => '0', 'lesson' => '1', 'published' => '1']);
    foreach (['Enter a title', 'Enter a number from 1 to 300', 'Choose a lesson', 'Choose at least one question'] as $message) {
        check($admin->status === 422 && $admin->sees($message), "missing: $message");
    }
    check($admin->post($page, ['title' => 'Q', 'questions' => [$foreign]])->status === 422, 'took a question from another subject');
    $admin->post($page, ['title' => 'Q', 'minutes' => '', 'questions' => [$q[1], $q[0]], 'published' => '1']);
    $quiz = row('SELECT * FROM quizzes WHERE subject_id = ?', [$id]);
    check($admin->sees('Quiz saved') && $quiz['duration_minutes'] === null, 'not saved');
    $order = fn () => array_column(questions_of_version(value('SELECT MAX(version_id) FROM quiz_versions WHERE quiz_id = ?', [$quiz['quiz_id']])), 'question_id');
    check($order() === [$q[1], $q[0]], 'wrong order');
    $admin->get("$page&id={$quiz['quiz_id']}")->post("$page&id={$quiz['quiz_id']}", ['title' => 'Q2', 'minutes' => '25']);
    $quiz = row('SELECT * FROM quizzes WHERE subject_id = ?', [$id]);
    check([$quiz['quiz_title'], $quiz['duration_minutes'], $quiz['published']] === ['Q2', 25, 0] && $order() === [], 'not changed');
});

test('UC-17: changing or deleting never changes earlier results', function () {
    $id = new_subject('Preserve');
    $q = [new_question($id, 'Old text?'), new_question($id, 'Stays?')];
    $quiz = new_quiz($id, 'Preserved quiz', $q);
    $student = take_quiz(student('preserve@example.com'), $quiz, [$q[0] => 'A', $q[1] => 'A']);
    $result = $student->url;
    $admin = staff('preserve-admin@example.com', 'admin');
    $page = "edit-question.php?subject=$id&id={$q[0]}";
    $admin->get($page)->post($page, ['type' => 'multiple_choice', 'text' => 'New text?', 'topic' => 'T', 'option_a' => 'x', 'option_b' => 'y', 'correct' => 'B']);
    check($admin->sees('New text?') && !$admin->sees('Old text?'), 'the bank shows the old question');
    check($admin->get($page)->status === 404, 'the old copy can still be edited');
    check($student->get($result)->sees('Old text?') && $student->sees('100%') && !$student->sees('New text?'), 'the old result changed');
    $student->post('start-quiz.php', ['quiz' => $quiz]);
    check($student->sees('New text?') && !$student->sees('Old text?') && strpos($student->body, 'New text?') < strpos($student->body, 'Stays?'), 'the quiz has the old question');
    // Deleting a question while someone is answering it: they finish the quiz they opened.
    $open = $student->url;
    $admin->get("manage-quizzes.php?subject=$id")->post("manage-quizzes.php?subject=$id", ['action' => 'question-delete', 'id' => $q[1]]);
    check($student->get($open)->sees('Stays?'), 'an open attempt changed');
    $admin->post("manage-quizzes.php?subject=$id", ['action' => 'quiz-delete', 'id' => $quiz]);
    check(!$admin->sees('Preserved quiz</bdi>'), 'the quiz is still listed');
    check($student->get($result)->sees('Stays?') && $student->get('quiz-history.php')->sees('Preserved quiz') && !$student->get('quizzes.php')->sees('Preserved quiz'), 'the history is lost');
});

test('UC-17: a question nobody has seen is changed in place, and really deleted', function () {
    $id = new_subject('Unseen');
    $q = new_question($id, 'Unseen?');
    $quiz = new_quiz($id, 'Unseen quiz', [$q]);
    $admin = staff('unseen@example.com', 'admin');
    $page = "edit-question.php?subject=$id&id=$q";
    $admin->get($page)->post($page, ['type' => 'true_false', 'text' => 'Changed?', 'topic' => 'T', 'correct_tf' => 'A']);
    check(row('SELECT question_text, option_c FROM questions WHERE question_id = ?', [$q]) === ['question_text' => 'Changed?', 'option_c' => null], 'not changed in place');
    $admin->post("manage-quizzes.php?subject=$id", ['action' => 'question-delete', 'id' => $q]);
    check((int) value('SELECT COUNT(*) FROM questions WHERE subject_id = ?', [$id]) === 0 && $admin->sees('Hidden: no questions'), 'not deleted');
    $admin->post("manage-quizzes.php?subject=$id", ['action' => 'quiz-delete', 'id' => $quiz]);
    check((int) value('SELECT COUNT(*) FROM quizzes WHERE subject_id = ?', [$id]) === 0, 'an unused quiz stays');
});

test('UC-17: only staff, and teachers only for their own subjects', function () {
    $id = new_subject('Guarded');
    $q = new_question($id, 'Guarded?');
    $quiz = new_quiz($id, 'Guarded quiz', [$q]);
    $pages = ["manage-quizzes.php?subject=$id", "edit-quiz.php?subject=$id&id=$quiz", "edit-question.php?subject=$id&id=$q"];
    $student = student('quiz-nostaff@example.com');
    $teacher = staff('quiz-teacher@example.com', 'teacher');
    foreach ($pages as $page) {
        check($student->get($page)->status === 403 && $teacher->get($page)->status === 404, "opened $page");
    }
    $mine = new_subject('Mine', null, (int) value("SELECT admin_id FROM admins WHERE email = 'quiz-teacher@example.com'"));
    check($teacher->get('manage-quizzes.php')->sees('Mine') && !$teacher->sees('Guarded'), 'the list is wrong');
    check($teacher->get("edit-question.php?subject=$mine&id=$q")->status === 404, 'reached a question through their own subject');
    $teacher->get("manage-quizzes.php?subject=$mine")->post("manage-quizzes.php?subject=$mine", ['action' => 'quiz-delete', 'id' => $quiz]);
    check((int) value('SELECT deleted FROM quizzes WHERE quiz_id = ?', [$quiz]) === 0, 'deleted the quiz of another subject');
});

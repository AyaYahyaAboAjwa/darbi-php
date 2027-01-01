<?php
declare(strict_types=1);

test('UC-15: continue learning opens the last lesson or file, and says when it was removed', function () {
    $browser = student('continue@example.com')->get('dashboard.php');
    check($browser->sees('Choose a lesson to begin'), 'no prompt for a new student');
    $id = new_subject('Continue');
    [$one, $two] = [new_lesson($id, 'Lesson one'), new_lesson($id, 'Lesson two')];
    $browser->get("lesson.php?id=$one");
    $browser->get("lesson.php?id=$two");
    check($browser->get('dashboard.php')->sees("href=\"lesson.php?id=$two\">Continue"), 'the wrong lesson');
    $browser->get("lesson.php?id=$one");
    check($browser->get('dashboard.php')->sees("href=\"lesson.php?id=$one\">Continue"), 'the last visit does not count');
    query('DELETE FROM lessons WHERE lesson_id = ?', [$one]);
    $browser->get('dashboard.php');
    check($browser->sees('"Lesson one" is no longer available') === false && str_contains(strip_tags(html_entity_decode($browser->body)), '"Lesson one" is no longer available'), 'no message');
    check($browser->sees("href=\"lesson.php?id=$two\">Continue"), 'no earlier lesson is offered');
});

test('UC-11: tasks are added, checked, edited, done and deleted', function () {
    $browser = student('plan@example.com')->get('plan.php');
    check($browser->sees('No tasks in this week yet'), 'no message for an empty plan');
    $browser->post('plan.php', ['action' => 'save', 'title' => '', 'subject' => '99999', 'date' => '2026-02-31']);
    check($browser->status === 422 && $browser->sees('Enter what you want to do') && $browser->sees('Choose a subject') && $browser->sees('Choose a date'), 'errors are missing');
    $today = date('Y-m-d');
    $browser->post('plan.php', ['action' => 'save', 'title' => 'حل تمارين', 'subject' => 1, 'date' => $today]);
    check($browser->sees('Task added') && $browser->sees('0 of 1') && $browser->sees('1 remaining'), 'not added');
    check($browser->get('dashboard.php')->sees('حل تمارين'), 'not on the dashboard');
    $task = (int) value('SELECT plan_id FROM study_plans WHERE student_id = ?', [student_id('plan@example.com')]);
    $browser->post('plan.php', ['action' => 'done', 'id' => $task, 'back' => 'dashboard.php']);
    check($browser->url === 'dashboard.php' && $browser->get('plan.php')->sees('1 of 1') && $browser->sees('0 remaining'), 'not done');
    $browser->post('plan.php', ['action' => 'undo', 'id' => $task, 'back' => 'https://example.com/']);
    check($browser->url === 'plan.php' && $browser->sees('0 of 1'), 'not undone');
    $next = date('Y-m-d', strtotime('+7 days'));
    $browser->get("plan.php?edit=$task")->post('plan.php', ['action' => 'save', 'id' => $task, 'title' => 'Changed', 'subject' => 2, 'date' => $next]);
    check($browser->sees('Task saved') && $browser->sees('Changed') && !$browser->get('plan.php')->sees('Changed'), 'not moved to the next week');
    $browser->post('plan.php', ['action' => 'delete', 'id' => $task]);
    check((int) value('SELECT COUNT(*) FROM study_plans WHERE plan_id = ?', [$task]) === 0, 'not deleted');
});

test('UC-11: late tasks stay in sight, weeks start on Saturday, and tasks are private', function () {
    $browser = student('late@example.com')->get('plan.php');
    $browser->post('plan.php', ['action' => 'save', 'title' => 'Old task', 'subject' => 1, 'date' => date('Y-m-d', strtotime('-20 days'))]);
    check($browser->get('plan.php')->sees('Late from earlier weeks') && $browser->sees('Old task'), 'a late task is hidden');
    // 2 January 2027 is a Saturday, and the first of January is the end of the week before.
    check($browser->get('plan.php?week=2027-01-02')->sees('2 Jan to 8 Jan 2027') && $browser->get('plan.php?week=2027-01-01')->sees('26 Dec to 1 Jan 2027'), 'wrong week');
    check($browser->get('plan.php?week=nonsense')->status === 200, 'a wrong week fails');
    $task = (int) value('SELECT plan_id FROM study_plans WHERE student_id = ?', [student_id('late@example.com')]);
    $other = student('late-other@example.com')->get('plan.php');
    check($other->post('plan.php', ['action' => 'delete', 'id' => $task])->status === 404 && $other->get("plan.php?edit=$task")->status === 404, "reached someone else's task");
    check((int) value('SELECT COUNT(*) FROM study_plans WHERE plan_id = ?', [$task]) === 1, 'it was deleted');
});

test('UC-11: suggestions follow the branch and are added once', function () {
    $id = new_subject('Only literary', 'literary');
    $lesson = new_lesson($id, 'Poem');
    check(!student('suggest-s@example.com')->get('plan.php')->sees('Study: Poem'), 'suggested from the other branch');
    $browser = student('suggest-l@example.com', 'literary')->get('plan.php');
    check($browser->sees('Study: Poem') && $browser->sees('Next lesson'), 'no suggestion');
    $browser->post('plan.php', ['action' => 'suggested', 'title' => 'Study: Poem', 'subject' => $id]);
    $browser->post('plan.php', ['action' => 'suggested', 'title' => 'Study: Poem', 'subject' => $id]);
    $browser->post('plan.php', ['action' => 'suggested', 'title' => 'Invented', 'subject' => $id]);
    $tasks = rows('SELECT task_title, lesson_id, planned_date FROM study_plans WHERE student_id = ?', [student_id('suggest-l@example.com')]);
    check($tasks === [['task_title' => 'Study: Poem', 'lesson_id' => $lesson, 'planned_date' => date('Y-m-d')]], json_encode($tasks));
    query("UPDATE students SET branch = 'scientific' WHERE email = 'suggest-l@example.com'");
    check(!$browser->get('plan.php')->sees('Study: Poem'), 'a task of the other branch is shown');
});

test('UC-12: progress shows lessons, quizzes, activity and which subjects need attention', function () {
    $browser = student('progress@example.com', 'literary')->get('progress.php');
    check($browser->sees('There is no progress to show yet'), 'no message');
    [$good, $bad] = [new_subject('Good subject', 'literary'), new_subject('Bad subject', 'literary')];
    $lesson = new_lesson($good, 'Finished lesson');
    $q = [new_question($bad, 'One?', 'P'), new_question($bad, 'Two?', 'P')];
    $quiz = new_quiz($bad, 'Progress quiz', $q);
    $browser->get("lesson.php?id=$lesson")->post("lesson.php?id=$lesson", ['done' => '1']);
    take_quiz($browser, $quiz, [$q[0] => 'A', $q[1] => 'B']);
    $user = find_account('student', student_id('progress@example.com'));
    $status = array_column(subject_progress($user), 'status', 'subject_name');
    check($status['Good subject'] === 'completed' && $status['Bad subject'] === 'attention' && $status['English'] === 'not-started', json_encode($status));
    $browser->get('progress.php');
    check($browser->sees('Finished lesson') && $browser->sees('Quiz average: 50%') && $browser->sees('Needs attention') && $browser->sees('Quiz, 50%'), 'something is missing');
    // Practice replaces the earlier score.
    take_quiz($browser, $quiz, array_fill_keys($q, 'A'));
    check(array_column(subject_progress($user), 'average', 'subject_name')['Bad subject'] == 100, 'the average counts old attempts');
});

test('UC-13: a weak topic needs repeated mistakes, and leaves the list after improving', function () {
    $id = new_subject('Weak');
    $lesson = new_lesson($id, 'Weak lesson');
    $q = [new_question($id, 'One?', 'Hard topic'), new_question($id, 'Two?', 'Easy topic')];
    $quiz = new_quiz($id, 'Weak quiz', $q, ['lesson' => $lesson]);
    $browser = student('weak@example.com');
    $wrong = [$q[0] => 'B', $q[1] => 'A'];
    $right = array_fill_keys($q, 'A');
    check($browser->get('weak-topics.php')->sees("There aren't enough quiz results yet"), 'no message without results');
    take_quiz($browser, $quiz, $wrong);
    check($browser->get('weak-topics.php')->sees("There aren't enough quiz results yet"), 'judged by one attempt');
    take_quiz($browser, $quiz, $wrong);
    $browser->get('weak-topics.php');
    check($browser->sees('Hard topic') && !$browser->sees('Easy topic') && $browser->sees('2 of 2 wrong') && $browser->sees('Weak lesson'), 'the weak topic is wrong');
    $browser->post('plan.php', ['action' => 'suggested', 'back' => 'weak-topics.php', 'title' => 'Review: Hard topic', 'subject' => $id]);
    check($browser->url === 'weak-topics.php' && !$browser->sees("Add to today's tasks") && $browser->get('plan.php')->sees('Review: Hard topic'), 'not added to the plan');
    check($browser->get('dashboard.php')->sees('You often make mistakes in'), 'not on the dashboard');
    take_quiz($browser, $quiz, $right);
    check($browser->get('weak-topics.php')->sees('Hard topic'), 'it left too early');
    take_quiz($browser, $quiz, $right);
    check($browser->get('weak-topics.php')->sees('No weak topics were found'), 'it did not leave after improving');
});

test('UC-14: mistakes are shown beside the correct answers, once for each question', function () {
    $id = new_subject('Coach');
    $q = [new_question($id, 'Coach one?', 'C', 'The reason.'), new_question($id, 'Coach two?', 'C')];
    $quiz = new_quiz($id, 'Coach quiz', $q);
    $browser = student('coach@example.com')->get('mistakes.php');
    check($browser->sees('Complete a quiz first'), 'no message without results');
    take_quiz($browser, $quiz, array_fill_keys($q, 'A'));
    check($browser->get('mistakes.php')->sees('You have no wrong answers'), 'no message without mistakes');
    take_quiz($browser, $quiz, [$q[0] => 'B', $q[1] => 'A']);
    take_quiz($browser, $quiz, [$q[0] => 'C', $q[1] => 'A']);
    $browser->get('mistakes.php');
    check(substr_count($browser->body, 'Coach one?') === 1 && !$browser->sees('Coach two?') && $browser->sees('Wrong 2 times'), 'the list is wrong');
    check((bool) preg_match('#Also wrong</span><b>Your answer</b>#', $browser->body) && $browser->sees('Correct answer') && $browser->sees('The reason.'), 'the answers are wrong');
    take_quiz($browser, $quiz, array_fill_keys($q, 'A'));
    check($browser->get("mistakes.php?subject=$id")->sees('Correct last time'), 'the improvement is not shown');
    check(!student('coach-other@example.com')->get('mistakes.php')->sees('Coach one?'), "sees someone else's mistakes");
});

test('Dashboard: the study streak counts days in a row, and today only after studying', function () {
    $browser = student('streak@example.com')->get('dashboard.php');
    $id = student_id('streak@example.com');
    $studied = fn (int ...$daysAgo) => array_map(fn ($days) => query('INSERT INTO study_days VALUES (?, CURDATE() - INTERVAL ? DAY)', [$id, $days]), $daysAgo);
    check($browser->sees('>0 days<') && $browser->sees('to start one'), 'not zero for a new student');
    $studied(2, 3);
    check($browser->get('dashboard.php')->sees('>0 days<'), 'a missed day does not end it');
    $studied(1);
    check($browser->get('dashboard.php')->sees('>3 days<') && $browser->sees('Study today to keep it'), 'lost before the day is over');
    $studied(5);
    $lesson = new_lesson(new_subject('Streak'), 'Streak lesson');
    $browser->get("lesson.php?id=$lesson");
    $browser->get("lesson.php?id=$lesson");
    check($browser->get('dashboard.php')->sees('>4 days<') && $browser->sees('You studied today'), 'opening a lesson does not count once');
    query('DELETE FROM study_days WHERE student_id = ?', [$id]);
    $quiz = new_quiz(1, 'Streak quiz', [new_question(1, 'Streak?')]);
    $browser->get('quizzes.php')->post('start-quiz.php', ['quiz' => $quiz]);
    check($browser->get('dashboard.php')->sees('>1 day<'), 'a quiz does not count');
});

test('Dashboard: the average uses the last attempts, and finished quizzes leave the upcoming list', function () {
    $subject = new_subject('Average', 'literary');
    $lesson = new_lesson($subject, 'Opened lesson');
    $q = [new_question($subject, 'One?'), new_question($subject, 'Two?')];
    $first = new_quiz($subject, 'First average quiz', $q);
    $second = new_quiz($subject, 'Second average quiz', $q, ['lesson' => $lesson]);
    $hidden = new_quiz(new_subject('Average scientific', 'scientific'), 'Scientific average quiz', [new_question($subject, 'Three?')]);
    query('UPDATE subjects SET position = IF(subject_id = ?, 0, position + 1)', [$subject]);
    $browser = student('average@example.com', 'literary')->get('dashboard.php');
    check($browser->sees('Take your first quiz') && $browser->sees('First average quiz') && !$browser->sees('Scientific average quiz'), 'wrong for a new student');
    take_quiz($browser, $first, [$q[0] => 'B', $q[1] => 'B']);
    take_quiz($browser, $first, [$q[0] => 'A', $q[1] => 'A']);
    $browser->get('dashboard.php');
    check($browser->sees('>100%<') && $browser->sees('last attempt of 1 quiz') && !$browser->sees('First average quiz') && $browser->sees('Second average quiz'), 'the first attempt is counted');
    take_quiz($browser, $second, [$q[0] => 'A', $q[1] => 'B']);
    check($browser->get('dashboard.php')->sees('>75%<') && $browser->sees('last attempt of 2 quizzes'), 'wrong average');
    query('UPDATE subjects SET position = 90 WHERE subject_id = ?', [$subject]);
    $third = new_quiz($subject, 'Third average quiz', $q, ['lesson' => $lesson]);
    $browser->get("lesson.php?id=$lesson");
    $body = $browser->get('dashboard.php')->body;
    check(str_contains(substr($body, strpos($body, 'Upcoming quizzes')), 'Third average quiz'), 'a quiz of an opened lesson is not first');
    query("UPDATE students SET branch = 'scientific' WHERE email = 'average@example.com'");
    check($browser->get('dashboard.php')->sees('Take your first quiz'), 'results of the other branch are counted');
});

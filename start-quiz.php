<?php
// UC-09: starts a quiz, or goes back to the attempt that is still open.
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/quizzes.php';

$user = require_role('student');
if (!is_post()) {
    redirect('quizzes.php');
}
$resultId = start_attempt($user, (int) input('quiz'));
if (!$resultId) {
    message_page(404, 'Quiz not found', "It may have been removed, or it isn't in your branch.", 'quizzes.php', 'See your quizzes');
}
redirect('quiz.php?id=' . $resultId);

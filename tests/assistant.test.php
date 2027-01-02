<?php
declare(strict_types=1);

$assistantLog = __DIR__ . '/../storage/logs/assistant-' . DATABASE . '.json';
$assistantServer = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . (PORT + 300), __DIR__ . '/assistant-server.php'], [2 => ['file', 'NUL', 'w']], $pipes, null, ['DARBI_ASSISTANT_LOG' => $assistantLog] + getenv());
register_shutdown_function(function () use ($assistantServer, $assistantLog) {
    proc_terminate($assistantServer);
    @unlink($assistantLog);
});
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', PORT + 300); $i++) {
    usleep(100_000);
}

function ask(Browser $browser, string $question, int|string $lesson = ''): Browser
{
    // Move the earlier questions back, so the limit for a minute isn't reached.
    query('UPDATE assistant_questions SET asked_at = GREATEST(CURDATE(), asked_at - INTERVAL 2 MINUTE)');
    return $browser->get('assistant.php')->post('assistant.php', ['question' => $question, 'lesson' => $lesson]);
}

test('Assistant: an answer uses the lesson, is shown safely, and says nothing about the student', function () use ($assistantLog) {
    $lesson = new_lesson(1, 'Triangles', ['content' => 'The angles add up to 180 degrees.']);
    $browser = student('ask@example.com');
    check($browser->get("lesson.php?id=$lesson")->sees("assistant.php?lesson=$lesson"), 'no link in the lesson');
    check(str_contains($browser->get("assistant.php?lesson=$lesson")->body, "value=\"$lesson\" selected"), 'the lesson is not chosen');
    ask($browser, 'لماذا؟', $lesson);
    check($browser->status === 200 && $browser->url === "assistant.php?lesson=$lesson" && $browser->sees('لماذا؟') && $browser->sees('3 questions left'), 'no answer');
    check(str_contains($browser->body, 'Because &lt;script&gt;') && !$browser->sees('**') && !$browser->sees('## Answer') && $browser->sees('• of'), 'the answer is not cleaned');
    $sent = file_get_contents($assistantLog);
    $request = json_decode($sent, true);
    check($request['headers']['Authorization'] === 'Bearer test-key' && str_contains($request['body']['messages'][0]['content'], '180 degrees'), 'the lesson was not sent');
    check(!str_contains($sent, 'ask@example.com') && !str_contains($sent, 'Test Student'), 'the student was sent');
    ask($browser, 'Again', $lesson);
    check(count(json_decode(file_get_contents($assistantLog), true)['body']['messages']) === 4, 'the earlier question was not sent');
    ask($browser, 'long');
    check($browser->sees('of long …') && count(json_decode(file_get_contents($assistantLog), true)['body']['messages']) === 2, 'wrong history or no sign that it was cut');
});

test('Assistant: equations keep their order inside Arabic text', function () {
    $browser = student('equations@example.com');
    ask($browser, 'للتحقق: 3(5) + 4 = 19، صحيح (أي x = 5)؟');
    check($browser->sees("للتحقق: \u{2066}3(5) + 4 = 19\u{2069}، صحيح (أي \u{2066}x = 5\u{2069})؟"), 'an equation is not kept together');
    ask($browser, 'Is 3(5) + 4 = 19?');
    check($browser->sees('Is 3(5) + 4 = 19?'), 'an English question was changed');
});

test('Assistant: wrong questions and lessons of the other branch are refused', function () {
    $hidden = new_lesson(new_subject('Literary only', 'literary'), 'Hidden lesson');
    $browser = student('wrong@example.com');
    check(ask($browser, '')->status === 422 && $browser->sees('Write your question'), 'empty');
    check(ask($browser, str_repeat('ع', 1001))->sees('Use 1,000 characters or fewer'), 'too long');
    check(ask($browser, 'Hello', $hidden)->sees('This lesson is no longer available') && !$browser->sees('Hidden lesson'), 'the other branch');
    check((int) value('SELECT COUNT(*) FROM assistant_questions WHERE student_id = ?', [student_id('wrong@example.com')]) === 0, 'it was saved');
    check(visitor()->get('assistant.php')->url === 'login.php?next=assistant.php' && admin('ask-admin@example.com')->get('assistant.php')->status === 403, 'open to others');
});

test('Assistant: the next model answers when the first one has reached its limit', function () use ($assistantLog) {
    $browser = student('models@example.com');
    $model = fn () => json_decode(file_get_contents($assistantLog), true)['body']['model'];
    ask($browser, 'Hello');
    check($model() === config('assistant_models')[0], 'the first model is not tried first');
    ask($browser, 'first model');
    check($browser->status === 200 && $browser->sees('of first model') && $browser->sees('2 questions left') && $model() === config('assistant_models')[1], 'no answer from the next one');
});

test('Assistant: a failure keeps the question, is not counted, and repeated tries are slowed down', function () {
    $browser = student('fail@example.com');
    foreach (['limit', 'broken'] as $question) {
        ask($browser, $question);
        check($browser->status === 422 && $browser->sees("can't answer right now") && str_contains($browser->body, "\n$question</textarea>") && $browser->sees('4 questions left'), "$question: {$browser->status}");
    }
    $browser->get('assistant.php');
    for ($i = 0; $i < 4; $i++) {
        $browser->post('assistant.php', ['question' => 'limit', 'lesson' => '']);
    }
    check($browser->sees('asking very quickly'), 'no limit for a minute');
});

test('Assistant: the daily limits hold, also after deleting, and questions are private', function () {
    $browser = student('limit@example.com');
    for ($i = 1; $i <= 4; $i++) {
        ask($browser, "Question $i");
    }
    check($browser->sees('0 questions left') && ask($browser, 'One more')->sees('used all your questions'), 'no limit for a day');
    check(!student('limit-other@example.com')->get('assistant.php')->sees('Question 1'), "another student's questions");
    $browser->get('assistant.php')->post('assistant.php', ['action' => 'clear']);
    check(!$browser->sees('Question 1') && $browser->sees('0 questions left'), 'not deleted, or the limit started again');
    check((int) value("SELECT COUNT(*) FROM assistant_questions WHERE question LIKE 'Question%' OR answer LIKE '%Question%'") === 0, 'the text is still there');
    $id = student_id('limit-other@example.com');
    query("INSERT INTO assistant_questions (student_id, question, status) SELECT ?, '', 'cleared' FROM questions LIMIT 30", [$id]);
    query("INSERT INTO assistant_questions (student_id, question, status) SELECT student_id, '', 'cleared' FROM assistant_questions");
    query("INSERT INTO assistant_questions (student_id, question, status) SELECT student_id, '', 'cleared' FROM assistant_questions");
    check(ask(student('limit-site@example.com'), 'Hello')->sees('all the questions it can today'), 'no limit for the site');
    query('DELETE FROM assistant_questions');
});

test('Assistant: without a key the page says so, and lessons have no link', function () {
    $site = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . (PORT + 200), '-t', dirname(__DIR__)], [2 => ['file', 'NUL', 'w']], $pipes, null, ['DARBI_ASSISTANT_URL' => ''] + getenv());
    try {
        for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', PORT + 200); $i++) {
            usleep(100_000);
        }
        student('nokey@example.com');
        $browser = new Browser('http://127.0.0.1:' . (PORT + 200));
        $browser->get('login.php')->post('login.php', ['email' => 'nokey@example.com', 'password' => PASSWORD]);
        check($browser->get('assistant.php')->status === 503 && $browser->sees('not set up yet'), 'no message');
        check(!$browser->get('lesson.php?id=1')->sees('Ask the assistant'), 'a link that leads nowhere');
    } finally {
        proc_terminate($site);
    }
});

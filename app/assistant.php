<?php
// The Smart Assistant: answers students' questions through Google's Gemini (aistudio.google.com).
declare(strict_types=1);

const MAX_QUESTION = 1000;
/** The free plan counts words per minute, so only the start of a very long lesson is sent. */
const MAX_LESSON_TEXT = 6000;
const QUESTIONS_PER_MINUTE = 4;
/** An answer that takes longer than this, with all the models that were tried, is given up. */
const ANSWER_SECONDS = 45;

const ASSISTANT_RULES = <<<'TEXT'
You are the study assistant of Darbi, a learning site for Palestinian Tawjihi (final school year) students.
- Answer in the language the question is written in, whatever the language of the lesson: a question in English gets an answer in English. In Arabic, use clear and correct Modern Standard Arabic, and check your grammar.
- Help the student understand: explain step by step, with a short example when it helps. Be brief, and start with the answer, without greetings, praise or wishes.
- When the text of a lesson is given, base the answer on it, and say so when something is not in the lesson.
- If you are not sure, say so. Never invent facts, page numbers, exam dates or exam questions.
- Only help with school subjects and studying. For anything else, say kindly that you can't help with it here.
- If the student seems to be in danger or distress, be kind and tell them to talk to an adult they trust.
- Write plain text: no Markdown, no tables and no LaTeX. Write mathematics and physics with the usual Latin symbols, like x^2 + 3x = 10 and F = m a.
TEXT;

function assistant_is_set_up(): bool
{
    return config('assistant_key') !== '';
}

/** How many questions the student can still ask today. */
function questions_left(int $studentId): int
{
    return max(0, config('assistant_student_limit') - questions_today('student_id = ?', [$studentId]));
}

/** Questions that got no answer don't count. */
function questions_today(string $where = '1', array $params = []): int
{
    return (int) value(
        "SELECT COUNT(*) FROM assistant_questions WHERE $where AND asked_at >= CURDATE()
         AND (status IN ('answered', 'cleared') OR (status = 'waiting' AND asked_at > NOW() - INTERVAL 2 MINUTE))",
        $params,
    );
}

/** Saves the question if the limits allow it. Returns its id, or what to tell the student. */
function save_question(int $studentId, ?int $lessonId, string $question): int|string
{
    // One at a time, so questions sent together can't pass the limits.
    $lock = config('db_name') . '_assistant';
    if ((int) value('SELECT GET_LOCK(?, 10)', [$lock]) !== 1) {
        return 'The assistant is busy. Try again in a moment.';
    }
    try {
        if (questions_left($studentId) === 0) {
            return 'You have used all your questions for today. Come back tomorrow.';
        }
        if (questions_today() >= config('assistant_site_limit')) {
            return 'The assistant has answered all the questions it can today. Come back tomorrow.';
        }
        // Failed questions count here, so a problem isn't made worse by trying again and again.
        if ((int) value('SELECT COUNT(*) FROM assistant_questions WHERE student_id = ? AND asked_at > NOW() - INTERVAL 1 MINUTE', [$studentId]) >= QUESTIONS_PER_MINUTE) {
            return 'You are asking very quickly. Wait a minute, then try again.';
        }
        query('INSERT INTO assistant_questions (student_id, lesson_id, question) VALUES (?, ?, ?)', [$studentId, $lessonId, $question]);
        return (int) db()->lastInsertId();
    } finally {
        value('SELECT RELEASE_LOCK(?)', [$lock]);
    }
}

/** Asks and saves the answer. Returns null, or what to tell the student. $lesson needs its subject_name. */
function ask_assistant(int $studentId, ?array $lesson, string $question): ?string
{
    $id = save_question($studentId, $lesson['lesson_id'] ?? null, $question);
    if (is_string($id)) {
        return $id;
    }
    // Some hosts close a database connection that waits 20 seconds, and the answer can take longer.
    db()->exec('SET SESSION wait_timeout = ' . 2 * ANSWER_SECONDS);
    $answer = request_answer(assistant_messages($studentId, $lesson, $question));
    query('UPDATE assistant_questions SET status = ?, answer = ? WHERE question_id = ?', [$answer === null ? 'failed' : 'answered', $answer, $id]);
    return $answer === null ? "The assistant can't answer right now. Your question wasn't counted. Try again in a few minutes." : null;
}

/** What is sent to Gemini. It never includes who the student is. */
function assistant_messages(int $studentId, ?array $lesson, string $question): array
{
    $rules = ASSISTANT_RULES;
    if ($lesson) {
        $text = trim($lesson['summary'] . "\n\n" . $lesson['content']);
        $rules .= "\n\nThe question is about this lesson.\nSubject: {$lesson['subject_name']}\nLesson: {$lesson['lesson_title']}\n"
            . ($text === '' ? 'The lesson has no text yet.' : "Text of the lesson:\n" . mb_substr($text, 0, MAX_LESSON_TEXT));
    }
    $messages = [['role' => 'system', 'content' => $rules]];
    // The last questions about the same lesson, so "explain it again" works.
    $earlier = rows(
        "SELECT question, answer FROM assistant_questions WHERE student_id = ? AND lesson_id <=> ? AND status = 'answered'
         AND asked_at > NOW() - INTERVAL 1 DAY ORDER BY question_id DESC LIMIT 2",
        [$studentId, $lesson['lesson_id'] ?? null],
    );
    foreach (array_reverse($earlier) as $turn) {
        $messages[] = ['role' => 'user', 'content' => $turn['question']];
        $messages[] = ['role' => 'assistant', 'content' => mb_substr($turn['answer'], 0, 1500)];
    }
    $messages[] = ['role' => 'user', 'content' => $question];
    return $messages;
}

/** Returns the answer, or null when there is none. Tries the next model when one is busy or has reached its limit. */
function request_answer(array $messages): ?string
{
    $giveUpAt = microtime(true) + ANSWER_SECONDS;
    foreach (config('assistant_models') as $model) {
        $seconds = (int) ($giveUpAt - microtime(true));
        if ($seconds < 5) {
            break;
        }
        [$answer, $status] = request_answer_from($model, $messages, $seconds);
        if ($answer !== null || !in_array($status, [429, 500, 503], true)) {
            return $answer;
        }
    }
    return null;
}

/** Returns [the answer or null, the HTTP status]. The reason for no answer is written to the log. */
function request_answer_from(string $model, array $messages, int $seconds): array
{
    $curl = curl_init(config('assistant_url'));
    curl_setopt_array($curl, [
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . trim(config('assistant_key'))],
        CURLOPT_POSTFIELDS => json_encode([
            'model' => $model,
            'messages' => $messages,
            // This may have to cover the model's thinking too, which can't be turned off.
            'max_completion_tokens' => 4000,
            'reasoning_effort' => 'medium',
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => $seconds,
    ]);
    $body = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $reply = is_string($body) ? json_decode($body, true) : null;
    $choice = $reply['choices'][0] ?? null;
    $answer = is_string($choice['message']['content'] ?? null) ? plain_answer($choice['message']['content']) : '';
    if ($status !== 200 || $answer === '') {
        error_log("The assistant got no answer from $model: " . match (true) {
            $body === false => curl_error($curl),
            $status === 429 => 'the limit of the Gemini account for this model is reached',
            // Errors come as an object or as a list with one object. They may quote the key.
            default => "HTTP $status " . str_replace(trim(config('assistant_key')), '[key]', mb_substr((string) ($reply['error']['message'] ?? $reply[0]['error']['message'] ?? ''), 0, 300)),
        });
        return [null, $status];
    }
    return [($choice['finish_reason'] ?? '') === 'length' ? "$answer …" : $answer, $status];
}

/** Removes the Markdown marks that models add even when asked not to. */
function plain_answer(string $text): string
{
    $text = preg_replace(['/^#{1,6}\s+/mu', '/\*\*(.+?)\*\*/su', '/^\s*[*-]\s+/mu'], ['', '$1', '• '], $text) ?? $text;
    return mb_substr(trim($text), 0, 12000);
}

/** Keeps equations in the right order inside Arabic text, where "3(5) + 4 = 19" would be shown as "19 = 4 + (5)3". */
function isolate_equations(string $text): string
{
    if (!preg_match('/\p{Arabic}/u', $text)) {
        return $text;
    }
    $group = '\([^()\n\p{Arabic}]{1,60}\)';
    $signs = '+\-*\/×÷√^.,<>≤≥≠±';
    // The invisible marks are "left-to-right isolate" and "pop directional isolate".
    return preg_replace("/(?:[a-z0-9\-√]|$group)(?:[a-z0-9 $signs]|$group){0,120}=(?:[a-z0-9 =$signs]|$group){0,200}(?:[a-z0-9²³%]|$group)/iu", "\u{2066}$0\u{2069}", $text) ?? $text;
}

/** The newest answers first. */
function answered_questions(int $studentId): array
{
    return rows(
        "SELECT a.*, l.lesson_title FROM assistant_questions a LEFT JOIN lessons l ON l.lesson_id = a.lesson_id
         WHERE a.student_id = ? AND a.status = 'answered' ORDER BY a.question_id DESC LIMIT 20",
        [$studentId],
    );
}

function clear_questions(int $studentId): void
{
    query("UPDATE assistant_questions SET question = '', answer = NULL, status = 'cleared' WHERE student_id = ? AND status = 'answered'", [$studentId]);
    query("DELETE FROM assistant_questions WHERE student_id = ? AND (status = 'failed' OR asked_at < CURDATE()) AND asked_at < NOW() - INTERVAL 1 MINUTE", [$studentId]);
}

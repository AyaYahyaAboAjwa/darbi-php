<?php
// Runs every test. Each file is split into two halves that run at the same time, each half on its own
// database (darbi_test_...), which is deleted and made again each time. MySQL has to be started.
//   C:\xampp\php\php.exe tests\run.php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
if (!isset($argv[1])) {
    $runs = [];
    foreach (glob(__DIR__ . '/*.test.php') as $file) {
        foreach (['0', '1'] as $half) {
            $output = tmpfile();
            $runs[] = [proc_open([PHP_BINARY, __FILE__, basename($file, '.test.php'), $half, (string) (8101 + count($runs))], [1 => $output, 2 => $output], $pipes), $output];
        }
    }
    $failed = false;
    foreach ($runs as [$process, $output]) {
        while (($status = proc_get_status($process))['running']) {
            usleep(100_000);
        }
        $failed = $failed || $status['exitcode'] !== 0;
        rewind($output);
        fpassthru($output);
    }
    exit($failed ? 1 : 0);
}

[, $suite, $half, $port] = $argv;
define('PORT', (int) $port);
define('DATABASE', "darbi_test_{$suite}_$half");
putenv('DARBI_DB_NAME=' . DATABASE);
// A stand-in for Gemini; only the assistant tests start it.
putenv('DARBI_ASSISTANT_URL=http://127.0.0.1:' . (PORT + 300) . '/');
require_once __DIR__ . '/../app/db.php';
require __DIR__ . '/../app/auth.php';
require __DIR__ . '/../app/insights.php';
require __DIR__ . '/browser.php';

$pdo = new PDO('mysql:host=' . config('db_host') . ';port=' . config('db_port'), config('db_user'), config('db_password'));
$pdo->exec('DROP DATABASE IF EXISTS ' . DATABASE);
echo "\n$suite\n";
ob_start();
require __DIR__ . '/../database/setup.php';
ob_end_clean();

// Uploads of the last run.
array_map('unlink', glob(__DIR__ . '/../storage/' . config('files_folder') . '/*.pdf'));

$mailLog = __DIR__ . '/../storage/logs/' . config('mail_log');
@unlink($mailLog);
$server = proc_open([PHP_BINARY, '-d', 'post_max_size=11M', '-S', '127.0.0.1:' . PORT, '-t', dirname(__DIR__)], [2 => ['file', 'NUL', 'w']], $pipes);
register_shutdown_function(fn () => proc_terminate($server));
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', PORT); $i++) {
    usleep(100_000);
}

$tests = [];
function test(string $name, callable $body): void
{
    global $tests;
    $tests[$name] = $body;
}

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function visitor(): Browser
{
    return new Browser('http://127.0.0.1:' . PORT);
}

const PASSWORD = 'test-password-1';

/** A new student who is logged in; the branch is chosen unless $branch is null. */
function student(string $email, ?string $branch = 'scientific'): Browser
{
    $browser = visitor();
    $browser->get('signup.php')->post('signup.php', ['name' => 'Test Student', 'email' => $email, 'password' => PASSWORD, 'confirmation' => PASSWORD]);
    $browser->post('login.php', ['email' => $email, 'password' => PASSWORD]);
    if ($branch) {
        $browser->post('choose-branch.php', ['branch' => $branch]);
    }
    return $browser;
}

function admin(string $email): Browser
{
    query('INSERT INTO admins (full_name, email, password_hash) VALUES (?, ?, ?)', ['Test Admin', $email, password_hash(PASSWORD, PASSWORD_DEFAULT)]);
    return visitor()->get('login.php')->post('login.php', ['email' => $email, 'password' => PASSWORD]);
}

function new_subject(string $name, ?string $branch = null): int
{
    query('INSERT INTO subjects (subject_name, branch, position) VALUES (?, ?, 50)', [$name, $branch]);
    return (int) db()->lastInsertId();
}

function new_lesson(int $subjectId, string $title, array $more = []): int
{
    query('INSERT INTO lessons (subject_id, lesson_title, video_url, content, position) VALUES (?, ?, ?, ?, ?)', [$subjectId, $title, $more['video'] ?? null, $more['content'] ?? null, $more['position'] ?? 0]);
    return (int) db()->lastInsertId();
}

/** Adds a question to the bank. The correct choice is always A. */
function new_question(int $subjectId, string $text, string $topic = 'Topic', ?string $explanation = null): int
{
    query("INSERT INTO questions (subject_id, question_type, topic, question_text, option_a, option_b, option_c, correct_option, explanation) VALUES (?, 'multiple_choice', ?, ?, 'Right', 'Wrong', 'Also wrong', 'A', ?)", [$subjectId, $topic, $text, $explanation]);
    return (int) db()->lastInsertId();
}

function new_quiz(int $subjectId, string $title, array $questionIds, array $more = []): int
{
    query('INSERT INTO quizzes (subject_id, lesson_id, quiz_title, duration_minutes, published) VALUES (?, ?, ?, ?, 1)', [$subjectId, $more['lesson'] ?? null, $title, $more['minutes'] ?? null]);
    $quizId = (int) db()->lastInsertId();
    set_quiz_questions($quizId, $questionIds);
    return $quizId;
}

/** Starts the quiz and submits these answers, as [question id => letter]. The browser ends on the result. */
function take_quiz(Browser $browser, int $quizId, array $answers): Browser
{
    $browser->get('quizzes.php')->post('start-quiz.php', ['quiz' => $quizId]);
    return $browser->post($browser->url, ['answers' => $answers]);
}

function student_id(string $email): int
{
    return (int) value('SELECT student_id FROM students WHERE email = ?', [$email]);
}

require __DIR__ . "/$suite.test.php";
$mine = array_filter(array_keys($tests), fn ($i) => $i % 2 === (int) $half, ARRAY_FILTER_USE_KEY);
$tests = array_intersect_key($tests, array_flip($mine));
$failed = 0;
foreach ($tests as $name => $body) {
    try {
        $body();
        echo "  ok    $name\n";
    } catch (Throwable $error) {
        $failed++;
        echo "  FAIL  $name\n        {$error->getMessage()} ({$error->getFile()}:{$error->getLine()})\n";
    }
}
echo sprintf("\n%d of %d passed\n", count($tests) - $failed, count($tests));
exit($failed ? 1 : 0);

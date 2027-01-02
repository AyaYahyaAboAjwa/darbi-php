<?php
// A stand-in for Gemini in the tests. It keeps the last request, and what it answers depends on the question.
$request = json_decode(file_get_contents('php://input'), true);
file_put_contents(getenv('DARBI_ASSISTANT_LOG'), json_encode(['headers' => getallheaders(), 'body' => $request]));
$question = end($request['messages'])['content'];
header('Content-Type: application/json');
if ($question === 'limit' || ($question === 'first model' && $request['model'] === 'gemini-3.5-flash-lite')) {
    http_response_code(429);
    exit('{"error": {"message": "Rate limit reached", "type": "tokens"}}');
}
if ($question === 'broken') {
    exit('not JSON');
}
echo json_encode(['choices' => [['message' => ['content' => "## Answer\n**Because** <script>alert(1)</script>\n- of $question"], 'finish_reason' => $question === 'long' ? 'length' : 'stop']]]);

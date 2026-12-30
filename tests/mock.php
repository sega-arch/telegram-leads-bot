<?php // Fake Telegram, WhatsApp and AI APIs for tests: logs every call, fails while the file "down" exists
$dir = getenv('T'); $uri = $_SERVER['REQUEST_URI']; $b = file_get_contents('php://input');
$j = $b !== '' && $b[0] === '{' ? json_decode($b, true) : $_POST;
if (strpos($uri, 'chat/completions')) { sleep(1); file_put_contents("$dir/ai.log", "x\n", FILE_APPEND | LOCK_EX); echo '{"choices":[{"message":{"content":"AI answer"}}],"usage":{"total_tokens":9}}'; return; }
if (is_file("$dir/down") && ($j['chat_id'] ?? 0) == 111) { http_response_code(502); echo '{"ok":false,"error_code":502}'; return; }
$long = strlen(mb_convert_encoding($j['text'] ?? '', 'UTF-16LE', 'UTF-8')) / 2 > 4096;
if ($long) { http_response_code(400); echo '{"ok":false,"error_code":400,"description":"message is too long"}'; return; }
file_put_contents("$dir/calls.log", basename($uri) . ' ' . json_encode($j, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
echo '{"ok":true,"result":{}}';

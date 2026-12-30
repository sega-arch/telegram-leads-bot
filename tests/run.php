<?php // php tests/run.php : runs the bot against a fake Telegram. Nothing leaves this computer.
$T = sys_get_temp_dir() . '/tgbot-test-' . getmypid(); mkdir("$T/data", 0700, true); putenv("T=$T");
$src = dirname(__DIR__); $bot = "$T/bot"; mkdir($bot);
foreach (['index.php', 'content.php', 'remind.php'] as $f) copy("$src/$f", "$bot/$f");
function conf($x = []) { global $bot, $T;
    file_put_contents("$bot/config.php", '<?php return ' . var_export($x + ['bot_token' => 'T', 'webhook_secret' => 'sekret', 'owner_chat_id' => 111, 'site' => 'https://example.com',
        'data_dir' => "$T/data", 'privacy_url' => 'https://example.com/privacy/', 'api_base' => 'http://127.0.0.1:9911'], true) . ';'); }
$ai = ['ai_provider' => 'openai', 'ai_url' => 'http://127.0.0.1:9911/chat/completions', 'ai_key' => 'k', 'ai_model' => 'm'];
conf();
putenv('PHP_CLI_SERVER_WORKERS=6'); $nul = ['file', '/dev/null', 'w'];
$ps = [proc_open([PHP_BINARY, '-S', '127.0.0.1:9911', __DIR__ . '/mock.php'], [$nul, $nul, $nul], $p1), proc_open([PHP_BINARY, '-d', 'opcache.enable=0', '-S', '127.0.0.1:9912', '-t', $bot], [$nul, $nul, $nul], $p2)];
register_shutdown_function(function () use ($ps, $T) { foreach ($ps as $p) { $pid = proc_get_status($p)['pid']; exec("pkill -P $pid"); proc_terminate($p); } exec('rm -rf ' . escapeshellarg($T)); });
usleep(700000);
$uid = 1000; $fail = 0;
function post($u, $secret = 'sekret') { $c = curl_init('http://127.0.0.1:9912/index.php');
    curl_setopt_array($c, [CURLOPT_PROXY => '', CURLOPT_POST => 1, CURLOPT_RETURNTRANSFER => 1, CURLOPT_HTTPHEADER => ["X-Telegram-Bot-Api-Secret-Token: $secret"], CURLOPT_POSTFIELDS => json_encode($u)]); return $c; }
function go($c) { curl_exec($c); usleep(60000); return curl_getinfo($c, CURLINFO_HTTP_CODE); }
function msg($chat, $text, $x = [], $name = 'Ann') { global $uid; return ['update_id' => ++$uid, 'message' => $x + ['chat' => ['id' => $chat, 'type' => 'private'], 'from' => ['id' => $chat, 'first_name' => $name], 'text' => $text]]; }
function tap($chat, $d) { global $uid; return ['update_id' => ++$uid, 'callback_query' => ['id' => 1, 'data' => $d, 'from' => ['id' => $chat, 'first_name' => 'Ann'], 'message' => ['chat' => ['id' => $chat]]]]; }
function calls($chat = null) { global $T; $o = []; foreach (@file("$T/calls.log") ?: [] as $l) { $j = json_decode(substr($l, strpos($l, ' ') + 1), true); if (!isset($j['text'])) continue; if ($chat === null || $j['chat_id'] == $chat) $o[] = $j['text']; } return $o; }
function reset_log() { global $T; @unlink("$T/calls.log"); @unlink("$T/ai.log"); }
function has($chat, $s) { return strpos(implode("\n", calls($chat)), $s) !== false; }
function ok($name, $v) { global $fail; echo($v ? 'ok    ' : 'FAIL  ') . $name . "\n"; if (!$v) $fail++; }
function outbox() { global $T; return count(glob("$T/data/outbox/*.json") ?: []); }
function remind() { global $bot; return shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("$bot/remind.php")); }

ok('wrong secret is refused', go(post(msg(5, 'hi'), 'bad')) === 403);
go(post(msg(5, '/start site')));
ok('visitor notice has no name before consent', has(111, 'site') && !has(111, 'Ann'));
reset_log(); go(post(msg(5, 'first part'))); go(post(msg(5, 'second part')));
ok('no question goes out before consent', !calls(111));
go(post(tap(5, 'consent:yes')));
ok('both messages arrive after consent', has(111, "first part\nsecond part") && has(111, '#c5'));
ok('question and consent are on disk', strpos(file_get_contents("$T/data/questions.csv"), 'second part') && is_file("$T/data/consents.csv"));
reset_log(); $u = msg(5, 'same'); $m = curl_multi_init(); foreach ([1, 2, 3] as $i) curl_multi_add_handle($m, post($u));
do { curl_multi_exec($m, $run); curl_multi_select($m, 0.1); } while ($run); go(post($u));
ok('repeated update is handled once', count(calls(111)) === 1);
reset_log(); touch("$T/down"); go(post(msg(5, 'keep me')));
ok('undelivered question stays in outbox', outbox() === 1); unlink("$T/down"); remind();
ok('... and is delivered by remind.php', outbox() === 0 && has(111, 'keep me'));
reset_log(); $long = str_repeat('😀', 1990) . 'END'; $long2 = str_repeat('<&', 1900) . 'FIN';
go(post(msg(5, $long . $long))); go(post(msg(5, $long2)));
ok('very long question arrives in full', substr_count(implode('', calls(111)), '😀') === 3980 && has(111, 'END') && has(111, 'FIN') && outbox() === 0);
reset_log(); go(post(tap(6, 'lead:start'))); ok('form starts with consent', has(6, 'privacy'));
foreach ([tap(6, 'consent:yes'), tap(6, 'lsvc:web'), msg(6, '=HYPERLINK("x")'), tap(6, 'bud:1'), tap(6, 'tim:1'), msg(6, '', ['contact' => ['phone_number' => '7900']])] as $u) go(post($u));
ok('lead is delivered', has(111, '+7900')); $csv = file_get_contents("$T/data/leads.csv");
ok('formula is neutralised in CSV', strpos($csv, "'=HYPERLINK") !== false);
reset_log(); go(post(msg(666, '/owner sekret'))); go(post(msg(6, 'q')));
ok('/owner cannot take over', calls(111) && !has(666, 'q'));
reset_log(); go(post(tap(7, 'menu:human'))); go(post(tap(7, 'consent:yes'))); go(post(msg(7, 'hello', [], 'X #c999')));
ok('no fake chat id in a name', !has(111, '#c999') && has(111, '#c7'));
reset_log(); go(post(msg(111, 'answer', ['reply_to_message' => ['text' => 'Question #c7 X:']]))); ok('owner reply reaches the client', has(7, 'answer'));
reset_log(); for ($i = 0; $i < 30; $i++) go(post(msg(7, "spam$i"))); ok('flood is limited, client is told', count(calls(111)) <= 20 && has(7, 'Too many'));
reset_log(); go(post(tap(6, 'del:yes'))); ok('/delete removes the data', !is_file("$T/data/u_6.json") && strpos(file_get_contents("$T/data/leads.csv"), '7900') === false);
conf($ai + ['ai_total_daily_limit' => 1]); reset_log(); sleep(1);
$j = json_decode(file_get_contents("$T/data/u_5.json"), true); $j['human'] = false; $j['rl'] = [0, 0]; file_put_contents("$T/data/u_5.json", json_encode($j));
go(post(msg(5, 'price?'))); go(post(msg(5, 'price 2?'))); usleep(1500000);
ok('AI answers, total limit sends the rest to the owner', count(file("$T/ai.log")) === 1 && has(5, 'AI answer') && has(111, 'price 2?'));
file_put_contents("$T/data/seen/1", json_encode(msg(5, 'cut off'))); touch("$T/data/seen/1", time() - 700); reset_log(); remind();
ok('interrupted update is rescued', has(111, 'cut off'));
file_put_contents("$T/data/u_8.json", json_encode(['step' => '', 'lead' => [], 'hist' => [['role' => 'user', 'content' => 'old']], 'ts' => time() - 100 * 86400, 'human' => false]));
file_put_contents("$T/data/questions.csv", "2020-01-01 10:00;5;a;old\n", FILE_APPEND); remind();
ok('old data is removed', !strpos(file_get_contents("$T/data/u_8.json"), 'old') && !strpos(file_get_contents("$T/data/questions.csv"), '2020-01-01'));
$log = @file_get_contents("$T/data/bot.log"); ok('no PHP errors', strpos((string)$log, 'ERR ') === false); if (strpos((string)$log, 'ERR ') !== false) echo $log;
echo $fail ? "\n$fail FAILED\n" : "\nall passed\n"; exit($fail ? 1 : 0);

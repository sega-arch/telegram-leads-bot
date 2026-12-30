<?php
// Telegram Leads Bot: a lead-capture and sales bot for small businesses.
// Single-file PHP webhook (PHP 7.4+, curl, mbstring). No framework, no database:
// runs on ordinary shared hosting. https://github.com/sega-arch/telegram-leads-bot
// Made by IT Aibolit (https://itaibolit.ru/en/). MIT License.

error_reporting(E_ALL & ~E_NOTICE);
ini_set('display_errors', '0');

$CFG = require __DIR__ . '/config.php';
define('DATA', $CFG['data_dir'] ?? __DIR__ . '/data'); // better: a folder outside the public web root
$C   = require __DIR__ . '/' . ($CFG['content_file'] ?? 'content.php');
if (!empty($CFG['timezone'])) date_default_timezone_set($CFG['timezone']);

if (!defined('NO_HANDLE')) {
$hdr = $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '';
if (!hash_equals((string)$CFG['webhook_secret'], (string)$hdr)) { http_response_code(403); exit('forbidden'); }

$update = json_decode(file_get_contents('php://input'), true);
if (!is_array($update)) { http_response_code(200); exit; }
receive($update);
exit;
}

// ---------------------------------------------------------------- helpers
function data_dir($sub) { $d = DATA . '/' . $sub; if (!is_dir($d)) @mkdir($d, 0700, true); return $d; }

// Answer Telegram at once, so that a slow AI reply never makes it deliver the update again.
function ack() {
    ignore_user_abort(true); @set_time_limit(300);
    http_response_code(200);
    if (function_exists('fastcgi_finish_request')) { fastcgi_finish_request(); return; }
    if (function_exists('litespeed_finish_request')) { litespeed_finish_request(); return; }
    while (ob_get_level()) ob_end_clean();
    header('Content-Length: 0'); header('Connection: close');
    flush();
}

// Every update is stored first, handled once, and wiped after success. If handling breaks,
// the owner gets the text (here on an exception, from remind.php after a crash).
function receive($u) {
    $f = null;
    if (isset($u['update_id'])) {
        $f = data_dir('seen') . '/' . (int)$u['update_id'];
        $h = @fopen($f, 'x');
        if (!$h) {
            if (is_file($f)) { http_response_code(200); return; } // a repeat of a known update
            logx('ERR cannot write to ' . DATA); http_response_code(500); return; // Telegram will retry
        }
        fwrite($h, json_encode($u, JSON_UNESCAPED_UNICODE)); fclose($h);
    }
    ack();
    $chat = $u['message']['chat']['id'] ?? $u['callback_query']['message']['chat']['id'] ?? 0;
    $lock = fopen(data_dir('locks') . '/' . (int)$chat, 'c'); // one chat = one update at a time
    if ($lock) flock($lock, LOCK_EX);
    try { handle($u); }
    catch (Throwable $e) { logx('ERR ' . $e->getMessage() . ' @' . $e->getLine()); rescue($u); }
    if ($f) file_put_contents($f, '');
    if ($lock) { flock($lock, LOCK_UN); fclose($lock); }
    outbox_flush(5, 60);
}

// The update could not be handled: pass its text to the owner.
function rescue($u) {
    $m = $u['message'] ?? null;
    $text = trim($m['text'] ?? ($m['contact']['phone_number'] ?? ''));
    if ($text !== '') notify_owner('⚠️ ' . t('owner_question') . ' #c' . (int)$m['chat']['id'] . ":\n\n" . h($text));
}

function logx($s) { @file_put_contents(DATA . '/bot.log', date('c') . ' ' . $s . "\n", FILE_APPEND); }

// UI text from content.php: t('key', ['name' => 'Ann']) replaces {name}
function t($key, $vars = []) {
    global $C;
    $s = $C['texts'][$key] ?? $key;
    foreach ($vars as $k => $v) $s = str_replace('{' . $k . '}', $v, $s);
    return $s;
}

function api($method, $params, $again = false) {
    global $CFG;
    $ch = curl_init(($CFG['api_base'] ?? 'https://api.telegram.org') . '/bot' . $CFG['bot_token'] . '/' . $method);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($params, JSON_UNESCAPED_UNICODE)]);
    $r = curl_exec($ch);
    if ($r === false) logx('TG curl ' . curl_error($ch));
    curl_close($ch);
    $j = json_decode((string)$r, true);
    $wait = (int)($j['parameters']['retry_after'] ?? 0);
    if ($wait > 0 && $wait <= 5 && !$again) { sleep($wait); return api($method, $params, true); }
    if (empty($j['ok'])) logx("TG $method fail: " . substr((string)$r, 0, 300));
    return $j;
}

function send($chat, $text, $kb = null, $extra = []) {
    $p = array_merge(['chat_id' => $chat, 'text' => $text, 'parse_mode' => 'HTML', 'disable_web_page_preview' => true], $extra);
    if ($kb !== null) $p['reply_markup'] = $kb;
    return api('sendMessage', $p);
}

function ikb($rows) { return ['inline_keyboard' => $rows]; }
function btn($t, $d) { return ['text' => $t, 'callback_data' => $d]; }
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function st_load($id) {
    $f = DATA . '/u_' . (int)$id . '.json';
    $s = is_file($f) ? json_decode(file_get_contents($f), true) : null;
    return is_array($s) ? $s : ['step' => '', 'lead' => [], 'hist' => [], 'ai_day' => '', 'ai_n' => 0, 'human' => false];
}
function st_save($id, $s) { $s['ts'] = time(); file_put_contents(DATA . '/u_' . (int)$id . '.json', json_encode($s, JSON_UNESCAPED_UNICODE), LOCK_EX); }

function owner_id() {
    global $CFG;
    if (!empty($CFG['owner_chat_id'])) return (int)$CFG['owner_chat_id'];
    $f = DATA . '/owner.json';
    return is_file($f) ? (int)json_decode(file_get_contents($f), true) : 0;
}

function who($from) {
    $n = str_replace('#', '', trim(($from['first_name'] ?? '') . ' ' . ($from['last_name'] ?? ''))); // no fake #c<chat>
    $u = !empty($from['username']) ? ' @' . $from['username'] : '';
    return h($n) . $u . ' <a href="tg://user?id=' . (int)$from['id'] . '">' . t('profile') . '</a>';
}

// Messages to the owner go through data/outbox: a file is removed only after Telegram accepts it.
// Leftovers are retried on the next updates and from remind.php, so nothing is lost.
function notify_owner($text) {
    $f = data_dir('outbox') . '/' . sprintf('%.4f', microtime(true)) . '_' . bin2hex(random_bytes(4)) . '.json';
    if (file_put_contents($f, json_encode(['text' => $text], JSON_UNESCAPED_UNICODE), LOCK_EX) === false) logx('ERR outbox write');
    return outbox_send($f, $text);
}

function outbox_send($f, $text) {
    $o = owner_id();
    if (!$o) return false;
    $h = @fopen($f, 'r');
    if ($h && !flock($h, LOCK_EX | LOCK_NB)) { fclose($h); return false; } // another process is sending it
    if (!is_file($f)) { if ($h) { flock($h, LOCK_UN); fclose($h); } return true; }
    $r = send($o, $text);
    $ok = !empty($r['ok']);
    if (!$ok && ($r['error_code'] ?? 0) == 400) { // too long or bad markup: send as plain text in parts
        $plain = html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8');
        $tag = preg_match('~#c\d+~', strtok($plain, "\n"), $m) ? $m[0] . "\n" : '';
        $ok = true;
        foreach (preg_split('~(?<=\G.{1800})~su', $plain, -1, PREG_SPLIT_NO_EMPTY) as $i => $part) {
            $r = api('sendMessage', ['chat_id' => $o, 'text' => ($i ? $tag : '') . $part, 'disable_web_page_preview' => true]);
            if (empty($r['ok'])) $ok = false;
        }
    }
    if ($ok) @unlink($f);
    if ($h) { flock($h, LOCK_UN); fclose($h); }
    return $ok;
}

function outbox_flush($max = 50, $min_age = 0) {
    $n = 0;
    foreach (glob(DATA . '/outbox/*.json') ?: [] as $f) {
        if ($max-- <= 0) break;
        if (time() - (int)@filemtime($f) < $min_age) continue;
        $j = json_decode((string)@file_get_contents($f), true);
        if (!isset($j['text'])) continue;
        if (outbox_send($f, $j['text'])) $n++; else break; // Telegram is down: try later
    }
    return $n;
}

// A cell that starts with = + - @ would run as a formula in Excel or Google Sheets.
function cell($v) { $v = (string)$v; return preg_match('~^\s*[=+\-@]~u', $v) ? "'" . $v : $v; }
function csv_add($name, $row) {
    $fh = fopen(DATA . '/' . $name, 'a');
    if (!$fh) { logx('ERR csv ' . $name); return; }
    flock($fh, LOCK_EX); fputcsv($fh, array_map('cell', $row), ';', '"', '\\'); flock($fh, LOCK_UN); fclose($fh);
}

// Optional: push each lead to a Google Sheet via an Apps Script web app (google-sheet.gs)
function sheet_push($row) {
    global $CFG;
    if (empty($CFG['sheet_url'])) return;
    $row = array_map('cell', $row);
    $row['secret'] = $CFG['sheet_secret'] ?? '';
    $ch = curl_init($CFG['sheet_url']);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_POSTREDIR => 3, CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($row, JSON_UNESCAPED_UNICODE)]);
    $r = curl_exec($ch);
    if ($r === false || strpos((string)$r, 'ok') === false) logx('SHEET fail: ' . curl_error($ch) . ' ' . substr((string)$r, 0, 200));
    curl_close($ch);
}

function all_users() {
    $ids = [];
    foreach (glob(DATA . '/u_*.json') as $f) if (preg_match('~u_(\d+)\.json$~', $f, $m)) $ids[] = (int)$m[1];
    return $ids;
}

function broadcast($text) {
    $ok = 0; $fail = 0;
    @set_time_limit(0); ignore_user_abort(true);
    foreach (all_users() as $id) {
        if ($id === owner_id()) continue;
        $s = st_load($id);
        if (!empty($s['unsub']) || !empty($s['blocked'])) continue;
        $r = send($id, $text, ikb([[btn(t('btn_lead'), 'lead:start')], [btn(t('btn_menu'), 'menu:main')]]));
        if (!empty($r['ok'])) $ok++; else { $fail++; if (($r['error_code'] ?? 0) == 403) { $s['blocked'] = 1; st_save($id, $s); } }
        usleep(60000); // stay under Telegram's ~30 msg/s limit
    }
    return [$ok, $fail];
}

// ---------------------------------------------------------------- menus
function main_menu() {
    global $C;
    $rows = [[btn(t('btn_services'), 'menu:services')], [btn(t('btn_lead'), 'lead:start')]];
    if (!empty($C['urgent'])) $rows[] = [btn($C['urgent']['button'], 'lead:urgent')];
    $rows[] = [btn(t('btn_faq'), 'menu:faq'), btn(t('btn_human'), 'menu:human')];
    return ikb($rows);
}

function show_start($chat, $from) {
    $name = h($from['first_name'] ?? '');
    send($chat, t('welcome', ['name' => $name ? ", $name" : '']) . "\n\n" . (ai_on() ? t('welcome_ai') : t('welcome_menu')), main_menu());
}

function show_services($chat) {
    global $C;
    $rows = [];
    foreach ($C['services'] as $k => $s) $rows[] = [btn($s['title'] . ' — ' . $s['price'], 'svc:' . $k)];
    $rows[] = [btn(t('btn_back_menu'), 'menu:main')];
    send($chat, t('services_title'), ikb($rows));
}

function show_service($chat, $k) {
    global $C, $CFG;
    if (!isset($C['services'][$k])) return show_services($chat);
    $s = $C['services'][$k];
    $more = !empty($s['url']) ? "\n\n" . t('more') . ' ' . $CFG['site'] . $s['url'] : '';
    send($chat, "<b>" . h($s['title']) . "</b>\n\n" . h($s['text']) . $more,
        ikb([[btn(t('btn_discuss'), 'lead:svc:' . $k)], [btn(t('btn_all_services'), 'menu:services'), btn(t('btn_menu'), 'menu:main')]]));
}

function show_faq($chat) {
    global $C;
    $rows = [];
    foreach ($C['faq'] as $i => $q) $rows[] = [btn($q[0], 'faq:' . $i)];
    $rows[] = [btn(t('btn_back_menu'), 'menu:main')];
    send($chat, t('faq_title'), ikb($rows));
}

// ---------------------------------------------------------------- consent, limits, data removal
// Personal data is taken only after the user agrees. Leave 'privacy_url' empty in config.php to switch this off.
function consent_ok($s) { global $CFG; return empty($CFG['privacy_url']) || !empty($s['consent']); }

// $next: what to continue with after "I agree": ['lead', service] | ['human'] | ['text', message]
function consent_ask($chat, &$s, $next) {
    global $CFG;
    $s['step'] = 'consent'; $s['next'] = $next; $s['reminded'] = false;
    return send($chat, t('consent_ask', ['url' => h($CFG['privacy_url'])]), ikb([[btn(t('btn_agree'), 'consent:yes')], [btn(t('btn_cancel'), 'menu:main')]]));
}

// true = go on. Over the limit the user is told once that the message was not accepted.
function rate_ok($chat, &$s) {
    global $CFG;
    $min = (int)(time() / 60);
    if (($s['rl'][0] ?? 0) !== $min) $s['rl'] = [$min, 0];
    $n = ++$s['rl'][1]; $max = $CFG['rate_per_minute'] ?? 20;
    if ($n === $max + 1) send($chat, t('too_many'));
    if ($n <= $max + 1) st_save($chat, $s);
    return $n <= $max;
}

// AI answers per day for the whole bot
function ai_budget() {
    global $CFG;
    $h = fopen(DATA . '/ai_day.json', 'c+'); if (!$h) return false;
    flock($h, LOCK_EX);
    $j = json_decode(stream_get_contents($h), true); $d = date('Y-m-d');
    $n = ($j[0] ?? '') === $d ? (int)$j[1] : 0;
    $ok = $n < ($CFG['ai_total_daily_limit'] ?? 300);
    if ($ok) { ftruncate($h, 0); rewind($h); fwrite($h, json_encode([$d, $n + 1])); }
    fflush($h); flock($h, LOCK_UN); fclose($h);
    return $ok;
}

// Keep only the rows of data/<name> for which $keep($row) is true
function csv_filter($name, $keep) {
    $h = @fopen(DATA . '/' . $name, 'r+'); if (!$h) return;
    flock($h, LOCK_EX); $rows = []; $cut = 0;
    while (($r = fgetcsv($h, 0, ';', '"', '\\')) !== false) { if ($keep($r)) $rows[] = $r; else $cut++; }
    if ($cut) { ftruncate($h, 0); rewind($h); foreach ($rows as $r) fputcsv($h, $r, ';', '"', '\\'); fflush($h); }
    flock($h, LOCK_UN); fclose($h);
}

function forget($chat) {
    foreach (['leads.csv', 'questions.csv', 'consents.csv'] as $f)
        csv_filter($f, function ($r) use ($chat) { return (string)($r[1] ?? '') !== (string)$chat; });
    @unlink(DATA . '/u_' . (int)$chat . '.json');
}

function forward_question($chat, &$s, $from, $text) {
    csv_add('questions.csv', [date('Y-m-d H:i'), $chat, $from['username'] ?? '', $text]);
    notify_owner(t('owner_question') . " #c" . (int)$chat . " " . who($from) . ":\n\n" . h($text) . "\n\n<i>" . t('owner_reply_hint') . "</i>");
    send($chat, t('question_forwarded'), $s['human'] ? null : main_menu());
}

function free_text($chat, &$s, $from, $text) {
    global $C, $CFG;
    if (!$s['human'] && ai_on()) {
        $today = date('Y-m-d');
        if ($s['ai_day'] !== $today) { $s['ai_day'] = $today; $s['ai_n'] = 0; }
        if ($s['ai_n'] < ($CFG['ai_daily_limit'] ?? 30) && ai_budget()) {
            $s['ai_n']++;
            api('sendChatAction', ['chat_id' => $chat, 'action' => 'typing']);
            $a = ai_reply($s, $text);
            if ($a) {
                $tag = $C['ai_lead_tag'] ?? '[LEAD]';
                $lead = mb_strpos($a, $tag) !== false;
                $a = trim(str_replace($tag, '', $a));
                $kb = $lead ? ikb([[btn(t('btn_lead'), 'lead:start')], [btn(t('btn_human'), 'menu:human')]])
                            : ikb([[btn(t('btn_services'), 'menu:services'), btn(t('btn_human'), 'menu:human')]]);
                $r = send($chat, h($a), $kb);
                if (!empty($r['ok'])) return;
            }
        }
    }
    forward_question($chat, $s, $from, $text);
}

function human_start($chat, &$s) {
    $s['human'] = true; $s['step'] = '';
    send($chat, t('human_prompt'), ikb([[btn(t('btn_back_menu'), 'menu:main')]]));
}

// ---------------------------------------------------------------- lead form
// Steps: service -> task -> budget -> timing -> contact. The "urgent" flow skips budget/timing.
function lead_start($chat, &$s, $svc = '') {
    global $C;
    if ($svc !== '' && $svc === ($C['urgent']['service'] ?? null)) $svc = 'urgent';
    if (!consent_ok($s)) return consent_ask($chat, $s, ['lead', $svc]);
    $s['lead'] = ['service' => $svc]; $s['human'] = false; $s['reminded'] = false;
    if ($svc === 'urgent') {
        $s['step'] = 'task';
        return send($chat, $C['urgent']['prompt'], ikb([[btn(t('btn_cancel'), 'menu:main')]]));
    }
    if ($svc === '') {
        $s['step'] = 'service';
        $rows = [];
        foreach ($C['services'] as $k => $v) $rows[] = [btn($v['title'], 'lsvc:' . $k)];
        $rows[] = [btn(t('btn_other'), 'lsvc:other')];
        return send($chat, t('lead_intro'), ikb($rows));
    }
    $s['step'] = 'task';
    send($chat, t('ask_task'), ikb([[btn(t('btn_cancel'), 'menu:main')]]));
}

function lead_resume($chat, &$s) {
    $st = $s['step'];
    if ($st === 'consent') return consent_ask($chat, $s, $s['next'] ?? ['lead', '']);
    if ($st === 'budget') return lead_ask_budget($chat, $s);
    if ($st === 'timing') return lead_ask_timing($chat, $s);
    if ($st === 'contact') return lead_ask_contact($chat, $s);
    if ($st === 'task') return send($chat, t('ask_task'));
    return lead_start($chat, $s, $s['lead']['service'] ?? '');
}

function lead_ask_budget($chat, &$s) {
    global $C;
    $s['step'] = 'budget';
    $rows = [];
    foreach ($C['budgets'] as $i => $b) $rows[] = [btn($b, 'bud:' . $i)];
    send($chat, t('ask_budget'), ikb($rows));
}

function lead_ask_timing($chat, &$s) {
    global $C;
    $s['step'] = 'timing';
    $rows = [];
    foreach ($C['timing'] as $i => $b) $rows[] = [btn($b, 'tim:' . $i)];
    send($chat, t('ask_timing'), ikb($rows));
}

function lead_ask_contact($chat, &$s) {
    $s['step'] = 'contact';
    send($chat, t('ask_contact'),
        ['keyboard' => [[['text' => t('btn_share_phone'), 'request_contact' => true]]], 'resize_keyboard' => true, 'one_time_keyboard' => true]);
}

function lead_finish($chat, &$s, $from) {
    global $C;
    $l = $s['lead'];
    $svc = $l['service'] === 'urgent' ? $C['urgent']['button']
         : (isset($C['services'][$l['service']]) ? $C['services'][$l['service']]['title'] : t('other'));
    $hot = ($l['service'] === 'urgent' || ($l['timing'] ?? '') === ($C['timing'][0] ?? '')) ? '🔥 ' : '';
    $row = [date('Y-m-d H:i'), $chat, $from['username'] ?? '', $svc, $l['task'] ?? '', $l['budget'] ?? '', $l['timing'] ?? '', $l['contact'] ?? ''];
    csv_add('leads.csv', $row); // the lead is on disk before anything is sent
    notify_owner($hot . t('owner_new_lead') . " #c" . (int)$chat . "\n\n" .
        t('f_service') . ": " . h($svc) . "\n" .
        t('f_task') . ": " . h($l['task'] ?? '') . "\n" .
        (isset($l['budget']) ? t('f_budget') . ": " . h($l['budget']) . "\n" : '') .
        (isset($l['timing']) ? t('f_timing') . ": " . h($l['timing']) . "\n" : '') .
        t('f_contact') . ": " . h($l['contact'] ?? '') . "\n" .
        t('f_client') . ": " . who($from) . "\n\n<i>" . t('owner_reply_hint') . "</i>");
    sheet_push(['date' => $row[0], 'chat_id' => $chat, 'username' => $row[2], 'name' => trim(($from['first_name'] ?? '') . ' ' . ($from['last_name'] ?? '')),
        'service' => $svc, 'task' => $row[4], 'budget' => $row[5], 'timing' => $row[6], 'contact' => $row[7], 'source' => $s['src'] ?? '']);
    $s['step'] = ''; $s['lead'] = [];
    send($chat, t('lead_done') . ($hot ? ' ' . t('lead_done_urgent') : ''), ['remove_keyboard' => true]);
    send($chat, t('after_lead'), main_menu());
}

// ---------------------------------------------------------------- AI
// Token usage log: data/usage.csv (date;time;model;prompt;completion;total)
function usage_log($model, $u) {
    csv_add('usage.csv', [date('Y-m-d'), date('H:i:s'), $model, (int)($u['prompt_tokens'] ?? 0), (int)($u['completion_tokens'] ?? 0), (int)($u['total_tokens'] ?? 0)]);
}

function usage_stats() {
    $f = DATA . '/usage.csv';
    $d = date('Y-m-d'); $m = date('Y-m'); $t = ['day' => [0, 0], 'month' => [0, 0], 'all' => [0, 0]];
    if (is_file($f)) foreach (file($f) as $line) {
        $r = str_getcsv(trim($line), ';', '"', '\\'); if (count($r) < 6) continue;
        $n = (int)$r[5];
        $t['all'][0]++; $t['all'][1] += $n;
        if (strpos($r[0], $m) === 0) { $t['month'][0]++; $t['month'][1] += $n; }
        if ($r[0] === $d) { $t['day'][0]++; $t['day'][1] += $n; }
    }
    return t('usage', ['d1' => $t['day'][0], 'd2' => $t['day'][1], 'm1' => $t['month'][0], 'm2' => $t['month'][1], 'a1' => $t['all'][0], 'a2' => $t['all'][1]]);
}

function ai_on() {
    global $CFG;
    if (($CFG['ai_provider'] ?? '') === 'gigachat') return !empty($CFG['gigachat_key']);
    return !empty($CFG['ai_url']) && !empty($CFG['ai_key']) && !empty($CFG['ai_model']);
}

function ai_curl_tls($ch) {
    global $CFG;
    if (!empty($CFG['ai_cafile'])) curl_setopt($ch, CURLOPT_CAINFO, $CFG['ai_cafile']);
}

// GigaChat (Sber): the access token lives 30 minutes, cached in data/gc_token.json
function gigachat_token() {
    global $CFG;
    $f = DATA . '/gc_token.json';
    $t = is_file($f) ? json_decode(file_get_contents($f), true) : null;
    if ($t && ($t['expires_at'] / 1000) > time() + 60) return $t['access_token'];
    $uuid = sprintf('%04x%04x-%04x-4%03x-%04x-%04x%04x%04x', mt_rand(0, 65535), mt_rand(0, 65535), mt_rand(0, 65535), mt_rand(0, 4095), mt_rand(32768, 49151), mt_rand(0, 65535), mt_rand(0, 65535), mt_rand(0, 65535));
    $ch = curl_init($CFG['gigachat_oauth_url'] ?? 'https://ngw.devices.sberbank.ru:9443/api/v2/oauth');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json', 'RqUID: ' . $uuid, 'Authorization: Basic ' . $CFG['gigachat_key']],
        CURLOPT_POSTFIELDS => 'scope=' . ($CFG['gigachat_scope'] ?? 'GIGACHAT_API_PERS')]);
    ai_curl_tls($ch);
    $r = curl_exec($ch);
    if ($r === false) logx('GC oauth curl ' . curl_error($ch));
    curl_close($ch);
    $j = json_decode($r, true);
    if (empty($j['access_token'])) { logx('GC oauth fail: ' . substr((string)$r, 0, 300)); return null; }
    file_put_contents($f, json_encode($j), LOCK_EX);
    return $j['access_token'];
}

// System prompt = your instructions from content.php + the service list + FAQ
function ai_system() {
    global $C;
    $t = $C['ai_prompt'] . "\n\n" . t('ai_services') . ":\n";
    foreach ($C['services'] as $s) $t .= "- " . $s['title'] . " (" . $s['price'] . "): " . str_replace("\n", ' ', $s['text']) . "\n";
    $t .= "\nFAQ:\n";
    foreach ($C['faq'] as $q) $t .= "- " . $q[0] . " " . $q[1] . "\n";
    return $t;
}

function ai_reply(&$s, $text) {
    global $CFG;
    $msgs = [['role' => 'system', 'content' => ai_system()]];
    foreach (array_slice($s['hist'], -10) as $m) $msgs[] = $m;
    $msgs[] = ['role' => 'user', 'content' => mb_substr($text, 0, 1500)];
    if (($CFG['ai_provider'] ?? '') === 'gigachat') {
        $tok = gigachat_token();
        if (!$tok) return null;
        $url = rtrim($CFG['gigachat_api_base'] ?? 'https://api.giga.chat/v1', '/') . '/chat/completions';
        $auth = 'Authorization: Bearer ' . $tok;
        $model = $CFG['ai_model'] ?: 'GigaChat-2';
    } else {
        $url = $CFG['ai_url']; $model = $CFG['ai_model'];
        $auth = ($CFG['ai_key_header'] ?? 'Authorization') . ': ' . ($CFG['ai_key_prefix'] ?? 'Bearer ') . $CFG['ai_key'];
    }
    $body = json_encode(['model' => $model, 'messages' => $msgs, 'temperature' => 0.3, 'max_tokens' => 500], JSON_UNESCAPED_UNICODE);
    for ($try = 0; $try < 3; $try++) { // retry twice on 429 (rate limit)
        if ($try > 0) sleep($try * 2);
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', $auth],
            CURLOPT_POSTFIELDS => $body]);
        ai_curl_tls($ch);
        $r = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($r === false) logx('AI curl ' . curl_error($ch));
        curl_close($ch);
        if ($code !== 429) break;
        logx('AI 429, try ' . ($try + 1));
    }
    $j = json_decode($r, true);
    $a = $j['choices'][0]['message']['content'] ?? null;
    if (!$a) { logx('AI fail: ' . substr((string)$r, 0, 300)); return null; }
    usage_log($j['model'] ?? $model, $j['usage'] ?? []);
    $s['hist'][] = ['role' => 'user', 'content' => mb_substr($text, 0, 1500)];
    $s['hist'][] = ['role' => 'assistant', 'content' => $a];
    $s['hist'] = array_slice($s['hist'], -10);
    return $a;
}

// ---------------------------------------------------------------- main
function handle($u) {
    global $C, $CFG;

    if (isset($u['callback_query'])) {
        $q = $u['callback_query']; $chat = $q['message']['chat']['id']; $d = $q['data']; $from = $q['from'];
        api('answerCallbackQuery', ['callback_query_id' => $q['id']]);
        if (($d === 'bc:yes' || $d === 'bc:no') && (int)$chat === owner_id()) {
            $f = DATA . '/bc.json'; $t = is_file($f) ? json_decode(file_get_contents($f), true) : '';
            @unlink($f);
            if ($d === 'bc:no' || !$t) return send($chat, t('bc_cancelled'));
            send($chat, t('bc_sending'));
            list($ok, $fail) = broadcast($t);
            return send($chat, t('bc_done', ['ok' => $ok, 'fail' => $fail]));
        }
        $s = st_load($chat);
        if ((int)$chat !== owner_id() && !rate_ok($chat, $s)) return;
        if ($d === 'consent:yes') {
            if ($s['step'] !== 'consent') return;
            $s['consent'] = date('c'); $next = $s['next'] ?? ['lead', '']; $s['step'] = ''; unset($s['next']);
            csv_add('consents.csv', [$s['consent'], $chat, $CFG['privacy_url'] ?? '']);
            if ($next[0] === 'human') human_start($chat, $s);
            elseif ($next[0] === 'text') free_text($chat, $s, $from, $next[1]);
            else lead_start($chat, $s, $next[1] ?? '');
            return st_save($chat, $s);
        }
        if ($d === 'del:yes') {
            forget($chat);
            notify_owner(t('owner_forget') . ' #c' . (int)$chat);
            return send($chat, t('forget_done'));
        }
        if ($d === 'menu:main')      { $s['step'] = ''; $s['human'] = false; unset($s['next']); send($chat, t('main_menu'), main_menu()); }
        elseif ($d === 'menu:services') show_services($chat);
        elseif ($d === 'menu:faq')   show_faq($chat);
        elseif ($d === 'menu:human') { if (consent_ok($s)) human_start($chat, $s); else consent_ask($chat, $s, ['human']); }
        elseif (strpos($d, 'svc:') === 0) show_service($chat, substr($d, 4));
        elseif (strpos($d, 'faq:') === 0) {
            $f = $C['faq'][(int)substr($d, 4)] ?? null;
            if ($f) send($chat, "<b>" . h($f[0]) . "</b>\n" . h($f[1]), ikb([[btn(t('btn_lead'), 'lead:start')], [btn(t('btn_back_faq'), 'menu:faq')]]));
        }
        elseif ($d === 'lead:start') lead_start($chat, $s);
        elseif ($d === 'lead:resume') lead_resume($chat, $s);
        elseif (($d === 'lead:urgent' || $d === 'lead:hack') && !empty($C['urgent'])) lead_start($chat, $s, 'urgent');
        elseif (strpos($d, 'lead:svc:') === 0) lead_start($chat, $s, substr($d, 9));
        elseif (strpos($d, 'lsvc:') === 0 && $s['step'] === 'service') {
            $k = substr($d, 5);
            if ($k === ($C['urgent']['service'] ?? null)) lead_start($chat, $s, 'urgent');
            else { $s['lead']['service'] = $k; $s['step'] = 'task'; send($chat, t('ask_task')); }
        }
        elseif (strpos($d, 'bud:') === 0 && $s['step'] === 'budget') { $s['lead']['budget'] = $C['budgets'][(int)substr($d, 4)] ?? ''; lead_ask_timing($chat, $s); }
        elseif (strpos($d, 'tim:') === 0 && $s['step'] === 'timing') { $s['lead']['timing'] = $C['timing'][(int)substr($d, 4)] ?? ''; lead_ask_contact($chat, $s); }
        st_save($chat, $s);
        return;
    }

    $m = $u['message'] ?? null;
    if (!$m || ($m['chat']['type'] ?? '') !== 'private') return;
    $chat = $m['chat']['id']; $from = $m['from']; $text = trim($m['text'] ?? '');

    // --- owner
    if (preg_match('~^/owner\s+(\S+)~', $text, $mm)) {
        // Works only until an owner is set. To change the owner later, edit owner_chat_id in config.php.
        if (!owner_id() && hash_equals((string)$CFG['webhook_secret'], $mm[1])) { file_put_contents(DATA . '/owner.json', json_encode((int)$chat)); send($chat, t('owner_set')); }
        return;
    }
    if ((int)$chat === owner_id()) {
        // Owner replies to a lead/question message -> the reply goes to that client
        if (isset($m['reply_to_message']) && preg_match('~^[^\n]*#c(\d+)~', $m['reply_to_message']['text'] ?? '', $mm)) {
            if ($text === '') return send($chat, t('owner_text_only'));
            $r = send((int)$mm[1], t('reply_prefix') . "\n" . h($text));
            send($chat, !empty($r['ok']) ? t('owner_sent') : t('owner_send_fail'));
            return;
        }
        if (preg_match('~^/broadcast\s+(.+)~s', $text, $mm)) {
            file_put_contents(DATA . '/bc.json', json_encode($mm[1], JSON_UNESCAPED_UNICODE));
            $n = 0; foreach (all_users() as $id) { $x = st_load($id); if ($id !== (int)$chat && empty($x['unsub']) && empty($x['blocked'])) $n++; }
            return send($chat, t('bc_preview', ['n' => $n]) . "\n\n" . $mm[1], ikb([[btn(t('btn_send'), 'bc:yes'), btn(t('btn_cancel'), 'bc:no')]]));
        }
        if ($text === '/tokens') return send($chat, usage_stats());
        if ($text === '/help') return send($chat, t('owner_help'));
        if ($text === '/stats') {
            $n = is_file(DATA . '/leads.csv') ? count(file(DATA . '/leads.csv')) : 0;
            $u = 0; $act = 0; $bl = 0;
            foreach (all_users() as $id) { $x = st_load($id); $u++; if (!empty($x['blocked']) || !empty($x['unsub'])) $bl++; if (!empty($x['step'])) $act++; }
            return send($chat, t('stats', ['u' => $u, 'bl' => $bl, 'n' => $n, 'act' => $act]) . "\n\n" . usage_stats());
        }
        // otherwise the owner uses the bot as a client (handy for testing)
    }

    $s = st_load($chat);
    if ((int)$chat !== owner_id() && !rate_ok($chat, $s)) return;

    if ($text === '/start' || strpos($text, '/start ') === 0 || $text === '/menu') {
        $s['step'] = ''; $s['human'] = false; unset($s['next']); st_save($chat, $s);
        if ($text !== '/menu' && empty($s['seen'])) {
            // deep link t.me/<bot>?start=site -> source "site"
            $s['seen'] = 1; $s['src'] = str_replace('#', '', mb_substr($text, 7, 64)); st_save($chat, $s);
            notify_owner(t('owner_new_visitor') . ' ' . (consent_ok($s) ? who($from) : '') . ($s['src'] !== '' ? "\n" . t('f_source') . ': ' . h($s['src']) : '')); // no name before consent
        }
        return show_start($chat, $from);
    }
    if ($text === '/price') return show_services($chat);
    if ($text === '/stop') { $s['unsub'] = 1; st_save($chat, $s); return send($chat, t('unsubscribed')); }
    if ($text === '/subscribe') { $s['unsub'] = 0; st_save($chat, $s); return send($chat, t('subscribed')); }
    if ($text === '/privacy') return send($chat, t('privacy', ['url' => h($CFG['privacy_url'] ?? '')]));
    if ($text === '/delete') return send($chat, t('forget_ask'), ikb([[btn(t('btn_forget'), 'del:yes')], [btn(t('btn_cancel'), 'menu:main')]]));
    if ($text === '/lead' || $text === '/diag') { lead_start($chat, $s); return st_save($chat, $s); }

    // --- lead form steps
    if ($s['step'] === 'task' && $text !== '') {
        $s['lead']['task'] = mb_substr($text, 0, 1500);
        if ($s['lead']['service'] === 'urgent') { $s['lead']['timing'] = $C['timing'][0] ?? ''; lead_ask_contact($chat, $s); }
        else lead_ask_budget($chat, $s);
        return st_save($chat, $s);
    }
    if ($s['step'] === 'contact' && (isset($m['contact']) || $text !== '')) {
        $s['lead']['contact'] = isset($m['contact']) ? '+' . ltrim($m['contact']['phone_number'], '+') : mb_substr($text, 0, 200);
        lead_finish($chat, $s, $from);
        return st_save($chat, $s);
    }
    if (in_array($s['step'], ['service', 'budget', 'timing'])) { send($chat, t('use_buttons')); return; }
    if ($text === '') { send($chat, t('text_only'), main_menu()); return; }
    if (!consent_ok($s)) { // keep every message typed before the user agrees
        $prev = ($s['step'] === 'consent' && ($s['next'][0] ?? '') === 'text') ? $s['next'][1] . "\n" : '';
        consent_ask($chat, $s, ['text', mb_substr($prev . $text, 0, 6000)]);
        return st_save($chat, $s);
    }

    // --- free text: AI consultant, or forward to the owner
    free_text($chat, $s, $from, $text);
    st_save($chat, $s);
}

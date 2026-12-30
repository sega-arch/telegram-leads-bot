<?php
// Cron every 10-30 min: php remind.php
// 1) delivers messages the owner has not received yet, 2) reminds about unfinished requests,
// 3) removes old data, 4) checks the site and the webhook.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('NO_HANDLE', 1);
require __DIR__ . '/index.php';
$now = time(); $n = 0;

// Updates whose processing was cut off (server restart, timeout)
foreach (glob(DATA . '/seen/*') ?: [] as $f) {
    $age = $now - filemtime($f);
    if ($age > 600 && filesize($f) > 0) { rescue(json_decode(file_get_contents($f), true) ?: []); file_put_contents($f, ''); }
    elseif ($age > 3 * 86400) @unlink($f);
}
$sent = outbox_flush(200);

foreach (all_users() as $id) {
    $lock = fopen(data_dir('locks') . '/' . $id, 'c'); flock($lock, LOCK_EX);
    $s = st_load($id); $ts = $s['ts'] ?? $now; $age = $now - $ts; $change = false;
    if (!empty($s['step']) && empty($s['reminded']) && empty($s['blocked']) && $age >= 3600 && $age <= 86400) {
        $urgent = in_array('urgent', [$s['lead']['service'] ?? '', $s['next'][1] ?? ''], true);
        $r = send($id, t($urgent ? 'remind_urgent' : 'remind'),
            ikb([[btn(t('btn_continue'), 'lead:resume')], [btn(t('btn_human'), 'menu:human')]]));
        if (!empty($r['ok'])) $n++; elseif (($r['error_code'] ?? 0) == 403) $s['blocked'] = 1;
        $s['reminded'] = $change = true;
    }
    if ($age > ($CFG['keep_dialog_days'] ?? 90) * 86400 && (!empty($s['hist']) || !empty($s['lead']) || !empty($s['next']))) {
        $s['hist'] = []; $s['lead'] = []; $s['step'] = ''; unset($s['next']); $change = true;
    }
    if ($age > ($CFG['keep_leads_days'] ?? 365) * 86400) @unlink(DATA . '/u_' . $id . '.json');
    elseif ($change) { $s['ts'] = $ts; file_put_contents(DATA . '/u_' . $id . '.json', json_encode($s, JSON_UNESCAPED_UNICODE), LOCK_EX); }
    flock($lock, LOCK_UN); fclose($lock);
}

$edge = $now - ($CFG['keep_leads_days'] ?? 365) * 86400;
foreach (['leads.csv', 'questions.csv'] as $f) csv_filter($f, function ($r) use ($edge) { $t = strtotime($r[0] ?? ''); return !$t || $t > $edge; });
// Old files of a neighbour bot (WhatsApp) with the same layout
$x = $CFG['extra_data_dir'] ?? '';
if ($x !== '') {
    foreach (glob("$x/seen/*") ?: [] as $f) {
        $age = $now - filemtime($f);
        if ($age > 600 && filesize($f) > 0) { // processing was cut off
            $m = json_decode(file_get_contents($f), true);
            notify_owner("⚠️ WhatsApp +" . h($m['from'] ?? '') . "\n\n" . h($m['text']['body'] ?? ($m['type'] ?? '')));
            file_put_contents($f, '');
        } elseif ($age > 8 * 86400) @unlink($f); // Meta repeats for up to 7 days
    }
    foreach (glob("$x/u_*.json") ?: [] as $f) if ($now - filemtime($f) > ($CFG['keep_dialog_days'] ?? 90) * 86400) @unlink($f);
}
// A site form log with one JSON object per line and the time in "t"
$log = $CFG['form_log'] ?? '';
if ($log !== '' && is_file($log)) {
    $h = fopen($log, 'r+'); flock($h, LOCK_EX); $all = explode("\n", rtrim(stream_get_contents($h), "\n"));
    $keep = array_filter($all, function ($l) use ($edge) { $j = json_decode($l, true); $t = strtotime($j['t'] ?? ''); return !$t || $t > $edge; });
    if (count($keep) < count($all)) { ftruncate($h, 0); rewind($h); fwrite($h, $keep ? implode("\n", $keep) . "\n" : ''); fflush($h); }
    flock($h, LOCK_UN); fclose($h);
}
if (@filesize(DATA . '/bot.log') > 1048576) file_put_contents(DATA . '/bot.log', implode('', array_slice(file(DATA . '/bot.log'), -1000)), LOCK_EX);

// Health: a problem is reported when it is seen twice in a row, then once a day
$bad = [];
foreach ($CFG['health_urls'] ?? [] as $url => $want) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20]);
    curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($code !== (int)$want) $bad[] = "$url: $code";
}
$hf = DATA . '/health.json'; $st = is_file($hf) ? json_decode(file_get_contents($hf), true) : [];
$st['n'] = $bad ? ($st['n'] ?? 0) + 1 : 0;
if ($st['n'] >= 2 && ($st['told'] ?? '') !== date('Y-m-d')) { $st['told'] = date('Y-m-d'); notify_owner(t('site_down') . "\n" . h(implode("\n", $bad))); }
file_put_contents($hf, json_encode($st), LOCK_EX);
if (stream_isatty(STDOUT)) echo date('c') . " delivered: $sent, reminded: $n, failed checks: " . count($bad) . "\n";

<?php
// Cron every 15–30 min: php remind.php
// Reminds users who started a request and abandoned it (once, after 1 hour, not later than 24 hours).
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('NO_HANDLE', 1);
require __DIR__ . '/index.php';
$now = time(); $n = 0;
foreach (all_users() as $id) {
    $s = st_load($id);
    if (empty($s['step']) || !empty($s['reminded']) || !empty($s['blocked']) || empty($s['ts'])) continue;
    $age = $now - $s['ts'];
    if ($age < 3600 || $age > 86400) continue;
    $urgent = ($s['lead']['service'] ?? '') === 'urgent';
    $r = send($id, t($urgent ? 'remind_urgent' : 'remind'),
        ikb([[btn(t('btn_continue'), 'lead:resume')], [btn(t('btn_human'), 'menu:human')]]));
    if (!empty($r['ok'])) $n++; elseif (($r['error_code'] ?? 0) == 403) $s['blocked'] = 1;
    $ts = $s['ts']; $s['reminded'] = true;
    file_put_contents(DATA . '/u_' . $id . '.json', json_encode($s + ['ts' => $ts], JSON_UNESCAPED_UNICODE), LOCK_EX); // keep the original ts
}
echo date('c') . " reminded: $n\n";

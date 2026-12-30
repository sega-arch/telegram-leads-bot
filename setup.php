<?php
// Run once over SSH: php setup.php https://example.com/tgbot/index.php
// Sets the webhook (with the secret header) and the bot command menu.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$CFG = require __DIR__ . '/config.php';
$url = $argv[1] ?? exit("Usage: php setup.php https://site/path/index.php\n");
function call($m, $p) { global $CFG;
  $ch = curl_init("https://api.telegram.org/bot{$CFG['bot_token']}/$m");
  curl_setopt_array($ch, [CURLOPT_POST=>1, CURLOPT_RETURNTRANSFER=>1, CURLOPT_HTTPHEADER=>['Content-Type: application/json'], CURLOPT_POSTFIELDS=>json_encode($p, JSON_UNESCAPED_UNICODE)]);
  $r = curl_exec($ch) ?: curl_error($ch); echo "$m: $r\n"; }
call('setWebhook', ['url'=>$url, 'secret_token'=>$CFG['webhook_secret'], 'allowed_updates'=>['message','callback_query']]);
call('setMyCommands', ['commands'=>[
  ['command'=>'start','description'=>'Main menu'],
  ['command'=>'price','description'=>'Services and prices'],
  ['command'=>'lead','description'=>'Leave a request'],
  ['command'=>'privacy','description'=>'Privacy policy'],
  ['command'=>'delete','description'=>'Delete my data'],
]]);
call('getWebhookInfo', []);
// Bot description is set in @BotFather (/setdescription, /setabouttext) or via setMyDescription.

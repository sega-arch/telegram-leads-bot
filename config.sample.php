<?php
// Copy to config.php and fill in. Never commit config.php.
return [
    'bot_token'      => '123456:ABC...',            // from @BotFather
    'webhook_secret' => 'make-up-a-long-random-string', // A-Z a-z 0-9 _ - , 16+ chars
    'owner_chat_id'  => 0,                          // your Telegram id; or send /owner <webhook_secret> once
    'site'           => 'https://example.com',      // service links = site + service url
    'content_file'   => 'content.php',              // or 'examples/content.ru.php'
    'timezone'       => 'UTC',

    // Data outside the public web root is safer, e.g. '/home/user/private/tgbot-data'. Default: ./data
    // 'data_dir'    => '/home/user/private/tgbot-data',

    // Consent before collecting personal data. Empty = off.
    'privacy_url'     => '',             // e.g. https://example.com/privacy-policy/
    'rate_per_minute' => 20,             // messages accepted per user per minute
    'keep_dialog_days' => 90,            // remind.php removes the chat history after this many days of silence
    'keep_leads_days'  => 365,           // ... and leads and questions after this many days
    'health_urls'      => [],            // e.g. ['https://example.com/' => 200]; remind.php reports a failure to the owner

    // Optional: Google Sheet of leads (web app from google-sheet.gs). Empty = off.
    'sheet_url'    => '',
    'sheet_secret' => '',

    // Optional AI consultant. Empty keys = off (free-text questions go to the owner).
    // ai_provider = 'openai' (any OpenAI-compatible Chat Completions API) or 'gigachat'.
    'ai_provider'    => 'openai',
    'ai_daily_limit' => 30,              // AI answers per user per day
    'ai_total_daily_limit' => 300,       // AI answers per day for all users
    // OpenAI-compatible examples:
    //   OpenAI:     url https://api.openai.com/v1/chat/completions, model gpt-4o-mini
    //   OpenRouter: url https://openrouter.ai/api/v1/chat/completions, model e.g. openai/gpt-4o-mini
    //   YandexGPT:  url https://llm.api.cloud.yandex.net/v1/chat/completions, model gpt://<folder_id>/yandexgpt/latest,
    //               ai_key_header 'Authorization', ai_key_prefix 'Api-Key '
    'ai_url'   => '',
    'ai_key'   => '',
    'ai_model' => '',
    'ai_key_header' => 'Authorization',
    'ai_key_prefix' => 'Bearer ',
    // GigaChat (Sber):
    'gigachat_key'      => '',                    // Authorization key from GigaChat Studio (base64)
    'gigachat_scope'    => 'GIGACHAT_API_PERS',   // PERS / B2B / CORP
    'gigachat_api_base' => 'https://api.giga.chat/v1',
    'ai_cafile'         => '',                    // e.g. __DIR__ . '/data/russian_trusted_root_ca.pem' for GigaChat
];

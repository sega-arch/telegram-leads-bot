# Telegram Leads Bot (PHP)

A Telegram sales bot for small businesses and studios that runs on ordinary shared hosting. It's one PHP file with no framework and no database, and you can set it up in 10 minutes.

It shows your services and prices, answers FAQs, walks a visitor through a short request form, and sends every lead to your own Telegram. To answer the client, you reply to the bot's message. An optional AI consultant answers free-text questions based on your price list. It works with any OpenAI-compatible API (OpenAI, OpenRouter, YandexGPT and others) or with GigaChat.

Built and used in production by **[IT Aibolit](https://itaibolit.ru/en/)**, a small studio that makes websites, chatbots and AI integrations. You can see the live bot at [@itaibolit_ru_bot](https://t.me/itaibolit_ru_bot) (Russian).

[Русская версия ниже](#по-русски)

## Features

- **Menu**: services with prices, FAQ, "talk to a person", and an optional urgent button (e.g. "My website is down!") with a 2-step form.
- **Lead form**: service, task, budget, timing, then contact (with a "share my phone" button). Urgent leads are marked 🔥.
- **Inbox in Telegram**: leads and questions go to the owner. The owner replies to the bot's message and the answer is delivered to the client.
- **AI consultant (optional)**: it answers from your services and FAQ and never invents prices. When the client is ready, it shows the request button. There's a daily limit per user and a token usage log (`/tokens`).
- **Google Sheets (optional)**: every lead is appended to a sheet with a Status column, so you get a simple CRM.
- **Follow-ups**: anyone who abandons the form gets one reminder after 1 hour, sent by cron with `remind.php`.
- **Broadcasts**: `/broadcast text` shows a preview, then sends after you confirm. Users can `/stop` or `/subscribe`.
- **Source tracking**: deep links like `t.me/your_bot?start=site` show where a visitor came from.
- **Secure webhook**: it checks Telegram's secret header, and `.htaccess` closes the data and config files.
- **All texts in one file**: `content.php` holds the English example. `examples/content.ru.php` holds the full Russian content of the live bot.

## Requirements

PHP 7.4+ (tested on 8.4) with `curl` and `mbstring`, HTTPS on your domain, and Apache with `.htaccess`. On nginx you need to deny access to `data/` and `config.php` yourself. A database is not needed: state is stored in JSON files in `data/`.

## Setup

1. Create a bot with [@BotFather](https://t.me/BotFather) and copy its token.
2. Upload the folder to your hosting, for example `public_html/tgbot/`. Make `data/` writable.
3. `cp config.sample.php config.php`, then fill in `bot_token`, `webhook_secret` and `site`.
4. Over SSH: `php setup.php https://example.com/tgbot/index.php`. This sets the webhook and the command menu.
5. In Telegram, send your bot `/owner <webhook_secret>`. You'll now receive leads.
6. Cron every 30 minutes: `php /path/to/tgbot/remind.php`.
7. Check that `https://example.com/tgbot/config.php` and `/tgbot/data/leads.csv` return 403.
8. Optional: AI keys in `config.php`, and a Google Sheet via `google-sheet.gs` (instructions inside the file).

Edit `content.php` to change services, prices, FAQ, button labels and the AI instructions.

## Owner commands

`/stats` shows users, leads and unfinished forms. `/tokens` shows AI token usage. `/broadcast text` sends a message to all subscribers. `/help` lists the commands.

## Need a custom bot?

We build bots for Telegram, WhatsApp and websites, with CRM, payments and AI on your own data. See [IT Aibolit](https://itaibolit.ru/en/) or write to [@itaibolit_ru_bot](https://t.me/itaibolit_ru_bot).

## License

MIT, © 2026 [IT Aibolit](https://itaibolit.ru/en/).

---

## По-русски

Telegram-бот продаж для малого бизнеса на обычном PHP-хостинге: один файл, без фреймворков и базы данных. Он показывает услуги и цены, отвечает на частые вопросы, собирает заявку (услуга, задача, бюджет, сроки, контакт) и присылает её владельцу в Telegram. Владелец отвечает клиенту reply-ем на сообщение бота. ИИ-консультант (GigaChat, YandexGPT или любой OpenAI-совместимый API) отвечает по вашему прайсу. Есть Google Таблица заявок, напоминания тем, кто бросил анкету, и рассылки.

Полный русский контент живого бота [IT Айболит](https://itaibolit.ru) лежит в `examples/content.ru.php`. Чтобы включить его, укажите в `config.php` строку `'content_file' => 'examples/content.ru.php'`. Установка описана выше в разделе Setup, шаги те же.

Нужен бот под ваш бизнес? Сделаем: [itaibolit.ru](https://itaibolit.ru/telegram-boty/).

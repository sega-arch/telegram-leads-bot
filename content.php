<?php
// Everything the bot says lives here. Edit services, prices, FAQ and UI texts.
// A complete Russian version (the live bot of IT Aibolit) is in examples/content.ru.php.
return [
  'services' => [
    'web' => ['title' => '🌐 Websites', 'price' => 'from $350',
      'text' => "Websites for small businesses, turnkey.\n• Landing page — from $350, 1–2 weeks\n• Website up to 15 pages with a blog — from $900, 3–6 weeks\nBasic SEO included. Code, domain and accounts are yours.",
      'url' => '/websites/'],
    'bot' => ['title' => '🤖 Chatbots', 'price' => 'from $200',
      'text' => "Bots for Telegram, WhatsApp and your website: take orders and bookings, answer FAQs 24/7, send leads to your CRM.",
      'url' => '/chatbots/'],
    'ai' => ['title' => '🧠 AI integration', 'price' => 'after a free review',
      'text' => "AI assistants that answer customers from your knowledge base, process documents and automate routine work.",
      'url' => '/ai/'],
  ],

  // Optional "urgent" button with a short form (task -> contact). Remove the block to hide it.
  'urgent' => [
    'button' => '🚑 My website is down!',
    'prompt' => "🚑 We'll help fast.\n\nSend the <b>website address</b> and what happened (malware, redirects, hosting block, admin panel not opening, etc.).",
  ],

  'faq' => [
    ['How much does it cost?', "Websites from \$350, chatbots from \$200. We send an exact quote within 24 hours after a free review."],
    ['How long does it take?', "Landing page 1–2 weeks, website 3–6 weeks, bot from a few days to 4 weeks."],
    ['Is there a warranty?', "Yes, 6 months on everything we build: bugs are fixed for free."],
  ],
  'budgets' => ['under $500', '$500–1,500', '$1,500–5,000', 'over $5,000', 'Not sure yet'],
  'timing'  => ['ASAP', 'Within a month', '1–3 months', 'Just exploring'], // the first item marks a lead as urgent 🔥

  // AI consultant instructions (used only if an AI key is set in config.php)
  'ai_prompt' => "You are a polite consultant of a small web studio. Answer briefly (up to 600 characters), no markdown, in the customer's language. " .
    "Your goal is to help the customer pick a service and lead them to a free review request. " .
    "Never invent prices or deadlines: use only the ones below and promise an exact quote after the review. " .
    "Do not discuss topics unrelated to the studio's services. If the question is complex or the customer asks for a person, suggest contacting a manager. " .
    "When the customer is ready to discuss a project or asks for an exact price, append the tag [LEAD] to the end of your answer.",
  'ai_lead_tag' => '[LEAD]',

  'texts' => [
    'welcome' => "Hi{name}! 👋\n\nI'm the bot of <b>Your Studio</b>. We build websites and chatbots and integrate AI.\n\n✅ Free review\n✅ Quote within 24 hours\n✅ 6-month warranty",
    'welcome_ai' => "Ask a question in your own words or pick a menu item:",
    'welcome_menu' => "What are you interested in?",
    'main_menu' => "Main menu:",
    'btn_services' => '📋 Services and prices',
    'btn_lead' => '🩺 Free review',
    'btn_faq' => '❓ FAQ',
    'btn_human' => '👤 Talk to a person',
    'btn_menu' => 'Menu',
    'btn_back_menu' => '⬅️ Menu',
    'btn_back_faq' => '⬅️ Questions',
    'btn_all_services' => '⬅️ All services',
    'btn_discuss' => '🩺 Discuss my project for free',
    'btn_cancel' => 'Cancel',
    'btn_other' => 'Other / not sure',
    'btn_share_phone' => '📱 Share my phone number',
    'btn_send' => '✅ Send',
    'services_title' => "<b>Our services</b>\nTap to learn more:",
    'faq_title' => "<b>Frequently asked questions</b>",
    'more' => 'More:',
    'other' => 'Other',
    'lead_intro' => "🩺 <b>Free review</b>\nAnswer a few short questions and we'll send a quote within 24 hours.\n\nWhat do you need?",
    'ask_task' => "Describe the task in a couple of sentences: what is your business and what should be the result? If you have a website, send the link.",
    'ask_budget' => "What budget do you have in mind?",
    'ask_timing' => "When do you need it launched?",
    'ask_contact' => "Last step: how can we reach you? Tap the button below to share your number, or type a phone, email or other contact.",
    'lead_done' => "✅ Thank you! Request received. We'll contact you shortly and send a quote within 24 hours.",
    'lead_done_urgent' => "Marked as urgent.",
    'after_lead' => "While you wait, you can browse our services or ask a question.",
    'consent_ask' => "Before we continue: I'll store your name, contact and messages to answer your request. They are processed through Telegram, and an AI service may be used for automatic answers.\n\nDo you agree under the <a href=\"{url}\">privacy policy</a>?",
    'btn_agree' => '✅ I agree',
    'privacy' => "Privacy policy: {url}\nTo delete your data: /delete",
    'forget_ask' => "Delete everything this bot stores about you: requests, questions and the chat history?",
    'btn_forget' => '🗑 Delete my data',
    'forget_done' => "Done, your data is deleted from the bot. To start again: /start",
    'too_many' => "Too many messages in a row: I'm not accepting new ones for a minute. Please wait and send your message again.",
    'human_prompt' => "Send your question in one message. I'll pass it to a specialist, who will reply right here.",
    'question_forwarded' => "Thanks! Your question has been passed to a specialist, who will reply here shortly.",
    'use_buttons' => "Please choose an option with the buttons above 👆 or tap /menu to exit.",
    'text_only' => "I only understand text. Type a question or pick a menu item.",
    'unsubscribed' => "You've unsubscribed from news. To come back: /subscribe",
    'subscribed' => "You're subscribed to news again.",
    'reply_prefix' => "💬 <b>Reply from a specialist:</b>",
    'profile' => 'profile',
    'ai_services' => 'Services',
    // owner side
    'owner_set' => "✅ You will now receive leads.",
    'owner_forget' => "🗑 A client deleted their data. Also remove them from Google Sheets and this chat:",
    'site_down' => "⚠️ Check failed:",
    'owner_new_lead' => "<b>New lead</b>",
    'owner_new_visitor' => "👋 New bot visitor:",
    'owner_question' => "❓ <b>Question</b>",
    'owner_reply_hint' => "Reply to this message and your answer goes to the client.",
    'owner_text_only' => "Only text replies are forwarded for now.",
    'owner_sent' => '✅ Sent to the client',
    'owner_send_fail' => "⚠️ Couldn't send (the client may have blocked the bot)",
    'owner_help' => "Owner commands:\n/stats — statistics\n/tokens — AI token usage\n/broadcast text — message all subscribers (with preview, HTML allowed)\nReply to a lead or question to answer the client.",
    'stats' => "Users: {u} (unsubscribed/blocked: {bl})\nLeads total: {n}\nUnfinished forms right now: {act}",
    'usage' => "AI tokens (answers / tokens):\nToday: {d1} / {d2}\nThis month: {m1} / {m2}\nTotal: {a1} / {a2}",
    'bc_preview' => "<b>Broadcast preview</b> (recipients: {n}):",
    'bc_cancelled' => 'Broadcast cancelled.',
    'bc_sending' => '⏳ Sending…',
    'bc_done' => "✅ Broadcast finished. Delivered: {ok}, errors: {fail}",
    'f_service' => 'Service', 'f_task' => 'Task', 'f_budget' => 'Budget', 'f_timing' => 'Timing',
    'f_contact' => 'Contact', 'f_client' => 'Client', 'f_source' => 'Source',
    // reminders (remind.php)
    'remind' => "👋 You started a request but didn't finish. Just a couple of steps left, and we'll send a quote within 24 hours.",
    'remind_urgent' => "🚑 You started an urgent request but didn't finish. Shall we continue?",
    'btn_continue' => '▶️ Continue',
  ],
];

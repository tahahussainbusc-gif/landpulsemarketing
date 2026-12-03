<?php

if (!defined('LP_AI_BOOTSTRAP')) {
    http_response_code(404);
    exit;
}

define('LP_GEMINI_API_KEY', 'PASTE_GEMINI_API_KEY_HERE');
define('LP_GEMINI_MODEL', 'gemini-2.5-flash');
define('LP_GEMINI_TTS_MODEL', 'gemini-3.8-flash-lite-tts');
define('LP_GEMINI_TTS_VOICE', 'Leda');
define('LP_GROQ_API_KEY', '');
define('LP_GROQ_MODEL', 'llama-3.3-70b-versatile');
define('LP_OPENAI_API_KEY', '');
define('LP_OPENAI_MODEL', 'gpt-4o-mini');
define('LP_ADMIN_USERS', array(
    // Replace with real account email => password_hash('your-private-password', PASSWORD_DEFAULT).
    'admin@example.com' => 'REPLACE_WITH_PASSWORD_HASH'
));
define('LP_APK_DOWNLOAD_PASSWORD', 'SET_A_NEW_PRIVATE_PASSWORD_HERE');

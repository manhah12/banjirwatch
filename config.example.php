<?php
/**
 * BanjirWatch Local Configuration Template
 * Copy to config.local.php and set your DeepSeek API key and MySQL credentials.
 */
return [
    'db_host' => '127.0.0.1',
    'db_port' => '3306',
    'db_name' => 'banjirwatch',
    'db_user' => 'root',
    'db_pass' => '',

    // Protected strictly on the server (never exposed to browser JS)
    'deepseek_api_key' => 'YOUR_DEEPSEEK_API_KEY_HERE',
    'deepseek_model'   => 'deepseek-chat',
    'deepseek_url'     => 'https://api.deepseek.com/chat/completions',

    // Optional: Gemini API key for native Google Search Grounding (`gemini-2.5-flash` google_search tool)
    // Get a free key at https://aistudio.google.com/apikey — live fallback web search works even if left empty!
    'gemini_api_key'   => 'YOUR_GEMINI_API_KEY_HERE',
    'gemini_model'     => 'gemini-2.5-flash',

    // Simple XAMPP Tomcat Java Servlet URL
    'servlet_url'      => 'http://127.0.0.1:8080/banjirwatch-servlet/flood',
];

<?php
/**
 * MediLink AI configuration template.
 * Copy this file to config/ai.php and set your own Gemini API key.
 * config/ai.php is git-ignored and must never be committed.
 * Do not echo this value or expose it to JavaScript.
 */
define('GEMINI_API_KEY', '');
define('GEMINI_MODEL', 'gemini-3.5-flash');
define('GEMINI_FALLBACK_MODEL', 'gemini-3.5-flash-lite');
define('GEMINI_ENDPOINT', 'https://generativelanguage.googleapis.com/v1beta/models/' . GEMINI_MODEL . ':generateContent');
define('GEMINI_FALLBACK_ENDPOINT', 'https://generativelanguage.googleapis.com/v1beta/models/' . GEMINI_FALLBACK_MODEL . ':generateContent');

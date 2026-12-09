<?php

/*
| LearnOS AI settings. Provider credentials live in config/ai.php (merged from the laravel/ai package,
| e.g. GEMINI_API_KEY or ANTHROPIC_API_KEY); this file holds the app-level choices: driver, model, budget and limits.
*/

return [

    // laravel = the laravel/ai SDK driver; fake = App\Services\Ai\Drivers\FakeLlmClient (tests only).
    'driver' => env('LEARNOS_AI_DRIVER', 'laravel'),

    // A provider name from config/ai.php "providers": gemini (GEMINI_API_KEY), anthropic (ANTHROPIC_API_KEY), openai (OPENAI_API_KEY), groq (GROQ_API_KEY), openrouter (OPENROUTER_API_KEY), or ollama (local, OLLAMA_URL).
    'provider' => env('LEARNOS_AI_PROVIDER', 'gemini'),

    // Providers that run locally and need no API key; they count as configured when their URL is set.
    'keyless_providers' => ['ollama'],

    'model' => env('LEARNOS_AI_MODEL', 'gemini-3.1-flash-lite'),

    // Seconds per provider request. Sync endpoints (explain, chat) use the shorter one.
    'timeout' => [
        'sync' => (int) env('LEARNOS_AI_TIMEOUT', 60),
        'queued' => 180,
    ],

    // Output token caps per call.
    'max_tokens' => [
        'chat' => 2048,
        'generation' => 8192,
    ],

    // Tokens (input + output) per user per local day, counted from ai_messages and ai_generations.
    'daily_token_budget' => (int) env('LEARNOS_AI_DAILY_TOKENS', 200000),

    // Requests per minute per user on the AI endpoints that call the provider.
    'rate_limit_per_minute' => (int) env('LEARNOS_AI_RATE_LIMIT', 20),

    // Previous messages sent with each chat turn.
    'history_messages' => 20,

    // Messages returned by GET /ai/conversations/{id} (the newest ones).
    'conversation_message_cap' => 100,

    // Notes used as context for a topic conversation (when the user allows note context).
    'context_notes' => 3,
    'context_note_chars' => 4000,
];

<?php

return [
    /*
    | Model and request settings for every Claude call made by MentorService.
    | Change these in .env, never in code.
    */
    'model' => env('MENTOR_MODEL', 'claude-opus-5-5'),

    // low | medium | high | xhigh | max. Chat replies are short, so start low and measure.
    'effort' => env('MENTOR_EFFORT', 'low'),

    // Includes thinking tokens, so leave headroom even though replies are short.
    'max_tokens' => (int) env('MENTOR_MAX_TOKENS', 4096),

    // Server-side refusal fallback: "default" lets the API pick a fallback model
    // when the main model declines. Empty disables it.
    'fallbacks' => env('MENTOR_FALLBACKS', 'default'),

    'timeout' => (float) env('MENTOR_TIMEOUT', 60),

    // How many recent messages are sent as conversation history.
    'history_limit' => (int) env('MENTOR_HISTORY_LIMIT', 20),

    /*
    | Prompt versions in use. Files live at resources/prompts/{name}/{version}.md.
    | To roll out a new prompt, add v2.md and switch the version here or in .env.
    */
    'prompts' => [
        'mentor_chat' => env('PROMPT_MENTOR_CHAT', 'v1'),
    ],
];

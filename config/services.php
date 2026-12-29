<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'ai' => [
        'base_url' => env('AI_BASE_URL', 'https://ai.dvlpid.my.id/v1'),
        'api_key' => env('AI_API_KEY', 'sk-af6376fcf20b4a148672456a6cae1902'),
        'model' => env('AI_MODEL', 'gemini-3.5-flash-lite'),
        'fp_parser_model' => env('AI_FP_PARSER_MODEL'),
        'vision_model' => env('AI_VISION_MODEL'),
        'fallback_models' => env('AI_FALLBACK_MODELS', 'gemini-4-neon,gemini-3.6-flash'),
        'fallback_base_url' => env('AI_FALLBACK_BASE_URL'),
        'fallback_api_key' => env('AI_FALLBACK_API_KEY'),
        'fallback_model' => env('AI_FALLBACK_MODEL'),
        'timeout' => (int) env('AI_TIMEOUT', 45),
        'execution_time_limit' => (int) env('AI_EXECUTION_TIME_LIMIT', 120),
        'clarification_mode' => env('AI_CLARIFICATION_MODE', 'auto'),
        'clarification_max_rounds' => (int) env('AI_CLARIFICATION_MAX_ROUNDS', 1),
    ],

    'whatsapp' => [
        'provider' => env('WHATSAPP_PROVIDER', 'aina'),
        'aina' => [
            'base_url' => env('WHATSMEOW_BASE_URL', 'https://aina-wa.dvlpid.my.id'),
            'api_key' => env('WHATSMEOW_API_KEY'),
        ],
        'fonnte' => [
            'token' => env('FONNTE_TOKEN'),
        ],
    ],

];

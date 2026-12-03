<?php

return [

    'frontend' => [
        'url' => env('FRONTEND_URL', env('APP_ENV') === 'production' ? 'https://tcc-clinic.cloud' : 'http://localhost:5173'),
    ],

    'google' => [
        // This public ID matches TCCCMS. Keep the environment override for other deployments,
        // but don't make Google credential sign-in fail when a host omits the variable.
        'client_id' => env('GOOGLE_CLIENT_ID') ?: '283591378243-grtr313s6igsi4vimcnb6buiqq0906bp.apps.googleusercontent.com',
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'backend_url' => env('GOOGLE_BACKEND_URL', 'https://backend-clinic-production-f6503b5a.up.railway.app'),
        'redirect' => env('GOOGLE_REDIRECT_URI', env('APP_ENV') === 'production'
            ? 'https://backend-clinic-production-f6503b5a.up.railway.app/api/auth/google/callback'
            : 'http://127.0.0.1:8000/api/auth/google/callback'),
        // Existing accounts only; this list never creates or elevates a user.
        'allowed_emails' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env(
                'GOOGLE_ALLOWED_EMAILS',
                'admin.clinic.edu@gmail.com,staff.clinic.edu@gmail.com,romytadlas09@gmail.com,celjeeann@gmail.com,tabligan.angelstacee@gmail.com,ralphsabandal02@gmail.com,abocjoan07@gmail.com'
            ))
        ))),
    ],

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    // ✅ FIXED: Now reads securely from your Railway environment variables
    'resend' => [
        'key' => env('RESEND_API_KEY') ?: env('RESEND_KEY'),
    ],

    'brevo' => [
        'key' => env('BREVO_API_KEY'),
    ],

    'password_reset' => [
        'primary_email' => strtolower(trim((string) env('PASSWORD_RESET_PRIMARY_EMAIL', ''))),
        'additional_recipients' => array_values(array_unique(array_filter(
            array_map('trim', explode(',', (string) env('PASSWORD_RESET_ADDITIONAL_RECIPIENTS', ''))),
            static fn (string $email): bool => filter_var($email, FILTER_VALIDATE_EMAIL) !== false
        ))),
    ],

    'textbee' => [
        'api_key' => env('TEXTBEE_API_KEY'),
        'device_id' => env('TEXTBEE_DEVICE_ID'),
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

    'openai' => [
        'api_key' => env('OPENAI_API_KEY'),
    ],

    'openrouter' => [
        'api_key' => env('OPENROUTER_API_KEY'),
        'model' => env('OPENROUTER_MODEL', 'openrouter/free'),
    ],

    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-2.0-flash'),
        'fallback_model' => env('GEMINI_FALLBACK_MODEL', 'gemini-1.5-flash'),
    ],

];

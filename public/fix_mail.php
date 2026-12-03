<?php
$envFile = __DIR__.'/../.env';
$envContent = file_get_contents($envFile);

// Update Mail to Hostinger SMTP
$envContent = preg_replace('/^MAIL_MAILER=.*/m', 'MAIL_MAILER=smtp', $envContent);
$envContent = preg_replace('/^MAIL_HOST=.*/m', 'MAIL_HOST=smtp.hostinger.com', $envContent);
$envContent = preg_replace('/^MAIL_PORT=.*/m', 'MAIL_PORT=465', $envContent);
$envContent = preg_replace('/^MAIL_ENCRYPTION=.*/m', 'MAIL_ENCRYPTION=ssl', $envContent);
$envContent = preg_replace('/^MAIL_USERNAME=.*/m', 'MAIL_USERNAME=noreply@tcc-clinic.cloud', $envContent);
$envContent = preg_replace('/^MAIL_PASSWORD=.*/m', 'MAIL_PASSWORD="TccClinicEmail2026!"', $envContent);
$envContent = preg_replace('/^MAIL_FROM_ADDRESS=.*/m', 'MAIL_FROM_ADDRESS="noreply@tcc-clinic.cloud"', $envContent);

file_put_contents($envFile, $envContent);

// Clear Cache
require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
\Illuminate\Support\Facades\Artisan::call('config:clear');
\Illuminate\Support\Facades\Artisan::call('config:cache');

echo "Mail settings updated to Hostinger SMTP, and cache cleared!";
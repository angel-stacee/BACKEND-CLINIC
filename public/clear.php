<?php
$envFile = __DIR__.'/../.env';
$envContent = file_get_contents($envFile);

// Update Database
$envContent = preg_replace('/^DB_CONNECTION=.*/m', 'DB_CONNECTION=mysql', $envContent);
$envContent = preg_replace('/^DB_HOST=.*/m', 'DB_HOST=127.0.0.1', $envContent);
$envContent = preg_replace('/^DB_DATABASE=.*/m', 'DB_DATABASE=u881832908_2o46_db18', $envContent);
$envContent = preg_replace('/^DB_USERNAME=.*/m', 'DB_USERNAME=u881832908_2o46u', $envContent);
$envContent = preg_replace('/^DB_PASSWORD=.*/m', 'DB_PASSWORD=TccClinic2026!', $envContent);

// Update Mail
$envContent = preg_replace('/^MAIL_MAILER=.*/m', 'MAIL_MAILER=smtp', $envContent);
$envContent = preg_replace('/^MAIL_HOST=.*/m', 'MAIL_HOST=smtp.hostinger.com', $envContent);
$envContent = preg_replace('/^MAIL_PORT=.*/m', 'MAIL_PORT=465', $envContent);
$envContent = preg_replace('/^MAIL_ENCRYPTION=.*/m', 'MAIL_ENCRYPTION=ssl', $envContent);
$envContent = preg_replace('/^MAIL_USERNAME=.*/m', 'MAIL_USERNAME=noreply@tcc-clinic.cloud', $envContent);
$envContent = preg_replace('/^MAIL_PASSWORD=.*/m', 'MAIL_PASSWORD="TccClinicEmail2026!"', $envContent);
$envContent = preg_replace('/^MAIL_FROM_ADDRESS=.*/m', 'MAIL_FROM_ADDRESS="noreply@tcc-clinic.cloud"', $envContent);

// Save file
file_put_contents($envFile, $envContent);

// Clear Cache
require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
\Illuminate\Support\Facades\Artisan::call('config:clear');
\Illuminate\Support\Facades\Artisan::call('config:cache');

echo "Database and Mail settings updated, and cache cleared!";
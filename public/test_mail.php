<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

try {
    Illuminate\Support\Facades\Mail::raw('Test OTP Email from Repohive', function($message) {
        $message->to('admin.clinic.edu@gmail.com')->subject('Repohive Test');
    });
    echo "SUCCESS: Email sent successfully via Repohive SMTP";
} catch (\Throwable $e) {
    echo "ERROR: " . $e->getMessage();
}
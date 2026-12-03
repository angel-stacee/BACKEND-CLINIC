<?php
require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

try {
    Illuminate\Support\Facades\Mail::raw('Test OTP Email from Repohive', function($message) {
        $message->to('admin.clinic.edu@gmail.com')->subject('Repohive Test');
    });
    echo "Email sent successfully via Repohive SMTP";
} catch (\Exception $e) {
    echo "ERROR: " . $e->getMessage();
}
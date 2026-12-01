<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_application_returns_a_successful_response(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
    }

    public function test_can_request_otp_and_reset_password(): void
    {
        $this->configureResendTest();
        Http::fake([
            'https://api.resend.com/emails' => Http::response(['id' => 'resend-test-id'], 200),
        ]);

        $user = User::factory()->create([
            'email' => 'nurse@tcc.edu.ph',
            'password' => Hash::make('OldPassword123!'),
        ]);
        $this->assertDatabaseHas('users', ['email' => $user->email]);

        // 1. Request OTP
        $response = $this->postJson('/api/forgot-password/send-otp', [
            'email' => 'nurse@tcc.edu.ph',
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('password_reset_tokens', ['email' => $user->email]);
        Http::assertSent(fn (Request $request) =>
            $request->url() === 'https://api.resend.com/emails'
        );

        $this->postJson('/api/forgot-password/send-otp', [
            'email' => 'nurse@tcc.edu.ph',
        ])->assertStatus(429);

        // Check password_reset_tokens table has entry
        $resetRecord = DB::table('password_reset_tokens')->where('email', 'nurse@tcc.edu.ph')->first();
        $this->assertNotNull($resetRecord);

        // 2. Reject incorrect OTP
        $verifyFail = $this->postJson('/api/forgot-password/verify-otp', [
            'email' => 'nurse@tcc.edu.ph',
            'otp' => '000000',
        ]);
        $verifyFail->assertStatus(400);

        // 3. Reset password using a known OTP
        DB::table('password_reset_tokens')->where('email', 'nurse@tcc.edu.ph')->update([
            'token' => Hash::make('123456'),
            'created_at' => now(),
        ]);

        $verifyPass = $this->postJson('/api/forgot-password/verify-otp', [
            'email' => 'nurse@tcc.edu.ph',
            'otp' => '123456',
        ]);
        $verifyPass->assertStatus(200);

        $resetResponse = $this->postJson('/api/forgot-password/reset', [
            'email' => 'nurse@tcc.edu.ph',
            'otp' => '123456',
            'password' => 'NewSecurePassword123!',
            'password_confirmation' => 'NewSecurePassword123!',
        ]);

        $resetResponse->assertStatus(200);

        // Token should be deleted from table
        $this->assertNull(DB::table('password_reset_tokens')->where('email', 'nurse@tcc.edu.ph')->first());

        $this->postJson('/api/forgot-password/reset', [
            'email' => 'nurse@tcc.edu.ph',
            'otp' => '123456',
            'password' => 'AnotherPassword123!',
            'password_confirmation' => 'AnotherPassword123!',
        ])->assertStatus(400);

        // User should now be able to log in with new password
        $loginResponse = $this->postJson('/api/login', [
            'email' => 'nurse@tcc.edu.ph',
            'password' => 'NewSecurePassword123!',
        ]);

        $loginResponse->assertStatus(200);
        $this->assertArrayHasKey('token', $loginResponse->json());
    }

    public function test_send_otp_does_not_disclose_whether_an_account_exists(): void
    {
        $response = $this->postJson('/api/forgot-password/send-otp', [
            'email' => 'unknown@tcc.edu.ph',
        ]);

        $response->assertOk()
            ->assertJsonPath('message', 'If an account exists for this address, a verification code will be sent shortly.');
    }

    public function test_expired_otp_is_rejected(): void
    {
        User::factory()->create(['email' => 'expired@tcc.edu.ph']);
        DB::table('password_reset_tokens')->insert([
            'email' => 'expired@tcc.edu.ph',
            'token' => Hash::make('123456'),
            'created_at' => now()->subMinutes(16),
        ]);

        $this->postJson('/api/forgot-password/verify-otp', [
            'email' => 'expired@tcc.edu.ph',
            'otp' => '123456',
        ])->assertBadRequest();
    }

    public function test_failed_email_delivery_returns_503_and_removes_pending_otp(): void
    {
        $this->configureResendTest();
        Http::fake([
            'https://api.resend.com/emails' => Http::response([
                'statusCode' => 401,
                'message' => 'API key is invalid',
            ], 401),
        ]);

        User::factory()->create(['email' => 'mail-failure@tcc.edu.ph']);

        $this->postJson('/api/forgot-password/send-otp', [
            'email' => 'mail-failure@tcc.edu.ph',
        ])->assertServiceUnavailable();

        $this->assertNull(DB::table('password_reset_tokens')->where('email', 'mail-failure@tcc.edu.ph')->first());
    }

    private function configureResendTest(): void
    {
        config([
            'mail.default' => 'resend',
            'services.resend.key' => 'resend-test-key',
            'mail.from.address' => 'no-reply@tcc-clinic.test',
            'mail.from.name' => 'TCC Clinic',
        ]);
    }
}

<?php

namespace Tests\Feature;

use App\Models\OrganizationCategory;
use App\Models\OrganizationMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CriticalApiEndpointsTest extends TestCase
{
    use RefreshDatabase;

    public function test_organization_endpoint_reseeds_defaults_and_returns_valid_json_when_empty(): void
    {
        OrganizationMember::query()->delete();
        OrganizationCategory::query()->delete();

        $this->getJson('/api/organization')
            ->assertOk()
            ->assertJsonStructure([
                'clinic' => ['title', 'tagline', 'members'],
                'admin' => ['title', 'tagline', 'members'],
            ])
            ->assertJsonPath('clinic.title', 'Clinic Healthcare Team')
            ->assertJsonPath('admin.title', 'College Administration & Health Services');
    }

    public function test_login_returns_validation_error_for_missing_fields_and_unauthorized_for_bad_password(): void
    {
        $this->postJson('/api/login', [])
            ->assertBadRequest()
            ->assertJsonValidationErrors(['password']);

        User::factory()->create([
            'email' => 'login-test@example.test',
            'password' => Hash::make('Correct-Test-Password-123!'),
        ]);

        $this->postJson('/api/login', [
            'email' => 'login-test@example.test',
            'password' => 'incorrect-password',
        ])->assertUnauthorized();
    }

    public function test_login_returns_token_for_valid_credentials(): void
    {
        User::factory()->create([
            'email' => 'valid-login@example.test',
            'password' => Hash::make('Correct-Test-Password-123!'),
        ]);

        $this->postJson('/api/login', [
            'email' => 'valid-login@example.test',
            'password' => 'Correct-Test-Password-123!',
        ])->assertOk()
            ->assertJsonStructure(['token', 'user' => ['id', 'email']]);
    }
}

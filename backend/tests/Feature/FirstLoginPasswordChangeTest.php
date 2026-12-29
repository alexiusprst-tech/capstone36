<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class FirstLoginPasswordChangeTest extends TestCase
{
    use RefreshDatabase;

    public function test_director_created_account_defaults_to_password_and_requires_first_login_change(): void
    {
        $director = User::factory()->create(['role' => 'DIREKTUR']);

        $created = $this->actingAs($director, 'sanctum')
            ->postJson('/api/admin/accounts', [
                'name' => 'Staf Marketing Baru',
                'email' => 'mkt.baru@alpharo.test',
                'role' => 'MARKETING',
            ])
            ->assertCreated()
            ->assertJsonPath('default_password_used', true)
            ->assertJsonPath('user.must_change_password', true);

        $newUser = User::where('email', 'mkt.baru@alpharo.test')->firstOrFail();
        $this->assertTrue(Hash::check('password123', $newUser->password));
        $this->assertTrue($newUser->must_change_password);

        // First login succeeds with "password123" and flags must_change_password = true
        $this->app['auth']->forgetGuards();
        $login = $this->postJson('/login', [
            'email' => 'mkt.baru@alpharo.test',
            'password' => 'password123',
        ])->assertOk()
            ->assertJsonPath('user.must_change_password', true);

        // Visiting role dashboard is blocked until password is changed
        $this->actingAs($newUser)->get('/marketing/dashboard')->assertRedirect('/change-password');
        $this->actingAs($newUser)->get('/change-password')->assertOk();

        // Attempting to reuse "password123" as the new password is rejected
        $token = $login->json('token');
        $this->withToken($token)
            ->putJson('/api/auth/password', [
                'current_password' => 'password123',
                'password' => 'password123',
                'password_confirmation' => 'password123',
            ])
            ->assertStatus(422)
            ->assertJsonPath('errors.password.0', 'Kata sandi baru harus berbeda dari kata sandi saat ini.');

        // Weak password missing uppercase/number/symbol is rejected
        $this->withToken($token)
            ->putJson('/api/auth/password', [
                'current_password' => 'password123',
                'password' => 'sandilemah',
                'password_confirmation' => 'sandilemah',
            ])
            ->assertStatus(422);

        // Setting a personal password clears must_change_password and unlocks the dashboard
        $this->withToken($token)
            ->putJson('/api/auth/password', [
                'current_password' => 'password123',
                'password' => 'SandiPribadi2026!',
                'password_confirmation' => 'SandiPribadi2026!',
            ])
            ->assertOk()
            ->assertJsonPath('user.must_change_password', false);

        $newUser->refresh();
        $this->assertFalse($newUser->must_change_password);
        $this->assertNotNull($newUser->password_changed_at);

        $this->actingAs($newUser)->get('/marketing/dashboard')->assertOk();
    }

    public function test_supplier_first_login_is_also_redirected_to_change_password(): void
    {
        $supplierUser = User::factory()->create([
            'role' => 'SUPPLIER',
            'password' => 'password',
            'must_change_password' => true,
        ]);

        $this->actingAs($supplierUser)->get('/supplier/portal')->assertRedirect('/change-password');
        $this->actingAs($supplierUser)->get('/change-password')->assertOk();

        // Cookie/session-authenticated password change (TransientToken) must succeed without 500
        $this->actingAs($supplierUser)
            ->putJson('/api/auth/password', [
                'current_password' => 'password',
                'password' => 'SupplierBaru2026!',
                'password_confirmation' => 'SupplierBaru2026!',
            ])
            ->assertOk()
            ->assertJsonPath('user.must_change_password', false);
    }

    public function test_director_can_delete_other_accounts_but_not_own_active_account(): void
    {
        $director = User::factory()->create(['role' => 'DIREKTUR']);
        $staff = User::factory()->create(['role' => 'MARKETING']);

        // Non-director is forbidden
        $this->actingAs($staff, 'sanctum')
            ->deleteJson("/api/admin/accounts/{$director->id}")
            ->assertForbidden();

        // Director cannot delete own active account
        $this->actingAs($director, 'sanctum')
            ->deleteJson("/api/admin/accounts/{$director->id}")
            ->assertStatus(422);

        // Director can delete another account
        $this->actingAs($director, 'sanctum')
            ->deleteJson("/api/admin/accounts/{$staff->id}")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('users', ['id' => $staff->id]);
    }

    public function test_backup_snapshot_command_creates_manifest_and_finance_monitoring_redirects(): void
    {
        $targetDir = storage_path('framework/testing/backup_test_'.uniqid());
        $this->artisan('caps:backup', ['--target' => $targetDir])
            ->assertExitCode(0);

        $manifestPath = $targetDir.DIRECTORY_SEPARATOR.'manifest.json';
        $this->assertFileExists($manifestPath);
        $manifest = json_decode((string) file_get_contents($manifestPath), true);
        $this->assertArrayHasKey('created_at_wib', $manifest);
        $this->assertArrayHasKey('private_file_count', $manifest);

        File::deleteDirectory($targetDir);

        $finance = User::factory()->create(['role' => 'FINANCE']);
        $this->actingAs($finance)->get('/finance/monitoring')->assertRedirect('/finance/reports');
    }
}

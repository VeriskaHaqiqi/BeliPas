<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_admin_can_view_profile(): void
    {
        $admin = User::factory()->create([
            'name' => 'Admin Utama',
            'email' => 'admin@example.com',
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.profile.show'))
            ->assertOk()
            ->assertSee('Profil Admin')
            ->assertSee('Admin Utama')
            ->assertSee('admin@example.com');
    }

    public function test_admin_can_update_name_and_email(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->put(route('admin.profile.update'), [
                'name' => 'Admin Operasional',
                'email' => 'operasional@example.com',
            ])
            ->assertRedirect(route('admin.profile.show'));

        $this->assertDatabaseHas('users', [
            'id' => $admin->id,
            'name' => 'Admin Operasional',
            'email' => 'operasional@example.com',
        ]);
    }

    public function test_admin_cannot_change_email_to_an_existing_email(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $other = User::factory()->create(['email' => 'taken@example.com']);

        $this->actingAs($admin)
            ->from(route('admin.profile.show', ['edit' => 1]))
            ->put(route('admin.profile.update', ['edit' => 1]), [
                'name' => $admin->name,
                'email' => $other->email,
            ])
            ->assertSessionHasErrors('email');
    }

    public function test_admin_must_provide_current_password_to_change_password(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
            'password' => Hash::make('Current123'),
        ]);

        $this->actingAs($admin)
            ->from(route('admin.profile.show'))
            ->put(route('admin.profile.password.update'), [
                'current_password' => 'Wrong123',
                'password' => 'NewPassword123',
                'password_confirmation' => 'NewPassword123',
            ])
            ->assertSessionHasErrors('current_password');
    }

    public function test_admin_can_change_password_after_current_password_is_verified(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
            'password' => Hash::make('Current123'),
        ]);

        $this->actingAs($admin)
            ->put(route('admin.profile.password.update'), [
                'current_password' => 'Current123',
                'password' => 'NewPassword123',
                'password_confirmation' => 'NewPassword123',
            ])
            ->assertRedirect(route('admin.profile.show'));

        $this->assertTrue(Hash::check('NewPassword123', $admin->fresh()->password));
    }

    public function test_non_admin_cannot_view_admin_profile(): void
    {
        $user = User::factory()->create([
            'role' => 'user',
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->get(route('admin.profile.show'))
            ->assertForbidden();
    }
}

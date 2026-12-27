<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\RefreshesDatabaseOnce;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshesDatabaseOnce;

    public function test_a_super_admin_can_create_a_user_with_roles(): void
    {
        $admin = $this->user('superadmin');
        $role = Role::query()->where('slug', 'cashier')->firstOrFail();

        $response = $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'Test Officer',
            'username' => 'testofficer',
            'email' => 'testofficer@example.co.tz',
            'phone' => '+255 700 000 000',
            'employee_no' => 'EMP-9999',
            'job_title' => 'Test Officer',
            'status' => 'active',
            'role_ids' => [$role->id],
            'password' => 'a-very-long-temp-password',
            'must_change_password' => '1',
        ]);

        $response->assertRedirect(route('modules.index', 'users'));

        $user = User::query()->where('username', 'testofficer')->firstOrFail();

        $this->assertTrue($user->is_active);
        $this->assertTrue($user->must_change_password);
        $this->assertTrue($user->hasRole('cashier'));
        $this->assertTrue(Hash::check('a-very-long-temp-password', $user->password));
    }

    public function test_user_creation_enforces_unique_username_and_password_length(): void
    {
        $admin = $this->user('superadmin');

        $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'Duplicate',
            'username' => 'cashier',
            'email' => 'unique@example.co.tz',
            'status' => 'active',
            'password' => 'a-very-long-temp-password',
        ])->assertSessionHasErrors('username');

        $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'Weak Password',
            'username' => 'weakpw',
            'email' => 'weak@example.co.tz',
            'status' => 'active',
            'password' => 'short',
        ])->assertSessionHasErrors('password');
    }

    public function test_a_user_can_be_edited_and_roles_synced(): void
    {
        $admin = $this->user('superadmin');
        $target = $this->user('cashier');
        $newRole = Role::query()->where('slug', 'hr-officer')->firstOrFail();

        $this->actingAs($admin)->put(route('users.update', $target), [
            'name' => 'Fatuma Salum Updated',
            'username' => $target->username,
            'email' => $target->email,
            'status' => 'active',
            'job_title' => 'Senior Cashier',
            'role_ids' => [$newRole->id],
        ])->assertRedirect(route('modules.index', 'users'));

        $target->refresh()->load('roles');

        $this->assertSame('Fatuma Salum Updated', $target->name);
        $this->assertSame('Senior Cashier', $target->job_title);
        $this->assertTrue($target->hasRole('hr-officer'));
        $this->assertFalse($target->hasRole('cashier'));
    }

    public function test_suspend_and_reactivate_toggle_account_access(): void
    {
        $admin = $this->user('superadmin');
        $target = $this->user('loanofficer');

        $this->actingAs($admin)
            ->post(route('users.suspend', $target))
            ->assertRedirect();

        $target->refresh();
        $this->assertFalse($target->is_active);
        $this->assertSame('suspended', $target->status);

        $this->actingAs($admin)
            ->post(route('users.reactivate', $target))
            ->assertRedirect();

        $target->refresh();
        $this->assertTrue($target->is_active);
        $this->assertSame('active', $target->status);
    }

    public function test_unlock_clears_lockout_and_failed_attempts(): void
    {
        $admin = $this->user('superadmin');
        $target = $this->user('loanofficer');
        $target->forceFill([
            'failed_login_attempts' => 5,
            'locked_until' => now()->addHour(),
        ])->save();

        $this->actingAs($admin)
            ->post(route('users.unlock', $target))
            ->assertRedirect();

        $target->refresh();
        $this->assertSame(0, $target->failed_login_attempts);
        $this->assertNull($target->locked_until);
        $this->assertFalse($target->isLocked());
    }

    public function test_reset_password_sets_a_temporary_password_and_clears_lockout(): void
    {
        $admin = $this->user('superadmin');
        $target = $this->user('loanofficer');
        $target->forceFill(['locked_until' => now()->addHour(), 'failed_login_attempts' => 3])->save();

        $this->actingAs($admin)
            ->post(route('users.password.reset', $target))
            ->assertRedirect()
            ->assertSessionHas('status');

        $target->refresh();
        $this->assertTrue($target->must_change_password);
        $this->assertNull($target->locked_until);
        $this->assertSame(0, $target->failed_login_attempts);
    }

    public function test_disable_mfa_clears_the_second_factor(): void
    {
        $admin = $this->user('superadmin');
        $target = $this->user('loanofficer');
        $target->forceFill(['two_factor_enabled' => true, 'two_factor_secret' => 'secret'])->save();

        $this->actingAs($admin)
            ->post(route('users.mfa.disable', $target))
            ->assertRedirect();

        $target->refresh();
        $this->assertFalse($target->two_factor_enabled);
        $this->assertNull($target->two_factor_secret);
    }

    public function test_a_user_can_be_deleted(): void
    {
        $admin = $this->user('superadmin');
        $target = User::factory()->create(['username' => 'todelete']);

        $this->actingAs($admin)
            ->delete(route('users.destroy', $target))
            ->assertRedirect(route('modules.index', 'users'));

        $this->assertNull(User::query()->find($target->id));
    }

    public function test_users_cannot_suspend_or_delete_themselves(): void
    {
        $admin = $this->user('superadmin');

        $this->actingAs($admin)
            ->post(route('users.suspend', $admin))
            ->assertSessionHasErrors('form');

        $this->assertTrue($admin->fresh()->is_active);

        $this->actingAs($admin)
            ->delete(route('users.destroy', $admin))
            ->assertSessionHasErrors('form');

        $this->assertNotNull(User::query()->find($admin->id));
    }

    public function test_the_last_active_super_admin_cannot_be_removed(): void
    {
        $admin = $this->user('superadmin');
        $other = $this->user('generalmanager');

        // Promote a second account so the seeded admin can be deleted…
        $superRole = Role::query()->where('slug', 'super-admin')->firstOrFail();
        $other->roles()->sync([$superRole->id]);

        $this->actingAs($other)->delete(route('users.destroy', $admin))->assertRedirect();

        $this->assertNull(User::query()->find($admin->id));

        // …but the remaining super administrator cannot demote themselves.
        $cashierRole = Role::query()->where('slug', 'cashier')->firstOrFail();

        $this->actingAs($other)->put(route('users.update', $other), [
            'name' => $other->name,
            'username' => $other->username,
            'email' => $other->email,
            'status' => 'active',
            'role_ids' => [$cashierRole->id],
        ])->assertSessionHasErrors('form');

        $this->assertTrue($other->fresh()->isSuperAdmin());
    }

    public function test_staff_actions_require_the_matching_permission(): void
    {
        // The cashier role has no staff.* grants.
        $cashier = $this->user('cashier');
        $this->assertFalse($cashier->hasPermission('staff.create'));

        $target = $this->user('loanofficer');

        $this->actingAs($cashier)->get(route('users.create'))->assertStatus(403);
        $this->actingAs($cashier)->post(route('users.store'), [])->assertStatus(403);
        $this->actingAs($cashier)->get(route('users.edit', $target))->assertStatus(403);
        $this->actingAs($cashier)->post(route('users.suspend', $target))->assertStatus(403);
        $this->actingAs($cashier)->delete(route('users.destroy', $target))->assertStatus(403);
    }

    public function test_non_super_admins_cannot_assign_the_super_admin_role(): void
    {
        $manager = $this->user('branchmanager');
        $superRole = Role::query()->where('slug', 'super-admin')->firstOrFail();

        $this->assertTrue($manager->hasPermission('staff.create'));

        $this->actingAs($manager)->post(route('users.store'), [
            'name' => 'Sneaky Admin',
            'username' => 'sneakyadmin',
            'email' => 'sneaky@example.co.tz',
            'status' => 'active',
            'role_ids' => [$superRole->id],
            'password' => 'a-very-long-temp-password',
        ])->assertSessionHasErrors('role_ids');
    }

    public function test_users_index_supports_filters_and_search(): void
    {
        $admin = $this->user('superadmin');
        $target = $this->user('loanofficer');
        $target->forceFill(['is_active' => false, 'status' => 'suspended'])->save();

        $this->actingAs($admin)
            ->get(route('modules.index', ['users', 'status' => 'suspended']))
            ->assertOk()
            ->assertSee('loanofficer');

        $this->actingAs($admin)
            ->get(route('modules.index', ['users', 'status' => 'active']))
            ->assertOk()
            ->assertDontSee('loanofficer');

        $locked = User::factory()->create([
            'username' => 'lockeduser',
            'locked_until' => now()->addHour(),
        ]);

        $this->actingAs($admin)
            ->get(route('modules.index', ['users', 'locked' => 'locked']))
            ->assertOk()
            ->assertSee('lockeduser');

        $this->actingAs($admin)
            ->get(route('modules.index', ['users', 'q' => 'lockeduser']))
            ->assertOk()
            ->assertSee('lockeduser');
    }

    public function test_user_detail_page_renders_profile_security_and_history(): void
    {
        $admin = $this->user('superadmin');
        $target = $this->user('cashier');

        $this->actingAs($admin)
            ->get(route('modules.show', ['users', $target->id]))
            ->assertOk()
            ->assertSee('Fatuma Salum')
            ->assertSee('Two-factor')
            ->assertSee('Login history');

        $this->actingAs($admin)
            ->get(route('modules.panel', ['users', $target->id]))
            ->assertOk()
            ->assertSee('Fatuma Salum');

        $this->actingAs($admin)
            ->get(route('modules.index', 'users'))
            ->assertOk()
            ->assertSee('Create user')
            ->assertSee('Roles &amp; permissions', false);
    }
}

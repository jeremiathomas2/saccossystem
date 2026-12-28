<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshesDatabaseOnce;
use Tests\TestCase;

class ProfilePhotoTest extends TestCase
{
    use RefreshesDatabaseOnce;

    public function test_profile_falls_back_to_initials_when_no_photo_is_uploaded(): void
    {
        $admin = $this->user('superadmin');
        $admin->forceFill(['avatar_path' => null])->save();

        $this->actingAs($admin)
            ->get(route('profile.show'))
            ->assertOk()
            ->assertSee('JM')
            ->assertSee(route('profile.photo'))
            ->assertDontSee('Remove photo');
    }

    public function test_staff_can_upload_replace_and_remove_their_profile_photo(): void
    {
        Storage::fake('public');
        $admin = $this->user('superadmin');
        $admin->forceFill(['avatar_path' => null])->save();

        $this->actingAs($admin)
            ->post(route('profile.photo'), ['photo' => UploadedFile::fake()->image('first.jpg', 120, 120)])
            ->assertRedirect(route('profile.show'))
            ->assertSessionHas('status');

        $admin->refresh();
        $firstPath = $admin->avatar_path;
        $this->assertNotNull($firstPath);
        Storage::disk('public')->assertExists($firstPath);

        $this->actingAs($admin)
            ->get(route('profile.show'))
            ->assertOk()
            ->assertSee($firstPath)
            ->assertSee('Remove photo');

        $this->actingAs($admin)
            ->post(route('profile.photo'), ['photo' => UploadedFile::fake()->image('second.png', 120, 120)])
            ->assertRedirect(route('profile.show'));

        $admin->refresh();
        $this->assertNotSame($firstPath, $admin->avatar_path);
        Storage::disk('public')->assertMissing($firstPath);
        Storage::disk('public')->assertExists($admin->avatar_path);

        $secondPath = $admin->avatar_path;

        $this->actingAs($admin)
            ->delete(route('profile.photo.destroy'))
            ->assertRedirect(route('profile.show'))
            ->assertSessionHas('status');

        $admin->refresh();
        $this->assertNull($admin->avatar_path);
        Storage::disk('public')->assertMissing($secondPath);
    }

    public function test_profile_photo_upload_rejects_non_images_and_oversized_files(): void
    {
        Storage::fake('public');
        $admin = $this->user('superadmin');
        $admin->forceFill(['avatar_path' => null])->save();

        $this->actingAs($admin)
            ->post(route('profile.photo'), ['photo' => UploadedFile::fake()->create('notes.txt', 10, 'text/plain')])
            ->assertSessionHasErrors('photo');

        $this->actingAs($admin)
            ->post(route('profile.photo'), ['photo' => UploadedFile::fake()->image('huge.jpg', 120, 120)->size(5000)])
            ->assertSessionHasErrors('photo');

        $this->assertNull($admin->fresh()->avatar_path);
        Storage::disk('public')->assertDirectoryEmpty('staff/avatars');
    }

    public function test_users_list_displays_uploaded_photos_and_initials_fallback(): void
    {
        Storage::fake('public');
        $admin = $this->user('superadmin');
        $admin->forceFill(['avatar_path' => null])->save();
        $photoUser = User::factory()->create(['name' => 'Amina Juma', 'avatar_path' => null]);

        $this->actingAs($photoUser)
            ->post(route('profile.photo'), ['photo' => UploadedFile::fake()->image('amina.jpg', 120, 120)])
            ->assertRedirect();

        $photoPath = $photoUser->fresh()->avatar_path;
        Storage::disk('public')->assertExists($photoPath);

        $this->actingAs($admin)
            ->get(route('modules.index', 'users'))
            ->assertOk()
            ->assertSee($photoPath)
            ->assertSee('Amina Juma')
            ->assertSee('JM');
    }

    public function test_members_list_displays_uploaded_photos_and_initials_fallback(): void
    {
        Storage::fake('public');
        $admin = $this->user('superadmin');
        $member = Member::query()->orderByDesc('member_no')->firstOrFail();
        $member->forceFill(['photo_path' => null])->save();
        $initials = $member->initials();

        $this->actingAs($admin)
            ->get(route('modules.index', 'members'))
            ->assertOk()
            ->assertSee($member->full_name)
            ->assertSee($initials)
            ->assertDontSee('members/avatars/');

        $this->actingAs($admin)
            ->post(route('members.photo', $member), ['photo' => UploadedFile::fake()->image('member.jpg', 120, 120)])
            ->assertRedirect();

        $member->refresh();
        $this->assertNotNull($member->photo_path);
        Storage::disk('public')->assertExists($member->photo_path);

        $this->actingAs($admin)
            ->get(route('modules.index', 'members'))
            ->assertOk()
            ->assertSee($member->photo_path)
            ->assertSee($member->full_name);

        $photoPath = $member->photo_path;

        $this->actingAs($admin)
            ->delete(route('members.photo.destroy', $member))
            ->assertRedirect();

        $this->assertNull($member->fresh()->photo_path);
        Storage::disk('public')->assertMissing($photoPath);
    }

    public function test_member_module_headings_and_export_use_plain_names(): void
    {
        $admin = $this->user('superadmin');
        $member = Member::query()->orderByDesc('member_no')->firstOrFail();

        $this->actingAs($admin)
            ->get(route('modules.edit', ['members', $member->getKey()]))
            ->assertOk()
            ->assertSee('Edit · '.$member->member_no)
            ->assertSee(route('members.photo', $member))
            ->assertSee($member->initials());

        $this->actingAs($admin)
            ->get(route('modules.panel', ['members', $member->getKey()]))
            ->assertOk()
            ->assertSee($member->full_name);

        $export = $this->actingAs($admin)
            ->get(route('modules.export', 'members'))
            ->assertOk();

        $this->assertStringContainsString('"'.$member->full_name.'"', $export->streamedContent());
    }

    public function test_admin_can_upload_and_remove_another_users_photo(): void
    {
        Storage::fake('public');
        $admin = $this->user('superadmin');
        $target = $this->user('cashier');
        $target->forceFill(['avatar_path' => null])->save();

        $this->actingAs($admin)
            ->post(route('users.photo', $target), ['photo' => UploadedFile::fake()->image('staff.jpg', 120, 120)])
            ->assertRedirect();

        $target->refresh();
        $this->assertNotNull($target->avatar_path);
        Storage::disk('public')->assertExists($target->avatar_path);

        $photoPath = $target->avatar_path;

        $this->actingAs($admin)
            ->delete(route('users.photo.destroy', $target))
            ->assertRedirect();

        $this->assertNull($target->fresh()->avatar_path);
        Storage::disk('public')->assertMissing($photoPath);
    }

    public function test_photo_upload_endpoints_enforce_authentication_and_permissions(): void
    {
        Storage::fake('public');
        $member = Member::query()->orderBy('member_no')->firstOrFail();
        $target = $this->user('cashier');
        $cashier = $this->user('cashier');
        $photo = fn () => UploadedFile::fake()->image('portrait.jpg', 120, 120);

        $this->post(route('profile.photo'), ['photo' => $photo()])->assertRedirect(route('login'));
        $this->post(route('members.photo', $member), ['photo' => $photo()])->assertRedirect(route('login'));

        $this->actingAs($cashier)
            ->post(route('members.photo', $member), ['photo' => $photo()])
            ->assertForbidden();

        $this->actingAs($cashier)
            ->delete(route('members.photo.destroy', $member))
            ->assertForbidden();

        $this->actingAs($cashier)
            ->post(route('users.photo', $target), ['photo' => $photo()])
            ->assertForbidden();

        $this->actingAs($cashier)
            ->delete(route('users.photo.destroy', $target))
            ->assertForbidden();

        $this->assertNull($member->fresh()->photo_path);
        $this->assertNull($target->fresh()->avatar_path);
        Storage::disk('public')->assertDirectoryEmpty('members/avatars');
        Storage::disk('public')->assertDirectoryEmpty('staff/avatars');
    }
}

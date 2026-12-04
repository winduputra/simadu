<?php

namespace Tests\Feature\Admin;

use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\UploadLimitService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UploadLimitTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::firstOrCreate(['slug' => 'super-admin'], ['nama' => 'Super Admin']);
        $this->admin = User::factory()->create(['role_id' => $role->id]);
    }

    public function test_super_admin_can_update_global_max_upload_size(): void
    {
        $response = $this->actingAs($this->admin)->post(route('admin.settings.store'), [
            'nas_path' => storage_path('app/documents'),
            'default_storage_quota' => 0,
            'max_upload_size' => 25,
        ]);

        $response->assertSessionHas('success');
        $this->assertDatabaseHas('system_settings', [
            'key' => 'max_upload_size',
            'value' => '25',
        ]);
        $this->assertSame(25, UploadLimitService::globalMaxMb());
    }

    public function test_super_admin_can_set_per_user_max_upload_size(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($this->admin)->put(route('admin.users.update', $user), [
            'nip' => $user->nip,
            'nama' => $user->nama,
            'email' => $user->email,
            'role_id' => $user->role_id,
            'unit_kerja_id' => null,
            'storage_quota' => $user->storage_quota,
            'max_upload_size' => 15,
            'is_active' => 1,
        ]);

        $response->assertRedirect(route('admin.users.index'));
        $this->assertSame(15, $user->fresh()->max_upload_size);
    }

    public function test_effective_limit_prefers_per_user_override_then_global(): void
    {
        SystemSetting::set('max_upload_size', 10);

        $overrideUser = User::factory()->create(['max_upload_size' => 40]);
        $defaultUser = User::factory()->create(['max_upload_size' => null]);

        $this->assertSame(10, UploadLimitService::globalMaxMb());
        $this->assertSame(40, UploadLimitService::maxMbFor($overrideUser));
        $this->assertSame(10, UploadLimitService::maxMbFor($defaultUser));
    }

    public function test_upload_rejects_file_above_global_limit(): void
    {
        Storage::fake('nas');
        SystemSetting::set('max_upload_size', 1); // 1 MB

        $user = User::factory()->create(['max_upload_size' => null]);
        $file = UploadedFile::fake()->create('big.pdf', 2048, 'application/pdf'); // 2 MB

        $response = $this->actingAs($user)->post(route('documents.upload'), [
            'files' => [$file],
        ]);

        $response->assertSessionHasErrors(['files.0']);
        $this->assertDatabaseCount('documents', 0);
    }

    public function test_upload_rejects_file_above_per_user_limit_even_when_global_is_higher(): void
    {
        Storage::fake('nas');
        SystemSetting::set('max_upload_size', 200); // global 200 MB

        $user = User::factory()->create(['max_upload_size' => 1]); // override 1 MB
        $file = UploadedFile::fake()->create('big.pdf', 2048, 'application/pdf'); // 2 MB

        $response = $this->actingAs($user)->post(route('documents.upload'), [
            'files' => [$file],
        ]);

        $response->assertSessionHasErrors(['files.0']);
        $this->assertDatabaseCount('documents', 0);
    }

    public function test_upload_allows_file_within_limit(): void
    {
        Storage::fake('nas');
        SystemSetting::set('max_upload_size', 10); // 10 MB

        $user = User::factory()->create(['max_upload_size' => null]);
        $file = UploadedFile::fake()->create('small.pdf', 512, 'application/pdf'); // 0.5 MB

        $response = $this->actingAs($user)->post(route('documents.upload'), [
            'files' => [$file],
        ]);

        $response->assertSessionHasNoErrors();
        $this->assertDatabaseCount('documents', 1);
    }
}

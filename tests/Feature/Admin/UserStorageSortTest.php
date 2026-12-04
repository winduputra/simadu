<?php

namespace Tests\Feature\Admin;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserStorageSortTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_list_users_by_highest_storage_usage(): void
    {
        $role = Role::firstOrCreate(['slug' => 'super-admin'], ['nama' => 'Super Admin']);
        $admin = User::factory()->create(['role_id' => $role->id, 'storage_used' => 100]);
        $lowUsageUser = User::factory()->create(['nama' => 'Low Storage User', 'storage_used' => 200]);
        $highUsageUser = User::factory()->create(['nama' => 'High Storage User', 'storage_used' => 900]);

        $response = $this->actingAs($admin)->get(route('admin.users.index', ['sort' => 'storage_desc']));

        $response->assertOk();
        $response->assertSeeInOrder(['High Storage User', 'Low Storage User']);
        $response->assertViewHas('users', function ($users) use ($highUsageUser, $lowUsageUser) {
            return $users->first()->is($highUsageUser)
                && $users->get(1)->is($lowUsageUser);
        });
    }
}

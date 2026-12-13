<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Ecommerce\MediaFolder\MediaFolder;
use App\Models\Permission\Permission;
use App\Models\Role\Role;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MediaFolderDeleteTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropAllTables();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->unique();
            $table->string('password');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('alias')->nullable();
            $table->boolean('is_admin')->default(false);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('role_user', function (Blueprint $table) {
            $table->foreignId('role_id');
            $table->foreignId('user_id');
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('label')->nullable();
            $table->string('group_name')->nullable();
            $table->timestamps();
        });

        Schema::create('permission_role', function (Blueprint $table) {
            $table->foreignId('permission_id');
            $table->foreignId('role_id');
        });

        Schema::create('media_folders', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('parent_id')->nullable()->constrained('media_folders')->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->morphs('model');
            $table->string('collection_name');
            $table->string('name');
            $table->string('file_name');
            $table->string('disk');
            $table->unsignedBigInteger('size');
            $table->unsignedInteger('order_column')->nullable();
            $table->nullableTimestamps();
        });

        MediaFolder::query()->create(['id' => 1, 'name' => 'root']);
    }

    public function test_it_deletes_an_empty_folder_and_its_empty_sub_folders(): void
    {
        $this->signInWithPermission('delete_media_folders');
        $folder = MediaFolder::query()->create(['name' => 'Test']);
        $subFolder = MediaFolder::query()->create(['name' => 'Inside', 'parent_id' => $folder->id]);
        $otherFolder = MediaFolder::query()->create(['name' => 'TEKZO']);

        $this->deleteJson(route('media_folders.delete', $folder))->assertOk();

        $this->assertDatabaseMissing('media_folders', ['id' => $folder->id]);
        $this->assertDatabaseMissing('media_folders', ['id' => $subFolder->id]);
        $this->assertDatabaseHas('media_folders', ['id' => $otherFolder->id]);
    }

    public function test_it_keeps_a_folder_when_a_nested_sub_folder_still_has_files(): void
    {
        $this->signInWithPermission('delete_media_folders');
        $folder = MediaFolder::query()->create(['name' => 'Products']);
        $subFolder = MediaFolder::query()->create(['name' => 'Bags', 'parent_id' => $folder->id]);
        $deepFolder = MediaFolder::query()->create(['name' => 'WiWU', 'parent_id' => $subFolder->id]);
        $this->insertFile($deepFolder);

        $this->deleteJson(route('media_folders.delete', $folder))
            ->assertStatus(400)
            ->assertJsonPath('message', 'This folder still has 1 file(s) in it or its sub-folders. Delete the files first.');

        $this->assertDatabaseHas('media_folders', ['id' => $folder->id]);
        $this->assertDatabaseCount('media', 1);
    }

    public function test_it_never_deletes_the_root_folder(): void
    {
        $this->signInWithPermission('delete_media_folders');

        $this->deleteJson(route('media_folders.delete', 1))->assertStatus(400);

        $this->assertDatabaseHas('media_folders', ['id' => 1]);
    }

    public function test_it_returns_403_for_a_user_who_can_only_create_folders(): void
    {
        $this->signInWithPermission('create_media_folders');
        $folder = MediaFolder::query()->create(['name' => 'Test']);

        $this->deleteJson(route('media_folders.delete', $folder))
            ->assertForbidden()
            ->assertJsonPath('message', 'Permission Denied');

        $this->assertDatabaseHas('media_folders', ['id' => $folder->id]);
    }

    public function test_the_super_admin_can_delete_a_folder_without_the_permission(): void
    {
        $this->signIn(Role::query()->create(['name' => 'Admin', 'is_admin' => true, 'is_default' => true]));
        $folder = MediaFolder::query()->create(['name' => 'Test']);

        $this->deleteJson(route('media_folders.delete', $folder))->assertOk();

        $this->assertDatabaseMissing('media_folders', ['id' => $folder->id]);
    }

    private function signInWithPermission(string $permissionName): void
    {
        $role = Role::query()->create(['name' => 'Employee']);
        $role->permissions()->attach(Permission::query()->create(['name' => $permissionName]));

        $this->signIn($role);
    }

    private function signIn(Role $role): void
    {
        $user = User::query()->forceCreate([
            'name' => 'User',
            'email' => 'user@example.test',
            'password' => 'secret',
        ]);
        $user->roles()->attach($role);

        Sanctum::actingAs($user);
    }

    private function insertFile(MediaFolder $folder): void
    {
        DB::table('media')->insert([
            'model_type' => $folder->getMorphClass(),
            'model_id' => $folder->id,
            'collection_name' => 'global_media',
            'name' => 'photo',
            'file_name' => 'photo.png',
            'disk' => 'public',
            'size' => 100,
        ]);
    }
}

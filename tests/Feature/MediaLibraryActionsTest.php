<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Ecommerce\MediaFolder\MediaFolder;
use App\Models\Permission\Permission;
use App\Models\Role\Role;
use App\Models\Setting\Setting;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Tests\TestCase;

class MediaLibraryActionsTest extends TestCase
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
            $table->uuid()->nullable();
            $table->string('collection_name');
            $table->string('name');
            $table->string('file_name');
            $table->string('mime_type')->nullable();
            $table->json('custom_properties')->default('[]');
            $table->json('manipulations')->default('[]');
            $table->json('generated_conversions')->default('[]');
            $table->json('responsive_images')->default('[]');
            $table->string('disk');
            $table->string('conversions_disk')->nullable();
            $table->unsignedBigInteger('size');
            $table->unsignedInteger('order_column')->nullable();
            $table->nullableTimestamps();
            $table->timestamp('trashed_at')->nullable();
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

    public function test_it_renames_a_folder(): void
    {
        $this->signInWithPermission('update_media_folders');
        $folder = MediaFolder::query()->create(['name' => 'Tset']);

        $this->patchJson(route('media_folders.update', $folder), ['name' => 'Test'])->assertOk();

        $this->assertDatabaseHas('media_folders', ['id' => $folder->id, 'name' => 'Test']);
    }

    public function test_it_never_renames_the_root_folder(): void
    {
        $this->signInWithPermission('update_media_folders');

        $this->patchJson(route('media_folders.update', 1), ['name' => 'Other'])->assertStatus(400);

        $this->assertDatabaseHas('media_folders', ['id' => 1, 'name' => 'root']);
    }

    public function test_it_returns_403_when_renaming_without_the_permission(): void
    {
        $this->signInWithPermission('delete_media_folders');
        $folder = MediaFolder::query()->create(['name' => 'Test']);

        $this->patchJson(route('media_folders.update', $folder), ['name' => 'Other'])->assertForbidden();

        $this->assertDatabaseHas('media_folders', ['id' => $folder->id, 'name' => 'Test']);
    }

    public function test_moving_files_changes_their_folder_but_not_their_url(): void
    {
        $this->signInWithPermission('move_medias');
        $from = MediaFolder::query()->create(['name' => 'From']);
        $to = MediaFolder::query()->create(['name' => 'To']);
        $movedId = $this->insertFile($from);
        $otherId = $this->insertFile($from);
        $urlBefore = Media::query()->findOrFail($movedId)->getUrl();

        $this->postJson(route('medias.move'), ['ids' => [$movedId], 'folder_id' => $to->id])
            ->assertOk()
            ->assertJsonPath('message', '1 file(s) moved successfully.');

        $this->assertDatabaseHas('media', ['id' => $movedId, 'model_id' => $to->id]);
        $this->assertDatabaseHas('media', ['id' => $otherId, 'model_id' => $from->id]);
        $this->assertSame($urlBefore, Media::query()->findOrFail($movedId)->getUrl());
    }

    public function test_it_never_moves_a_file_that_belongs_to_another_record(): void
    {
        $this->signInWithPermission('move_medias');
        $folder = MediaFolder::query()->create(['name' => 'To']);
        $logoId = $this->insertFile($folder, Setting::class, 55);

        $this->postJson(route('medias.move'), ['ids' => [$logoId], 'folder_id' => $folder->id])
            ->assertStatus(400);

        $this->assertDatabaseHas('media', ['id' => $logoId, 'model_type' => Setting::class, 'model_id' => 55]);
    }

    public function test_it_refuses_to_move_files_into_a_folder_that_does_not_exist(): void
    {
        $this->signInWithPermission('move_medias');
        $folder = MediaFolder::query()->create(['name' => 'From']);
        $fileId = $this->insertFile($folder);

        $this->postJson(route('medias.move'), ['ids' => [$fileId], 'folder_id' => 999])
            ->assertJsonValidationErrors('folder_id');

        $this->assertDatabaseHas('media', ['id' => $fileId, 'model_id' => $folder->id]);
    }

    public function test_it_returns_403_when_moving_files_without_the_permission(): void
    {
        $this->signInWithPermission('update_medias');
        $from = MediaFolder::query()->create(['name' => 'From']);
        $to = MediaFolder::query()->create(['name' => 'To']);
        $fileId = $this->insertFile($from);

        $this->postJson(route('medias.move'), ['ids' => [$fileId], 'folder_id' => $to->id])->assertForbidden();

        $this->assertDatabaseHas('media', ['id' => $fileId, 'model_id' => $from->id]);
    }

    public function test_a_picture_uploaded_outside_any_folder_is_saved_as_webp_in_the_root_folder(): void
    {
        config(['media-library.disk_name' => 'public']);
        Storage::fake('public');
        $this->signInWithPermission('update_medias');

        $this->postJson(route('medias.update'), ['files' => [UploadedFile::fake()->image('photo.jpg', 600, 400)]])
            ->assertOk();

        $this->assertDatabaseHas('media', ['model_id' => 1, 'file_name' => 'photo.webp', 'mime_type' => 'image/webp']);
    }

    public function test_deleting_a_file_moves_it_to_the_trash_and_keeps_the_stored_file(): void
    {
        $this->signInWithPermission('delete_medias');
        $file = $this->storeFile();

        $this->deleteJson(route('medias.delete', $file))->assertOk();

        $this->assertNotNull(DB::table('media')->where('id', $file->id)->value('trashed_at'));
        Storage::disk('public')->assertExists($file->getPathRelativeToRoot());
    }

    public function test_bulk_deleting_moves_only_the_given_files_to_the_trash(): void
    {
        $this->signInWithPermission('bulk_delete_medias');
        $folder = MediaFolder::query()->create(['name' => 'Test']);
        $deletedId = $this->insertFile($folder);
        $keptId = $this->insertFile($folder);

        $this->postJson(route('delete_medias.bulk'), ['ids' => [$deletedId]])
            ->assertOk()
            ->assertJsonPath('message', '1 file(s) moved to the trash');

        $this->assertDatabaseMissing('media', ['id' => $deletedId, 'trashed_at' => null]);
        $this->assertDatabaseHas('media', ['id' => $keptId, 'trashed_at' => null]);
    }

    public function test_the_library_hides_trashed_files_and_the_trash_lists_only_them(): void
    {
        $this->signInWithPermission('view_medias');
        $folder = MediaFolder::query()->create(['name' => 'Test']);
        $keptId = $this->insertFile($folder);
        $trashedId = $this->insertFile($folder, trashed: true);

        $this->getJson(route('medias.index'))->assertOk()->assertJsonPath('data.*.id', [$keptId]);
        $this->getJson(route('medias.index', ['folder_id' => $folder->id]))->assertJsonPath('data.*.id', [$keptId]);
        $this->getJson(route('medias.index', ['trashed' => 1]))->assertJsonPath('data.*.id', [$trashedId]);
    }

    public function test_scrolling_the_library_shows_every_file_once_even_when_files_change_in_between(): void
    {
        $this->signInWithPermission('view_medias');
        $folder = MediaFolder::query()->create(['name' => 'Test']);
        $ids = array_map(fn (): int => $this->insertFile($folder), range(1, 5));

        $firstPage = $this->getJson(route('medias.index', ['per_page' => 2]))
            ->assertJsonPath('data.*.id', [$ids[4], $ids[3]]);
        $this->insertFile($folder);
        DB::table('media')->where('id', $ids[4])->delete();

        $secondPage = $this->getJson(route('medias.index', ['per_page' => 2, 'cursor' => $firstPage->json('next_cursor')]))
            ->assertJsonPath('data.*.id', [$ids[2], $ids[1]]);
        $this->getJson(route('medias.index', ['per_page' => 2, 'cursor' => $secondPage->json('next_cursor')]))
            ->assertJsonPath('data.*.id', [$ids[0]])
            ->assertJsonPath('next_cursor', null);
    }

    public function test_scrolling_the_trash_shows_files_deleted_at_the_same_moment_once(): void
    {
        $this->signInWithPermission('view_medias');
        $this->freezeSecond();
        $folder = MediaFolder::query()->create(['name' => 'Test']);
        $ids = array_map(fn (): int => $this->insertFile($folder, trashed: true), range(1, 3));

        $firstPage = $this->getJson(route('medias.index', ['trashed' => 1, 'per_page' => 2]))
            ->assertJsonPath('data.*.id', [$ids[2], $ids[1]]);
        $this->getJson(route('medias.index', ['trashed' => 1, 'per_page' => 2, 'cursor' => $firstPage->json('next_cursor')]))
            ->assertJsonPath('data.*.id', [$ids[0]]);
    }

    public function test_it_restores_a_trashed_file_to_its_folder(): void
    {
        $this->signInWithPermission('restore_medias');
        $folder = MediaFolder::query()->create(['name' => 'Test']);
        $fileId = $this->insertFile($folder, trashed: true);

        $this->postJson(route('medias.restore'), ['ids' => [$fileId]])->assertOk();

        $this->assertDatabaseHas('media', ['id' => $fileId, 'model_id' => $folder->id, 'trashed_at' => null]);
    }

    public function test_permanent_delete_removes_the_record_and_the_stored_file(): void
    {
        $this->signInWithPermission('force_delete_medias');
        $file = $this->storeFile(trashed: true);

        $this->postJson(route('medias.force_delete'), ['ids' => [$file->id]])->assertOk();

        $this->assertDatabaseMissing('media', ['id' => $file->id]);
        Storage::disk('public')->assertMissing($file->getPathRelativeToRoot());
    }

    public function test_permanent_delete_never_touches_a_file_that_is_not_in_the_trash(): void
    {
        $this->signInWithPermission('force_delete_medias');
        $file = $this->storeFile();

        $this->postJson(route('medias.force_delete'), ['ids' => [$file->id]])->assertOk();

        $this->assertDatabaseHas('media', ['id' => $file->id]);
        Storage::disk('public')->assertExists($file->getPathRelativeToRoot());
    }

    public function test_it_returns_403_for_trash_actions_when_the_user_can_only_delete(): void
    {
        $this->signInWithPermission('delete_medias');
        $fileId = $this->insertFile(MediaFolder::query()->create(['name' => 'Test']), trashed: true);

        $this->postJson(route('medias.restore'), ['ids' => [$fileId]])->assertForbidden();
        $this->postJson(route('medias.force_delete'), ['ids' => [$fileId]])->assertForbidden();

        $this->assertDatabaseMissing('media', ['id' => $fileId, 'trashed_at' => null]);
        $this->assertDatabaseCount('media', 1);
    }

    public function test_deleting_a_folder_keeps_its_trashed_files_restorable(): void
    {
        $this->signInWithPermission('delete_media_folders');
        $folder = MediaFolder::query()->create(['name' => 'Products']);
        $subFolder = MediaFolder::query()->create(['name' => 'Bags', 'parent_id' => $folder->id]);
        $fileId = $this->insertFile($subFolder, trashed: true);

        $this->deleteJson(route('media_folders.delete', $folder))->assertOk();

        $this->assertDatabaseMissing('media_folders', ['id' => $folder->id]);
        $this->assertDatabaseHas('media', ['id' => $fileId, 'model_id' => 1]);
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

    private function insertFile(MediaFolder $folder, ?string $modelType = null, ?int $modelId = null, bool $trashed = false): int
    {
        return DB::table('media')->insertGetId([
            'model_type' => $modelType ?? $folder->getMorphClass(),
            'model_id' => $modelId ?? $folder->id,
            'collection_name' => 'global_media',
            'name' => 'photo',
            'file_name' => 'photo.png',
            'disk' => 'public',
            'size' => 100,
            'created_at' => now(),
            'trashed_at' => $trashed ? now() : null,
        ]);
    }

    private function storeFile(bool $trashed = false): Media
    {
        Storage::fake('public');
        $folder = MediaFolder::query()->create(['name' => 'Stored']);
        $file = Media::query()->findOrFail($this->insertFile($folder, trashed: $trashed));
        Storage::disk('public')->put($file->getPathRelativeToRoot(), 'content');

        return $file;
    }
}

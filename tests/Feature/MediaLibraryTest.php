<?php

namespace Tests\Feature;

use App\Http\Controllers\Pos\Media\MediaController;
use App\Models\Ecommerce\MediaFolder\MediaFolder;
use App\Models\Setting\Setting;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\TestWith;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Tests\TestCase;

class MediaLibraryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('media_folders', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->timestamps();
        });

        Schema::create('media', function (Blueprint $table): void {
            $table->id();
            $table->morphs('model');
            $table->uuid()->nullable()->unique();
            $table->string('collection_name');
            $table->string('name');
            $table->string('file_name');
            $table->string('mime_type')->nullable();
            $table->string('disk');
            $table->string('conversions_disk')->nullable();
            $table->unsignedBigInteger('size');
            $table->json('manipulations');
            $table->json('custom_properties');
            $table->json('generated_conversions');
            $table->json('responsive_images');
            $table->unsignedInteger('order_column')->nullable();
            $table->nullableTimestamps();
            $table->timestamp('trashed_at')->nullable();
        });
    }

    public function test_a_folder_lists_only_its_own_files_not_other_models_with_the_same_id(): void
    {
        $folder = MediaFolder::query()->create(['name' => 'TOZO']);
        $this->insertMedia(MediaFolder::class, $folder->id, 'global_media', 'folder-photo');
        $this->insertMedia(Setting::class, $folder->id, 'company_logo', 'company-logo');

        $request = Request::create('/', 'GET', ['folder_id' => $folder->id]);
        $this->app->instance('request', $request);

        $listedNames = collect(app(MediaController::class)->allMedias($request)->items())->pluck('name');

        $this->assertSame(['folder-photo'], $listedNames->all());
    }

    #[TestWith(['../../../../public/clip.mp4'])]
    #[TestWith(['..\\..\\..\\..\\public\\clip.mp4'])]
    public function test_a_chunked_upload_cannot_write_outside_its_temporary_folder(string $fileName): void
    {
        config(['media-library.disk_name' => 'public']);
        Storage::fake('public');
        $folder = MediaFolder::query()->create(['name' => 'Videos']);

        $request = Request::create('/', 'POST', [
            'chunkIndex' => 0,
            'totalChunks' => 1,
            'fileId' => 'test-upload',
            'fileName' => $fileName,
        ], [], ['chunk' => UploadedFile::fake()->create('chunk', 10, 'video/mp4')]);

        app(MediaController::class)->uploadMediaChunk($request, $folder->id);

        $this->assertFileDoesNotExist(public_path('clip.mp4'));
        $this->assertSame('clip.mp4', Media::query()->sole()->file_name);
    }

    public function test_an_upload_over_10_mb_is_refused_with_a_clear_message(): void
    {
        $folder = MediaFolder::query()->create(['name' => 'Photos']);
        $request = Request::create('/', 'POST', [], [], [
            'files' => [UploadedFile::fake()->create('photo.jpg', 10241, 'image/jpeg')],
        ]);

        try {
            app(MediaController::class)->updateMedia($request, $folder->id);
            $this->fail('The oversized upload was accepted.');
        } catch (ValidationException $exception) {
            $this->assertSame(['files.0' => ['Each file must be 10 MB or smaller.']], $exception->errors());
        }

        $this->assertSame(0, Media::query()->count());
    }

    private function insertMedia(string $modelType, int $modelId, string $collection, string $name): void
    {
        DB::table('media')->insert([
            'model_type' => $modelType,
            'model_id' => $modelId,
            'collection_name' => $collection,
            'name' => $name,
            'file_name' => "{$name}.png",
            'mime_type' => 'image/png',
            'disk' => 'public',
            'size' => 100,
            'manipulations' => '[]',
            'custom_properties' => '[]',
            'generated_conversions' => '[]',
            'responsive_images' => '[]',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}

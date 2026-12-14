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
            $this->upload($request, $folder);
            $this->fail('The oversized upload was accepted.');
        } catch (ValidationException $exception) {
            $this->assertSame(['files.0' => ['Each file must be 10 MB or smaller.']], $exception->errors());
        }

        $this->assertSame(0, Media::query()->count());
    }

    #[TestWith(['jpg'])]
    #[TestWith(['png'])]
    public function test_an_uploaded_picture_is_saved_as_a_smaller_webp(string $extension): void
    {
        $media = $this->uploadFile($this->picture("Red Bag.{$extension}", 4000, 800));

        $this->assertSame('Red Bag', $media->name);
        $this->assertSame('Red-Bag.webp', $media->file_name);
        $this->assertSame('image/webp', $media->mime_type);

        $stored = Storage::disk('public')->get($media->getPathRelativeToRoot());
        $this->assertSame([2560, 512], array_slice(getimagesizefromstring($stored), 0, 2));
    }

    public function test_a_full_width_banner_keeps_its_resolution(): void
    {
        $media = $this->uploadFile($this->picture('banner.png', 2560, 600));

        $this->assertSame('image/webp', $media->mime_type);
        $stored = Storage::disk('public')->get($media->getPathRelativeToRoot());
        $this->assertSame([2560, 600], array_slice(getimagesizefromstring($stored), 0, 2));
    }

    public function test_a_small_picture_is_never_made_bigger(): void
    {
        $media = $this->uploadFile($this->picture('icon.png', 300, 200));

        $stored = Storage::disk('public')->get($media->getPathRelativeToRoot());
        $this->assertSame([300, 200], array_slice(getimagesizefromstring($stored), 0, 2));
    }

    public function test_a_transparent_png_stays_transparent(): void
    {
        $image = imagecreatetruecolor(400, 400);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagefilledellipse($image, 200, 200, 200, 200, imagecolorallocate($image, 200, 30, 30));

        $media = $this->uploadFile($this->fileFrom('logo.png', fn (string $path) => imagepng($image, $path, 0)));

        $this->assertSame('image/webp', $media->mime_type);
        $stored = imagecreatefromstring(Storage::disk('public')->get($media->getPathRelativeToRoot()));
        $this->assertSame(127, imagecolorsforindex($stored, imagecolorat($stored, 5, 5))['alpha']);
        $this->assertSame(0, imagecolorsforindex($stored, imagecolorat($stored, 200, 200))['alpha']);
    }

    public function test_the_original_is_kept_when_webp_would_not_be_smaller(): void
    {
        $image = imagecreatetruecolor(300, 300);
        $media = $this->uploadFile($this->fileFrom('dot.png', function (string $path) use ($image): void {
            imagetruecolortopalette($image, false, 2);
            imagepng($image, $path, 9);
        }));

        $this->assertSame('dot.png', $media->file_name);
    }

    public function test_a_damaged_picture_is_still_uploaded_as_it_is(): void
    {
        $contents = substr($this->picture('broken.png', 300, 200)->getContent(), 0, 60);

        $media = $this->uploadFile(UploadedFile::fake()->createWithContent('broken.png', $contents));

        $this->assertSame('broken.png', $media->file_name);
        $this->assertSame($contents, Storage::disk('public')->get($media->getPathRelativeToRoot()));
    }

    public function test_other_files_are_not_converted(): void
    {
        $media = $this->uploadFile(UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'));

        $this->assertSame('logo.svg', $media->file_name);
    }

    private function upload(Request $request, MediaFolder $folder): void
    {
        $this->app->call([app(MediaController::class), 'updateMedia'], ['request' => $request, 'folderId' => $folder->id]);
    }

    private function uploadFile(UploadedFile $file): Media
    {
        config(['media-library.disk_name' => 'public']);
        Storage::fake('public');
        $folder = MediaFolder::query()->create(['name' => 'Photos']);

        $this->upload(Request::create('/', 'POST', [], [], ['files' => [$file]]), $folder);

        return Media::query()->sole();
    }

    private function picture(string $name, int $width, int $height): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        for ($x = 0; $x < $width; $x += 10) {
            imagefilledrectangle($image, $x, 0, $x + 9, $height, imagecolorallocate($image, $x % 255, 120, 255 - $x % 255));
        }

        return $this->fileFrom($name, fn (string $path) => str_ends_with($name, '.png')
            ? imagepng($image, $path, 0)
            : imagejpeg($image, $path, 100));
    }

    private function fileFrom(string $name, callable $write): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'picture');
        $write($path);
        $contents = (string) file_get_contents($path);
        unlink($path);

        return UploadedFile::fake()->createWithContent($name, $contents);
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

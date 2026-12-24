<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\Website\RevalidateWebsiteJob;
use App\Models\Pos\Blog\BlogPost;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Pictures pasted into an editor text are kept as files, not inside the text.
 */
class PastedPicturesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['media-library.disk_name' => 'public']);
        Storage::fake('public');
        Queue::fake();
        $this->buildSchema();
    }

    public function test_saving_a_post_uploads_its_pasted_pictures_and_links_to_them(): void
    {
        $post = $this->createPost('<p>Before</p><img class="wide" src="'.$this->pastedPicture().'" alt="Phone"><p>After</p>');

        $media = DB::table('media')->sole();
        $this->assertMatchesRegularExpression(
            '~^<p>Before</p><img class="wide" src="http[^"]+/'.preg_quote($media->file_name, '~').'" alt="Phone"><p>After</p>$~',
            $post->fresh()->content
        );
        Storage::disk('public')->assertExists("{$media->id}/{$media->file_name}");
    }

    public function test_the_same_picture_is_uploaded_once(): void
    {
        $picture = '<img src="'.$this->pastedPicture().'">';

        $post = $this->createPost($picture.$picture);
        $post->update(['content' => $picture.'<p>Edited</p>']);

        $this->assertDatabaseCount('media', 1);
        $this->assertStringNotContainsString('data:image', $post->fresh()->content);
    }

    public function test_text_that_is_not_a_readable_picture_is_left_alone(): void
    {
        $content = '<p>Use data:image/png in CSS</p><img src="data:image/png;base64,bm90IGEgcGljdHVyZQ==">';

        $this->assertSame($content, $this->createPost($content)->fresh()->content);
        $this->assertDatabaseCount('media', 0);
    }

    public function test_a_picture_cut_off_at_the_end_of_the_text_is_removed(): void
    {
        $post = $this->createPost('<p>Text</p><img src="'.substr($this->pastedPicture(), 0, 60));

        $this->assertSame('<p>Text</p>', $post->fresh()->content);
    }

    public function test_the_command_cleans_old_texts_and_refreshes_their_page_without_changing_the_date(): void
    {
        $this->insertOldPost();

        $this->artisan('pictures:extract-pasted', ['--only' => 'blog'])->assertSuccessful();

        $post = DB::table('blog_posts')->sole();
        $this->assertStringNotContainsString('data:image', $post->content);
        $this->assertSame('2026-01-01 00:00:00', $post->updated_at);
        Queue::assertPushed(RevalidateWebsiteJob::class, 1);
    }

    public function test_a_dry_run_changes_nothing(): void
    {
        $this->insertOldPost();

        $this->artisan('pictures:extract-pasted', ['--only' => 'blog', '--dry-run' => true])->assertSuccessful();

        $this->assertStringContainsString('data:image', DB::table('blog_posts')->sole()->content);
        $this->assertDatabaseCount('media', 0);
    }

    private function createPost(string $content): BlogPost
    {
        return BlogPost::query()->create(['title' => 'Phone', 'content' => $content]);
    }

    private function insertOldPost(): void
    {
        DB::table('blog_posts')->insert([
            'title' => 'Old', 'slug' => 'old', 'content' => '<img src="'.$this->pastedPicture().'">', 'updated_at' => '2026-01-01 00:00:00',
        ]);
    }

    private function pastedPicture(): string
    {
        $image = imagecreatetruecolor(40, 30);
        ob_start();
        imagepng($image);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }

    private function buildSchema(): void
    {
        Schema::create('blog_posts', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->string('slug');
            $table->longText('content');
            $table->timestamps();
            $table->softDeletes();
        });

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
}

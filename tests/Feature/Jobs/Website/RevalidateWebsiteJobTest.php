<?php

declare(strict_types=1);

namespace Tests\Feature\Jobs\Website;

use App\Jobs\Website\RevalidateWebsiteJob;
use App\Models\Ecommerce\PopupDialog\PopupDialog;
use App\Models\Pos\News\News;
use App\Models\Pos\Page\Page;
use App\Models\Pos\Product\Product;
use App\Models\Pos\Seo\Seo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RevalidateWebsiteJobTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['app.frontend_url' => 'https://shop.test', 'app.revalidation_secret' => 'top-secret']);
    }

    public function test_it_sends_the_change_with_the_secret(): void
    {
        Http::fake();

        (new RevalidateWebsiteJob(['type' => 'product', 'slug' => 'Galaxy-S26']))->handle();

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://shop.test/api/revalidate'
            && $request->data() === ['type' => 'product', 'slug' => 'Galaxy-S26', 'secret' => 'top-secret']);
    }

    #[DataProvider('temporaryFailures')]
    public function test_it_tries_again_later_when_the_website_is_unavailable(int $status): void
    {
        Http::fake(['*' => Http::response('', $status)]);
        $job = (new RevalidateWebsiteJob(['type' => 'shop']))->withFakeQueueInteractions();

        $job->handle();

        $job->assertReleased(RevalidateWebsiteJob::RETRY_DELAYS[0]);
    }

    /**
     * @return array<string, array{int}>
     */
    public static function temporaryFailures(): array
    {
        return ['restarting' => [502], 'error' => [500], 'too many requests' => [429]];
    }

    public function test_it_tries_again_later_when_the_website_does_not_answer(): void
    {
        Http::fake(['*' => Http::failedConnection()]);
        $job = (new RevalidateWebsiteJob(['type' => 'shop']))->withFakeQueueInteractions();

        $job->handle();

        $job->assertReleased(RevalidateWebsiteJob::RETRY_DELAYS[0]);
    }

    public function test_it_does_not_repeat_a_request_the_website_refuses(): void
    {
        Http::fake(['*' => Http::response(['message' => 'Unauthorized'], 401)]);
        $job = (new RevalidateWebsiteJob(['type' => 'shop']))->withFakeQueueInteractions();

        $job->handle();

        $job->assertNotReleased();
        Http::assertSentCount(1);
    }

    public function test_a_page_the_website_does_not_know_refreshes_every_page_instead(): void
    {
        Queue::fake();
        Http::fake(['*' => Http::response(['message' => 'Unknown seo page: login'], 400)]);

        (new RevalidateWebsiteJob(['type' => 'page-seo', 'slug' => 'login']))->handle();

        Queue::assertPushed(RevalidateWebsiteJob::class, fn (RevalidateWebsiteJob $job): bool => $job->payload === ['type' => 'page-seo']);
    }

    public function test_popups_and_news_use_the_type_names_the_website_accepts(): void
    {
        Queue::fake();

        (new PopupDialog)->revalidateFrontendCache();
        (new News)->forceFill(['slug' => 'Big-News'])->revalidateFrontendCache();

        $this->assertSame([['type' => 'popup-dialog'], ['type' => 'news', 'slug' => 'Big-News']], $this->queuedPayloads());
    }

    public function test_only_pages_of_the_tekzo_website_are_sent(): void
    {
        Schema::dropAllTables();
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('slug');
        });
        DB::table('tenants')->insert([['id' => 3, 'slug' => 'salamat-innovation'], ['id' => 4, 'slug' => 'tekzo']]);
        Queue::fake();

        (new Page)->forceFill(['slug' => 'about-us', 'tenant_id' => 3])->revalidateFrontendCache();
        (new Page)->forceFill(['slug' => 'faq', 'tenant_id' => 4])->revalidateFrontendCache();

        $this->assertSame([['type' => 'page-seo', 'slug' => 'faq']], $this->queuedPayloads());
    }

    public function test_renaming_a_product_and_changing_its_seo_refresh_both_addresses(): void
    {
        Schema::dropAllTables();
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('product_name');
            $table->string('slug');
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('seo', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->nullable();
            $table->morphs('model');
            $table->string('title')->nullable();
            $table->timestamps();
        });
        DB::table('products')->insert(['id' => 1, 'product_name' => 'Old', 'slug' => 'Old-Name']);
        Queue::fake([RevalidateWebsiteJob::class]);

        Product::query()->find(1)->update(['slug' => 'new-name']);
        Seo::query()->create(['model_type' => Product::class, 'model_id' => 1, 'title' => 'New']);

        $this->assertSame([
            ['type' => 'product', 'slug' => 'Old-Name'],
            ['type' => 'product', 'slug' => 'new-name'],
        ], $this->queuedPayloads());
    }

    /**
     * @return list<array<string, string>>
     */
    private function queuedPayloads(): array
    {
        return Queue::pushed(RevalidateWebsiteJob::class)->map(fn (RevalidateWebsiteJob $job): array => $job->payload)->values()->all();
    }
}

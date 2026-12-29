<?php

namespace Tests\Feature;

use App\Jobs\Product\MakeProductsSearchable;
use App\Models\Pos\Product\Product;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\FakesMeilisearch;
use Tests\TestCase;

class ProductSearchIndexTest extends TestCase
{
    use FakesMeilisearch;

    private const string ADD = '/indexes/products/documents';

    private const string REMOVE = '/indexes/products/documents/delete-batch';

    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropAllTables();

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('category_id')->nullable();
            $table->unsignedBigInteger('brand_id')->nullable();
            $table->string('product_name')->nullable();
            $table->string('slug')->nullable();
            $table->string('headline')->nullable();
            $table->string('product_image')->nullable();
            $table->text('short_description')->nullable();
            $table->string('status')->default('1');
            $table->boolean('is_ecommerce')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        DB::table('categories')->insert(['id' => 1, 'name' => 'Phones']);
        DB::table('brands')->insert(['id' => 1, 'name' => 'Apple']);

        $this->fakeMeilisearch();
    }

    public function test_creating_an_ecommerce_product_adds_it_to_the_search_index(): void
    {
        $product = $this->createProduct();

        $this->assertEquals([[[
            'id' => $product->id,
            'name' => 'iPhone 16 Pro-Max',
            'slug' => 'iphone-16-pro-max',
            'headline' => null,
            'product_image' => null,
            'short_description' => null,
            'category' => 'Phones',
            'brand' => 'Apple',
            'status' => '1',
            'name_words' => 'iphone 16 promax',
        ]]], $this->meilisearchData(self::ADD));
    }

    public function test_updating_a_product_reindexes_it(): void
    {
        $product = $this->createProduct();

        $product->update(['product_name' => 'iPhone 17']);

        $this->assertSame('iPhone 17', $this->meilisearchData(self::ADD)[1][0]['name']);
    }

    public function test_disabling_ecommerce_removes_the_product_from_the_index(): void
    {
        $product = $this->createProduct();

        $product->update(['is_ecommerce' => false]);

        $this->assertSame([[$product->id]], $this->meilisearchData(self::REMOVE));
    }

    public function test_saving_a_product_that_was_loaded_without_the_ecommerce_column_keeps_it_in_the_index(): void
    {
        $id = $this->createProduct()->id;

        Product::query()->select(['id', 'product_name'])->find($id)->update(['product_name' => 'iPhone 17']);

        $this->assertSame([], $this->meilisearchData(self::REMOVE));
        $this->assertCount(2, $this->meilisearchData(self::ADD));
    }

    public function test_deleting_a_product_removes_it_from_the_index(): void
    {
        $product = $this->createProduct();

        $product->delete();

        $this->assertSame([[$product->id]], $this->meilisearchData(self::REMOVE));
    }

    public function test_a_rolled_back_product_is_never_indexed(): void
    {
        DB::beginTransaction();
        $this->createProduct();
        DB::rollBack();

        $this->assertSame([], $this->meilisearchRequests);
    }

    public function test_saving_a_product_queues_its_search_index_sync_with_later_retries(): void
    {
        Queue::fake();

        $product = $this->createProduct();

        Queue::assertPushed(MakeProductsSearchable::class, fn (MakeProductsSearchable $job): bool => $job->models->modelKeys() === [$product->id]
            && $job->tries === 5
            && $job->backoff === [30, 120, 300, 900]);
        $this->assertSame([], $this->meilisearchRequests);
    }

    public function test_a_late_retry_does_not_put_back_a_product_taken_off_the_website(): void
    {
        $product = $this->createProduct();
        $job = new MakeProductsSearchable($product->newCollection([$product]));
        $product->update(['is_ecommerce' => false]);
        $this->fakeMeilisearch();

        $job->handle();

        $this->assertSame([], $this->meilisearchRequests);
    }

    public function test_the_safety_net_resends_recently_changed_products(): void
    {
        $recent = $this->createProduct();
        $hidden = $this->createProduct(['product_name' => 'Hidden case', 'is_ecommerce' => false]);
        $deleted = $this->createProduct(['product_name' => 'Deleted case']);
        $deleted->delete();
        $old = $this->createProduct(['product_name' => 'Old charger']);
        DB::table('products')->where('id', $old->id)->update(['updated_at' => now()->subHour()]);
        $this->fakeMeilisearch();

        $this->artisan('products:sync-search-index', ['--minutes' => 15])->assertSuccessful();

        $this->assertSame([$recent->id], array_column($this->meilisearchData(self::ADD)[0], 'id'));
        $this->assertSame([[$hidden->id, $deleted->id]], $this->meilisearchData(self::REMOVE));
    }

    public function test_the_full_sync_resends_every_product(): void
    {
        $products = [$this->createProduct()->id, $this->createProduct(['product_name' => 'Old charger'])->id];
        DB::table('products')->where('id', $products[1])->update(['updated_at' => now()->subYear()]);
        $this->fakeMeilisearch();

        $this->artisan('products:sync-search-index', ['--all' => true])->assertSuccessful();

        $this->assertSame($products, array_column($this->meilisearchData(self::ADD)[0], 'id'));
    }

    public function test_the_safety_net_reports_failure_when_meilisearch_is_down(): void
    {
        $this->createProduct();
        $this->fakeMeilisearch(['message' => 'down'], 503);

        $this->artisan('products:sync-search-index')->assertFailed();
    }

    private function createProduct(array $attributes = []): Product
    {
        return Product::create([
            'product_name' => 'iPhone 16 Pro-Max',
            'slug' => 'iphone-16-pro-max',
            'category_id' => 1,
            'brand_id' => 1,
            'status' => '1',
            'is_ecommerce' => true,
            ...$attributes,
        ]);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Services\Product;

use App\Models\User;
use App\Services\Product\ProductService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProductServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropAllTables();

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('product_name');
            $table->string('headline')->nullable();
            $table->text('long_description')->nullable();
            $table->text('short_description')->nullable();
            $table->text('tag')->nullable();
            $table->integer('warranty_day')->nullable();
            $table->integer('booking_amount')->nullable();
            $table->integer('purchase_point')->nullable();
            $table->text('warranty_text')->nullable();
            $table->string('service_warranty')->nullable();
            $table->string('product_image')->nullable();
            $table->unsignedBigInteger('category_id')->nullable();
            $table->unsignedBigInteger('brand_id')->nullable();
            $table->string('slug')->nullable();
            $table->boolean('is_ecommerce')->default(true);
            $table->unsignedBigInteger('added_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function test_creating_a_product_records_who_added_it(): void
    {
        Queue::fake();
        $this->actingAs((new User)->forceFill(['id' => 42]));

        app(ProductService::class)->createProduct(new Request(['name' => 'Oraimo SpaceBuds 2']));

        $this->assertDatabaseHas('products', ['product_name' => 'Oraimo SpaceBuds 2', 'added_by' => 42]);
    }
}

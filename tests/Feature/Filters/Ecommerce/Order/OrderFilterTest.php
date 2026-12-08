<?php

namespace Tests\Feature\Filters\Ecommerce\Order;

use App\Filters\Ecommerce\Order\OrderFilter;
use App\Models\Ecommerce\Order\Order;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OrderFilterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropAllTables();

        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            $table->softDeletes();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('contact_id');
            $table->string('invoice_number');
            $table->string('address')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('product_name');
            $table->softDeletes();
        });

        Schema::create('order_lists', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('product_id');
            $table->timestamps();
            $table->softDeletes();
        });

        DB::table('contacts')->insert(['id' => 1, 'name' => 'Nazmul Hasan', 'phone' => '01893478172']);
        $this->createOrder('ORD-1', 'Anker Zolo 20w Adapter');
        $this->createOrder('ORD-2', 'VOLTME Revo 20 Mini');
    }

    /**
     * @param  list<string>  $expected
     */
    #[DataProvider('searches')]
    public function test_search_matches_orders(string $search, array $expected): void
    {
        $this->assertSame($expected, $this->search($search));
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function searches(): array
    {
        return [
            'product name' => ['Anker Zolo', ['ORD-1']],
            'product words in any order' => ['adapter  anker', ['ORD-1']],
            'words from different products' => ['anker voltme', []],
            'order number' => ['ORD-2', ['ORD-2']],
            'customer name' => ['Nazmul Hasan', ['ORD-1', 'ORD-2']],
        ];
    }

    public function test_search_finds_orders_of_a_deleted_product(): void
    {
        DB::table('products')->where('product_name', 'VOLTME Revo 20 Mini')->update(['deleted_at' => now()]);

        $this->assertSame(['ORD-2'], $this->search('voltme'));
    }

    public function test_search_ignores_lines_removed_from_the_order(): void
    {
        DB::table('order_lists')->where('order_id', 2)->update(['deleted_at' => now()]);

        $this->assertSame([], $this->search('voltme'));
    }

    public function test_product_search_keeps_the_constraints_of_the_caller(): void
    {
        $this->createOrder('ORD-3', 'Anker Nano', status: 2);
        request()->merge(['search' => 'anker']);

        $orders = Order::query()->where('status', 2)->filters(new OrderFilter)->pluck('invoice_number')->all();

        $this->assertSame(['ORD-3'], $orders);
    }

    /**
     * @return list<string>
     */
    private function search(string $search): array
    {
        request()->merge(['search' => $search]);

        return Order::query()->filters(new OrderFilter)->orderBy('id')->pluck('invoice_number')->all();
    }

    private function createOrder(string $invoiceNumber, string $productName, int $status = 1): void
    {
        $orderId = DB::table('orders')->insertGetId(['contact_id' => 1, 'invoice_number' => $invoiceNumber, 'status' => $status]);
        $productId = DB::table('products')->insertGetId(['product_name' => $productName]);
        DB::table('order_lists')->insert(['order_id' => $orderId, 'product_id' => $productId]);
    }
}

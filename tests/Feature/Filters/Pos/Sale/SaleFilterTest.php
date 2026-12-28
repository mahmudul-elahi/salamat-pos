<?php

namespace Tests\Feature\Filters\Pos\Sale;

use App\Filters\Pos\Sale\SaleFilter;
use App\Models\Pos\Sale\Sale;
use App\Models\Pos\SaleReturn\SaleReturn;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SaleFilterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropAllTables();

        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone')->nullable();
            $table->softDeletes();
        });

        foreach (['sales', 'sale_returns'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('contact_id')->nullable();
                $table->unsignedBigInteger('tenant_id')->default(1);
                $table->integer('invoice_number');
                $table->string('full_invoice_number');
                $table->softDeletes();
            });
        }

        foreach (['sale_items' => 'sale_id', 'sale_return_items' => 'sale_return_id'] as $name => $foreignKey) {
            Schema::create($name, function (Blueprint $table) use ($foreignKey) {
                $table->id();
                $table->unsignedBigInteger($foreignKey);
                $table->string('serial_number')->nullable();
                $table->softDeletes();
            });
        }
    }

    /**
     * @param  list<string>  $expected
     */
    #[DataProvider('searches')]
    public function test_search_finds_sales(string $search, array $expected): void
    {
        $this->createRecords('sales', 'sale_items', 'sale_id');
        request()->merge(['search' => $search]);

        $invoices = (new SaleFilter)->apply(Sale::query())->orderBy('id')->pluck('full_invoice_number')->all();

        $this->assertSame($expected, $invoices);
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function searches(): array
    {
        return [
            'customer name' => ['Abdur Razzak', ['PS-001066', 'PS-003818']],
            'part of the name in small letters' => ['razzak', ['PS-001066', 'PS-003818']],
            'extra spaces in the name' => [' Abdur  Razzak ', ['PS-001066', 'PS-003818']],
            'phone' => ['01711556256', ['PS-003818']],
            'phone typed with the country code' => ['+8801711556256', ['PS-003818']],
            'phone typed with spaces and dashes' => ['01711-556 256', ['PS-003818']],
            'phone saved with the country code' => ['01801861899', ['PS-002000']],
            'invoice number leaves out phones containing it' => ['3818', ['PS-003818']],
            'serial number' => ['5855616547', ['PS-003818']],
            'unknown customer' => ['Nobody Here', []],
        ];
    }

    public function test_customer_search_keeps_the_shop_filter(): void
    {
        $this->createRecords('sales', 'sale_items', 'sale_id');
        request()->merge(['search' => 'Abdur Razzak', 'shop' => '7']);

        $invoices = (new SaleFilter)->apply(Sale::query())->pluck('full_invoice_number')->all();

        $this->assertSame(['PS-003818'], $invoices);
    }

    public function test_search_finds_sale_returns_by_customer(): void
    {
        $this->createRecords('sale_returns', 'sale_return_items', 'sale_return_id');
        request()->merge(['search' => '01711556256']);

        $invoices = (new SaleFilter)->apply(SaleReturn::query())->pluck('full_invoice_number')->all();

        $this->assertSame(['PS-003818'], $invoices);
    }

    private function createRecords(string $table, string $itemTable, string $foreignKey): void
    {
        DB::table('contacts')->insert([
            ['id' => 1, 'name' => 'Abdur Razzak', 'phone' => '01600036335'],
            ['id' => 2, 'name' => 'Abdur Razzak', 'phone' => '01711556256'],
            ['id' => 3, 'name' => 'Karim Uddin', 'phone' => '+8801801861899'],
            ['id' => 4, 'name' => 'Rahim Mia', 'phone' => '01913818000'],
        ]);
        DB::table($table)->insert([
            ['id' => 1, 'contact_id' => 1, 'tenant_id' => 1, 'invoice_number' => 1066, 'full_invoice_number' => 'PS-001066'],
            ['id' => 2, 'contact_id' => 3, 'tenant_id' => 1, 'invoice_number' => 2000, 'full_invoice_number' => 'PS-002000'],
            ['id' => 3, 'contact_id' => 2, 'tenant_id' => 7, 'invoice_number' => 3818, 'full_invoice_number' => 'PS-003818'],
            ['id' => 4, 'contact_id' => 4, 'tenant_id' => 1, 'invoice_number' => 3900, 'full_invoice_number' => 'PS-003900'],
        ]);
        DB::table($itemTable)->insert([$foreignKey => 3, 'serial_number' => '5855616547']);
    }
}

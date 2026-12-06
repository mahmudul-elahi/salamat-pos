<?php

namespace Tests\Feature\Services\Pos\Sale;

use App\Models\Pos\Product\ProductSerial;
use App\Models\Pos\Sale\Sale;
use App\Services\Pos\Sale\SaleService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Selling a serial that is not in stock must tell the user why, instead of the old
 * generic "not available for sale" (which reached users only as a 500).
 */
class SerialUnavailableMessageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropAllTables();

        Schema::create('product_serials', function (Blueprint $table) {
            $table->id();
            $table->string('serial_number');
            $table->unsignedBigInteger('product_variant_id')->nullable();
            $table->timestamps();
        });

        Schema::create('tenant_product_serials', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('product_serial_id');
            $table->string('status');
            $table->timestamps();
        });
    }

    private function messageFor(string $serial, array $rows, int $tenantId = 6): string
    {
        $id = DB::table('product_serials')->insertGetId(['serial_number' => $serial]);
        foreach ($rows as [$tenant, $status]) {
            DB::table('tenant_product_serials')->insert(['tenant_id' => $tenant, 'product_serial_id' => $id, 'status' => $status]);
        }

        $method = new ReflectionMethod(SaleService::class, 'serialUnavailableMessage');

        return $method->invoke(new SaleService(new Sale), ProductSerial::query()->findOrFail($id), ['tenant_id' => $tenantId], true);
    }

    public function test_sold_serial_says_already_sold(): void
    {
        $this->assertSame('Serial AKDC4Y0G26507610 is already sold.', $this->messageFor('AKDC4Y0G26507610', [[6, 'sale']]));
    }

    public function test_uses_the_selling_branch_status_not_another_branch(): void
    {
        // Transferred out of branch 5 into branch 6, then sold by branch 6.
        $this->assertSame('Serial 5421602763 is already sold.', $this->messageFor('5421602763', [[5, 'transfer'], [6, 'sale']], 6));
    }

    public function test_transferred_serial_names_the_transfer(): void
    {
        $this->assertSame('Serial X1 was transferred to another branch.', $this->messageFor('X1', [[5, 'transfer']], 5));
    }

    public function test_returned_to_supplier(): void
    {
        $this->assertSame('Serial X2 was returned to the supplier.', $this->messageFor('X2', [[6, 'purchase_return']]));
    }

    public function test_serial_never_in_this_branch(): void
    {
        $this->assertSame("Serial X3 is not in this branch's stock.", $this->messageFor('X3', [[5, 'purchase']], 6));
    }

    public function test_latest_status_wins(): void
    {
        $this->assertSame('Serial X4 is already sold.', $this->messageFor('X4', [[6, 'purchase'], [6, 'sale']]));
    }
}

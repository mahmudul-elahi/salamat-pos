<?php

namespace Tests\Feature\Filters\Product;

use App\Filters\Landlord\Product\ProductFilter as SelectProductFilter;
use App\Filters\Pos\Product\ProductFilter;
use App\Models\Pos\Product\Product;
use App\Models\Pos\Sale\SaleItem;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProductNameSearchTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropAllTables();

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('product_name');
            $table->integer('status')->default(1);
            $table->integer('a_status')->default(1);
            $table->softDeletes();
        });

        DB::table('products')->insert([
            ['product_name' => 'Oraimo OmniBlend 4-in-1 Multifunctional Blender'],
            ['product_name' => 'Oraimo Watch 4 Lite'],
            ['product_name' => 'Anker Zolo 20w Adapter'],
            ['product_name' => 'Oraimo CAKT Charger ( OCW-5451ECC )'],
        ]);
    }

    /**
     * @param  list<string>  $expected
     */
    #[DataProvider('searches')]
    public function test_it_finds_products_by_name(string $search, array $expected): void
    {
        request()->merge(['search' => $search]);

        foreach ([new ProductFilter, new SelectProductFilter] as $filter) {
            $names = $filter->apply(Product::query())->orderByDesc('id')->paginate()->pluck('product_name')->all();

            $this->assertSame($expected, $names);
        }
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function searches(): array
    {
        $blender = 'Oraimo OmniBlend 4-in-1 Multifunctional Blender';
        $watch = 'Oraimo Watch 4 Lite';
        $adapter = 'Anker Zolo 20w Adapter';
        $charger = 'Oraimo CAKT Charger ( OCW-5451ECC )';

        return [
            'closest match first when no name has every word' => [
                'Oraimo 4-in-1 Multifunctional Blending Master (OBL-581A)', [$blender, $charger, $watch],
            ],
            'only full matches when a name has every word' => ['lite oraimo', [$watch]],
            'brackets around a word are ignored' => ['Oraimo (OCW-5451ECC)', [$charger]],
            'short words alone do not match' => ['Nokia 4', []],
            'punctuation only does not filter' => ['( -', [$charger, $adapter, $watch, $blender]],
        ];
    }

    public function test_the_status_filter_only_narrows_the_search(): void
    {
        DB::table('products')->insert([
            ['product_name' => 'Anker Soundcore', 'status' => 1, 'a_status' => 5],
            ['product_name' => 'Oraimo Trimmer', 'status' => 1, 'a_status' => 5],
            ['product_name' => 'Oraimo Kettle', 'status' => 5, 'a_status' => 1],
        ]);
        request()->merge(['search' => 'Oraimo', 'status' => '5']);

        $names = new ProductFilter()->apply(Product::query())->orderBy('id')->pluck('product_name')->all();

        $this->assertSame(['Oraimo Trimmer', 'Oraimo Kettle'], $names);
    }

    public function test_reports_on_other_models_keep_the_strict_match(): void
    {
        request()->merge(['search' => 'Oraimo Master']);

        $query = new ProductFilter()->apply(SaleItem::query());

        $this->assertContains('%Master%', $query->getBindings());
        $this->assertStringNotContainsString(' or ', $query->toSql());
        $this->assertEmpty($query->getQuery()->orders);
    }
}

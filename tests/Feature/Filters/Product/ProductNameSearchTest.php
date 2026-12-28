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

    /**
     * @param  list<string>  $expected
     */
    #[DataProvider('spacings')]
    public function test_spacing_does_not_matter_and_the_closest_name_comes_first(string $search, array $expected): void
    {
        DB::table('products')->delete();
        foreach (['Black Shark Pure Loop', 'Black Shark GT 3', 'Black Shark S3', 'Black Shark S3 Classic', 'Black Shark Buds 3', 'Black Shark OpenAir'] as $name) {
            DB::table('products')->insert(['product_name' => $name]);
        }
        request()->merge(['search' => $search]);

        $names = new ProductFilter()->apply(Product::query())->orderByDesc('id')->pluck('product_name')->all();

        $this->assertSame($expected, $names);
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function spacings(): array
    {
        return [
            'written as one word' => ['Black Shark PureLoop', ['Black Shark Pure Loop']],
            'everything as one word' => ['blacksharkpureloop', ['Black Shark Pure Loop']],
            'with a dash' => ['pure-loop', ['Black Shark Pure Loop']],
            'with a space the name does not have' => ['open air', ['Black Shark OpenAir']],
            'a short word' => ['gt3', ['Black Shark GT 3']],
            'the exact name before longer ones, and not "Buds 3"' => ['Black Shark S3', ['Black Shark S3', 'Black Shark S3 Classic']],
            'closest first when one word is unknown' => ['PureLoop Black Shark Strap', ['Black Shark Pure Loop', 'Black Shark OpenAir', 'Black Shark Buds 3', 'Black Shark S3 Classic', 'Black Shark S3', 'Black Shark GT 3']],
        ];
    }

    /**
     * @param  list<string>  $expected
     */
    #[DataProvider('joinedWords')]
    public function test_joined_words_are_found_when_the_name_has_something_between_them(string $search, array $expected): void
    {
        foreach (['Haier ES30H-CK3(BD) 30 Litre Geyser', 'Haier 50 Litre Water Heater Geyser - ES50H-CK3(BD)', 'Haier 30 Litre Microwave'] as $name) {
            DB::table('products')->insert(['product_name' => $name]);
        }
        request()->merge(['search' => $search]);

        $names = new ProductFilter()->apply(Product::query())->orderByDesc('id')->pluck('product_name')->all();

        $this->assertSame($expected, $names);
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function joinedWords(): array
    {
        $geyser = 'Haier ES30H-CK3(BD) 30 Litre Geyser';
        $bigGeyser = 'Haier 50 Litre Water Heater Geyser - ES50H-CK3(BD)';
        $microwave = 'Haier 30 Litre Microwave';

        return [
            'a letter missing' => ['Haie30LitreGeyser', [$geyser]],
            'without capitals' => ['haier30litregeyser', [$geyser]],
            'with dashes' => ['haier-30-litre-geyser', [$geyser]],
            'next to other words' => ['Haier50Litre Geyser', [$bigGeyser]],
            'closest first when one part is unknown' => ['Hayer50LitreGeyser', [$bigGeyser, $geyser, $microwave]],
            'a single letter or digit is not a part' => ['X9', []],
        ];
    }

    public function test_a_product_whose_whole_name_was_typed_comes_before_names_with_more_of_the_words(): void
    {
        foreach (['Soundcore AeroFit 2', 'WiWU O502 Openbuds ANC Open-Ear Wireless Earbuds', 'UGREEN ClipBuds Pro Open-ear Wireless Earbuds'] as $name) {
            DB::table('products')->insert(['product_name' => $name]);
        }
        request()->merge(['search' => 'Anker Soundcore AeroFit 2 Open-Ear Wireless Earbuds']);

        $names = new ProductFilter()->apply(Product::query())->orderByDesc('id')->pluck('product_name');

        $this->assertSame('Soundcore AeroFit 2', $names->first());
        $this->assertContains('WiWU O502 Openbuds ANC Open-Ear Wireless Earbuds', $names);
    }

    public function test_a_name_that_only_starts_like_a_typed_word_is_not_a_whole_name(): void
    {
        foreach (['Xiaomi Redmi 20000mAh Fast Charging Power Bank', 'Redmi 15'] as $name) {
            DB::table('products')->insert(['product_name' => $name]);
        }
        request()->merge(['search' => 'Redmi 15W Fast Charge Power Bank 20000mAh']);

        $names = new ProductFilter()->apply(Product::query())->orderByDesc('id')->pluck('product_name');

        $this->assertSame('Xiaomi Redmi 20000mAh Fast Charging Power Bank', $names->first());
    }

    public function test_a_word_few_products_have_counts_for_more_than_common_words(): void
    {
        DB::table('products')->insert(['product_name' => 'Soundcore AeroFit Pro']);
        foreach (range(1, 20) as $number) {
            DB::table('products')->insert(['product_name' => "WiWU T{$number} Wireless Earbuds"]);
        }
        request()->merge(['search' => 'AeroFit Sports Wireless Earbuds']);

        $names = new ProductFilter()->apply(Product::query())->orderByDesc('id')->pluck('product_name');

        $this->assertSame('Soundcore AeroFit Pro', $names->first());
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

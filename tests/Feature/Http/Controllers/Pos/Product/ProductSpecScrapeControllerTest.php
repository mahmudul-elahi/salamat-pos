<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Pos\Product;

use App\Http\Middleware\AuthorizeMiddleware;
use App\Http\Middleware\EnsureUserBelongsToTenant;
use App\Http\Middleware\PermissionMiddleware;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProductSpecScrapeControllerTest extends TestCase
{
    private const string URL = 'https://shop.test/phone';

    private const string TABLE = '<table><tr><td>RAM</td><td>8GB</td></tr><tr><td>Storage</td><td>256GB</td></tr></table>';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            Authenticate::class,
            AuthorizeMiddleware::class,
            PermissionMiddleware::class,
            EnsureUserBelongsToTenant::class,
        ]);

        Http::preventStrayRequests();
        Sleep::fake();
    }

    /**
     * @param  list<array{string, string, string}>  $expected
     */
    #[DataProvider('pageLayouts')]
    public function test_it_reads_the_specifications_of_each_page_layout(string $body, array $expected): void
    {
        Http::fake([self::URL => Http::response("<html><body>{$body}</body></html>")]);

        $this->scrape()->assertOk()->assertExactJson([
            'specs' => array_map(fn (array $row): array => array_combine(['group', 'sub', 'value'], $row), $expected),
        ]);
    }

    /**
     * @return array<string, array{string, list<array{string, string, string}>}>
     */
    public static function pageLayouts(): array
    {
        $specs = [['Display', 'Size', '6.7 inch'], ['Display', 'Type', 'OLED']];

        return [
            'full-width row as the group' => [
                '<div id="specification"><table><tr><td colspan="2">Display</td></tr><tr><td>Size</td><td>6.7 inch</td></tr><tr><td>Type</td><td>OLED</td></tr></table></div>',
                $specs,
            ],
            'rowspan cell as the group, blank label continues the row above' => [
                '<div id="specs-list"><table><tr><th rowspan="3">Display</th><td>Size</td><td>6.7 inch</td></tr><tr><td>Type</td><td>OLED</td></tr><tr><td>&nbsp;</td><td>120Hz</td></tr></table></div>',
                [['Display', 'Size', '6.7 inch'], ['Display', 'Type', 'OLED, 120Hz']],
            ],
            'title above each table as the group' => [
                '<div class="specification_items"><div><span>Display</span></div><div><table><tr><th>Size</th><td>6.7 inch</td></tr><tr><th>Type</th><td>OLED</td></tr></table></div></div>',
                $specs,
            ],
            'label and value classes without a table' => [
                '<div id="specification"><h2>SPECIFICATIONS</h2><h3>Display</h3><div><div><span class="pdp-spec-label">Size</span><span class="pdp-spec-value"><p>6.7 inch</p></span></div><div><span class="pdp-spec-label">Type</span><span class="pdp-spec-value">OLED</span></div></div></div>',
                $specs,
            ],
            'label and value in separate columns' => [
                '<div class="specification-table"><div class="row"><div><span class="att-title">Size</span></div><div><span class="att-value">6.7 inch</span></div></div><div class="row"><div><span class="att-title">Type</span></div><div><span class="att-value">OLED</span></div></div></div>',
                [['General', 'Size', '6.7 inch'], ['General', 'Type', 'OLED']],
            ],
            'unnamed two-column rows' => [
                '<section><h2>Specifications</h2><ul><li><span>Size</span><span>6.7 inch</span></li><li><span>Type</span><span>OLED</span></li></ul></section>',
                [['General', 'Size', '6.7 inch'], ['General', 'Type', 'OLED']],
            ],
            'definition list' => [
                '<div class="specs"><h3>Display</h3><dl><dt>Size:</dt><dd>6.7 inch</dd><dt>Type:</dt><dd>OLED</dd></dl></div>',
                $specs,
            ],
            'label: value lines' => [
                '<h2>Specifications</h2><ul><li>Size: 6.7 inch</li><li>Type: OLED</li></ul>',
                [['General', 'Size', '6.7 inch'], ['General', 'Type', 'OLED']],
            ],
            'structured data only' => [
                '<script type="application/ld+json">{"@type":"Product","additionalProperty":[{"name":"Size","value":"6.7 inch"}]}</script>',
                [['General', 'Size', '6.7 inch']],
            ],
            'no specification section' => [
                self::TABLE,
                [['General', 'RAM', '8GB'], ['General', 'Storage', '256GB']],
            ],
        ];
    }

    public function test_it_ignores_other_lists_and_tables_when_the_page_has_a_specification_section(): void
    {
        $other = '<dl><dt>Delivery</dt><dd>2 days</dd><dt>Returns</dt><dd>7 days</dd><dt>Payment</dt><dd>Cash</dd></dl>'
            .'<table><tr><td>Price</td><td>850</td></tr><tr><td>Status</td><td>In Stock</td></tr><tr><td>Code</td><td>21491</td></tr></table>';

        Http::fake([self::URL => Http::response($other.'<section id="specification">'.self::TABLE.'</section>')]);

        $this->scrape()->assertOk()->assertJsonCount(2, 'specs')->assertJsonPath('specs.*.sub', ['RAM', 'Storage']);
    }

    public function test_it_ignores_a_comparison_with_another_product(): void
    {
        Http::fake([self::URL => Http::response(
            '<p><strong>Technical Specifications</strong></p>'.self::TABLE
            .'<p><strong>Phone vs Phone Pro</strong></p><table><tr><th>RAM</th><td>8GB</td><td>12GB</td></tr></table>'
            .'<p><strong>Battery use</strong></p><table><tr><th>5 Minutes</th><td>1%</td></tr></table>'
        )]);

        $this->scrape()->assertOk()->assertJsonCount(2, 'specs')->assertJsonPath('specs.*.sub', ['RAM', 'Storage']);
    }

    public function test_it_reads_pasted_page_source_without_contacting_the_website(): void
    {
        Http::fake();

        $this->postJson(route('product_specifications.scrape'), ['html' => '<table><tr><td>রঙ</td><td>কালো</td></tr></table>'])
            ->assertOk()
            ->assertExactJson(['specs' => [['group' => 'General', 'sub' => 'রঙ', 'value' => 'কালো']]]);

        Http::assertNothingSent();
    }

    public function test_it_explains_when_the_pasted_text_is_not_a_page_source(): void
    {
        $response = $this->postJson(route('product_specifications.scrape'), ['html' => 'just some text'])->assertUnprocessable();

        $this->assertStringContainsString('Ctrl+U', $response->json('message'));
    }

    public function test_it_requires_a_url_or_page_source(): void
    {
        $this->postJson(route('product_specifications.scrape'))->assertUnprocessable()->assertJsonValidationErrors(['url']);
    }

    public function test_it_accepts_a_url_without_https(): void
    {
        Http::fake([self::URL => Http::response(self::TABLE)]);

        $this->scrape('shop.test/phone')->assertOk();
    }

    public function test_it_tries_again_when_the_first_connection_fails(): void
    {
        $attempts = 0;

        Http::fake([self::URL => function () use (&$attempts) {
            throw_if(++$attempts === 1, new ConnectionException('timed out'));

            return Http::response(self::TABLE);
        }]);

        $this->scrape()->assertOk();
    }

    #[DataProvider('failedResponses')]
    public function test_it_explains_why_a_page_could_not_be_read(int $status, string $body, string $message): void
    {
        Http::fake([self::URL => Http::response($body, $status)]);

        $response = $this->scrape()->assertUnprocessable();

        $this->assertStringContainsString($message, $response->json('message'));
    }

    /**
     * @return array<string, array{int, string, string}>
     */
    public static function failedResponses(): array
    {
        return [
            'blocked' => [403, '<p>Just a moment...</p>', 'does not allow'],
            'robot check sent as a normal page' => [200, '<title>Turnstile check</title>', 'does not allow'],
            'wrong link' => [404, '', 'not found'],
            'site down' => [503, '', 'status 503'],
            'no specifications' => [200, '<p>Nothing here</p>', 'No specifications found'],
        ];
    }

    public function test_saving_again_updates_specifications_instead_of_repeating_them(): void
    {
        $this->buildSchema();
        DB::table('products')->insert(['id' => 1, 'product_name' => 'Phone']);

        $this->saveSpecs('8GB')->assertOk();
        $this->saveSpecs('12GB')->assertOk();

        $this->assertDatabaseCount('product_specifications', 2);
        $this->assertDatabaseHas('product_specifications', ['product_id' => 1, 'details' => '12GB']);
        $this->assertDatabaseHas('product_specifications', ['product_id' => 1, 'sub_id' => null, 'details' => 'Made in Vietnam']);
    }

    private function scrape(string $url = self::URL): TestResponse
    {
        return $this->postJson(route('product_specifications.scrape'), ['url' => $url]);
    }

    private function saveSpecs(string $ram): TestResponse
    {
        return $this->postJson(route('scrape_product_specifications.create', 1), ['specs' => [
            ['group' => 'Memory', 'sub' => 'RAM', 'value' => $ram],
            ['group' => 'Origin', 'sub' => null, 'value' => 'Made in Vietnam'],
        ]]);
    }

    private function buildSchema(): void
    {
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->string('product_name');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('specification_groups', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->timestamps();
        });

        Schema::create('product_specifications', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('parent_id');
            $table->unsignedBigInteger('sub_id')->nullable();
            $table->text('details')->nullable();
            $table->timestamps();
        });
    }
}

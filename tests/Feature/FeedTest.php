<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\FeedTypeEnum;
use App\Events\Feed\FeedMessagePosted;
use App\Jobs\Feed\SendFeedPushJob;
use App\Models\Ecommerce\Slider\Slider;
use App\Models\Permission\Permission;
use App\Models\Pos\Contact\Contact;
use App\Models\Pos\Feed\FeedDevice;
use App\Models\Pos\Feed\FeedMessage;
use App\Models\Pos\Feed\FeedSetting;
use App\Models\Pos\Investment\Investment;
use App\Models\Pos\Ledger\Ledger;
use App\Models\Pos\Product\VariantPrice;
use App\Models\Pos\Purchase\Purchase;
use App\Models\Pos\Sale\Sale;
use App\Models\Pos\Transaction\Transaction;
use App\Models\Tenant\Tenant;
use App\Models\User;
use App\Services\Pos\Feed\FcmClient;
use App\Services\Pos\Feed\FeedAccess;
use App\Services\Pos\Feed\FeedPublisher;
use App\Services\Pos\Feed\FeedRecorder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FeedTest extends TestCase
{
    use CreatesFeedSchema;

    private Tenant $shop;

    private Tenant $otherShop;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createFeedSchema();
        $this->shop = $this->createShop('A-Block');
        $this->otherShop = $this->createShop('JFP');
        $this->createShop('Website', isEcommerce: true);
    }

    public function test_there_is_one_shop_group_one_notification_group_and_one_history_group(): void
    {
        Sanctum::actingAs($this->createEmployee([$this->shop], 'view_daily_closings', 'view_sales'));

        $this->getJson(route('feed_groups.index'))
            ->assertOk()
            ->assertJsonPath('result.*.key', ['shop', 'notification', 'history'])
            ->assertJsonPath('result.*.title', ['Shop Group', 'Notifications Group', 'History Group']);
    }

    public function test_the_shop_group_only_holds_the_shops_a_person_works_in(): void
    {
        $own = $this->postMessage(FeedTypeEnum::ClosingBalance, $this->shop);
        $other = $this->postMessage(FeedTypeEnum::ClosingBalance, $this->otherShop);

        Sanctum::actingAs($this->createAdmin());
        $this->getJson(route('feed_groups.messages', 'shop'))->assertJsonPath('result.messages.*.id', [$other->id, $own->id]);
        $this->getJson(route('feed_groups.messages', ['shop', 'shop_id' => $this->shop->id]))
            ->assertJsonPath('result.messages.*.id', [$own->id]);

        Sanctum::actingAs($this->createEmployee([$this->shop], 'view_daily_closings'));
        $this->getJson(route('feed_groups.messages', 'shop'))->assertJsonPath('result.messages.*.id', [$own->id]);
        $this->getJson(route('feed_groups.messages', ['shop', 'shop_id' => $this->otherShop->id]))
            ->assertJsonPath('result.messages', []);
    }

    public function test_the_balance_covers_all_your_shops_or_the_one_you_pick(): void
    {
        $this->moneyOn(now('Asia/Dhaka')->toDateString(), 500);
        DB::table('ledgers')->insert(['tenant_id' => $this->otherShop->id, 'date' => now('Asia/Dhaka')->toDateString(), 'credit' => 70]);

        Sanctum::actingAs($this->createAdmin());
        $this->getJson(route('feed_groups.summary', 'shop'))
            ->assertJsonPath('result.balance', 570)
            ->assertJsonPath('result.shops.*.balance', [500, 70]);
        $this->getJson(route('feed_groups.summary', ['shop', 'shop_id' => $this->otherShop->id]))
            ->assertJsonPath('result.balance', 70);

        Sanctum::actingAs($this->createEmployee([$this->shop], 'view_daily_closings'));
        $this->getJson(route('feed_groups.summary', 'shop'))->assertJsonPath('result.balance', 500);
        $this->getJson(route('feed_groups.summary', ['shop', 'shop_id' => $this->otherShop->id]))->assertForbidden();
    }

    public function test_the_overview_adds_up_the_day_of_all_your_shops(): void
    {
        $this->travelTo(Carbon::parse('2026-12-27 12:00', 'Asia/Dhaka'));
        $this->createSale(['date' => '2026-12-27', 'grand_total' => 300, 'status' => 'paid']);
        $this->createSale(['date' => '2026-12-27', 'grand_total' => 50, 'status' => 'due', 'tenant_id' => $this->otherShop->id]);
        $this->createSale(['date' => '2026-12-27', 'grand_total' => 999])->delete();
        $this->createSale(['date' => '2026-12-26', 'grand_total' => 70]);
        $this->createSale(['date' => '2026-11-30', 'grand_total' => 5000]);
        DB::table('expenses')->insert(['tenant_id' => $this->shop->id, 'date' => '2026-12-27', 'amount' => 20]);
        $this->moneyOn('2026-12-26', 500);

        Sanctum::actingAs($this->createAdmin());
        $this->getJson(route('feed_overview'))
            ->assertOk()
            ->assertJsonPath('result.date', '2026-12-27')
            ->assertJsonPath('result.total.sales', ['count' => 2, 'total' => 350, 'unpaid' => 1])
            ->assertJsonPath('result.total.expenses', ['count' => 1, 'total' => 20])
            ->assertJsonPath('result.total.balance', 480)
            ->assertJsonPath('result.shops.*.sales.total', [300, 50])
            ->assertJsonPath('result.days.*.total', [0, 0, 0, 0, 0, 70, 350])
            ->assertJsonPath('result.month', ['count' => 3, 'total' => 420]);
        $this->getJson(route('feed_overview', ['date' => '2026-12-26']))
            ->assertJsonPath('result.total.sales.total', 70)
            ->assertJsonPath('result.total.balance', 500)
            ->assertJsonPath('result.days.6.date', '2026-12-27');
        $this->getJson(route('feed_overview', ['date' => '2026-12-28']))->assertJsonValidationErrorFor('date');
    }

    public function test_the_overview_leaves_out_other_shops_and_figures_the_role_may_not_view(): void
    {
        $this->createSale(['grand_total' => 300, 'date' => now('Asia/Dhaka')->toDateString()]);
        $this->createSale(['grand_total' => 50, 'date' => now('Asia/Dhaka')->toDateString(), 'tenant_id' => $this->otherShop->id]);

        Sanctum::actingAs($this->createEmployee([$this->shop], 'view_sales'));
        $overview = $this->getJson(route('feed_overview'))->assertOk()->json('result');
        $this->assertSame(['sales'], array_keys($overview['total']));
        $this->assertSame(['id', 'name', 'sales'], array_keys($overview['shops'][0]));
        $this->assertCount(1, $overview['shops']);
        $this->assertEquals(300, $overview['total']['sales']['total']);

        Sanctum::actingAs($this->createEmployee([$this->shop], 'view_daily_closings'));
        $this->getJson(route('feed_overview'))->assertOk()
            ->assertJsonMissingPath('result.total.sales')
            ->assertJsonPath('result.days', [])
            ->assertJsonPath('result.month', null);

        Sanctum::actingAs($this->createEmployee([$this->shop]));
        $this->getJson(route('feed_overview'))->assertForbidden();
        Sanctum::actingAs($this->createEmployee([], 'view_sales'));
        $this->getJson(route('feed_overview'))->assertForbidden();
    }

    public function test_the_history_shows_everyone_to_an_administrator_and_only_yourself_to_others(): void
    {
        $employee = $this->createEmployee([$this->shop], 'view_sales');
        $colleague = $this->createEmployee([$this->shop], 'view_sales');
        $admin = $this->createAdmin();
        $own = $this->postMessage(FeedTypeEnum::Activity, $this->shop, ['actor_id' => $employee->id]);
        $theirs = $this->postMessage(FeedTypeEnum::Activity, $this->shop, ['actor_id' => $colleague->id]);

        Sanctum::actingAs($employee);
        $this->getJson(route('feed_groups.messages', 'history'))->assertJsonPath('result.messages.*.id', [$own->id]);
        $this->getJson(route('feed_groups.messages', ['history', 'actor_id' => $colleague->id]))->assertJsonPath('result.messages', []);
        $this->getJson(route('feed_employees.index'))->assertJsonPath('result.*.id', [$employee->id]);
        $this->assertFalse(resolve(FeedAccess::class)->canSeeMessage($employee, $theirs));

        Sanctum::actingAs($admin);
        $this->getJson(route('feed_groups.messages', 'history'))->assertJsonPath('result.messages.*.id', [$theirs->id, $own->id]);
        $this->getJson(route('feed_employees.index'))->assertJsonPath('result.*.id', [$colleague->id, $employee->id]);
    }

    public function test_only_roles_with_the_permission_can_use_the_app(): void
    {
        $employee = $this->createEmployee([$this->shop], 'view_sales', 'view_employee_activity');
        Sanctum::actingAs($employee);
        $this->getJson(route('feed_settings.index'))->assertOk();

        $employee->roles()->first()->permissions()->detach(Permission::query()->firstWhere('name', FeedAccess::APP_PERMISSION));

        foreach (['feed_settings.index', 'feed_groups.index', 'feed_employees.index'] as $route) {
            $this->getJson(route($route))->assertForbidden()->assertJsonPath('result.reason', 'app_access');
        }
        $this->postJson(route('feed_devices.store'), ['token' => 'phone', 'platform' => 'android'])->assertForbidden();
        $this->assertDatabaseCount('feed_devices', 0);
    }

    public function test_an_administrator_always_can_and_someone_inactive_never_can(): void
    {
        $access = resolve(FeedAccess::class);
        $admin = $this->createAdmin();
        $formerEmployee = $this->createEmployee([$this->shop], 'view_sales');
        $formerEmployee->forceFill(['status' => 'inactive'])->saveQuietly();

        $this->assertTrue($access->canUseApp($admin));
        $this->assertFalse($access->canUseApp($formerEmployee));
    }

    public function test_a_group_that_is_not_yours_does_not_end_the_login(): void
    {
        Sanctum::actingAs($this->createEmployee([$this->shop]));

        $this->getJson(route('feed_groups.messages', 'shop'))->assertForbidden()->assertJsonMissingPath('result.reason');
    }

    public function test_searching_finds_the_employee_the_record_and_the_shop(): void
    {
        $masuma = $this->createEmployee([$this->shop]);
        $masuma->forceFill(['name' => 'Masuma Rahman'])->saveQuietly();
        $fidel = $this->createEmployee([$this->shop]);
        $fidel->forceFill(['name' => 'Fidel'])->saveQuietly();
        $price = $this->postMessage(FeedTypeEnum::Activity, $this->shop, ['actor_id' => $masuma->id, 'title' => 'Updated price of Realme C100i']);
        $offer = $this->postMessage(FeedTypeEnum::Activity, $this->otherShop, ['actor_id' => $fidel->id, 'title' => 'Created offer 50% off']);

        Sanctum::actingAs($this->createEmployee([$this->shop], 'view_employee_activity'));
        $expected = [
            'masuma' => [$price->id],
            'masuma realme' => [$price->id],
            'fidel realme' => [],
            'JFP' => [$offer->id],
            'price  updated' => [$price->id],
        ];
        foreach ($expected as $search => $ids) {
            $this->getJson(route('feed_groups.messages', ['history', 'search' => $search]))
                ->assertJsonPath('result.messages.*.id', $ids);
        }
        $this->getJson(route('feed_groups.messages', ['history', 'search' => str_repeat('a', 101)]))->assertUnprocessable();

        // Searching never shows more than the person may see.
        Sanctum::actingAs($fidel);
        $this->getJson(route('feed_groups.messages', ['history', 'search' => 'masuma']))->assertJsonPath('result.messages', []);
    }

    public function test_people_come_with_their_photo_from_the_pos(): void
    {
        $withPhoto = $this->createAdmin();
        DB::table('media')->insert([
            'model_type' => $withPhoto->getMorphClass(), 'model_id' => $withPhoto->id, 'collection_name' => 'profile_picture',
            'name' => 'me', 'file_name' => 'me.jpg', 'mime_type' => 'image/jpeg', 'disk' => 'public', 'size' => 1,
            'manipulations' => '[]', 'custom_properties' => '[]', 'generated_conversions' => '[]', 'responsive_images' => '[]',
        ]);
        $this->postMessage(FeedTypeEnum::Activity, $this->shop, ['actor_id' => $withPhoto->id]);
        $this->postMessage(FeedTypeEnum::Activity, $this->shop, ['actor_id' => $this->createEmployee([$this->shop])->id]);

        Sanctum::actingAs($withPhoto);
        $photo = $this->getJson(route('feed_settings.index'))->assertOk()->json('result.user.photo');
        $this->assertStringEndsWith('/me.jpg', $photo);
        $this->getJson(route('feed_groups.messages', 'history'))->assertJsonPath('result.messages.*.actor.photo', [null, $photo]);
    }

    public function test_a_role_can_be_allowed_to_see_the_activity_of_every_employee(): void
    {
        $manager = $this->createEmployee([$this->shop], 'view_employee_activity');
        $colleague = $this->createEmployee([$this->otherShop]);
        $activity = $this->postMessage(FeedTypeEnum::Activity, $this->otherShop, ['actor_id' => $colleague->id]);

        Sanctum::actingAs($manager);
        $this->getJson(route('feed_groups.messages', 'history'))->assertJsonPath('result.messages.*.id', [$activity->id]);
        $this->getJson(route('feed_employees.index'))->assertJsonPath('result.*.id', [$colleague->id]);
        $this->getJson(route('feed_groups.index'))->assertJsonPath('result.*.key', ['history']);
    }

    public function test_a_price_change_is_recorded_under_the_name_of_the_product(): void
    {
        Schema::create('product_variants', fn (Blueprint $table) => [$table->id(), $table->foreignId('product_id')]);
        Schema::create('variant_prices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_variant_id');
            $table->decimal('retail_price', 15, 2);
            $table->timestamps();
            $table->softDeletes();
        });
        DB::table('products')->insert(['id' => 1, 'product_name' => 'Realme C100i']);
        DB::table('product_variants')->insert(['id' => 5, 'product_id' => 1]);
        Sanctum::actingAs($this->createEmployee([$this->shop]));

        $price = VariantPrice::query()->create(['product_variant_id' => 5, 'retail_price' => 100]);
        VariantPrice::query()->find($price->id)->update(['retail_price' => 120]);

        $activity = FeedMessage::query()->where('type', FeedTypeEnum::Activity)->sole();
        $this->assertSame('Updated price of Realme C100i', $activity->title);
        $this->assertEquals([['field' => 'Retail price', 'from' => '100', 'to' => '120']], $activity->data['changes']);
    }

    /** @param  array<int, string>  $expected */
    #[DataProvider('savedRequests')]
    public function test_every_successful_save_leaves_one_line_in_the_history(string $method, string $uri, \Closure $save, int $status, array $expected): void
    {
        DB::table('contacts')->insert([['name' => 'Rafi'], ['name' => 'Sadia']]);
        $handled = new RequestHandled(Request::create($uri, $method), new Response(status: $status));
        Sanctum::actingAs($this->createEmployee([$this->shop]));
        app()->forgetScopedInstances();

        $save();
        event($handled);
        // The next request starts from nothing.
        event($handled);

        $this->assertSame($expected, FeedMessage::query()->where('type', FeedTypeEnum::Activity)->pluck('title')->all());
    }

    /**
     * @return array<string, array{string, string, \Closure, int, array<int, string>}>
     */
    public static function savedRequests(): array
    {
        $bulkUpdate = fn () => DB::table('contacts')->update(['name' => 'Same']);

        return [
            'a bulk update' => ['PUT', 'api/admin/pos/people', $bulkUpdate, 200, ['Updated contact']],
            'a bulk delete' => ['POST', 'api/admin/pos/people', fn () => Contact::query()->whereKey([1, 2])->delete(), 200, ['Deleted contact']],
            'a record with its own line' => ['PUT', 'api/admin/pos/people/1', fn () => Contact::query()->find(1)->update(['name' => 'Rafi Khan']), 200, ['Updated contact Rafi Khan']],
            'the permissions of a role' => ['PUT', 'api/admin/landlord/roles/1', fn () => DB::table('permission_role')->where('role_id', 1)->delete(), 200, ['Updated the permissions of a role']],
            'a save that failed' => ['PUT', 'api/admin/pos/people', $bulkUpdate, 400, []],
            'only looking' => ['GET', 'api/admin/pos/people', $bulkUpdate, 200, []],
            'nothing saved' => ['POST', 'api/admin/pos/people', fn () => DB::table('contacts')->get(), 200, []],
            'reading the app' => ['POST', 'api/admin/feed/groups/shop/read', $bulkUpdate, 200, []],
            'opening a chat' => ['POST', 'api/admin/landlord/chat-conversations/7/read', $bulkUpdate, 200, []],
            'a visitor of the website' => ['POST', 'api/ecommerce/orders', $bulkUpdate, 200, []],
        ];
    }

    public function test_an_employee_without_any_viewing_permission_only_has_their_own_history(): void
    {
        Sanctum::actingAs($this->createEmployee([$this->shop]));

        $this->getJson(route('feed_groups.index'))->assertJsonPath('result.*.key', ['history']);
        $this->getJson(route('feed_groups.messages', 'notification'))->assertForbidden();
        $this->postJson(route('feed_groups.read', 'shop'), ['last_read_id' => 1])->assertForbidden();
        $this->getJson(route('feed_groups.summary', 'shop'))->assertForbidden();
    }

    public function test_it_requires_a_login_and_an_existing_group(): void
    {
        $this->getJson(route('feed_groups.index'))->assertUnauthorized();

        Sanctum::actingAs($this->createAdmin());
        $this->getJson(route('feed_groups.messages', 'nonsense'))->assertNotFound();
        $this->getJson(route('feed_groups.summary', 'history'))->assertNotFound();
    }

    public function test_notifications_leave_out_other_shops_and_what_the_role_may_not_view(): void
    {
        $visible = $this->postMessage(FeedTypeEnum::Sale, $this->shop);
        $this->postMessage(FeedTypeEnum::Sale, $this->otherShop);
        $this->postMessage(FeedTypeEnum::Purchase, $this->shop);
        Sanctum::actingAs($this->createEmployee([$this->shop], 'view_sales'));

        $this->getJson(route('feed_groups.messages', 'notification'))
            ->assertJsonPath('result.messages.*.id', [$visible->id]);
        $this->getJson(route('feed_groups.messages', ['notification', 'shop_id' => $this->otherShop->id]))
            ->assertJsonPath('result.messages', []);
        $this->getJson(route('feed_groups.messages', ['notification', 'type' => 'purchase']))
            ->assertJsonPath('result.messages', []);
    }

    public function test_an_employee_who_may_only_view_deposits_does_not_get_the_balance(): void
    {
        $this->postMessage(FeedTypeEnum::ClosingBalance, $this->shop);
        $deposit = $this->postMessage(FeedTypeEnum::DepositStatus, $this->shop);
        Sanctum::actingAs($this->createEmployee([$this->shop], 'view_investments'));

        $this->getJson(route('feed_groups.messages', 'shop'))->assertJsonPath('result.messages.*.id', [$deposit->id]);
        $this->getJson(route('feed_groups.summary', 'shop'))->assertForbidden();
    }

    public function test_messages_come_in_pages_newest_first(): void
    {
        $ids = collect(range(1, 3))->map(fn () => $this->postMessage(FeedTypeEnum::Sale, $this->shop)->id);
        Sanctum::actingAs($this->createAdmin());

        $this->getJson(route('feed_groups.messages', ['notification', 'per_page' => 2]))
            ->assertJsonPath('result.messages.*.id', [$ids[2], $ids[1]])
            ->assertJsonPath('result.has_more', true);
        $this->getJson(route('feed_groups.messages', ['notification', 'per_page' => 2, 'before' => $ids[1]]))
            ->assertJsonPath('result.messages.*.id', [$ids[0]])
            ->assertJsonPath('result.has_more', false);
    }

    public function test_unread_leaves_out_what_is_read_muted_or_your_own(): void
    {
        $employee = $this->createEmployee([$this->shop], 'view_sales', 'view_purchases');
        $read = $this->postMessage(FeedTypeEnum::Sale, $this->shop);
        $this->postMessage(FeedTypeEnum::Sale, $this->shop);
        $this->postMessage(FeedTypeEnum::Sale, $this->shop, ['actor_id' => $employee->id]);
        $this->postMessage(FeedTypeEnum::Purchase, $this->shop);
        Sanctum::actingAs($employee);

        $this->putJson(route('feed_settings.update'), ['muted_types' => ['purchase'], 'push_enabled' => true])->assertOk();
        $this->postJson(route('feed_groups.read', 'notification'), ['last_read_id' => $read->id])->assertOk();
        // An older phone that is behind must not bring messages back.
        $this->postJson(route('feed_groups.read', 'notification'), ['last_read_id' => 0])->assertOk();

        $this->getJson(route('feed_groups.index'))->assertJsonPath('result.0.unread', 1);
    }

    public function test_a_new_sale_is_announced_with_its_final_figures_and_written_to_the_history(): void
    {
        Event::fake([FeedMessagePosted::class]);
        $employee = $this->createEmployee([$this->shop]);
        Sanctum::actingAs($employee);
        DB::table('products')->insert(['id' => 1, 'product_name' => 'Realme C100i']);

        DB::transaction(function (): void {
            $sale = $this->createSale(['grand_total' => 0]);
            DB::table('sale_items')->insert(['sale_id' => $sale->id, 'product_id' => 1, 'quantity' => 2]);
            $sale->update(['grand_total' => 17999, 'status' => 'paid']);
        });

        $announcement = FeedMessage::query()->firstWhere('type', FeedTypeEnum::Sale);
        $this->assertSame(17999.0, $announcement->amount);
        $this->assertSame($this->shop->id, $announcement->tenant_id);
        $this->assertSame($employee->id, $announcement->actor_id);
        $this->assertSame('paid', $announcement->data['status']);
        $this->assertSame([['name' => 'Realme C100i', 'quantity' => 2]], $announcement->data['items']);
        $this->assertSame(['Created sale PS-000001'], FeedMessage::query()->where('type', FeedTypeEnum::Activity)->pluck('title')->all());
        Event::assertDispatchedTimes(FeedMessagePosted::class, 2);
    }

    public function test_a_sale_that_is_rolled_back_is_not_announced(): void
    {
        Sanctum::actingAs($this->createEmployee([$this->shop]));

        rescue(fn () => DB::transaction(function (): void {
            $this->createSale();
            throw new \RuntimeException('Out of stock');
        }), report: false);

        $this->assertDatabaseCount('feed_messages', 0);
    }

    public function test_a_broken_feed_does_not_stop_a_sale(): void
    {
        Sanctum::actingAs($this->createEmployee([$this->shop]));
        Schema::drop('feed_messages');

        DB::transaction(fn () => $this->createSale());

        $this->assertDatabaseCount('sales', 1);
    }

    public function test_a_payment_in_both_the_ledger_and_the_transactions_is_announced_once(): void
    {
        Sanctum::actingAs($this->createEmployee([$this->shop]));

        DB::transaction(function (): void {
            $ledger = Ledger::query()->create(['tenant_id' => $this->shop->id, 'date' => today(), 'credit' => 500, 'debit' => 0]);
            $ledger->transactions()->attach($this->createTransaction(Sale::class)->id);
        });
        $this->createTransaction(Purchase::class);

        $payments = FeedMessage::query()->where('type', FeedTypeEnum::Payment)->orderBy('id')->get();
        $this->assertSame(['Payment received', 'Payment sent'], $payments->pluck('title')->all());
        $this->assertSame(['in', 'out'], $payments->pluck('direction')->all());
        $this->assertSame(2, FeedMessage::query()->where('type', FeedTypeEnum::Activity)->count());
    }

    public function test_a_deposit_reaches_the_shop_group_with_the_total_of_the_day(): void
    {
        $this->travelTo(Carbon::parse('2026-12-27 12:00:00', 'Asia/Dhaka'));
        Sanctum::actingAs($this->createEmployee([$this->shop]));

        foreach ([1000, 500] as $amount) {
            Investment::query()->create(['tenant_id' => $this->shop->id, 'title' => 'Cash', 'date' => '2026-12-27', 'amount' => $amount]);
        }

        $status = FeedMessage::query()->where('type', FeedTypeEnum::DepositStatus)->latest('id')->first();
        $this->assertSame('shop', $status->groupKey());
        $this->assertEquals(['count' => 2, 'total' => 1500], $status->data['deposits']);
        $this->assertSame(2, FeedMessage::query()->where('type', FeedTypeEnum::Deposit)->count());
    }

    public function test_an_update_records_what_changed_but_never_a_password(): void
    {
        $employee = $this->createEmployee([$this->shop]);
        Sanctum::actingAs($employee);

        User::query()->find($employee->id)->update(['name' => 'Sazzad', 'password' => 'new-secret-password']);
        User::query()->find($employee->id)->update(['password' => 'another-secret-password']);

        $activity = FeedMessage::query()->where('type', FeedTypeEnum::Activity)->get();
        $this->assertCount(1, $activity);
        $this->assertSame([['field' => 'Name', 'from' => $employee->name, 'to' => 'Sazzad']], $activity[0]->data['changes']);
    }

    public function test_a_switch_is_recorded_as_yes_or_no(): void
    {
        $slider = (new Slider)->newFromBuilder(['id' => 1, 'heading' => 'Eid', 'is_active' => 1]);
        $slider->is_active = false;
        $slider->syncChanges();

        $this->assertSame([['field' => 'Is active', 'from' => 'Yes', 'to' => 'No']], resolve(FeedRecorder::class)->changesOf($slider));
    }

    public function test_changes_without_a_logged_in_employee_are_not_activity(): void
    {
        $this->createSale();

        $this->assertDatabaseMissing('feed_messages', ['type' => 'activity']);
    }

    public function test_closing_balances_are_posted_once_per_shop_and_time(): void
    {
        // 00:00 on the 28th in Dhaka: the day that just ended is the 27th.
        $this->travelTo(Carbon::parse('2026-12-28 00:00:00', 'Asia/Dhaka'));
        $this->moneyOn('2026-12-26', 1000);
        $this->moneyOn('2026-12-27', 500);
        $this->moneyOn('2026-12-28', 9999);
        DB::table('expenses')->insert(['tenant_id' => $this->shop->id, 'date' => '2026-12-27', 'amount' => 200]);
        DB::table('cash_transfers')->insert([
            ['from_tenant_id' => $this->shop->id, 'to_tenant_id' => $this->otherShop->id, 'amount' => 50, 'transfer_date' => '2026-12-27', 'status' => 'approved'],
            ['from_tenant_id' => $this->shop->id, 'to_tenant_id' => $this->otherShop->id, 'amount' => 70, 'transfer_date' => '2026-12-27', 'status' => 'draft'],
        ]);

        $this->artisan('feed:post-closing-balances', ['slot' => '00:00'])->assertSuccessful();
        $this->artisan('feed:post-closing-balances', ['slot' => '00:00'])->assertSuccessful();

        $posts = FeedMessage::query()->orderBy('tenant_id')->get();
        $this->assertSame([$this->shop->id, $this->otherShop->id], $posts->pluck('tenant_id')->all());
        $this->assertSame([1250.0, 50.0], $posts->pluck('amount')->all());
        $this->assertSame('2026-12-27', $posts[0]->data['date']);
        $this->assertEquals([1000, 500, 250], [$posts[0]->data['opening'], $posts[0]->data['in'], $posts[0]->data['out']]);
    }

    public function test_the_closing_command_refuses_an_unknown_time(): void
    {
        $this->artisan('feed:post-closing-balances', ['slot' => '09:30'])->assertFailed();

        $this->assertDatabaseCount('feed_messages', 0);
    }

    public function test_live_updates_are_limited_to_your_own_shops(): void
    {
        $access = resolve(FeedAccess::class);
        $employee = $this->createEmployee([$this->shop], 'view_sales');

        $this->assertTrue($access->shops($employee)->contains('id', $this->shop->id));
        $this->assertFalse($access->shops($employee)->contains('id', $this->otherShop->id));

        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'key', 'broadcasting.connections.reverb.secret' => 'secret', 'broadcasting.connections.reverb.app_id' => 'id']);
        require base_path('routes/channels.php');
        Sanctum::actingAs($employee);

        $this->subscribe("private-feed.shop.{$this->shop->id}")->assertOk();
        $this->subscribe("private-feed.shop.{$this->otherShop->id}")->assertForbidden();
        $this->subscribe('private-feed.history')->assertForbidden();

        $employee->roles()->first()->permissions()->detach(Permission::query()->firstWhere('name', FeedAccess::APP_PERMISSION));
        $this->subscribe("private-feed.shop.{$this->shop->id}")->assertForbidden();
    }

    public function test_push_goes_only_to_people_who_may_see_the_message_and_want_it(): void
    {
        $wants = $this->createDeviceFor($this->createEmployee([$this->shop], 'view_sales'), 'wants');
        $this->createDeviceFor($this->createEmployee([$this->otherShop], 'view_sales'), 'other-shop');
        $this->createDeviceFor($this->createEmployee([$this->shop]), 'no-permission');
        $this->createDeviceFor($muted = $this->createEmployee([$this->shop], 'view_sales'), 'muted');
        $this->createDeviceFor($off = $this->createEmployee([$this->shop], 'view_sales'), 'off');
        $this->createDeviceFor($actor = $this->createEmployee([$this->shop], 'view_sales'), 'actor');
        FeedSetting::query()->create(['user_id' => $muted->id, 'muted_types' => ['sale']]);
        FeedSetting::query()->create(['user_id' => $off->id, 'push_enabled' => false]);
        $message = $this->postMessage(FeedTypeEnum::Sale, $this->shop, ['actor_id' => $actor->id]);

        // The phone answers that the app is gone, so it is forgotten.
        $fcm = $this->mock(FcmClient::class, fn (MockInterface $mock) => $mock
            ->shouldReceive('send')->once()->withArgs(fn (string $token) => $token === 'wants')->andReturnFalse());

        (new SendFeedPushJob($message))->handle($fcm, resolve(FeedAccess::class));

        $this->assertModelMissing($wants);
        $this->assertDatabaseCount('feed_devices', 5);
    }

    public function test_settings_refuse_an_unknown_type_and_never_reveal_the_live_secret(): void
    {
        config(['broadcasting.connections.reverb.secret' => 'do-not-show']);
        Sanctum::actingAs($this->createEmployee([$this->shop], 'view_sales'));

        $this->putJson(route('feed_settings.update'), ['muted_types' => ['everything'], 'push_enabled' => true])
            ->assertJsonValidationErrorFor('muted_types.0');
        $this->assertStringNotContainsString('do-not-show', $this->getJson(route('feed_settings.index'))->assertOk()->getContent());
    }

    /** @param  array<string, mixed>  $attributes */
    private function postMessage(FeedTypeEnum $type, Tenant $shop, array $attributes = []): FeedMessage
    {
        return resolve(FeedPublisher::class)->publish($type, ['tenant_id' => $shop->id, 'title' => $type->value, ...$attributes]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function createSale(array $attributes = []): Sale
    {
        return Sale::query()->create([
            'tenant_id' => $this->shop->id,
            'date' => today(),
            'full_invoice_number' => 'PS-000001',
            'grand_total' => 100,
            ...$attributes,
        ]);
    }

    private function createTransaction(string $modelType): Transaction
    {
        return Transaction::query()->create([
            'tenant_id' => $this->shop->id,
            'date' => today(),
            'model_type' => $modelType,
            'model_id' => 1,
            'amount' => 500,
        ]);
    }

    private function moneyOn(string $date, float $amount): void
    {
        DB::table('ledgers')->insert(['tenant_id' => $this->shop->id, 'date' => $date, 'credit' => $amount]);
    }

    private function createDeviceFor(User $user, string $token): FeedDevice
    {
        return FeedDevice::query()->create([
            'user_id' => $user->id, 'token' => $token, 'token_hash' => hash('sha256', $token), 'platform' => 'android',
        ]);
    }

    private function subscribe(string $channel): TestResponse
    {
        return $this->postJson('/api/admin/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => $channel]);
    }
}

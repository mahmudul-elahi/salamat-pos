<?php

declare(strict_types=1);

namespace App\Services\Pos\Feed;

use App\Enums\FeedTypeEnum;
use App\Models\Pos\Expense\Expense;
use App\Models\Pos\Income\Income;
use App\Models\Pos\Investment\Investment;
use App\Models\Pos\Ledger\Ledger;
use App\Models\Pos\Purchase\Purchase;
use App\Models\Pos\Sale\Sale;
use App\Models\Pos\SaleReturn\SaleReturn;
use App\Models\Pos\Transaction\Transaction;
use App\Models\Tenant\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Turns what happens in the POS into messages: money records go to the
 * notification group, and every change by an employee to the history group.
 */
class FeedRecorder
{
    private const int MAX_CHANGES = 12;

    private const int MAX_VALUE_LENGTH = 80;

    public function __construct(
        private readonly FeedPublisher $publisher,
        private readonly ShopBalanceService $balances,
        private readonly FeedRequestLog $requestLog,
    ) {}

    /** Post a new sale, purchase, payment, deposit or withdrawal */
    public function announce(Model $record, ?int $actorId): void
    {
        // Read it again: a sale is saved first and gets its items and status afterwards.
        $record = $record->newQueryWithoutScopes()->find($record->getKey());

        if (! $record || ! $record->getAttribute('tenant_id')) {
            return;
        }

        match (true) {
            $record instanceof Sale => $this->publishRecord(FeedTypeEnum::Sale, $record, $actorId, [
                'title' => 'Sale '.$record->full_invoice_number,
                'amount' => $record->grand_total,
                'direction' => 'in',
                'data' => ['status' => $record->status, ...$this->items('sale_items', 'sale_id', $record->id)],
            ]),
            $record instanceof Purchase => $this->publishRecord(FeedTypeEnum::Purchase, $record, $actorId, [
                'title' => 'Purchase '.$record->full_invoice_number,
                'amount' => $record->grand_total,
                'direction' => 'out',
                'data' => ['status' => $record->status, ...$this->items('purchase_items', 'purchase_id', $record->id)],
            ]),
            $record instanceof Ledger => $this->announceLedger($record, $actorId),
            $record instanceof Transaction => $this->announceTransaction($record, $actorId),
            $record instanceof Investment => $this->announceDeposit($record, $actorId),
            $record instanceof Income => $this->publishRecord(FeedTypeEnum::Withdraw, $record, $actorId, [
                'title' => 'Withdrawal',
                'body' => $record->title,
                'amount' => $record->amount,
                'direction' => 'out',
            ]),
            default => null,
        };
    }

    /**
     * Write what an employee did to the history group.
     *
     * @param  array<int, array{field: string, from: string|null, to: string|null}>  $changes
     */
    public function recordActivity(User $actor, string $action, Model $record, array $changes = []): void
    {
        $audited = config('feed.audited')[$record::class] ?? null;

        if (! $audited || ! in_array($action, $audited['only'] ?? [$action], true)) {
            return;
        }

        $this->requestLog->activityRecorded();

        // The ledger entry of the same payment already tells this.
        if ($action === 'created' && $record instanceof Transaction && $this->hasLedgerEntry($record)) {
            return;
        }

        $name = match ($audited['name']) {
            'id' => '#'.$record->getKey(),
            'product' => $this->productName($record),
            default => $record->getAttribute($audited['name']) ?: '#'.$record->getKey(),
        };

        $this->publisher->publish(FeedTypeEnum::Activity, [
            'tenant_id' => $record->getAttribute('tenant_id') ?? tenant()?->id,
            'actor_id' => $actor->id,
            'title' => Str::limit(trim(ucfirst($action).' '.$audited['label'].' '.$name), 180),
            'subject_type' => $record::class,
            'subject_id' => $record->getKey(),
            'data' => ['action' => $action, 'label' => $audited['label'], 'changes' => $changes],
        ]);
    }

    /** A change that is only known by the table it was made in */
    public function recordWrite(User $actor, string $action, string $table): void
    {
        $link = config('feed.link_tables')[$table] ?? null;
        $action = $link ? 'updated' : $action;
        $label = $link ?? Str::of($table)->replace('_', ' ')->singular()->toString();

        $this->publisher->publish(FeedTypeEnum::Activity, [
            'tenant_id' => tenant()?->id,
            'actor_id' => $actor->id,
            'title' => ucfirst($action).' '.$label,
            'data' => ['action' => $action, 'label' => $label, 'changes' => []],
        ]);
    }

    public function recordLogin(User $actor): void
    {
        $this->publisher->publish(FeedTypeEnum::Activity, [
            'actor_id' => $actor->id,
            'title' => 'Logged in',
            'data' => ['action' => 'logged in', 'label' => 'account', 'changes' => []],
        ]);
    }

    /**
     * The changed fields of a record, without anything secret.
     *
     * @return array<int, array{field: string, from: string|null, to: string|null}>
     */
    public function changesOf(Model $record): array
    {
        $changed = collect($record->getChanges())
            ->except([...$record->getHidden(), 'created_at', 'updated_at', 'deleted_at'])
            ->reject(fn ($value, string $field) => preg_match('/password|token|secret|api_?key/i', $field) === 1);

        if ($changed->isEmpty()) {
            return [];
        }

        if ((config('feed.audited')[$record::class]['changes'] ?? true) === false) {
            return [['field' => 'Value', 'from' => null, 'to' => null]];
        }

        $previous = $record->getPrevious();

        return $changed->take(self::MAX_CHANGES)
            ->map(fn ($value, string $field) => [
                'field' => Str::of($field)->beforeLast('_id')->headline()->lower()->ucfirst()->toString(),
                'from' => $this->readable($previous[$field] ?? null, $record->hasCast($field, ['bool', 'boolean'])),
                'to' => $this->readable($value, $record->hasCast($field, ['bool', 'boolean'])),
            ])
            ->values()
            ->all();
    }

    private function announceLedger(Ledger $ledger, ?int $actorId): void
    {
        $received = (float) $ledger->credit > 0;
        $amount = $received ? $ledger->credit : $ledger->debit;

        if ((float) $amount === 0.0) {
            return;
        }

        $this->publishRecord(FeedTypeEnum::Payment, $ledger, $actorId, [
            'title' => $received ? 'Payment received' : 'Payment sent',
            'amount' => $amount,
            'direction' => $received ? 'in' : 'out',
            'data' => ['invoice' => $ledger->full_invoice_number, 'method' => $this->methodName($ledger->payment_method_id)],
        ]);
    }

    /** Payments on a single invoice have no ledger entry, so they are posted from here */
    private function announceTransaction(Transaction $transaction, ?int $actorId): void
    {
        if ($this->hasLedgerEntry($transaction)) {
            return;
        }

        $sent = in_array($transaction->model_type, [Purchase::class, SaleReturn::class, Expense::class, Income::class], true);

        $this->publishRecord(FeedTypeEnum::Payment, $transaction, $actorId, [
            'title' => $sent ? 'Payment sent' : 'Payment received',
            'amount' => $transaction->amount,
            'direction' => $sent ? 'out' : 'in',
            'data' => ['invoice' => $transaction->full_invoice_number, 'method' => $this->methodName($transaction->payment_method_id)],
        ]);
    }

    private function hasLedgerEntry(Transaction $transaction): bool
    {
        return DB::table('ledger_transactions')->where('transaction_id', $transaction->id)->exists();
    }

    /** A deposit is posted twice: to the notifications, and as a status with the day's total to the shop */
    private function announceDeposit(Investment $deposit, ?int $actorId): void
    {
        $details = ['body' => $deposit->title, 'amount' => $deposit->amount, 'direction' => 'in'];

        $this->publishRecord(FeedTypeEnum::Deposit, $deposit, $actorId, ['title' => 'Deposit', ...$details]);

        $shop = Tenant::query()->find($deposit->tenant_id);
        $today = $this->balances->daySummary($shop, now(config('feed.timezone')));

        $this->publishRecord(FeedTypeEnum::DepositStatus, $deposit, $actorId, [
            'title' => 'Deposit received',
            ...$details,
            'data' => ['deposits' => $today['deposits'], 'balance' => $today['balance']],
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function publishRecord(FeedTypeEnum $type, Model $record, ?int $actorId, array $attributes): void
    {
        $contact = $record->getAttribute('contact_id')
            ? DB::table('contacts')->where('id', $record->getAttribute('contact_id'))->value('name')
            : null;

        $this->publisher->publish($type, [
            'tenant_id' => $record->getAttribute('tenant_id'),
            'actor_id' => $actorId,
            'body' => $contact,
            'subject_type' => $record::class,
            'subject_id' => $record->getKey(),
            ...$attributes,
        ]);
    }

    /**
     * @return array{items: array<int, array{name: string, quantity: int}>, item_count: int}
     */
    private function items(string $table, string $foreignKey, int $recordId): array
    {
        $items = DB::table($table)
            ->join('products', 'products.id', '=', $table.'.product_id')
            ->where($table.'.'.$foreignKey, $recordId)
            ->whereNull($table.'.deleted_at')
            ->groupBy('products.id', 'products.product_name')
            ->orderBy('products.id')
            ->selectRaw("products.product_name as name, SUM({$table}.quantity) as quantity")
            ->get();

        return [
            'items' => $items->take(3)->map(fn ($item) => ['name' => $item->name, 'quantity' => (int) $item->quantity])->all(),
            'item_count' => (int) $items->sum('quantity'),
        ];
    }

    private function productName(Model $record): string
    {
        $productId = $record->getAttribute('product_id')
            ?? DB::table('product_variants')->where('id', $record->getAttribute('product_variant_id'))->value('product_id');

        return DB::table('products')->where('id', $productId)->value('product_name') ?? '#'.$record->getKey();
    }

    private function methodName(mixed $paymentMethodId): ?string
    {
        return DB::table('payment_methods')->where('id', $paymentMethodId)->value('name');
    }

    private function readable(mixed $value, bool $isYesOrNo = false): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($isYesOrNo || is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        $value = is_scalar($value) ? (string) $value : json_encode($value);

        return Str::limit(trim(strip_tags((string) $value)), self::MAX_VALUE_LENGTH);
    }
}

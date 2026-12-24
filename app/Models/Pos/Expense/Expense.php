<?php

namespace App\Models\Pos\Expense;

use App\Models\Pos\Attachment\Attachment;
use App\Models\Pos\Transaction\Transaction;
use App\Models\Tenant\PaymentMethod\PaymentMethod;
use App\Models\TenantBaseModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * `amount` is the total of the items, and `expense_category_id` the category of the first one.
 */
class Expense extends TenantBaseModel implements HasMedia
{
    use InteractsWithMedia;

    // Fillable fields
    #[\Override]
    protected $fillable = [
        'date',
        'title',
        'expense_category_id',
        'amount',
        'payment_method_id',
        'note',
        'status',
        'tenant_id',
        'created_by',
        'payment_method_id',
    ];

    #[\Override]
    protected $casts = [
        'amount' => 'float',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    /**
     * @return HasMany<ExpenseItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(ExpenseItem::class)->orderBy('id');
    }

    /**
     * Load the items, or only those in the given categories.
     *
     * @param  array<int, int|string>  $categoryIds
     */
    public function scopeWithItems(Builder $query, array $categoryIds = []): Builder
    {
        return $query->with([
            'items' => fn ($query) => $query->when($categoryIds, fn ($query) => $query->whereIn('expense_category_id', $categoryIds)),
            'items.category:id,name,logo',
        ]);
    }

    /**
     * What the expenses in the query cost, counting only the given categories if there are any.
     *
     * @param  Builder<Expense>  $expenses
     * @param  array<int, int|string>  $categoryIds
     */
    public static function totalOfItems(Builder $expenses, array $categoryIds = []): float
    {
        return (float) ExpenseItem::query()
            ->whereIn('expense_id', $expenses->clone()->reorder()->select('expenses.id'))
            ->when($categoryIds, fn ($query) => $query->whereIn('expense_category_id', $categoryIds))
            ->sum('amount');
    }

    /** The categories of the loaded items, e.g. "Office Supplies, Office Grocery" */
    public function getCategoryNamesAttribute(): string
    {
        return $this->items->pluck('category.name')->filter()->unique()->join(', ');
    }

    /** What the loaded items cost */
    public function getItemsAmountAttribute(): float
    {
        return round((float) $this->items->sum('amount'), 2);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getImagesAttribute(): array
    {
        return $this->getMedia('images')->map(fn ($media) => [
            'id' => $media->id,
            'url' => $media->getFullUrl(),
        ])->toArray();
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('images');
    }

    public function getDueAmountAttribute()
    {
        return Transaction::query()
            ->where('model_id', $this->id)
            ->where('model_type', self::class)
            ->sum('amount');
    }

    public function getTransactionAmountAttribute()
    {
        return $this->payments()->sum('amount');
    }

    public function payments(): MorphMany
    {
        return $this->morphMany(Transaction::class, 'model', 'model_type', 'model_id', 'id');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'model');
    }

    public function paymentMethod()
    {
        return $this->belongsTo(PaymentMethod::class, 'payment_method_id', 'id');
    }
}

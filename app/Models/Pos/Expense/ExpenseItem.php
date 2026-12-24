<?php

declare(strict_types=1);

namespace App\Models\Pos\Expense;

use App\Models\Common\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One category and amount of an expense.
 */
class ExpenseItem extends BaseModel
{
    #[\Override]
    protected $fillable = ['expense_id', 'expense_category_id', 'amount'];

    #[\Override]
    protected $casts = [
        'amount' => 'float',
    ];

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }

    /**
     * @return BelongsTo<ExpenseCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }
}

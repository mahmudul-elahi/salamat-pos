<?php

declare(strict_types=1);

namespace App\Models\Pos\Expense;

use App\Models\Common\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExpenseCategory extends BaseModel
{
    #[\Override]
    protected $fillable = ['name', 'logo'];

    public function expenses(): BelongsToMany
    {
        return $this->belongsToMany(Expense::class, 'expense_items');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ExpenseItem::class);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Requests\Landlord\Expense;

use App\Http\Requests\CustomRule\MaxDigitsPrecision;
use Illuminate\Contracts\Validation\Rule;
use Illuminate\Foundation\Http\FormRequest;

class ExpenseRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, Rule|array|string>
     */
    public function rules(): array
    {
        $category = ['required', 'numeric', 'exists:expense_categories,id'];
        $amount = ['required', 'numeric', new MaxDigitsPrecision(16)];

        return [
            'title' => ['required', 'string', 'max:191'],
            'date' => ['required', 'date'],
            //            'tenant_id' => ['required', 'numeric', 'exists:tenants,id'],
            ...($this->hasItems() ? [
                'items' => ['required', 'array', 'max:50'],
                'items.*.expense_category_id' => $category,
                'items.*.amount' => $amount,
            ] : [
                'expense_category_id' => $category,
                'amount' => $amount,
            ]),
            'note' => ['nullable', 'string'],
            'payment_method_id' => ['required', 'exists:payment_methods,id'],
            'attachments.*' => request()->file('attachments') ? ['nullable', 'mimes:jpeg,png,jpg,gif,svg,pdf,zip,doc,docx,xls,xlsx', 'max:2048'] : [],
        ];
    }

    /**
     * The categories and amounts the expense consists of.
     *
     * @return array<int, array{expense_category_id: mixed, amount: mixed}>
     */
    public function items(): array
    {
        return $this->hasItems()
            ? array_values($this->validated('items'))
            : [$this->safe()->only(['expense_category_id', 'amount'])];
    }

    private function hasItems(): bool
    {
        // Without its items, an expense that has several would lose all but one
        return $this->has('items') || $this->route('expense')?->items()->count() > 1;
    }

    public function attributes(): array
    {
        return [
            'items.*.expense_category_id' => 'category',
            'items.*.amount' => 'amount',
            'expense_category_id' => 'category',
        ];
    }

    public function messages(): array
    {
        return [
            'attachments.*.mimes' => 'Allowed file types: jpeg, jpg, gif, png, pdf, zip, doc, xls',
            'attachments.*.max' => 'Sorry! Maximum allowed size for an image is 2MB',
        ];
    }
}

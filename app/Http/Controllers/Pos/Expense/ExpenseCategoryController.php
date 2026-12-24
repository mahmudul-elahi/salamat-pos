<?php

namespace App\Http\Controllers\Pos\Expense;

use App\Exceptions\GeneralException;
use App\Filters\Landlord\Common\NameFilter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Landlord\Expense\ExpenseCategoryRequest;
use App\Models\Pos\Expense\ExpenseCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class ExpenseCategoryController extends Controller
{
    public function __construct(protected NameFilter $filter) {}

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return ExpenseCategory::query()
            ->filters($this->filter)
            ->withCount(['expenses as total_expense_count' => fn ($query) => $query->select(DB::raw('count(distinct expenses.id)'))])
            ->orderByDesc('id')
            ->paginate(request('per_page', 10));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(ExpenseCategoryRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['tenant_id'] = null;
        ExpenseCategory::create($data);

        return successResponse('Expense Category created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(ExpenseCategory $expense_category): ExpenseCategory
    {
        return $expense_category;
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(ExpenseCategoryRequest $request, ExpenseCategory $expense_category): JsonResponse
    {
        $expense_category->update($request->validated());

        return successResponse('Expense Category updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     *
     * @throws GeneralException
     */
    public function destroy(ExpenseCategory $expense_category): JsonResponse
    {
        // Deleting it would also delete the expenses that use it
        if ($expense_category->items()->exists()) {
            throw new GeneralException('This category is used by expenses, so it cannot be deleted', 422);
        }

        $expense_category->delete();

        return successResponse('Expense Category deleted successfully');
    }
}

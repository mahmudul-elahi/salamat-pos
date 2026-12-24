let nextKey = 0;

export const blankExpenseItem = (item = {}) => ({
    key: nextKey++,
    amount: item.amount ?? '',
    expense_category_id: item.expense_category_id ?? '',
});

// Without the key, which only tells the rows on the page apart
export const expenseItemsPayload = (items) =>
    items.map(({ amount, expense_category_id }) => ({ amount, expense_category_id }));

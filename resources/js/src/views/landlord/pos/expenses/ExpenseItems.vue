<script setup>
import { computed } from "vue";
import { Plus, Trash } from "@iconoir/vue";
import { SELECTED_EXPENSE_CATEGORY } from "@/services/endpoints/landlord.js";
import { numberWithCurrencySymbol } from "@/utils/helper.js";
import { blankExpenseItem } from "./expenseItem.js";

// The category and amount rows of one expense
const items = defineModel("items", { type: Array, required: true });
const errors = defineModel("errors", { type: Object, default: () => ({}) });

const MAX_ITEMS = 50;
const totalAmount = computed(() => items.value.reduce((sum, item) => sum + (Number(item.amount) || 0), 0));

const addItem = () => {
    items.value = [...items.value, blankExpenseItem()];
};
const removeItem = (index) => {
    items.value = items.value.filter((_, position) => position !== index);
    // The messages name rows by position, which has just changed
    errors.value = Object.fromEntries(Object.entries(errors.value).filter(([field]) => !field.startsWith('items.')));
};
</script>

<template>
    <div>
        <div v-for="(item, index) in items" :key="item.key" class="row g-2 gx-md-4 mb-3">
            <div class="col-md-6">
                <app-input type="number" :id="`amount-${item.key}`" :label="index === 0 ? $t('amount') : ''"
                    label-required :placeholder="$t('amount')" v-model="item.amount"
                    :errors="$errors(errors, `items.${index}.amount`)" />
            </div>
            <div class="col-md-6 d-flex align-items-start gap-2">
                <div class="expense-item-category">
                    <app-input type="advance-search-select" :id="`categories-${item.key}`"
                        :label="index === 0 ? $t('category') : ''" label-required listValueField="name"
                        list-key-field="id" v-model="item.expense_category_id" :loading-length="10"
                        :fetch-url="`${SELECTED_EXPENSE_CATEGORY}?type=expense`"
                        :choose-label="$t('choose_a_category')"
                        :errors="$errors(errors, `items.${index}.expense_category_id`)" />
                </div>
                <button v-if="items.length > 1" type="button" class="expense-item-remove"
                    :class="{ 'expense-item-remove--labelled': index === 0 }" :title="$t('remove')"
                    :aria-label="$t('remove')" @click="removeItem(index)">
                    <Trash width="16" height="16" />
                </button>
            </div>
        </div>
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
            <button type="button" class="btn btn-primary btn-sm d-flex align-items-center gap-1"
                :disabled="items.length >= MAX_ITEMS" @click="addItem">
                <Plus width="16" height="16" />
                {{ $t('add_more') }}
            </button>
            <span v-if="items.length > 1" class="expense-items-total">
                {{ $t('total_amount') }}: <strong>{{ numberWithCurrencySymbol(totalAmount) }}</strong>
            </span>
        </div>
    </div>
</template>

<style scoped lang="scss">
.expense-items-total {
    color: var(--secondary-font-color);
}

.expense-item-category {
    flex: 1;
    min-width: 0;

    :deep(.multi-select-control) {
        min-width: 0;
    }
}

.expense-item-remove {
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 42px;
    height: 42px;
    border: 1px solid var(--border-color);
    border-radius: 6px;
    background: transparent;
    color: #dc3545;

    &:hover {
        background: rgba(220, 53, 69, 0.08);
    }

    // The first row has labels above its fields
    &--labelled {
        margin-top: 28px;
    }
}
</style>

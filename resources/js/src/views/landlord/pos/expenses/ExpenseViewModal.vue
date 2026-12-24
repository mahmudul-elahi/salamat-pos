<script setup>
import { formatDateToLocal, numberWithCurrencySymbol } from "@/utils/helper.js";
import AttachmentsColumn from "@/views/landlord/common/component/AttachmentsColumn.vue";

defineProps({
    modalId: { type: String, required: true },
    expense: { type: Object, required: true },
});
const emit = defineEmits(["close"]);
</script>

<template>
    <app-modal :modal-id="modalId" modal-size="large" :title="`${$t('expense')} ${expense.invoice_number}`"
        :show-footer="false" scrollable @close="emit('close')">
        <template #body>
            <div class="row g-4 mb-4 expense-view">
                <div class="col-6 col-md-4">
                    <div class="text-muted fs-6">{{ $t('title') }}</div>
                    <div class="text-break">{{ expense.title }}</div>
                </div>
                <div class="col-6 col-md-4">
                    <div class="text-muted fs-6">{{ $t('date') }}</div>
                    <div>{{ formatDateToLocal(expense.date) }}</div>
                </div>
                <div class="col-6 col-md-4">
                    <div class="text-muted fs-6">{{ $t('shop_name') }}</div>
                    <div>{{ expense.tenant?.name || '-' }}</div>
                </div>
                <div class="col-6 col-md-4">
                    <div class="text-muted fs-6">{{ $t('payment_method') }}</div>
                    <div>{{ expense.payment_method?.name || '-' }}</div>
                </div>
                <div class="col-6 col-md-4">
                    <div class="text-muted fs-6">{{ $t('created_by') }}</div>
                    <div>{{ expense.created_by?.name || '-' }}</div>
                </div>
                <div class="col-6 col-md-4">
                    <div class="text-muted fs-6">{{ $t('attachments') }}</div>
                    <AttachmentsColumn :row-data="expense" />
                </div>
                <div v-if="expense.note" class="col-12">
                    <div class="text-muted fs-6">{{ $t('note') }}</div>
                    <div class="text-break">{{ expense.note }}</div>
                </div>
            </div>

            <table class="table align-middle mb-0 expense-view">
                <thead>
                    <tr>
                        <th scope="col">#</th>
                        <th scope="col">{{ $t('category') }}</th>
                        <th scope="col" class="text-end">{{ $t('amount') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(item, index) in expense.items" :key="item.id">
                        <td>{{ index + 1 }}</td>
                        <td>{{ item.category?.name || '-' }}</td>
                        <td class="text-end text-nowrap">{{ numberWithCurrencySymbol(item.amount) }}</td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr>
                        <th scope="row" colspan="2">{{ $t('total_amount') }}</th>
                        <th class="text-end text-nowrap">{{ numberWithCurrencySymbol(expense.amount) }}</th>
                    </tr>
                </tfoot>
            </table>
        </template>
    </app-modal>
</template>

<style scoped lang="scss">
// Bootstrap's own colours stay black on white in dark mode
.expense-view {
    color: var(--secondary-font-color);

    &.table {
        --bs-table-bg: transparent;
        --bs-table-color: var(--secondary-font-color);
        --bs-table-border-color: var(--border-color);
    }
}
</style>

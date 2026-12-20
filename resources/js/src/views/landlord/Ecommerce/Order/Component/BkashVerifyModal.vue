<script setup>
import appI18n from '@/i18n';
import { ref, onMounted } from "vue";
import Axios from "@/services/axios/index.js";
import { ORDER_BKASH_VERIFY } from "@/services/endpoints/Ecommerce.js";
import { numberWithCurrencySymbol } from "@/utils/helper.js";

// Asks bKash directly (read-only) what happened to this order's bKash
// payments. Payer numbers and transaction ids arrive masked to the last 4.
const props = defineProps({
    modalId: String,
    order: Object,
});
defineEmits(["close"]);

const loading = ref(true);
const result = ref(null);
const errorMessage = ref(null);

const verify = async () => {
    loading.value = true;
    errorMessage.value = null;
    try {
        const { data } = await Axios.get(ORDER_BKASH_VERIFY(props.order.id));
        result.value = data;
    } catch (error) {
        result.value = null;
        errorMessage.value = error.response?.data?.message || "Could not verify the payment with bKash.";
    } finally {
        loading.value = false;
    }
};

const verdicts = {
    fully_paid: { label: appI18n.global.t('fully_paid'), hint: "bKash confirms the customer paid the full order total.", tone: "success" },
    partially_paid: { label: appI18n.global.t('partially_paid'), hint: "bKash confirms part of the order total.", tone: "warning" },
    not_paid: { label: appI18n.global.t('not_paid'), hint: "bKash has no completed payment for this order.", tone: "danger" },
};

const statusTone = (payment) => {
    if (payment.completed) return "bg-success";
    if (["Initiated", "Pending"].includes(payment.status)) return "bg-warning";
    return "bg-danger";
};

onMounted(verify);
</script>

<template>
    <app-modal :modal-id="modalId" :title="$t('bkash_payment_verification')" modal-size="large" :show-footer="false"
        @close="$emit('close')">
        <template #body>
            <app-loader v-if="loading" />

            <div v-else-if="errorMessage" class="text-center py-4">
                <p class="text-danger fw-semibold mb-3">{{ errorMessage }}</p>
                <button type="button" class="btn btn-sm btn-outline-primary" @click="verify">{{ $t('try_again') }}</button>
            </div>

            <div v-else-if="result">
                <div class="bk-verdict mb-3" :class="`bk-verdict--${verdicts[result.summary.verdict].tone}`">
                    <div>
                        <p class="bk-verdict-title mb-1">{{ verdicts[result.summary.verdict].label }}</p>
                        <p class="mb-0 small">{{ verdicts[result.summary.verdict].hint }}</p>
                    </div>
                    <div class="text-end">
                        <p class="bk-label mb-1">{{ $t('paid_on_bkash') }}</p>
                        <p class="bk-amount mb-0">{{ numberWithCurrencySymbol(result.summary.paid_on_bkash) }}</p>
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-6 col-md-3">
                        <p class="bk-label mb-1">{{ $t('order') }}</p>
                        <p class="bk-value mb-0">{{ result.order.invoice_number }}</p>
                    </div>
                    <div class="col-6 col-md-3">
                        <p class="bk-label mb-1">{{ $t('order_total') }}</p>
                        <p class="bk-value mb-0">{{ numberWithCurrencySymbol(result.order.grand_total) }}</p>
                    </div>
                    <div class="col-6 col-md-3">
                        <p class="bk-label mb-1">{{ $t('remaining_per_bkash') }}</p>
                        <p class="bk-value mb-0" :class="result.summary.remaining > 0 ? 'text-danger' : 'text-success'">
                            {{ numberWithCurrencySymbol(result.summary.remaining) }}
                        </p>
                    </div>
                    <div class="col-6 col-md-3">
                        <p class="bk-label mb-1">{{ $t('our_record') }}</p>
                        <p class="bk-value mb-0">
                            {{ numberWithCurrencySymbol(result.order.recorded_paid) }} paid,
                            {{ numberWithCurrencySymbol(result.order.recorded_due) }} due
                        </p>
                    </div>
                </div>

                <div v-for="(payment, index) in result.payments" :key="index" class="bk-payment mb-2">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="fw-semibold">
                            Payment {{ result.payments.length > 1 ? index + 1 : '' }}
                        </span>
                        <span class="badge-square-light" :class="statusTone(payment)">
                            {{ payment.status }}<template v-if="payment.status_message"> · {{ payment.status_message }}</template>
                        </span>
                    </div>

                    <div class="row g-2">
                        <div class="col-6 col-md-4">
                            <p class="bk-label mb-1">{{ $t('amount') }}</p>
                            <p class="bk-value mb-0">
                                {{ numberWithCurrencySymbol(payment.amount) }}
                                <span v-if="payment.service_fee !== null" class="text-muted small fw-normal">
                                    (fee {{ numberWithCurrencySymbol(payment.service_fee) }})
                                </span>
                            </p>
                        </div>
                        <div class="col-6 col-md-4">
                            <p class="bk-label mb-1">{{ $t('transaction_id') }}</p>
                            <p class="bk-value mb-0">{{ payment.trx_id ?? '-' }}</p>
                        </div>
                        <div class="col-6 col-md-4">
                            <p class="bk-label mb-1">{{ $t('paid_from') }}</p>
                            <p class="bk-value mb-0">{{ payment.payer_account ?? '-' }}</p>
                        </div>
                        <div class="col-6 col-md-4">
                            <p class="bk-label mb-1">{{ $t('started') }}</p>
                            <p class="bk-value mb-0">{{ payment.started_at ?? '-' }}</p>
                        </div>
                        <div class="col-6 col-md-4">
                            <p class="bk-label mb-1">{{ $t('paid') }}</p>
                            <p class="bk-value mb-0">{{ payment.paid_at ?? '-' }}</p>
                        </div>
                        <div class="col-6 col-md-4">
                            <p class="bk-label mb-1">{{ $t('refundable') }}</p>
                            <p class="bk-value mb-0">
                                {{ payment.max_refundable !== null ? numberWithCurrencySymbol(payment.max_refundable) : '-' }}
                            </p>
                        </div>
                        <div class="col-12">
                            <p class="bk-label mb-1">{{ $t('bkash_invoice') }}</p>
                            <p class="bk-value mb-0">
                                {{ payment.merchant_invoice ?? '-' }}
                                <span v-if="payment.invoice_matches" class="text-success small">({{ $t('matches_this_order') }})</span>
                                <span v-else class="text-danger small">({{ $t('does_not_match_this_order') }})</span>
                            </p>
                        </div>
                    </div>
                </div>

                <div class="d-flex align-items-center justify-content-between mt-3">
                    <span class="text-muted small">{{ $t('checked_live_with_bkash_just_now') }}</span>
                    <button type="button" class="btn btn-sm btn-outline-primary" @click="verify">{{ $t('re_check') }}</button>
                </div>
            </div>
        </template>
    </app-modal>
</template>

<style scoped lang="scss">
.bk-verdict {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    padding: 14px 18px;
    border-radius: 12px;
    border: 1px solid;

    &--success { background: #f0fdf4; border-color: #bbf7d0; color: #166534; }
    &--warning { background: #fffbeb; border-color: #fde68a; color: #92400e; }
    &--danger { background: #fef2f2; border-color: #fecaca; color: #991b1b; }
}

.bk-verdict-title {
    font-size: 1.1rem;
    font-weight: 800;
}

.bk-amount {
    font-size: 1.4rem;
    font-weight: 800;
}

.bk-payment {
    padding: 12px 16px;
    border-radius: 12px;
    background: #f8f9fb;
    border: 1px solid #eef0f4;
}

.bk-label {
    font-size: 0.72rem;
    font-weight: 600;
    color: #8a94a6;
    text-transform: uppercase;
    letter-spacing: 0.4px;
}

.bk-value {
    font-size: 0.9rem;
    font-weight: 600;
    color: #3d4a5c;
    word-break: break-all;
}
</style>

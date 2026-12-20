<script setup>
import appI18n from '@/i18n';
import { ref, onMounted } from "vue";
import Axios from "@/services/axios/index.js";
import { ORDER_SSLCOMMERZ_VERIFY, ORDER_SSLCOMMERZ_CHECK_STATUS } from "@/services/endpoints/Ecommerce.js";
import { numberWithCurrencySymbol } from "@/utils/helper.js";
import usePermission from "@/composable/permission/usePermission.js";
import useEmitter from "@/composable/emitter/useEmitter.js";

// Asks SSLCommerz directly (read-only) what happened to this order's online
// payments. Card numbers and bank transaction ids arrive masked to the last 4.
const props = defineProps({
    modalId: String,
    order: Object,
    tableId: String,
});
defineEmits(["close"]);

const { canAccess } = usePermission();
const emitter = useEmitter();

const loading = ref(true);
const result = ref(null);
const errorMessage = ref(null);
const recording = ref(false);
const recordMessage = ref(null);

const verify = async () => {
    loading.value = true;
    errorMessage.value = null;
    try {
        const { data } = await Axios.get(ORDER_SSLCOMMERZ_VERIFY(props.order.id));
        result.value = data;
    } catch (error) {
        result.value = null;
        errorMessage.value = error.response?.data?.message || "Could not verify the payment with SSLCommerz.";
    } finally {
        loading.value = false;
    }
};

// Records a payment SSLCommerz has but our system missed, through the existing
// "Check Payment Status" action (it re-validates with SSLCommerz first).
const recordPayment = async () => {
    recording.value = true;
    recordMessage.value = null;
    try {
        const { data } = await Axios.get(ORDER_SSLCOMMERZ_CHECK_STATUS, {
            params: { transaction_id: props.order.transaction_id },
        });
        recordMessage.value = { ok: !!data.success, text: data.message };
        if (props.tableId) emitter.emit("reload-" + props.tableId);
        await verify();
    } catch (error) {
        recordMessage.value = { ok: false, text: error.response?.data?.message || "Could not record the payment." };
    } finally {
        recording.value = false;
    }
};

const verdicts = {
    fully_paid: { label: appI18n.global.t('fully_paid'), hint: "SSLCommerz confirms the customer paid the full order total.", tone: "success" },
    partially_paid: { label: appI18n.global.t('partially_paid'), hint: "SSLCommerz confirms part of the order total (for example a booking amount).", tone: "warning" },
    not_paid: { label: appI18n.global.t('not_paid'), hint: "SSLCommerz has no successful payment for this order.", tone: "danger" },
};

const statusTone = (payment) => {
    if (payment.completed) return "bg-success";
    if (["PENDING", "UNATTEMPTED"].includes(payment.status)) return "bg-warning";
    return "bg-danger";
};

onMounted(verify);
</script>

<template>
    <app-modal :modal-id="modalId" :title="$t('sslcommerz_payment_verification')" modal-size="large" :show-footer="false"
        @close="$emit('close')">
        <template #body>
            <app-loader v-if="loading" />

            <div v-else-if="errorMessage" class="text-center py-4">
                <p class="text-danger fw-semibold mb-3">{{ errorMessage }}</p>
                <button type="button" class="btn btn-sm btn-outline-primary" @click="verify">{{ $t('try_again') }}</button>
            </div>

            <div v-else-if="result">
                <div class="sv-verdict mb-3" :class="`sv-verdict--${verdicts[result.summary.verdict].tone}`">
                    <div>
                        <p class="sv-verdict-title mb-1">{{ verdicts[result.summary.verdict].label }}</p>
                        <p class="mb-0 small">{{ verdicts[result.summary.verdict].hint }}</p>
                    </div>
                    <div class="text-end">
                        <p class="sv-label mb-1">{{ $t('paid_on_sslcommerz') }}</p>
                        <p class="sv-amount mb-0">{{ numberWithCurrencySymbol(result.summary.paid_on_gateway) }}</p>
                    </div>
                </div>

                <div v-if="result.summary.unrecorded" class="sv-alert mb-3">
                    <div>
                        <p class="fw-bold mb-1">{{ $t('not_recorded_in_our_system') }}</p>
                        <p class="mb-0 small">
                            SSLCommerz received {{ numberWithCurrencySymbol(result.summary.paid_on_gateway) }}, but this order
                            shows {{ numberWithCurrencySymbol(result.order.recorded_paid) }} paid.
                        </p>
                    </div>
                    <button v-if="canAccess('status_orders_check_sslcommerz')" type="button"
                        class="btn btn-sm btn-primary text-nowrap" :disabled="recording" @click="recordPayment">
                        {{ recording ? 'Recording…' : 'Record this payment' }}
                    </button>
                </div>
                <p v-if="recordMessage" class="small fw-semibold mb-3"
                    :class="recordMessage.ok ? 'text-success' : 'text-danger'">
                    {{ recordMessage.text }}
                </p>

                <div class="row g-3 mb-3">
                    <div class="col-6 col-md-3">
                        <p class="sv-label mb-1">{{ $t('order') }}</p>
                        <p class="sv-value mb-0">{{ result.order.invoice_number }}</p>
                    </div>
                    <div class="col-6 col-md-3">
                        <p class="sv-label mb-1">{{ $t('order_total') }}</p>
                        <p class="sv-value mb-0">
                            {{ numberWithCurrencySymbol(result.order.grand_total) }}
                            <span v-if="result.order.booking_amount > 0" class="d-block text-muted small fw-normal">
                                booking {{ numberWithCurrencySymbol(result.order.booking_amount) }}
                            </span>
                        </p>
                    </div>
                    <div class="col-6 col-md-3">
                        <p class="sv-label mb-1">{{ $t('remaining_per_sslcommerz') }}</p>
                        <p class="sv-value mb-0" :class="result.summary.remaining > 0 ? 'text-danger' : 'text-success'">
                            {{ numberWithCurrencySymbol(result.summary.remaining) }}
                        </p>
                    </div>
                    <div class="col-6 col-md-3">
                        <p class="sv-label mb-1">{{ $t('our_record') }}</p>
                        <p class="sv-value mb-0">
                            {{ numberWithCurrencySymbol(result.order.recorded_paid) }} paid,
                            {{ numberWithCurrencySymbol(result.order.recorded_due) }} due
                        </p>
                    </div>
                </div>

                <p v-if="!result.payments.length" class="text-muted text-center py-3 mb-0">
                    {{ $t('sslcommerz_has_no_attempt_for_this_order_s_transaction') }}
                </p>

                <div v-for="(payment, index) in result.payments" :key="index" class="sv-payment mb-2">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="fw-semibold">
                            Attempt {{ result.payments.length > 1 ? index + 1 : '' }}
                        </span>
                        <span class="badge-square-light" :class="statusTone(payment)">{{ payment.status }}</span>
                    </div>

                    <div class="row g-2">
                        <div class="col-6 col-md-4">
                            <p class="sv-label mb-1">{{ $t('amount') }}</p>
                            <p class="sv-value mb-0">
                                {{ numberWithCurrencySymbol(payment.amount) }}
                                <span v-if="payment.fee !== null" class="text-muted small fw-normal">
                                    (fee {{ numberWithCurrencySymbol(payment.fee) }})
                                </span>
                            </p>
                        </div>
                        <div class="col-6 col-md-4">
                            <p class="sv-label mb-1">{{ $t('paid_with') }}</p>
                            <p class="sv-value mb-0">
                                {{ payment.card_brand ?? payment.card_type ?? '-' }}
                                <template v-if="payment.card_no"> {{ payment.card_no }}</template>
                            </p>
                        </div>
                        <div class="col-6 col-md-4">
                            <p class="sv-label mb-1">{{ $t('bank_transaction_id') }}</p>
                            <p class="sv-value mb-0">{{ payment.bank_tran_id ?? '-' }}</p>
                        </div>
                        <div class="col-6 col-md-4">
                            <p class="sv-label mb-1">{{ $t('paid') }}</p>
                            <p class="sv-value mb-0">{{ payment.paid_at ?? '-' }}</p>
                        </div>
                        <div class="col-6 col-md-4">
                            <p class="sv-label mb-1">{{ $t('validated') }}</p>
                            <p class="sv-value mb-0">
                                <template v-if="payment.validated">{{ payment.validated_at ?? 'Yes' }}</template>
                                <span v-else-if="payment.completed" class="text-warning">{{ $t('not_yet') }}</span>
                                <template v-else>-</template>
                            </p>
                        </div>
                        <div class="col-6 col-md-4">
                            <p class="sv-label mb-1">{{ $t('risk') }}</p>
                            <p class="sv-value mb-0" :class="payment.risky ? 'text-danger' : ''">{{ payment.risk ?? '-' }}</p>
                        </div>
                        <div v-if="payment.card_issuer || payment.card_type" class="col-12">
                            <p class="sv-label mb-1">{{ $t('issuer') }}</p>
                            <p class="sv-value mb-0">{{ payment.card_issuer ?? payment.card_type }}</p>
                        </div>
                        <div v-if="payment.error" class="col-12">
                            <p class="sv-label mb-1">{{ $t('reason') }}</p>
                            <p class="sv-value mb-0 text-danger">{{ payment.error }}</p>
                        </div>
                    </div>
                </div>

                <div class="d-flex align-items-center justify-content-between mt-3">
                    <span class="text-muted small">{{ $t('checked_live_with_sslcommerz_just_now') }}</span>
                    <button type="button" class="btn btn-sm btn-outline-primary" @click="verify">{{ $t('re_check') }}</button>
                </div>
            </div>
        </template>
    </app-modal>
</template>

<style scoped lang="scss">
.sv-verdict {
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

.sv-alert {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    padding: 12px 16px;
    border-radius: 12px;
    background: #fef2f2;
    border: 1px solid #fecaca;
    color: #991b1b;
}

.sv-verdict-title {
    font-size: 1.1rem;
    font-weight: 800;
}

.sv-amount {
    font-size: 1.4rem;
    font-weight: 800;
}

.sv-payment {
    padding: 12px 16px;
    border-radius: 12px;
    background: #f8f9fb;
    border: 1px solid #eef0f4;
}

.sv-label {
    font-size: 0.72rem;
    font-weight: 600;
    color: #8a94a6;
    text-transform: uppercase;
    letter-spacing: 0.4px;
}

.sv-value {
    font-size: 0.9rem;
    font-weight: 600;
    color: #3d4a5c;
    word-break: break-all;
}
</style>

<script setup>
import appI18n from '@/i18n';
import { ref, computed } from "vue";
import { Search, Xmark, Phone, Hashtag, OpenNewWindow } from "@iconoir/vue";
import Axios from "@/services/axios/index.js";
import { SSLCOMMERZ_PAYMENT_SEARCH } from "@/services/endpoints/Ecommerce.js";
import { numberWithCurrencySymbol } from "@/utils/helper.js";
import SslCommerzVerifyModal from "@/views/landlord/Ecommerce/Order/Component/SslCommerzVerifyModal.vue";

// Search the website's SSLCommerz (online) payments by the customer's phone,
// the last 4 digits of a card or wallet, or a transaction id. SSLCommerz cannot
// search, so this runs on our records; each order can be verified live.
defineProps({ modalId: String });
defineEmits(["close"]);

const query = ref("");
const loading = ref(false);
const result = ref(null);
const lastQuery = ref("");
const errorMessage = ref(null);
const verifyOrder = ref(null);

// Mirrors the server's rules, so staff see what they are about to search by.
const mode = computed(() => {
    const q = query.value.replace(/[\s-]+/g, "");
    if (!q) return null;
    const digits = q.replace(/^\+/, "");
    if (/^(88)?01\d{9}$/.test(digits)) return { key: "number", label: appI18n.global.t('customer_phone') };
    if (/^\d{4}$/.test(digits)) return { key: "last4", label: appI18n.global.t('card_wallet_last_4') };
    if (/^[A-Za-z0-9*]{6,40}$/.test(q)) return { key: "trx", label: appI18n.global.t('transaction_id') };
    return { key: "invalid", label: appI18n.global.t('enter_a_phone_4_digits_or_an_id') };
});

const search = async () => {
    const q = query.value.trim();
    if (!q || mode.value?.key === "invalid") return;

    loading.value = true;
    errorMessage.value = null;
    result.value = null;
    try {
        const { data } = await Axios.get(SSLCOMMERZ_PAYMENT_SEARCH, { params: { q } });
        result.value = data;
        lastQuery.value = q;
    } catch (error) {
        errorMessage.value = error.response?.data?.message || "Search failed. Please try again.";
    } finally {
        loading.value = false;
    }
};

const clear = () => {
    query.value = "";
    result.value = null;
    errorMessage.value = null;
};

const heading = computed(() => ({
    phone: "Online orders of this customer",
    last4: "Payments by cards or wallets ending in these digits",
    id: "Online payments with this ID",
}[result.value?.query_type] ?? ""));

const rows = computed(() => result.value?.results ?? []);
const paidTotal = computed(() => rows.value.reduce((sum, row) => sum + (row.paid_amount ?? 0), 0));
const unpaidCount = computed(() => rows.value.filter((row) => !["Successful", "PartiallyPaid"].includes(row.payment_status)).length);

// "8 Dec 2026, 9:51:21 PM" -> date and time on separate lines.
const splitTime = (value) => {
    if (!value) return { date: "-", time: "" };
    const [date, time] = value.split(", ");
    return { date, time: time ?? "" };
};

const paymentTone = (status) => ({
    Successful: "bg-success", PartiallyPaid: "bg-primary", Initiated: "bg-info", Pending: "bg-warning",
    Failed: "bg-danger", Canceled: "bg-secondary", Unsuccessful: "bg-danger", Refunded: "bg-danger",
}[status] ?? "bg-secondary");

const paymentLabel = (status) => (status === "PartiallyPaid" ? "Partially paid" : status ?? "-");

const orderStatusTone = (status) => ({
    Pending: "bg-warning", Confirmed: "bg-info", Approved: "bg-primary", Processing: "bg-primary",
    OnWay: "bg-primary", Complete: "bg-success", Rejected: "bg-danger", Return: "bg-danger",
}[status] ?? "bg-secondary");
</script>

<template>
    <app-modal :modal-id="modalId" :title="$t('sslcommerz_payment_search')" modal-size="extra-large" :show-footer="false"
        footer-classes="justify-content-start border-0 pt-0" @close="$emit('close')">
        <template #body>
            <div class="ps-ssl">
                <form class="bs-search" @submit.prevent="search()">
                    <div class="bs-input-wrap">
                        <Search class="bs-input-icon" />
                        <input v-model="query" type="text" class="form-control bs-input" maxlength="40" autofocus
                            :placeholder="$t('search_by_customer_phone_card_last_4_digits_or_transaction_i')">
                        <span v-if="mode" class="bs-mode" :class="`bs-mode--${mode.key}`">{{ mode.label }}</span>
                        <button v-if="query" type="button" class="bs-clear" :aria-label="$t('clear')" @click="clear">
                            <Xmark />
                        </button>
                    </div>
                    <button type="submit" class="btn btn-primary bs-submit ps-ssl-submit"
                        :disabled="loading || !query.trim() || mode?.key === 'invalid'">
                        {{ loading ? 'Searching…' : 'Search' }}
                    </button>
                </form>

                <app-loader v-if="loading" />

                <div v-else-if="errorMessage" class="bs-empty text-danger">
                    <p class="fw-semibold mb-0">{{ errorMessage }}</p>
                </div>

                <div v-else-if="!result" class="bs-guide">
                    <div class="bs-guide-item">
                        <Phone class="bs-guide-icon" />
                        <div>
                            <p class="fw-semibold mb-0">{{ $t('customer_phone') }}</p>
                            <p class="text-muted small mb-0">{{ $t('01xxxxxxxxx_every_online_order_of_that_customer_paid_or_not') }}</p>
                        </div>
                    </div>
                    <div class="bs-guide-item">
                        <Hashtag class="bs-guide-icon" />
                        <div>
                            <p class="fw-semibold mb-0">{{ $t('card_wallet_last_4') }}</p>
                            <p class="text-muted small mb-0">{{ $t('the_last_4_digits_of_the_card_or_wallet_the_customer_paid_wi') }}</p>
                        </div>
                    </div>
                    <div class="bs-guide-item">
                        <Search class="bs-guide-icon" />
                        <div>
                            <p class="fw-semibold mb-0">{{ $t('transaction_id') }}</p>
                            <p class="text-muted small mb-0">{{ $t('bank_transaction_id_or_validation_id_from_the_sslcommerz_rec') }}</p>
                        </div>
                    </div>
                </div>

                <template v-else>
                    <div class="bs-summary">
                        <div>
                            <p class="fw-semibold mb-0">{{ heading }}</p>
                            <p class="text-muted small mb-0">“{{ lastQuery }}”</p>
                        </div>
                        <div v-if="rows.length" class="bs-stats">
                            <div>
                                <p class="bs-label mb-0">{{ $t('orders') }}</p>
                                <p class="bs-stat mb-0">{{ rows.length }}</p>
                            </div>
                            <div>
                                <p class="bs-label mb-0">{{ $t('recorded_paid') }}</p>
                                <p class="bs-stat bs-stat--money mb-0">{{ numberWithCurrencySymbol(paidTotal) }}</p>
                            </div>
                            <div>
                                <p class="bs-label mb-0">{{ $t('not_paid_yet') }}</p>
                                <p class="bs-stat mb-0">{{ unpaidCount }}</p>
                            </div>
                        </div>
                    </div>

                    <div v-if="!rows.length" class="bs-empty text-muted">
                        <p class="mb-0">{{ $t('no_online_payments_found') }}</p>
                    </div>

                    <div v-else class="table-responsive bs-table-wrap">
                        <table class="table align-middle mb-0 bs-table">
                            <thead>
                                <tr>
                                    <th>{{ $t('date') }}</th>
                                    <th>{{ $t('order') }}</th>
                                    <th>{{ $t('customer') }}</th>
                                    <th>{{ $t('paid_with') }}</th>
                                    <th>{{ $t('bank_trxid') }}</th>
                                    <th class="text-end">{{ $t('amount') }}</th>
                                    <th class="text-center">{{ $t('payment') }}</th>
                                    <th class="text-end"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="(row, index) in rows" :key="index">
                                    <td class="text-nowrap">
                                        <span class="d-block fw-semibold">{{ splitTime(row.date).date }}</span>
                                        <span class="text-muted small">{{ splitTime(row.date).time }}</span>
                                    </td>
                                    <td class="text-nowrap">
                                        <a :href="`/order-details/${row.order_id}`" target="_blank" rel="noopener"
                                            class="bs-order-link">
                                            {{ row.invoice_number }}
                                            <OpenNewWindow class="bs-link-icon" />
                                        </a>
                                        <span v-if="row.order_status" class="d-block mt-1">
                                            <span class="badge-square-light bs-badge-sm" :class="orderStatusTone(row.order_status)">
                                                {{ row.order_status }}
                                            </span>
                                        </span>
                                    </td>
                                    <td>{{ row.customer_name ?? '-' }}</td>
                                    <td>
                                        <span class="d-block">{{ row.method ?? '-' }}</span>
                                        <span v-if="row.account" class="text-muted small bs-mono">{{ row.account }}</span>
                                    </td>
                                    <td class="text-nowrap bs-mono">{{ row.bank_tran_id ?? '-' }}</td>
                                    <td class="text-end text-nowrap">
                                        <span class="d-block fw-semibold">
                                            {{ numberWithCurrencySymbol(row.paid_amount ?? row.grand_total) }}
                                        </span>
                                        <span v-if="row.paid_amount === null" class="text-muted small">{{ $t('order_total') }}</span>
                                        <span v-else-if="row.paid_amount < row.grand_total" class="text-muted small">
                                            of {{ numberWithCurrencySymbol(row.grand_total) }}
                                        </span>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge-square-light" :class="paymentTone(row.payment_status)">
                                            {{ paymentLabel(row.payment_status) }}
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        <button type="button" class="btn btn-sm btn-outline-primary text-nowrap"
                                            @click="verifyOrder = { id: row.order_id, transaction_id: row.transaction_id }">
                                            {{ $t('verify') }}
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </template>
            </div>

            <ssl-commerz-verify-modal v-if="verifyOrder" :modal-id="`sslcommerz-search-verify-${verifyOrder.id}`"
                :order="verifyOrder" @close="verifyOrder = null; search()" />
        </template>

        <template #footer>
            <p class="text-muted small mb-0">
                Card numbers and IDs show only their last 4 characters. SSLCommerz cannot search, so this searches our
                records; "Verify" asks SSLCommerz live and can record a payment our records missed.
            </p>
        </template>
    </app-modal>
</template>

<style scoped lang="scss" src="./payment-search.scss"></style>
<style scoped lang="scss">
.ps-ssl {
    --ps-accent: #2a5dab;
    --ps-accent-soft: #eaf0fa;
}

.ps-ssl-submit {
    background: #2a5dab;
    border-color: #2a5dab;

    &:hover:not(:disabled),
    &:focus-visible {
        background: #224d8f;
        border-color: #224d8f;
    }
}
</style>

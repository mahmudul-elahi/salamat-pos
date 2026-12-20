<script setup>
import appI18n from '@/i18n';
import { ref, computed } from "vue";
import { Search, Xmark, Phone, Hashtag, OpenNewWindow } from "@iconoir/vue";
import Axios from "@/services/axios/index.js";
import { BKASH_PAYMENT_SEARCH } from "@/services/endpoints/Ecommerce.js";
import { numberWithCurrencySymbol } from "@/utils/helper.js";
import BkashVerifyModal from "@/views/landlord/Ecommerce/Order/Component/BkashVerifyModal.vue";

// Search the website's bKash payments by the payer's full number, its last 4
// digits, or a bKash TrxID (also looked up live on bKash). Numbers and TrxIDs
// arrive masked to the last 4.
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
    const q = query.value.replace(/[\s-]+/g, "").toUpperCase();
    if (!q) return null;
    if (/^(?=.*[A-Z])[A-Z0-9]{8,12}$/.test(q)) return { key: "trx", label: appI18n.global.t('trxid_checks_bkash_live') };
    const digits = q.replace(/^\+/, "").replace(/^8801/, "01");
    if (/^01\d{9}$/.test(digits)) return { key: "number", label: appI18n.global.t('full_number') };
    if (/^\d{4}$/.test(digits)) return { key: "last4", label: appI18n.global.t('last_4_digits') };
    return { key: "invalid", label: appI18n.global.t('enter_11_digits_4_digits_or_a_trxid') };
});

const search = async () => {
    const q = query.value.trim();
    if (!q || mode.value?.key === "invalid") return;

    loading.value = true;
    errorMessage.value = null;
    result.value = null;
    try {
        const { data } = await Axios.get(BKASH_PAYMENT_SEARCH, { params: { q } });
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
    number: "Website payments from this number",
    last4: "Website payments from numbers ending in these digits",
    trx: "Website payments with this TrxID",
}[result.value?.query_type] ?? ""));

const rows = computed(() => result.value?.results ?? []);
const completedTotal = computed(() => rows.value
    .filter((row) => row.status === "Completed")
    .reduce((sum, row) => sum + row.amount, 0));

// "8 Dec 2026, 9:51:21 PM" -> date and time on separate lines.
const splitTime = (value) => {
    if (!value) return { date: "-", time: "" };
    const [date, time] = value.split(", ");
    return { date, time: time ?? "" };
};

const orderStatusTone = (status) => ({
    Pending: "bg-warning", Confirmed: "bg-info", Approved: "bg-primary", Processing: "bg-primary",
    OnWay: "bg-primary", Complete: "bg-success", Rejected: "bg-danger", Return: "bg-danger",
}[status] ?? "bg-secondary");
</script>

<template>
    <app-modal :modal-id="modalId" :title="$t('bkash_payment_search')" modal-size="extra-large" :show-footer="false"
        footer-classes="justify-content-start border-0 pt-0" @close="$emit('close')">
        <template #body>
            <form class="bs-search" @submit.prevent="search()">
                <div class="bs-input-wrap">
                    <Search class="bs-input-icon" />
                    <input v-model="query" type="text" class="form-control bs-input" maxlength="20" autofocus
                        :placeholder="$t('search_by_bkash_number_last_4_digits_or_trxid')">
                    <span v-if="mode" class="bs-mode" :class="`bs-mode--${mode.key}`">{{ mode.label }}</span>
                    <button v-if="query" type="button" class="bs-clear" :aria-label="$t('clear')" @click="clear">
                        <Xmark />
                    </button>
                </div>
                <button type="submit" class="btn btn-primary bs-submit"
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
                        <p class="fw-semibold mb-0">{{ $t('full_number') }}</p>
                        <p class="text-muted small mb-0">{{ $t('01xxxxxxxxx_every_website_payment_from_that_bkash_number') }}</p>
                    </div>
                </div>
                <div class="bs-guide-item">
                    <Hashtag class="bs-guide-icon" />
                    <div>
                        <p class="fw-semibold mb-0">{{ $t('last_4_digits') }}</p>
                        <p class="text-muted small mb-0">{{ $t('when_the_customer_only_shares_the_end_of_their_number') }}</p>
                    </div>
                </div>
                <div class="bs-guide-item">
                    <Search class="bs-guide-icon" />
                    <div>
                        <p class="fw-semibold mb-0">TrxID</p>
                        <p class="text-muted small mb-0">{{ $t('also_asks_bkash_directly_so_it_finds_payments_made_outside_t') }}</p>
                    </div>
                </div>
            </div>

            <template v-else>
                <div v-if="result.bkash" class="bs-live"
                    :class="result.bkash.found ? (result.bkash.completed ? 'bs-live--ok' : 'bs-live--warn') : 'bs-live--none'">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="bs-label">{{ $t('live_from_bkash') }}</span>
                        <span v-if="result.bkash.found && !rows.length" class="badge-square-light bg-warning">
                            {{ $t('not_linked_to_any_website_order') }}
                        </span>
                    </div>
                    <div v-if="result.bkash.found" class="bs-live-grid">
                        <div>
                            <p class="bs-label mb-1">{{ $t('status') }}</p>
                            <p class="bs-value mb-0">{{ result.bkash.status }}</p>
                        </div>
                        <div>
                            <p class="bs-label mb-1">{{ $t('amount') }}</p>
                            <p class="bs-value mb-0">{{ numberWithCurrencySymbol(result.bkash.amount) }}</p>
                        </div>
                        <div>
                            <p class="bs-label mb-1">{{ $t('paid_from') }}</p>
                            <p class="bs-value mb-0">{{ result.bkash.payer_account ?? '-' }}</p>
                        </div>
                        <div>
                            <p class="bs-label mb-1">{{ $t('time') }}</p>
                            <p class="bs-value mb-0">{{ result.bkash.paid_at ?? '-' }}</p>
                        </div>
                        <div>
                            <p class="bs-label mb-1">{{ $t('type') }}</p>
                            <p class="bs-value mb-0">{{ result.bkash.transaction_type ?? '-' }}</p>
                        </div>
                    </div>
                    <p v-else class="mb-0 fw-semibold">
                        {{ $t('bkash_did_not_find_this_trxid') }}<template v-if="result.bkash.status_message"> ({{ result.bkash.status_message }})</template>.
                    </p>
                </div>

                <div class="bs-summary">
                    <div>
                        <p class="fw-semibold mb-0">{{ heading }}</p>
                        <p class="text-muted small mb-0">“{{ lastQuery }}”</p>
                    </div>
                    <div v-if="rows.length" class="bs-stats">
                        <div>
                            <p class="bs-label mb-0">{{ $t('payments') }}</p>
                            <p class="bs-stat mb-0">{{ rows.length }}</p>
                        </div>
                        <div>
                            <p class="bs-label mb-0">{{ $t('completed') }}</p>
                            <p class="bs-stat bs-stat--money mb-0">{{ numberWithCurrencySymbol(completedTotal) }}</p>
                        </div>
                        <div>
                            <p class="bs-label mb-0">{{ $t('latest') }}</p>
                            <p class="bs-stat mb-0">{{ splitTime(rows[0].paid_at).date }}</p>
                        </div>
                    </div>
                </div>

                <div v-if="!rows.length" class="bs-empty text-muted">
                    <p class="mb-0">{{ $t('no_website_payments_found') }}</p>
                </div>

                <div v-else class="table-responsive bs-table-wrap">
                    <table class="table align-middle mb-0 bs-table">
                        <thead>
                            <tr>
                                <th>{{ $t('paid') }}</th>
                                <th>{{ $t('order') }}</th>
                                <th>{{ $t('customer') }}</th>
                                <th>{{ $t('from') }}</th>
                                <th>TrxID</th>
                                <th class="text-end">{{ $t('amount') }}</th>
                                <th class="text-center">{{ $t('payment') }}</th>
                                <th class="text-end"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(row, index) in rows" :key="index">
                                <td class="text-nowrap">
                                    <span class="d-block fw-semibold">{{ splitTime(row.paid_at).date }}</span>
                                    <span class="text-muted small">{{ splitTime(row.paid_at).time }}</span>
                                </td>
                                <td class="text-nowrap">
                                    <a v-if="row.order_id" :href="`/order-details/${row.order_id}`" target="_blank"
                                        rel="noopener" class="bs-order-link">
                                        {{ row.invoice_number }}
                                        <OpenNewWindow class="bs-link-icon" />
                                    </a>
                                    <span v-else>-</span>
                                    <span v-if="row.order_status" class="d-block mt-1">
                                        <span class="badge-square-light bs-badge-sm" :class="orderStatusTone(row.order_status)">
                                            {{ row.order_status }}
                                        </span>
                                    </span>
                                </td>
                                <td>{{ row.customer_name ?? '-' }}</td>
                                <td class="text-nowrap bs-mono">{{ row.payer_account ?? '-' }}</td>
                                <td class="text-nowrap bs-mono">{{ row.trx_id ?? '-' }}</td>
                                <td class="text-end text-nowrap fw-semibold">{{ numberWithCurrencySymbol(row.amount) }}</td>
                                <td class="text-center">
                                    <span class="badge-square-light"
                                        :class="row.status === 'Completed' ? 'bg-success' : 'bg-warning'">
                                        {{ row.status ?? '-' }}
                                    </span>
                                </td>
                                <td class="text-end">
                                    <button v-if="row.order_id && row.payment_method === 'bkash'" type="button"
                                        class="btn btn-sm btn-outline-primary text-nowrap"
                                        @click="verifyOrder = { id: row.order_id }">
                                        {{ $t('verify') }}
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </template>

            <bkash-verify-modal v-if="verifyOrder" :modal-id="`bkash-search-verify-${verifyOrder.id}`"
                :order="verifyOrder" @close="verifyOrder = null" />
        </template>

        <template #footer>
            <p class="text-muted small mb-0">
                {{ $t('numbers_and_trxids_show_only_their_last_4_characters_bkash_c') }}
            </p>
        </template>
    </app-modal>
</template>

<style scoped lang="scss" src="./payment-search.scss"></style>

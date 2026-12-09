<script setup>
import { ref, computed } from "vue";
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
const errorMessage = ref(null);
const verifyOrder = ref(null);

const search = async () => {
    const q = query.value.trim();
    if (!q) return;

    loading.value = true;
    errorMessage.value = null;
    result.value = null;
    try {
        const { data } = await Axios.get(BKASH_PAYMENT_SEARCH, { params: { q } });
        result.value = data;
    } catch (error) {
        errorMessage.value = error.response?.data?.message || "Search failed. Please try again.";
    } finally {
        loading.value = false;
    }
};

const heading = computed(() => ({
    number: "Website payments from this number",
    last4: "Website payments from numbers ending in these 4 digits",
    trx: "Website payments with this TrxID",
}[result.value?.query_type] ?? ""));

const total = computed(() => (result.value?.results ?? [])
    .filter((row) => row.status === "Completed")
    .reduce((sum, row) => sum + row.amount, 0));
</script>

<template>
    <app-modal :modal-id="modalId" title="bKash Payment Search" modal-size="extra-large" :show-footer="false"
        @close="$emit('close')">
        <template #body>
            <form class="d-flex gap-2 mb-2" @submit.prevent="search">
                <input v-model="query" type="text" class="form-control" maxlength="20" autofocus
                    placeholder="Full number (01XXXXXXXXX), last 4 digits, or TrxID">
                <button type="submit" class="btn btn-primary text-nowrap" :disabled="loading || !query.trim()">
                    {{ loading ? 'Searching…' : 'Search' }}
                </button>
            </form>
            <p class="text-muted small mb-3">
                A number searches every bKash payment made on the website. bKash cannot search by number, so
                payments made outside the website can only be found by their TrxID.
            </p>

            <app-loader v-if="loading" />

            <p v-else-if="errorMessage" class="text-danger fw-semibold text-center py-3 mb-0">{{ errorMessage }}</p>

            <template v-else-if="result">
                <div v-if="result.bkash" class="bs-live mb-3"
                    :class="result.bkash.found ? (result.bkash.completed ? 'bs-live--ok' : 'bs-live--warn') : 'bs-live--none'">
                    <p class="bs-label mb-2">Live from bKash</p>
                    <div v-if="result.bkash.found" class="row g-2">
                        <div class="col-6 col-md-2">
                            <p class="bs-label mb-1">Status</p>
                            <p class="bs-value mb-0">{{ result.bkash.status }}</p>
                        </div>
                        <div class="col-6 col-md-2">
                            <p class="bs-label mb-1">Amount</p>
                            <p class="bs-value mb-0">{{ numberWithCurrencySymbol(result.bkash.amount) }}</p>
                        </div>
                        <div class="col-6 col-md-2">
                            <p class="bs-label mb-1">Paid from</p>
                            <p class="bs-value mb-0">{{ result.bkash.payer_account ?? '-' }}</p>
                        </div>
                        <div class="col-6 col-md-3">
                            <p class="bs-label mb-1">Time</p>
                            <p class="bs-value mb-0">{{ result.bkash.paid_at ?? '-' }}</p>
                        </div>
                        <div class="col-12 col-md-3">
                            <p class="bs-label mb-1">Type</p>
                            <p class="bs-value mb-0">{{ result.bkash.transaction_type ?? '-' }}</p>
                        </div>
                    </div>
                    <p v-else class="mb-0 fw-semibold">
                        bKash did not find this TrxID<template v-if="result.bkash.status_message"> ({{ result.bkash.status_message }})</template>.
                    </p>
                </div>

                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="fw-semibold">{{ heading }}</span>
                    <span v-if="result.results.length" class="text-muted small">
                        {{ result.results.length }} found · {{ numberWithCurrencySymbol(total) }} completed
                    </span>
                </div>

                <p v-if="!result.results.length" class="text-muted text-center py-3 mb-0">No website payments found.</p>

                <div v-else class="table-responsive">
                    <table class="table table-sm align-middle mb-0 bs-table">
                        <thead>
                            <tr>
                                <th>Paid</th>
                                <th>Order</th>
                                <th>Customer</th>
                                <th>From</th>
                                <th>TrxID</th>
                                <th class="text-end">Amount</th>
                                <th>Status</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(row, index) in result.results" :key="index">
                                <td class="text-nowrap">{{ row.paid_at ?? '-' }}</td>
                                <td class="text-nowrap">
                                    {{ row.invoice_number ?? '-' }}
                                    <span v-if="row.order_status" class="d-block text-muted small">{{ row.order_status }}</span>
                                </td>
                                <td>{{ row.customer_name ?? '-' }}</td>
                                <td class="text-nowrap">{{ row.payer_account ?? '-' }}</td>
                                <td class="text-nowrap">{{ row.trx_id ?? '-' }}</td>
                                <td class="text-end text-nowrap">{{ numberWithCurrencySymbol(row.amount) }}</td>
                                <td>
                                    <span class="badge-square-light"
                                        :class="row.status === 'Completed' ? 'bg-success' : 'bg-warning'">
                                        {{ row.status ?? '-' }}
                                    </span>
                                </td>
                                <td class="text-end">
                                    <button v-if="row.order_id && row.payment_method === 'bkash'" type="button"
                                        class="btn btn-sm btn-outline-primary text-nowrap"
                                        @click="verifyOrder = { id: row.order_id }">
                                        Verify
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
    </app-modal>
</template>

<style scoped lang="scss">
.bs-live {
    padding: 12px 16px;
    border-radius: 12px;
    border: 1px solid;

    &--ok { background: #f0fdf4; border-color: #bbf7d0; }
    &--warn { background: #fffbeb; border-color: #fde68a; }
    &--none { background: #f8f9fb; border-color: #eef0f4; }
}

.bs-label {
    font-size: 0.72rem;
    font-weight: 600;
    color: #8a94a6;
    text-transform: uppercase;
    letter-spacing: 0.4px;
}

.bs-value {
    font-size: 0.9rem;
    font-weight: 600;
    color: #3d4a5c;
    word-break: break-all;
}

.bs-table th {
    font-size: 0.72rem;
    font-weight: 600;
    color: #8a94a6;
    text-transform: uppercase;
    letter-spacing: 0.4px;
}
</style>

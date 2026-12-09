<script setup>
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

const RECENT_KEY = "bkash-search-recent";

const query = ref("");
const loading = ref(false);
const result = ref(null);
const lastQuery = ref("");
const errorMessage = ref(null);
const verifyOrder = ref(null);
const recent = ref(JSON.parse(sessionStorage.getItem(RECENT_KEY) || "[]"));

// Mirrors the server's rules, so staff see what they are about to search by.
const mode = computed(() => {
    const q = query.value.replace(/[\s-]+/g, "").toUpperCase();
    if (!q) return null;
    if (/^(?=.*[A-Z])[A-Z0-9]{8,12}$/.test(q)) return { key: "trx", label: "TrxID · checks bKash live" };
    const digits = q.replace(/^\+/, "").replace(/^8801/, "01");
    if (/^01\d{9}$/.test(digits)) return { key: "number", label: "Full number" };
    if (/^\d{4}$/.test(digits)) return { key: "last4", label: "Last 4 digits" };
    return { key: "invalid", label: "Enter 11 digits, 4 digits or a TrxID" };
});

const remember = (q) => {
    recent.value = [q, ...recent.value.filter((r) => r !== q)].slice(0, 6);
    sessionStorage.setItem(RECENT_KEY, JSON.stringify(recent.value));
};

const search = async (value = null) => {
    if (value !== null) query.value = value;
    const q = query.value.trim();
    if (!q || mode.value?.key === "invalid") return;

    loading.value = true;
    errorMessage.value = null;
    result.value = null;
    try {
        const { data } = await Axios.get(BKASH_PAYMENT_SEARCH, { params: { q } });
        result.value = data;
        lastQuery.value = q;
        remember(q);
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
    <app-modal :modal-id="modalId" title="bKash Payment Search" modal-size="extra-large" :show-footer="false"
        footer-classes="justify-content-start border-0 pt-0" @close="$emit('close')">
        <template #body>
            <form class="bs-search" @submit.prevent="search()">
                <div class="bs-input-wrap">
                    <Search class="bs-input-icon" />
                    <input v-model="query" type="text" class="form-control bs-input" maxlength="20" autofocus
                        placeholder="Search by bKash number, last 4 digits, or TrxID">
                    <span v-if="mode" class="bs-mode" :class="`bs-mode--${mode.key}`">{{ mode.label }}</span>
                    <button v-if="query" type="button" class="bs-clear" aria-label="Clear" @click="clear">
                        <Xmark />
                    </button>
                </div>
                <button type="submit" class="btn btn-primary bs-submit"
                    :disabled="loading || !query.trim() || mode?.key === 'invalid'">
                    {{ loading ? 'Searching…' : 'Search' }}
                </button>
            </form>

            <div v-if="recent.length && !loading" class="bs-recent">
                <span class="bs-label me-1">Recent</span>
                <button v-for="item in recent" :key="item" type="button" class="bs-chip" @click="search(item)">
                    {{ item }}
                </button>
            </div>

            <app-loader v-if="loading" />

            <div v-else-if="errorMessage" class="bs-empty text-danger">
                <p class="fw-semibold mb-0">{{ errorMessage }}</p>
            </div>

            <div v-else-if="!result" class="bs-guide">
                <div class="bs-guide-item">
                    <Phone class="bs-guide-icon" />
                    <div>
                        <p class="fw-semibold mb-0">Full number</p>
                        <p class="text-muted small mb-0">01XXXXXXXXX: every website payment from that bKash number.</p>
                    </div>
                </div>
                <div class="bs-guide-item">
                    <Hashtag class="bs-guide-icon" />
                    <div>
                        <p class="fw-semibold mb-0">Last 4 digits</p>
                        <p class="text-muted small mb-0">When the customer only shares the end of their number.</p>
                    </div>
                </div>
                <div class="bs-guide-item">
                    <Search class="bs-guide-icon" />
                    <div>
                        <p class="fw-semibold mb-0">TrxID</p>
                        <p class="text-muted small mb-0">Also asks bKash directly, so it finds payments made outside the website.</p>
                    </div>
                </div>
            </div>

            <template v-else>
                <div v-if="result.bkash" class="bs-live"
                    :class="result.bkash.found ? (result.bkash.completed ? 'bs-live--ok' : 'bs-live--warn') : 'bs-live--none'">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="bs-label">Live from bKash</span>
                        <span v-if="result.bkash.found && !rows.length" class="badge-square-light bg-warning">
                            Not linked to any website order
                        </span>
                    </div>
                    <div v-if="result.bkash.found" class="bs-live-grid">
                        <div>
                            <p class="bs-label mb-1">Status</p>
                            <p class="bs-value mb-0">{{ result.bkash.status }}</p>
                        </div>
                        <div>
                            <p class="bs-label mb-1">Amount</p>
                            <p class="bs-value mb-0">{{ numberWithCurrencySymbol(result.bkash.amount) }}</p>
                        </div>
                        <div>
                            <p class="bs-label mb-1">Paid from</p>
                            <p class="bs-value mb-0">{{ result.bkash.payer_account ?? '-' }}</p>
                        </div>
                        <div>
                            <p class="bs-label mb-1">Time</p>
                            <p class="bs-value mb-0">{{ result.bkash.paid_at ?? '-' }}</p>
                        </div>
                        <div>
                            <p class="bs-label mb-1">Type</p>
                            <p class="bs-value mb-0">{{ result.bkash.transaction_type ?? '-' }}</p>
                        </div>
                    </div>
                    <p v-else class="mb-0 fw-semibold">
                        bKash did not find this TrxID<template v-if="result.bkash.status_message"> ({{ result.bkash.status_message }})</template>.
                    </p>
                </div>

                <div class="bs-summary">
                    <div>
                        <p class="fw-semibold mb-0">{{ heading }}</p>
                        <p class="text-muted small mb-0">“{{ lastQuery }}”</p>
                    </div>
                    <div v-if="rows.length" class="bs-stats">
                        <div>
                            <p class="bs-label mb-0">Payments</p>
                            <p class="bs-stat mb-0">{{ rows.length }}</p>
                        </div>
                        <div>
                            <p class="bs-label mb-0">Completed</p>
                            <p class="bs-stat bs-stat--money mb-0">{{ numberWithCurrencySymbol(completedTotal) }}</p>
                        </div>
                        <div>
                            <p class="bs-label mb-0">Latest</p>
                            <p class="bs-stat mb-0">{{ splitTime(rows[0].paid_at).date }}</p>
                        </div>
                    </div>
                </div>

                <div v-if="!rows.length" class="bs-empty text-muted">
                    <p class="mb-0">No website payments found.</p>
                </div>

                <div v-else class="table-responsive bs-table-wrap">
                    <table class="table align-middle mb-0 bs-table">
                        <thead>
                            <tr>
                                <th>Paid</th>
                                <th>Order</th>
                                <th>Customer</th>
                                <th>From</th>
                                <th>TrxID</th>
                                <th class="text-end">Amount</th>
                                <th class="text-center">Payment</th>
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

        <template #footer>
            <p class="text-muted small mb-0">
                Numbers and TrxIDs show only their last 4 characters. bKash cannot search by number, so payments made
                outside the website can only be found by their TrxID.
            </p>
        </template>
    </app-modal>
</template>

<style scoped lang="scss">
.bs-search {
    display: flex;
    gap: 10px;
    margin-bottom: 12px;
}

.bs-input-wrap {
    position: relative;
    flex: 1;
    display: flex;
    align-items: center;
}

.bs-input-icon {
    position: absolute;
    left: 14px;
    width: 18px;
    height: 18px;
    color: #8a94a6;
    pointer-events: none;
}

.bs-input {
    height: 46px;
    padding-left: 42px;
    padding-right: 220px;
    border-radius: 10px;
}

.bs-mode {
    position: absolute;
    right: 40px;
    padding: 3px 10px;
    border-radius: 999px;
    font-size: 0.72rem;
    font-weight: 600;
    white-space: nowrap;
    background: #eef2ff;
    color: #3730a3;

    &--trx { background: #fdf2f8; color: #be185d; }
    &--invalid { background: #fef2f2; color: #b91c1c; }
}

.bs-clear {
    position: absolute;
    right: 10px;
    display: inline-flex;
    padding: 2px;
    border: 0;
    background: transparent;
    color: #8a94a6;
    cursor: pointer;

    svg { width: 18px; height: 18px; }
    &:hover { color: #3d4a5c; }
}

.bs-submit {
    height: 46px;
    min-width: 110px;
    border-radius: 10px;
}

.bs-recent {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
    margin-bottom: 16px;
}

.bs-chip {
    padding: 3px 10px;
    border: 1px solid #e5e7eb;
    border-radius: 999px;
    background: #fff;
    font-size: 0.8rem;
    color: #3d4a5c;
    cursor: pointer;

    &:hover { border-color: #e2136e; color: #e2136e; }
}

.bs-guide {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 12px;
    padding: 8px 0 4px;
}

.bs-guide-item {
    display: flex;
    gap: 12px;
    padding: 14px 16px;
    border-radius: 12px;
    background: #f8f9fb;
    border: 1px solid #eef0f4;
}

.bs-guide-icon {
    flex-shrink: 0;
    width: 20px;
    height: 20px;
    margin-top: 2px;
    color: #e2136e;
}

.bs-live {
    padding: 14px 16px;
    margin-bottom: 16px;
    border-radius: 12px;
    border: 1px solid;

    &--ok { background: #f0fdf4; border-color: #bbf7d0; }
    &--warn { background: #fffbeb; border-color: #fde68a; }
    &--none { background: #f8f9fb; border-color: #eef0f4; }
}

.bs-live-grid {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 12px;
}

.bs-summary {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    margin-bottom: 12px;
}

.bs-stats {
    display: flex;
    gap: 28px;
    text-align: right;
}

.bs-stat {
    font-size: 1rem;
    font-weight: 700;
    color: #3d4a5c;

    &--money { color: #16a34a; }
}

.bs-empty {
    padding: 28px 0;
    text-align: center;
}

.bs-table-wrap {
    border: 1px solid #eef0f4;
    border-radius: 12px;
}

.bs-table {
    th {
        padding: 10px 14px;
        background: #f8f9fb;
        font-size: 0.72rem;
        font-weight: 600;
        color: #8a94a6;
        text-transform: uppercase;
        letter-spacing: 0.4px;
        white-space: nowrap;
        border-bottom: 1px solid #eef0f4;
    }

    td {
        padding: 12px 14px;
        border-bottom: 1px solid #f1f3f6;
    }

    tbody tr:last-child td { border-bottom: 0; }
    tbody tr:hover td { background: #fcfcfd; }
}

.bs-order-link {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    font-weight: 600;
    text-decoration: none;
}

.bs-link-icon {
    width: 13px;
    height: 13px;
}

.bs-badge-sm {
    font-size: 0.68rem;
    padding: 2px 8px;
}

.bs-mono {
    font-variant-numeric: tabular-nums;
    letter-spacing: 0.3px;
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
    word-break: break-word;
}

@media (max-width: 767px) {
    .bs-guide,
    .bs-live-grid {
        grid-template-columns: 1fr;
    }

    .bs-input {
        padding-right: 40px;
    }

    .bs-mode {
        display: none;
    }

    .bs-summary {
        flex-direction: column;
        align-items: flex-start;
    }
}
</style>

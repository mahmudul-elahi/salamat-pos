<script setup>
import { computed } from 'vue';

/**
 * Shared body of both fraud-check modals (our own courier check and the
 * bdcourier.com check). Same layout the modals always had; the percentages are
 * worked out from the counts so they always agree with them.
 *
 * `couriers`: [{ key, name, logo, total, success, cancel, isLocal }]
 */
const props = defineProps({
    couriers: { type: Array, default: () => [] },
});

const percent = (part, total) => (total ? Math.round((part / total) * 100) : 0);

// Totals come from the courier rows themselves, not the API's summary: the
// bdcourier.com summary's success_ratio disagreed with its own counts.
const totals = computed(() => props.couriers.reduce((sum, row) => ({
    total: sum.total + row.total,
    success: sum.success + row.success,
    cancel: sum.cancel + row.cancel,
}), { total: 0, success: 0, cancel: 0 }));

const genuineRatio = computed(() => percent(totals.value.success, totals.value.total));
const fraudRatio = computed(() => percent(totals.value.cancel, totals.value.total));

// Couriers that have handled this customer first; the rest are dimmed.
const rows = computed(() => props.couriers
    .map(row => ({
        ...row,
        successWidth: percent(row.success, row.total),
        cancelWidth: percent(row.cancel, row.total),
    }))
    .sort((a, b) => (b.total > 0) - (a.total > 0)));
</script>

<template>
    <div class="row g-3 mb-4">
        <div class="col-md-6">
            <div class="fraud-summary-card fraud-summary-card--genuine">
                <div class="fraud-summary-label">
                    <span class="fraud-dot fraud-dot--success"></span>
                    {{ $t('genuine_probability') }}
                </div>
                <div class="fraud-summary-value text-success">{{ genuineRatio }}%</div>
                <div class="fraud-summary-sub">
                    {{ $t('successful_deliveries') }}: <strong>{{ totals.success }}</strong> / {{ totals.total }}
                </div>
                <div class="fraud-progress">
                    <div class="fraud-progress-bar bg-success" :style="{ width: genuineRatio + '%' }"></div>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="fraud-summary-card fraud-summary-card--fraud">
                <div class="fraud-summary-label">
                    <span class="fraud-dot fraud-dot--danger"></span>
                    {{ $t('fraud_probability') }}
                </div>
                <div class="fraud-summary-value text-danger">{{ fraudRatio }}%</div>
                <div class="fraud-summary-sub">
                    {{ $t('cancelled_orders') }}: <strong>{{ totals.cancel }}</strong> / {{ totals.total }}
                </div>
                <div class="fraud-progress">
                    <div class="fraud-progress-bar bg-danger" :style="{ width: fraudRatio + '%' }"></div>
                </div>
            </div>
        </div>
    </div>

    <div v-if="rows.length" class="fraud-breakdown">
        <div class="fraud-breakdown-title">{{ $t('courier_breakdown') }}</div>
        <hr class="mt-2 mb-3" />

        <div class="row g-3">
            <div v-for="row in rows" :key="row.key" class="col-md-4">
                <div class="fraud-courier-card" :class="{ 'fraud-courier-card--empty': !row.total }">
                    <div class="fraud-courier-head">
                        <span class="fraud-courier-logo-box">
                            <img v-if="row.logo" :src="row.logo" :alt="row.name" class="fraud-courier-logo" />
                        </span>
                        <span class="fw-bold fs-6 text-truncate">{{ row.name }}</span>
                    </div>

                    <div class="fraud-courier-stat">
                        <span class="fraud-courier-stat-label">{{ $t('success') }}</span>
                        <span class="fw-bold text-success">
                            {{ row.success }} <span class="fs-6 fw-normal text-muted">/ {{ row.total }}</span>
                        </span>
                    </div>
                    <div class="fraud-progress fraud-progress--sm fraud-progress--stacked">
                        <div class="fraud-progress-bar bg-success" :style="{ width: row.successWidth + '%' }"></div>
                        <div class="fraud-progress-bar bg-danger" :style="{ width: row.cancelWidth + '%' }"></div>
                    </div>

                    <div class="fraud-courier-stat mt-2">
                        <span class="fraud-courier-stat-label">{{ $t('cancelled') }}</span>
                        <span class="fw-bold" :class="row.cancel ? 'text-danger' : 'text-muted'">{{ row.cancel }}</span>
                    </div>
                    <span v-if="row.isLocal" class="fraud-chip">{{ $t('from_our_own_order_history') }}</span>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped lang="scss">
.fraud-summary-card {
    border-radius: 12px;
    padding: 1.25rem;
    height: 100%;
    border: 1px solid transparent;

    &--genuine {
        background: linear-gradient(135deg, rgba(25, 135, 84, 0.1), rgba(25, 135, 84, 0.02));
        border-color: rgba(25, 135, 84, 0.15);
    }

    &--fraud {
        background: linear-gradient(135deg, rgba(220, 53, 69, 0.1), rgba(220, 53, 69, 0.02));
        border-color: rgba(220, 53, 69, 0.15);
    }
}

.fraud-summary-label {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    font-size: 0.75rem;
    font-weight: 700;
    letter-spacing: 0.05em;
    text-transform: uppercase;
    color: #6c757d;
    margin-bottom: 0.5rem;
}

.fraud-summary-value {
    font-size: 2.5rem;
    font-weight: 800;
    line-height: 1;
    margin-bottom: 0.5rem;
    letter-spacing: -0.02em;
}

.fraud-summary-sub {
    font-size: 0.8rem;
    color: #6c757d;
    margin-bottom: 0.75rem;

    strong {
        color: var(--font-color, #212529);
    }
}

.fraud-progress {
    height: 6px;
    border-radius: 999px;
    background: rgba(0, 0, 0, 0.06);
    overflow: hidden;

    &--sm {
        height: 5px;
        margin-top: 0.4rem;
    }

    &--stacked {
        display: flex;
    }
}

.fraud-progress-bar {
    height: 100%;
    transition: width 0.3s ease;
}

.fraud-breakdown-title {
    font-size: 0.75rem;
    font-weight: 700;
    letter-spacing: 0.05em;
    text-transform: uppercase;
    color: #6f42c1;
}

.fraud-courier-card {
    border: 1px solid rgba(0, 0, 0, 0.08);
    border-radius: 12px;
    padding: 0.9rem 1rem;
    height: 100%;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;

    &:hover {
        border-color: rgba(0, 0, 0, 0.14);
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
    }

    &--empty {
        opacity: 0.55;
    }
}

.fraud-courier-head {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    margin-bottom: 0.6rem;
}

.fraud-courier-logo-box {
    width: 48px;
    height: 20px;
    display: inline-flex;
    align-items: center;
    flex-shrink: 0;
}

.fraud-courier-logo {
    max-height: 20px;
    max-width: 100%;
    object-fit: contain;
}

.fraud-chip {
    display: inline-block;
    margin-top: 0.5rem;
    font-size: 0.65rem;
    font-weight: 600;
    padding: 0.1rem 0.45rem;
    border-radius: 999px;
    background: rgba(108, 117, 125, 0.12);
    color: #6c757d;
    white-space: nowrap;
}

.fraud-courier-stat {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
}

.fraud-courier-stat-label {
    font-size: 0.72rem;
    font-weight: 600;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    color: #6c757d;
}

.fraud-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    display: inline-block;

    &--success {
        background: #198754;
    }

    &--danger {
        background: #dc3545;
    }
}
</style>

<script setup>
import { ref, computed, onMounted } from 'vue';
import { BDCOURIER_CHECK_FRAUD_API } from '@/services/endpoints/landlord.js';
import Axios from "@/services/axios/index.js";
import { useToast } from "vue-toastification";
import FraudCheckResult from './FraudCheckResult.vue';

const props = defineProps({
    modalId: String,
    phone: { type: String, required: true },
    customerName: { type: String, default: '' },
});

const emit = defineEmits(['close']);

const toast = useToast();
const loading = ref(true);
const result = ref(null);

const reports = computed(() => result.value?.reports ?? []);

const courierRows = computed(() => {
    if (!result.value) return [];

    return Object.entries(result.value)
        .filter(([key, value]) => key !== 'summary' && key !== 'reports' && value && typeof value === 'object')
        .map(([key, stats]) => ({
            key,
            name: stats.name ?? key,
            logo: stats.logo ?? null,
            total: stats.total_parcel ?? 0,
            success: stats.success_parcel ?? 0,
            cancel: stats.cancelled_parcel ?? 0,
            isLocal: stats.provider === 'local',
        }));
});

const load = async () => {
    loading.value = true;
    try {
        const { data } = await Axios.get(BDCOURIER_CHECK_FRAUD_API, { params: { phone: props.phone } });
        result.value = data;
    } catch (error) {
        toast.error(error?.response?.data?.message || 'Failed to check fraud status');
        emit('close');
    } finally {
        loading.value = false;
    }
};

onMounted(() => {
    load();
});
</script>

<template>
    <app-modal :modal-id="modalId" modal-size="large" :title="$t('bd_courier_fraud_check')" :show-footer="false"
        @close="$emit('close')">
        <template #body>
            <div class="mb-3 text-muted">
                <strong class="text-dark">{{ customerName || 'Customer' }}</strong> — {{ phone }}
            </div>

            <div v-if="loading" class="text-center py-5">
                {{ $t('checking') }}...
            </div>

            <template v-else-if="result">
                <fraud-check-result :couriers="courierRows" />

                <div v-if="reports.length" class="mt-4">
                    <div class="fraud-reports-title">{{ $t('merchant_reported_fraud') }}</div>
                    <hr class="mt-2 mb-3" />

                    <div v-for="report in reports" :key="report.id" class="fraud-report-row">
                        <img v-if="report.courierLogo" :src="report.courierLogo" :alt="report.courierName" class="fraud-report-logo" />
                        <div class="flex-grow-1">
                            <div class="fw-bold fs-6">{{ report.name }} <span class="text-muted fw-normal">— {{ report.courierName }}</span></div>
                            <div class="text-muted fs-6">{{ report.details }}</div>
                        </div>
                        <div class="text-muted fs-6 text-nowrap">{{ report.created_at }}</div>
                    </div>
                </div>
            </template>
        </template>
    </app-modal>
</template>

<style scoped lang="scss">
.fraud-reports-title {
    font-size: 0.75rem;
    font-weight: 700;
    letter-spacing: 0.05em;
    text-transform: uppercase;
    color: #dc3545;
}

.fraud-report-row {
    display: flex;
    align-items: flex-start;
    gap: 0.75rem;
    padding: 0.75rem 0;
    border-bottom: 1px solid rgba(0, 0, 0, 0.06);

    &:last-child {
        border-bottom: none;
    }
}

.fraud-report-logo {
    height: 20px;
    width: auto;
    object-fit: contain;
}
</style>

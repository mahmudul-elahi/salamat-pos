<script setup>
import { ref, computed, onMounted } from 'vue';
import { BDCOURIER_CHECK_FRAUD } from '@/services/endpoints/landlord.js';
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
        const { data } = await Axios.get(BDCOURIER_CHECK_FRAUD, { params: { phone: props.phone } });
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
    <app-modal :modal-id="modalId" modal-size="large" :title="$t('fraud_check_2')" :show-footer="false"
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
            </template>
        </template>
    </app-modal>
</template>

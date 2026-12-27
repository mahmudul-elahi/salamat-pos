<script setup>
import appI18n from '@/i18n';
import { onMounted, ref } from "vue";
import Axios from "@/services/axios/index.js";
import { ORDER_INVOICE_DATA } from "@/services/endpoints/Ecommerce.js";
import OrderInvoice from "@/views/landlord/Ecommerce/Order/Component/OrderInvoice.vue";

const props = defineProps({
    modalId: String,
    orderId: [Number, String],
});
const emit = defineEmits(["close"]);

const loading = ref(true);
const invoice = ref(null);
const errorMessage = ref(null);

const loadInvoiceData = async () => {
    try {
        const { data } = await Axios.get(`${ORDER_INVOICE_DATA}/${props.orderId}`);
        invoice.value = data;
    } catch (error) {
        errorMessage.value = error.response?.data?.message || appI18n.global.t('failed_to_load_invoice_data');
    } finally {
        loading.value = false;
    }
};

onMounted(loadInvoiceData);
</script>

<template>
    <app-modal :modal-id="modalId" :title="$t('order_details')" modal-size="large" :show-footer="false"
        body-classes="p-0" footer-classes="d-none" @close="emit('close')">
        <template #body>
            <div v-if="loading" class="d-flex justify-content-center py-5">
                <app-loader />
            </div>

            <p v-else-if="errorMessage" class="text-danger text-center fw-semibold py-4 mb-0">{{ errorMessage }}</p>

            <div v-else class="invoice-scroll">
                <order-invoice :invoice="invoice" class="invoice-sheet" />
            </div>
        </template>
    </app-modal>
</template>

<style scoped lang="scss">
.invoice-scroll {
    overflow: auto;
    border-radius: 0 0 6px 6px;
}

/* The sheet is a little narrower than the modal; stretch it to the edges. */
.invoice-sheet {
    min-width: 100%;
}
</style>

<script setup>
import appI18n from '@/i18n';
import { ref, computed } from "vue";
import usePermission from "@/composable/permission/usePermission.js";
import BkashVerifyModal from "@/views/landlord/Ecommerce/Order/Component/BkashVerifyModal.vue";
import SslCommerzVerifyModal from "@/views/landlord/Ecommerce/Order/Component/SslCommerzVerifyModal.vue";

// Payment method logo for the order tables. A bKash or SSLCommerz logo is a
// button that verifies the order's payment directly with that gateway.
const props = defineProps({
    tableId: [String],
    rowData: {
        type: Object,
        required: true,
    },
});

const { canAccess } = usePermission();

const logos = {
    cod: { src: "/assets/images/payment-methods/cod.png", alt: "Cash on Delivery", height: 28 },
    bkash: { src: "/assets/images/payment-methods/bkash.png", alt: "bKash", height: 24 },
    online: { src: "/assets/images/payment-methods/sslcommerz.png", alt: "SSLCommerz", height: 16 },
};

const logo = computed(() => logos[props.rowData.payment_method] ?? null);
const verifiers = {
    bkash: { permission: "status_orders_verify_bkash", title: appI18n.global.t('verify_this_payment_with_bkash') },
    online: { permission: "status_orders_verify_sslcommerz", title: appI18n.global.t('verify_this_payment_with_sslcommerz') },
};
const verifier = computed(() => verifiers[props.rowData.payment_method] ?? null);
const canVerify = computed(() => !!verifier.value && canAccess(verifier.value.permission));
const showModal = ref(false);
</script>

<template>
    <template v-if="logo">
        <button v-if="canVerify" type="button" class="pm-verify-btn" :title="verifier.title"
            @click.stop="showModal = true">
            <img :src="logo.src" :alt="logo.alt" :style="{ height: `${logo.height}px` }" class="pm-logo">
        </button>
        <img v-else :src="logo.src" :alt="logo.alt" :title="logo.alt" :style="{ height: `${logo.height}px` }"
            class="pm-logo">
    </template>
    <span v-else>{{ rowData.payment_method ?? '-' }}</span>

    <template v-if="showModal">
        <bkash-verify-modal v-if="rowData.payment_method === 'bkash'" :modal-id="`bkash-verify-modal-${rowData.id}`"
            :order="rowData" @close="showModal = false" />
        <ssl-commerz-verify-modal v-else :modal-id="`sslcommerz-verify-modal-${rowData.id}`" :order="rowData"
            :table-id="tableId" @close="showModal = false" />
    </template>
</template>

<style scoped lang="scss">
.pm-logo {
    width: auto;
    max-width: 80px;
    object-fit: contain;
}

.pm-verify-btn {
    display: inline-flex;
    align-items: center;
    padding: 4px 8px;
    border: 1px solid transparent;
    border-radius: 8px;
    background: transparent;
    cursor: pointer;
    transition: border-color 0.15s, background 0.15s;

    &:hover,
    &:focus-visible {
        border-color: #f9c6d8;
        background: #fff5f9;
    }
}
</style>

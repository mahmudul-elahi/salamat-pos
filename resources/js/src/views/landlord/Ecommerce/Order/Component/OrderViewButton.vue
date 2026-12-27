<script setup>
import { ref } from "vue";
import { Eye } from "@iconoir/vue";
import OrderDetailsModal from "@/views/landlord/Ecommerce/Order/Component/OrderDetailsModal.vue";

// Eye button that shows an order's invoice in a modal.
defineProps({
    orderId: {
        type: [Number, String],
        required: true,
    },
});

const showModal = ref(false);
</script>

<template>
    <div class="flex-shrink-0">
        <button type="button" class="view-icon order-view-btn border-0" :title="$t('view')" :aria-label="$t('view')"
            @click.stop="showModal = true">
            <Eye class="brand-color" />
        </button>

        <order-details-modal v-if="showModal" :modal-id="`order-details-modal-${orderId}`" :order-id="orderId"
            @close="showModal = false" />
    </div>
</template>

<style scoped lang="scss">
/* Sized to sit on a line of text without making the row taller. */
.order-view-btn {
    width: 24px;
    height: 24px;
    margin: -2px 0;
    padding: 0;
    border-radius: 6px;
}
</style>

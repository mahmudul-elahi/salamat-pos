<script setup>
import { computed } from "vue"
import Avatar from "@/views/global/avatar/Avatar.vue";
import usePermission from "@/composable/permission/usePermission.js";
import OrderViewButton from "@/views/landlord/Ecommerce/Order/Component/OrderViewButton.vue";

const props = defineProps({
    tableId: {},
    rowData: {},
    showViewButton: {
        type: Boolean,
        default: false,
    },
})

const { canAccess } = usePermission();
const hasViewButton = computed(() => props.showViewButton && canAccess('view_order_details'));

const profilePicture = computed(() => {
    if (props.rowData.profile_picture) {
        return props.rowData.profile_picture
    }
})

</script>

<template>
    <div class="align-items-center" :class="hasViewButton ? 'd-grid d-md-flex' : 'd-flex'">
        <avatar :image="profilePicture" :name="rowData?.customer?.name" active="success" />
        <div class="d-flex flex-column gap-1 customer-info">
            <div class="name mx-2">
                <router-link :to="{ name: 'orderDetails', params: { id: rowData.id } }" class="brand-color">
                    {{ rowData?.customer?.name }}
                </router-link>
            </div>
            <div class="mx-2 text-muted">
                {{ rowData?.customer?.phone }}
            </div>
            <div class="mx-2 text-muted">
                {{ rowData?.created_at }}
            </div>
        </div>
        <order-view-button v-if="hasViewButton" :order-id="rowData.id" class="customer-view mt-1 mt-md-0 ms-md-auto ps-md-3 me-md-3" />
    </div>

</template>

<style scoped lang="scss">
/* On phones the table is wider than the screen, so the eye goes under the
   avatar, where it can't be cut off. Otherwise the eyes line up on the right. */
.customer-info {
    grid-column: 2;
    grid-row: 1 / span 2;
}

.customer-view {
    grid-column: 1;
    justify-self: center;
}
</style>

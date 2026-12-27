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

const profilePicture = computed(() => {
    if (props.rowData.profile_picture) {
        return props.rowData.profile_picture
    }
})

</script>

<template>
    <div class="d-flex align-items-center">
        <avatar :image="profilePicture" :name="rowData?.customer?.name" active="success" />
        <div class="d-flex flex-column gap-1">
            <div class="name mx-2">
                <router-link :to="{ name: 'orderDetails', params: { id: rowData.id } }" class="brand-color">
                    {{ rowData?.customer?.name }}
                </router-link>
            </div>
            <div class="mx-2 text-muted d-flex align-items-center gap-2">
                {{ rowData?.customer?.phone }}
                <order-view-button v-if="showViewButton && canAccess('view_order_details')" :order-id="rowData.id" />
            </div>
            <div class="mx-2 text-muted">
                {{ rowData?.created_at }}
            </div>
        </div>

    </div>

</template>
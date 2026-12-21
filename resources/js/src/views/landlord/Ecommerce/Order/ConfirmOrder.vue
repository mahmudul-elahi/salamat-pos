<script setup>
import { tv } from '@/utils/translateValue';
import {ref, markRaw} from "vue";
import {useI18n} from "vue-i18n";
import {numberWithCurrencySymbol, orderItemsDiscountText} from "@/utils/helper.js";
import usePermission from "@/composable/permission/usePermission.js";
import {ORDERS} from "@/services/endpoints/Ecommerce.js";
import CustomerProfile from "@/views/landlord/Ecommerce/Order/Component/CustomerProfile.vue";
import PaymentMethodColumn from "@/views/landlord/Ecommerce/Order/Component/PaymentMethodColumn.vue";
import OrderStatusModal from "@/views/landlord/Ecommerce/Order/Component/OrderStatusModal.vue";
import OrderSerialNumberModal from "@/views/landlord/Ecommerce/Order/Component/OrderSerialNumberModal.vue";
import {Check, Eye, UndoCircle, XmarkCircle} from "@iconoir/vue";
import router from "@/router/index.js";
import useOrderStatus from "@/composable/ecommerce/useOrderStatus.js";
import useEmitter from "@/composable/emitter/useEmitter.js";

const {t} = useI18n();
const {canAccess} = usePermission();
const tableId = ref('confirm-orders-table')

const showSerialModal = ref(false);
const selectedOrder = ref(null);
const openSerialInputModal = (order) => {
    selectedOrder.value = order;
    showSerialModal.value = true;
};
const closeSerialModal = () => {
    showSerialModal.value = false;
};

const emitter = useEmitter();
const onSerialSubmitted = () => {
    emitter.emit("reload-" + tableId.value);
};

const options = ref({
    url: `${ORDERS}?status=confirmed`,
    pageSize: 5,
    rowLimit: 10,
    orderBy: 'desc',
    showGridView: false,
    actionType: 'dropdown',
    paginationType: 'pagination',
    enableRowSelect: false,
    enableBulkSelect: false,
    showSearch: true,
    showFilter: false,
    columns: [
        {
            title: t('customer'),
            type: 'component',
            key: 'id',
            componentName: markRaw(CustomerProfile),
        },

        {
            title: t('pm'),
            type: 'component',
            key: 'payment_method',
            componentName: markRaw(PaymentMethodColumn),
        },
        {
            title: t('discount_amount'),
            type: 'object',
            key: 'items',
            modifier: (items) => orderItemsDiscountText(items)
        },
        {
            title: t('grand_total'),
            type: 'object',
            key: 'grand_total',
            modifier: (amount => amount ? numberWithCurrencySymbol(amount) : '-')
        },
        {
            title: t('payable_amount'),
            type: 'object',
            key: 'payable_amount',
            modifier: (amount => amount ? numberWithCurrencySymbol(amount) : '-')
        },
        {
            title: t('due'),
            type: 'object',
            key: 'due_amount',
            modifier: (amount => amount ? numberWithCurrencySymbol(amount) : '-')
        },
        {
            title: t('status'),
            type: 'custom-html',
            key: 'status',
            modifier: (status => {
                return `<span class="badge-square-light bg-${status.color}">${tv(status.name)}</span>`
            })
        },
        {
            title: t('action'),
            type: 'action',
            align: 'right',
            permission: canAccess('view_order_details') || canAccess('update_order_status') || canAccess('approved_order_status'),
        },
    ],
    actions: [
        {
            title: t('order_details'),
            type: 'order_details',
            icon: markRaw(Eye),
            modifier: () => canAccess('view_order_details'),
        },
        {
            title: t('approved'),
            type: 'approved',
            icon: markRaw(Check),
            modifier: (row => canAccess('approved_order_status') && row.status && row.status.name === 'Confirmed'),
        },
        {
            title: t('back_to_pending'),
            type: 'pending',
            icon: markRaw(UndoCircle),
            modifier: (row => canAccess('update_order_status') && row.status && row.status.name === 'Confirmed'),
        },
        {
            title: t('cancel'),
            type: 'cancel',
            icon: markRaw(XmarkCircle),
            modifier: (row => canAccess('update_order_status') && row.status && row.status.name === 'Confirmed'),
        },
    ],
})

const {
    showStatusModal,
    modalData,
    preloader,
    openStatusModal,
    updateOrderStatus,
    closeStatusModal,
} = useOrderStatus(tableId);
const actionTiger = (row, action) => {
    switch (action.type) {
        case "order_details":
            router.push(`/order-details/${row.id}`);
            break;
        case "approved":
            openSerialInputModal(row);
            break;
        case "pending":
            openStatusModal("pending", row);
            break;
        case "cancel":
            openStatusModal("cancel", row);
            break;
    }
}

</script>

<template>
    <div class="content-wrapper">
        <app-breadcrumb :page-title="$t('confirm_orders')"/>

        <app-datatable :id="tableId"
                       :options="options"
                       @action="actionTiger"/>

        <order-status-modal
            v-if="showStatusModal"
            :modal-id="`order-${modalData.type}-modal`"
            :modal-class="['approved'].includes(modalData.type) ? 'text-success' : 'text-danger'"
            :icon="modalData.icon"
            :title="modalData.title"
            :message="modalData.message"
            :table-id="tableId"
            :preloader="preloader"
            @confirm="updateOrderStatus"
            @cancel="closeStatusModal"/>

        <order-serial-number-modal
            v-if="showSerialModal"
            :modal-id="'serial-number-modal'"
            :order="selectedOrder"
            @close="closeSerialModal"
            @submitted="onSerialSubmitted" />

    </div>
</template>
<style scoped lang="scss"></style>

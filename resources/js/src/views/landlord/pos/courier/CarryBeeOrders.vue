<script setup>
import { tv } from '@/utils/translateValue';
import appI18n from '@/i18n';
import { ref, h, markRaw } from "vue";
import { useI18n } from "vue-i18n";
import { Refresh, XmarkCircle } from "@iconoir/vue";
import { CARRYBEE_ORDERS, CARRYBEE_TRACK } from "@/services/endpoints/landlord.js";
import CarryBeeParcelActionModal from "@/views/landlord/pos/courier/CarryBeeParcelActionModal.vue";
import { numberWithCurrencySymbol } from "@/utils/helper.js";
import Axios from "@/services/axios/index.js";
import { useToast } from "vue-toastification";
import useEmitter from "@/composable/emitter/useEmitter.js";
import usePermission from "@/composable/permission/usePermission.js";
import AddressColumn from "@/views/landlord/common/component/AddressColumn.vue";

const { t } = useI18n();
const toast = useToast();
const emitter = useEmitter();
const { canAccess } = usePermission();

const tableId = ref('carrybee-orders-table');

const escapeHtml = (value) => String(value ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');

const options = ref({
    url: CARRYBEE_ORDERS,
    pageSize: 10,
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
            title: t('date'),
            type: 'text',
            key: 'created_at',
        },
        {
            title: t('invoice_number'),
            type: 'text',
            key: 'invoice_number',
        },
        {
            title: appI18n.global.t('consignment_id'),
            type: 'custom-html',
            key: 'consignment_id',
            modifier: (code, row) => {
                const id = code ? escapeHtml(code) : '<span class="text-muted">-</span>';
                if (!row.order_kind || row.order_kind === 'delivery') return id;
                const kind = row.order_kind === 'exchange' ? t('exchange') : t('return_pickup');
                return `<div>${id}</div><span class="badge-square-light bg-info mt-1">${escapeHtml(kind)}</span>`;
            },
        },
        {
            title: appI18n.global.t('store'),
            type: 'text',
            key: 'store_name',
        },
        {
            title: appI18n.global.t('recipient'),
            type: 'custom-html',
            key: 'recipient_name',
            modifier: (name, row) => {
                return `<div><div>${escapeHtml(name)}</div><div class="text-muted fs-6">${escapeHtml(row.recipient_phone)}</div></div>`;
            },
        },
        {
            title: t('address'),
            type: 'component',
            key: 'address',
            componentName: h(AddressColumn),
        },
        {
            title: appI18n.global.t('product_type'),
            type: 'custom-html',
            key: 'item_type',
            modifier: (value) => escapeHtml(tv(value)),
        },
        {
            title: appI18n.global.t('delivery_type'),
            type: 'custom-html',
            key: 'delivery_type',
            modifier: (value) => escapeHtml(tv(value)),
        },
        {
            title: appI18n.global.t('amount_to_collect'),
            type: 'object',
            key: 'amount_to_collect',
            accountAble: true,
            modifier: (amount => numberWithCurrencySymbol(amount)),
        },
        {
            title: t('delivery_fee'),
            type: 'custom-html',
            key: 'delivery_fee',
            // Delivery fee with CarryBee's COD fee underneath when there is one.
            modifier: (fee, row) => {
                if (fee === null || fee === undefined || fee === '') return '<span class="text-muted">-</span>';
                const cod = row.cod_fee !== null && row.cod_fee !== undefined
                    ? `<div class="text-muted fs-6">${escapeHtml(t('cod_fee'))}: ${escapeHtml(numberWithCurrencySymbol(row.cod_fee))}</div>`
                    : '';
                return `<div>${escapeHtml(numberWithCurrencySymbol(fee))}</div>${cod}`;
            },
        },
        {
            title: t('collected_amount'),
            type: 'custom-html',
            key: 'collected_amount',
            modifier: (amount, row) => {
                const value = amount !== null && amount !== undefined
                    ? escapeHtml(numberWithCurrencySymbol(amount))
                    : '<span class="text-muted">-</span>';
                const paid = row.payment_status
                    ? `<div class="mt-1"><span class="badge-square-light bg-success">${escapeHtml(tv(row.payment_status))}</span></div>`
                    : '';
                return `<div>${value}</div>${paid}`;
            },
        },
        {
            title: appI18n.global.t('status'),
            type: 'custom-html',
            key: 'status',
            modifier: (status, row) => {
                const normalized = (status || '').toLowerCase();
                let className = 'bg-info';
                if (normalized.includes('deliver')) className = 'bg-success';
                else if (normalized.includes('cancel') || normalized.includes('fail')) className = 'bg-danger';
                else if (normalized.includes('return') || normalized.includes('hold')) className = 'bg-warning';
                else if (normalized.includes('pending')) className = 'bg-warning';
                const reason = row.cancellation_reason
                    ? `<div class="text-muted fs-6 mt-1">${escapeHtml(row.cancellation_reason)}</div>`
                    : '';
                return `<div class="mb-2"><span class="badge-square-light ${className} text-capitalize">${escapeHtml(tv(status))}</span>${reason}</div>`;
            }
        },
        {
            title: t('created_by'),
            type: 'text',
            key: 'created_by_name',
        },
    ],
    actions: [
        {
            title: appI18n.global.t('refresh_status'),
            type: 'refresh_status',
            icon: markRaw(Refresh),
            modifier: (row) => Boolean(row.consignment_id) && canAccess('view_carrybee_trackings'),
        },
        // Reverse pickup / exchange buttons are hidden for now; the API routes
        // and CarryBeeParcelActionModal still support them if they come back.
        {
            title: t('cancel_parcel'),
            type: 'cancel',
            icon: markRaw(XmarkCircle),
            modifier: (row) => row.can_cancel && canAccess('cancel_carrybee_order'),
        },
    ],
    filters: [],
})

const actionModal = ref(null); // { mode, order }

// Status normally arrives by webhook; Refresh Status pulls it on demand.
const actionTrigger = (row, action) => {
    if (['cancel', 'reverse_pickup', 'exchange'].includes(action.type)) {
        actionModal.value = { mode: action.type, order: row };
        return;
    }

    if (action.type !== 'refresh_status') return;

    Axios.get(CARRYBEE_TRACK(row.consignment_id))
        .then(({ data }) => {
            const status = data.data?.[0]?.message;
            toast.success(status ? `${t('status')}: ${tv(status)}` : t('no_status_reported_yet'));
            emitter.emit('reload-' + tableId.value, true);
        })
        .catch(({ response }) => {
            toast.error(response?.data?.message || t('failed_to_refresh_carrybee_status'));
        });
};
</script>

<template>
    <div class="content-wrapper">
        <app-breadcrumb :page-title="$t('carrybee_orders')" />

        <app-datatable :id="tableId" :options="options" :button-visible="false" @action="actionTrigger" />

        <carry-bee-parcel-action-modal v-if="actionModal" modal-id="carrybee-parcel-action-modal" :table-id="tableId"
            :mode="actionModal.mode" :order="actionModal.order" @close="actionModal = null" />
    </div>
</template>

<style scoped lang="scss"></style>

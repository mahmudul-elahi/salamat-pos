<script setup>
import { tv } from '@/utils/translateValue';
import appI18n from '@/i18n';
import { ref, h } from "vue";
import { useI18n } from "vue-i18n";
import { PATHAO_ORDERS, PATHAO_ORDERS_SYNC, PATHAO_STORES } from "@/services/endpoints/landlord.js";
import { numberWithCurrencySymbol } from "@/utils/helper.js";
import Axios from "@/services/axios/index.js";
import { useToast } from "vue-toastification";
import useEmitter from "@/composable/emitter/useEmitter.js";
import AddressColumn from "@/views/landlord/common/component/AddressColumn.vue";
import usePermission from "@/composable/permission/usePermission.js";

const { t } = useI18n();
const toast = useToast();
const emitter = useEmitter();
const { canAccess } = usePermission();

const tableId = ref('pathao-orders-table');

const escapeHtml = (value) => String(value ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');

// Links the code to the courier's own tracking page, same as the REDX list.
const trackLink = (code, row) => code
    ? `<a href="${escapeHtml(row.track_url)}" target="_blank" rel="noopener noreferrer">${escapeHtml(code)}</a>`
    : '<span class="text-muted">-</span>';

const isSyncModalActive = ref(false);
const stores = ref([]);
const syncStoreId = ref(null);
const syncing = ref(false);

const loadStores = async () => {
    try {
        const { data } = await Axios.get(PATHAO_STORES);
        stores.value = data.data || [];
    } catch (error) {
        toast.error(error?.response?.data?.message || 'Failed to load Pathao stores');
    }
};

const openSyncModal = () => {
    isSyncModalActive.value = true;
    if (!stores.value.length) loadStores();
};

const syncOrders = () => {
    if (!syncStoreId.value) {
        toast.error(appI18n.global.t('please_choose_a_store'));
        return;
    }

    syncing.value = true;
    Axios.post(PATHAO_ORDERS_SYNC, { store_id: syncStoreId.value })
        .then(({ data }) => {
            toast.success(data.message || 'Synced successfully');
            emitter.emit('reload-' + tableId.value);
            isSyncModalActive.value = false;
        })
        .catch(({ response }) => {
            toast.error(response?.data?.message || 'Failed to sync Pathao orders');
        })
        .finally(() => {
            syncing.value = false;
        });
};

const options = ref({
    url: PATHAO_ORDERS,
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
            modifier: trackLink,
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
                return `<div><div>${name}</div><div class="text-muted fs-6">${row.recipient_phone}</div></div>`;
            },
        },
        {
            title: t('address'),
            type: 'component',
            key: 'address',
            componentName: h(AddressColumn),
        },
        {
            title: appI18n.global.t('item_type'),
            type: 'text',
            key: 'item_type',
        },
        {
            title: appI18n.global.t('delivery_type'),
            type: 'text',
            key: 'delivery_type',
        },
        {
            title: appI18n.global.t('amount_to_collect'),
            type: 'object',
            key: 'amount_to_collect',
            accountAble: true,
            modifier: (amount => numberWithCurrencySymbol(amount)),
        },
        {
            title: appI18n.global.t('discount'),
            type: 'object',
            key: 'discount',
            accountAble: true,
            modifier: (discount => numberWithCurrencySymbol(discount)),
        },
        {
            title: appI18n.global.t('delivery_fee'),
            type: 'custom-html',
            key: 'delivery_fee',
            // Delivery fee, with the courier's COD charge underneath when known.
            modifier: (fee, row) => {
                if (fee === null || fee === undefined || fee === '') return '<span class="text-muted">-</span>';
                const cod = row.cod_fee !== null && row.cod_fee !== undefined
                    ? `<div class="text-muted fs-6">${appI18n.global.t('cod_fee')}: ${numberWithCurrencySymbol(row.cod_fee)}</div>`
                    : '';
                return `<div>${numberWithCurrencySymbol(fee)}</div>${cod}`;
            },
        },
        {
            title: appI18n.global.t('collected_amount'),
            type: 'custom-html',
            key: 'collected_amount',
            modifier: (amount) => amount !== null && amount !== undefined
                ? numberWithCurrencySymbol(amount)
                : '<span class="text-muted">-</span>',
        },
        {
            title: appI18n.global.t('status'),
            type: 'custom-html',
            key: 'status',
            modifier: (status) => {
                const normalized = (status || '').toLowerCase();
                let className = 'bg-info';
                if (normalized.includes('deliver')) className = 'bg-success';
                else if (normalized.includes('cancel') || normalized.includes('fail')) className = 'bg-danger';
                else if (normalized.includes('pending')) className = 'bg-warning';
                return `<div class="mb-2"><span class="badge-square-light ${className} text-capitalize">${tv(status)}</span></div>`;
            }
        },
        {
            title: appI18n.global.t('payment'),
            type: 'custom-html',
            key: 'payment_status',
            modifier: (paymentStatus) => {
                if (!paymentStatus) return '<span class="text-muted">-</span>';
                const normalized = paymentStatus.toLowerCase();
                const className = normalized.includes('unpaid') ? 'bg-danger' : 'bg-success';
                return `<div class="mb-2"><span class="badge-square-light ${className} text-capitalize">${tv(paymentStatus)}</span></div>`;
            }
        },
        {
            title: t('created_by'),
            type: 'text',
            key: 'created_by_name',
        },
    ],
    actions: [],
    filters: [

    ],
})

</script>

<template>
    <div class="content-wrapper">
        <app-breadcrumb :page-title="$t('pathao_orders')" />

        <app-datatable :id="tableId" :options="options" :button-visible="canAccess('sync_pathao_orders')"
            :add-button-text="$t('sync_from_pathao')" @buttonAction="openSyncModal" />

        <app-modal v-if="isSyncModalActive" modal-id="pathao-sync-modal" :title="$t('sync_orders_from_pathao')"
            :save-button-label="$t('sync')" :preloader="syncing" @submit="syncOrders" @close="isSyncModalActive = false">
            <template #body>
                <app-input type="select" id="sync_store_id" :label="$t('store')" label-required list-key-field="store_id"
                    list-value-field="store_name" v-model="syncStoreId" :options="stores"
                    :choose-label="$t('choose_a_store')" />
                <p class="text-muted fs-6 mt-2">
                    {{ $t('this_will_pull_all_orders_placed_under_the_selected_store_fr') }}
                </p>
            </template>
        </app-modal>
    </div>
</template>

<style scoped lang="scss"></style>

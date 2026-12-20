<script setup>
import { tv } from '@/utils/translateValue';
import appI18n from '@/i18n';
import { ref, h } from "vue";
import { useI18n } from "vue-i18n";
import { STEADFAST_ORDERS, STEADFAST_ORDERS_IMPORT } from "@/services/endpoints/landlord.js";
import { numberWithCurrencySymbol } from "@/utils/helper.js";
import AddressColumn from "@/views/landlord/common/component/AddressColumn.vue";
import Axios from "@/services/axios/index.js";
import { useToast } from "vue-toastification";
import useEmitter from "@/composable/emitter/useEmitter.js";
import usePermission from "@/composable/permission/usePermission.js";

const { t } = useI18n();
const toast = useToast();
const emitter = useEmitter();
const { canAccess } = usePermission();

const tableId = ref('steadfast-orders-table');

const escapeHtml = (value) => String(value ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');

// Links the code to the courier's own tracking page, same as the REDX list.
const trackLink = (code, row) => code
    ? `<a href="${escapeHtml(row.track_url)}" target="_blank" rel="noopener noreferrer">${escapeHtml(code)}</a>`
    : '<span class="text-muted">-</span>';

const isImportModalActive = ref(false);
const importFile = ref(null);
const importing = ref(false);

const onFileChange = (event) => {
    importFile.value = event.target.files[0] || null;
};

const importOrders = () => {
    if (!importFile.value) {
        toast.error(appI18n.global.t('please_choose_a_file_first'));
        return;
    }

    const formData = new FormData();
    formData.append('file', importFile.value);

    importing.value = true;
    Axios.post(STEADFAST_ORDERS_IMPORT, formData, {
        headers: { 'Content-Type': 'multipart/form-data' },
    })
        .then(({ data }) => {
            toast.success(data.message || 'Imported successfully');
            emitter.emit('reload-' + tableId.value);
            isImportModalActive.value = false;
            importFile.value = null;
        })
        .catch(({ response }) => {
            toast.error(response?.data?.message || 'Failed to import file');
        })
        .finally(() => {
            importing.value = false;
        });
};

const options = ref({
    url: STEADFAST_ORDERS,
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
            type: 'text',
            key: 'consignment_id',
        },
        {
            title: appI18n.global.t('tracking_code'),
            type: 'custom-html',
            key: 'tracking_code',
            modifier: trackLink,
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
            title: appI18n.global.t('cod_amount'),
            type: 'object',
            key: 'amount_to_collect',
            accountAble: true,
            modifier: (amount => numberWithCurrencySymbol(amount)),
        },
        {
            title: appI18n.global.t('delivery_fee'),
            type: 'custom-html',
            key: 'delivery_fee',
            // Delivery fee, with the COD charge underneath when known.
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
            title: appI18n.global.t('delivery_type'),
            type: 'text',
            key: 'delivery_type',
        },
        {
            title: appI18n.global.t('weight_kg'),
            type: 'text',
            key: 'item_weight',
        },
        {
            title: appI18n.global.t('exchange'),
            type: 'custom-html',
            key: 'is_exchange',
            modifier: (isExchange) => isExchange
                ? '<span class="badge-square-light bg-info">Yes</span>'
                : '<span class="text-muted">-</span>',
        },
        {
            title: appI18n.global.t('status'),
            type: 'custom-html',
            key: 'status',
            modifier: (status) => {
                const normalized = (status || '').toLowerCase();
                let className = 'bg-info';
                if (normalized.includes('delivered')) className = 'bg-success';
                else if (normalized.includes('cancel')) className = 'bg-danger';
                else if (normalized.includes('review') || normalized.includes('pending') || normalized.includes('hold')) className = 'bg-warning';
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
    filters: [],
})

</script>

<template>
    <div class="content-wrapper">
        <app-breadcrumb :page-title="$t('steadfast_orders')" />

        <app-datatable :id="tableId" :options="options" :button-visible="canAccess('import_steadfast_orders')"
            :add-button-text="$t('import_from_excel')" @buttonAction="isImportModalActive = true" />

        <app-modal v-if="isImportModalActive" modal-id="steadfast-import-modal" :title="$t('import_orders_from_excel')"
            :save-button-label="$t('import')" :preloader="importing" @submit="importOrders"
            @close="isImportModalActive = false">
            <template #body>
                <label class="form-label">{{ $t('steadfast_orders_file_xlsx_xls_csv') }}</label>
                <input type="file" class="form-control" accept=".xlsx,.xls,.csv" @change="onFileChange" />
                <p class="text-muted fs-6 mt-2">
                    {{ $t('export_your_orders_from_the_steadfast_merchant_dashboard_and') }}
                </p>
            </template>
        </app-modal>
    </div>
</template>

<style scoped lang="scss"></style>

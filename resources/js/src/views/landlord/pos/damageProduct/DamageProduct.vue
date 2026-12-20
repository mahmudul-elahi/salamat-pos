<script setup>
import { tv } from '@/utils/translateValue';
import appI18n from '@/i18n';
import { markRaw, ref } from "vue";
import { Eye, Trash } from "@iconoir/vue";
import { DAMAGE_PRODUCTS } from "@/services/endpoints/landlord.js";
import { useDeleteModal } from "@/composable/modal/useDeleteModal.js";
import router from "@/router/index.js";
import usePermission from "@/composable/permission/usePermission.js";

const { canAccess } = usePermission();

const tableId = ref('damage-product-table');

const statusBadge = (status) => {
    const map = {
        draft: { color: '#868e96', bg: '#f1f3f5' },
        approved: { color: '#2f9e44', bg: '#d3f9d8' },
        cancelled: { color: '#e03131', bg: '#fff0f0' },
    };
    const s = map[status] ?? map.draft;
    return `<span style="padding:2px 10px;border-radius:20px;font-size:0.75rem;font-weight:600;background:${s.bg};color:${s.color};">${tv(status.charAt(0).toUpperCase() + status.slice(1))}</span>`;
};

const options = ref({
    url: DAMAGE_PRODUCTS,
    pageSize: 10,
    rowLimit: 15,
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
            title: appI18n.global.t('ref'),
            type: 'text',
            key: 'reference_no',
        },
        {
            title: appI18n.global.t('shop'),
            type: 'object',
            key: 'tenant',
            modifier: (t) => t?.name ?? '-',
        },
        {
            title: appI18n.global.t('date'),
            type: 'text',
            key: 'damage_date',
        },
        {
            title: appI18n.global.t('created_at'),
            type: 'text',
            key: 'created_at',
        },
        {
            title: appI18n.global.t('items'),
            type: 'text',
            key: 'items_count',
        },
        {
            title: appI18n.global.t('status'),
            type: 'custom-html',
            key: 'status',
            modifier: statusBadge,
        },
        {
            title: appI18n.global.t('action'),
            type: 'action',
            align: 'right',
            permission: canAccess("view_damage_products") || canAccess("delete_damage_products"),
        },
    ],
    actions: [
        {
            title: appI18n.global.t('view'),
            type: 'view',
            icon: markRaw(Eye),
            modifier: () => canAccess('view_damage_products'),
        },
        {
            title: appI18n.global.t('delete'),
            type: 'delete',
            icon: markRaw(Trash),
            modifier: (row) => row.status === 'draft' && canAccess('delete_damage_products'),
        },
    ],
});

const { deleteUrl, isDeleteModal, cancelled } = useDeleteModal();

const actionTiger = (row, action) => {
    if (action.type === 'view') {
        router.push({ name: 'viewDamageProduct', params: { id: row.id } });
    } else if (action.type === 'delete') {
        isDeleteModal.value = true;
        deleteUrl.value = `${DAMAGE_PRODUCTS}/${row.id}`;
    }
};
</script>

<template>
    <div class="content-wrapper">
        <app-breadcrumb :page-title="$t('damage_product')" />

        <app-datatable :id="tableId" :options="options" :add-button-text="$t('new_damage_entry')"
            :button-visible="canAccess('create_damage_products')"
            @buttonAction="router.push({ name: 'createDamageProduct' })" @action="actionTiger" />

        <app-delete-modal v-if="isDeleteModal" :table-id="tableId" :selected-url="deleteUrl" @cancelled="cancelled" />
    </div>
</template>

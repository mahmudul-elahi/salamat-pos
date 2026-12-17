<script setup>
import { ref, markRaw } from "vue";
import { useI18n } from "vue-i18n";
import { CONTACT_MESSAGES } from "@/services/endpoints/Ecommerce.js";
import usePermission from "@/composable/permission/usePermission.js";
import { Eye, Mail, MailOpen, Trash } from "@iconoir/vue";
import Axios from "@/services/axios/index.js";
import { useToast } from "vue-toastification";
import useEmitter from "@/composable/emitter/useEmitter.js";
import { useDeleteModal } from "@/composable/modal/useDeleteModal.js";
import ContactMessageViewModal from "./ContactMessageViewModal.vue";

const STATUS_NEW = '1';
const STATUS_READ = '2';

const { t } = useI18n();
const { canAccess } = usePermission();
const tableId = ref('contact-message-table');
const toast = useToast();
const emitter = useEmitter();

const isViewModal = ref(false);
const selectedUrl = ref(null);

const escapeHtml = (value) => String(value ?? '')
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;');

const options = ref({
    url: CONTACT_MESSAGES,
    pageSize: 10,
    rowLimit: 10,
    orderBy: 'desc',
    showGridView: false,
    actionType: 'dropdown',
    paginationType: 'pagination',
    enableRowSelect: false,
    enableBulkSelect: false,
    showSearch: true,
    showFilter: true,
    columns: [
        {
            title: t('name'),
            type: 'custom-html',
            key: 'name',
            modifier: (name, row) => {
                const weight = row.status === STATUS_NEW ? 'fw-bold' : '';
                const contact = [row.phone, row.email].filter(Boolean).map(escapeHtml).join(' · ');
                return `<span class="${weight}">${escapeHtml(name)}</span><br><span class="text-muted small">${contact || '-'}</span>`;
            },
        },
        {
            title: t('subject'),
            type: 'custom-html',
            key: 'subject',
            modifier: (subject, row) => {
                const weight = row.status === STATUS_NEW ? 'fw-bold' : '';
                return `<span class="${weight}">${escapeHtml(subject) || '-'}</span><br><span class="text-muted small">${escapeHtml(row.excerpt)}</span>`;
            },
        },
        {
            title: t('status'),
            type: 'custom-html',
            key: 'status',
            modifier: (status) => status === STATUS_NEW
                ? `<span class="badge-square-light bg-warning">${t('new')}</span>`
                : `<span class="badge-square-light bg-success">${t('read')}</span>`,
        },
        {
            title: t('date'),
            type: 'text',
            key: 'created_at',
        },
        {
            title: t('action'),
            type: 'action',
            align: 'right',
            permission: canAccess('view_contact_messages') || canAccess('update_contact_messages') || canAccess('delete_contact_messages'),
        },
    ],
    filters: [
        {
            label: t('status'),
            type: 'search-select',
            key: 'status',
            options: [
                { id: STATUS_NEW, name: t('new') },
                { id: STATUS_READ, name: t('read') },
            ],
            listKeyField: 'id',
            listValueField: 'name',
            showSearch: false,
            permission: true,
        },
    ],
    actions: [
        {
            title: t('view'),
            type: 'view',
            icon: markRaw(Eye),
            modifier: () => canAccess('view_contact_messages'),
        },
        {
            title: t('mark_as_read'),
            type: 'mark_read',
            icon: markRaw(MailOpen),
            modifier: (row) => row.status === STATUS_NEW && canAccess('update_contact_messages'),
        },
        {
            title: t('mark_as_unread'),
            type: 'mark_unread',
            icon: markRaw(Mail),
            modifier: (row) => row.status === STATUS_READ && canAccess('update_contact_messages'),
        },
        {
            title: t('delete'),
            type: 'delete',
            icon: markRaw(Trash),
            modifier: () => canAccess('delete_contact_messages'),
        },
    ],
});

const { deleteUrl, isDeleteModal, cancelled } = useDeleteModal();

const reloadTable = () => emitter.emit('reload-' + tableId.value);

const updateStatus = (row, status) => {
    Axios.patch(`${CONTACT_MESSAGES}/${row.id}`, { status })
        .then(({ data }) => {
            toast.success(data.message);
            reloadTable();
        })
        .catch(({ response }) => {
            if (response?.data?.message) toast.error(response.data.message);
        });
};

const actionTiger = (row, action) => {
    if (action.type === 'view') {
        selectedUrl.value = `${CONTACT_MESSAGES}/${row.id}`;
        isViewModal.value = true;
    } else if (action.type === 'mark_read') {
        updateStatus(row, STATUS_READ);
    } else if (action.type === 'mark_unread') {
        updateStatus(row, STATUS_NEW);
    } else if (action.type === 'delete') {
        deleteUrl.value = `${CONTACT_MESSAGES}/${row.id}`;
        isDeleteModal.value = true;
    }
};

// Opening a message marks it read on the server, so refresh the badges on close.
const closeViewModal = () => {
    isViewModal.value = false;
    selectedUrl.value = null;
    reloadTable();
};
</script>

<template>
    <div class="content-wrapper">
        <app-breadcrumb :page-title="$t('contact_messages')" />
        <app-datatable :id="tableId" :options="options" :button-visible="false" @action="actionTiger" />

        <app-delete-modal v-if="isDeleteModal" :table-id="tableId" :selected-url="deleteUrl" @cancelled="cancelled" />

        <contact-message-view-modal v-if="isViewModal" modal-id="contact-message-view-modal"
            :selected-url="selectedUrl" @close="closeViewModal" />
    </div>
</template>

<style scoped lang="scss"></style>

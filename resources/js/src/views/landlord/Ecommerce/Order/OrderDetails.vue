<script setup>
import appI18n from '@/i18n';
import { onMounted, ref } from "vue";
import { useToast } from "vue-toastification";
import { ORDER_INVOICE_DATA } from "@/services/endpoints/Ecommerce.js";
import Axios from "@/services/axios/index.js";
import OrderInvoice from "@/views/landlord/Ecommerce/Order/Component/OrderInvoice.vue";

const props = defineProps({ id: {} });
const toast = useToast();
const preloader = ref(false);
const invoice = ref(null);

const loadInvoiceData = () => {
    preloader.value = true;
    Axios.get(`${ORDER_INVOICE_DATA}/${props.id}`)
        .then(({ data }) => { invoice.value = data; })
        .catch(() => toast.error(appI18n.global.t('failed_to_load_invoice_data')))
        .finally(() => { preloader.value = false; });
};

const printInvoice = () => {
    const el = document.getElementById('order-invoice-print');
    if (!el) return;

    const css = `
        /* No page margin, so the browser can't print its own date/"about:blank" lines; .sheet is the margin */
        @page { size: A4 portrait; margin: 0; }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        .sheet { padding: 15mm; -webkit-box-decoration-break: clone; box-decoration-break: clone; }
        body { font-family: Arial, sans-serif; font-size: 11px; color: #333; line-height: 1.4; }
        .clearfix::after { content: ""; display: table; clear: both; }
        /* Printed on the company pad, which already has the logo and contacts: hide them but keep their space */
        .header-container { width: 100%; margin-bottom: 30px; visibility: hidden; }
        .logo-area { float: left; width: 50%; }
        .logo-img { height: 30px; width: auto; display: block; }
        .website { color: #666; font-size: 11px; margin-top: 6px; width: 134px; text-align: center; }
        .contact-info { float: right; width: 50%; text-align: right; font-size: 11px; }
        .meta-container { width: 100%; margin-bottom: 25px; }
        .bill-to { float: left; width: 60%; }
        .bill-title { font-size: 13px; margin-bottom: 8px; color: #555; font-weight: 600; }
        .bill-table { border-collapse: collapse; }
        .bill-table td { padding: 2px 0; font-size: 12px; vertical-align: top; }
        .label-col { width: 65px; font-weight: 600; }
        .sep-col { width: 15px; text-align: center; }
        .invoice-info { float: right; width: 40%; text-align: right; }
        .invoice-heading { font-size: 30px; font-weight: 500; margin-bottom: 5px; color: #000; text-transform: uppercase; }
        .info-row { font-size: 12px; margin-bottom: 3px; }
        .barcode-area { margin-top: 10px; text-align: right; }
        .barcode-img { height: 30px; width: 150px; }
        .orange-divider {
            height: 3px; background-color: #f39233 !important;
            -webkit-print-color-adjust: exact; print-color-adjust: exact;
            width: 100%; margin-bottom: 10px; clear: both; display: block;
        }
        .items-table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        .items-table thead th {
            background-color: #dce1e5 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact;
            padding: 10px; text-align: left; font-weight: 600; color: #444;
        }
        .items-table tbody td { padding: 12px 10px; border-bottom: 1px solid #eee; vertical-align: top; }
        .product-name { font-weight: bold; font-size: 12px; margin-bottom: 4px; }
        .badge { display: inline-block; padding: 1px 8px; border: 1px solid #ccc; border-radius: 10px; font-size: 10px; color: #555; margin-right: 5px; }
        .warranty { font-size: 10px; color: #777; margin-top: 5px; }
        .product-img-box { float: left; width: 42px; height: 42px; border-radius: 5px; margin-right: 10px; object-fit: cover; }
        .summary-wrapper {
            background-color: #e5e7eb !important; -webkit-print-color-adjust: exact; print-color-adjust: exact;
            border-radius: 15px; padding: 20px; width: 100%;
        }
        .summary-left { float: left; width: 58%; }
        .summary-right { float: right; width: 38%; text-align: right; white-space: nowrap; }
        .summary-table { width: 100%; border-collapse: collapse; }
        .summary-table td { padding: 4px 0; font-size: 12px; }
        .s-label { width: 155px; font-weight: 600; vertical-align: top; }
        .total-mrp-row td { font-size: 15px; font-weight: 800; }
        .footer-msg {
            background-color: #e5e7eb !important; -webkit-print-color-adjust: exact; print-color-adjust: exact;
            border-radius: 15px; padding: 20px 20px 20px 30px; margin-top: 20px; font-size: 11px; color: #444;
        }
        .footer-msg li { margin-bottom: 5px; list-style: none; }
    `;

    const win = window.open('', '_blank');
    win.document.write(`<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>Invoice ${invoice.value?.order?.invoice_number || ''}</title>
<style>${css}</style>
</head>
<body>
<div class="sheet">${el.innerHTML}</div>
</body>
</html>`);
    win.document.close();
    win.focus();
    setTimeout(() => { win.print(); win.close(); }, 400);
};

onMounted(() => loadInvoiceData());
</script>

<template>
    <div class="content-wrapper">
        <app-breadcrumb :page-title="$t('order_details_preview')">
            <template #breadcrumb-actions>
                <button v-if="invoice" class="btn btn-primary btn-sm" @click="printInvoice">
                    <i class="bi bi-printer me-1"></i> {{ $t('print_invoice') }}
                </button>
            </template>
        </app-breadcrumb>

        <div class="d-flex justify-content-center py-5" v-if="preloader">
            <app-loader></app-loader>
        </div>

        <order-invoice v-else-if="invoice" :invoice="invoice" class="invoice-sheet" />
    </div>
</template>

<style scoped lang="scss">
.invoice-sheet {
    margin: 20px auto;
    box-shadow: 0 2px 12px rgba(0, 0, 0, .08);
}
</style>

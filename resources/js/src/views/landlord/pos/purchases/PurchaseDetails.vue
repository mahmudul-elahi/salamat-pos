<script setup>
import appI18n from '@/i18n';
import { onMounted, ref } from "vue";
import { useToast } from "vue-toastification";
import { PURCHASE_INVOICE_DATA } from "@/services/endpoints/landlord.js";
import Axios from "@/services/axios/index.js";

const props = defineProps({ id: {} });
const toast = useToast();
const preloader = ref(false);
const invoice = ref(null);

const fmt = (n, d = 2) => Number(n || 0).toLocaleString('en-IN', {
    minimumFractionDigits: d,
    maximumFractionDigits: d,
});
const pad = (n) => String(n).padStart(2, '0');
const ucfirst = (s) => s ? s.charAt(0).toUpperCase() + s.slice(1) : '';

const loadInvoiceData = () => {
    preloader.value = true;
    Axios.get(`${PURCHASE_INVOICE_DATA}/${props.id}`)
        .then(({ data }) => { invoice.value = data; })
        .catch(() => toast.error(appI18n.global.t('failed_to_load_invoice_data')))
        .finally(() => { preloader.value = false; });
};

const printInvoice = () => {
    const el = document.getElementById('purchase-invoice-print');
    if (!el) return;

    const css = `
        @page { size: A4 portrait; margin-top: 30mm; margin-bottom: 35mm; margin-left: 15mm; margin-right: 15mm; }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: Arial, sans-serif; font-size: 11px; color: #333; line-height: 1.4; }
        .clearfix::after { content: ""; display: table; clear: both; }
        .meta-container { width: 100%; margin-bottom: 25px; }
        .bill-to { float: left; width: 60%; padding: 15px; }
        .bill-title { font-size: 13px; margin-bottom: 8px; color: #555; font-weight: 600; }
        .bill-table { border-collapse: collapse; }
        .bill-table td { padding: 2px 0; font-size: 12px; vertical-align: top; }
        .label-col { width: 65px; font-weight: 600; }
        .sep-col { width: 15px; text-align: center; }
        .invoice-info { float: right; width: 40%; text-align: right; padding: 15px; }
        .invoice-heading { font-size: 30px; font-weight: 500; margin-bottom: 5px; color: #000; text-transform: uppercase; }
        .info-row { font-size: 12px; margin-bottom: 3px; }
        .barcode-area { margin-top: 10px; text-align: right; }
        .barcode-img { height: 30px; width: 150px; }
        .orange-divider {
            height: 3px; background-color: #f39233 !important;
            -webkit-print-color-adjust: exact; print-color-adjust: exact;
            width: 100%; margin-left: 0; margin-bottom: 10px; clear: both; display: block;
        }
        .items-table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        .items-table thead th {
            background-color: #dce1e5 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact;
            padding: 10px; text-align: left; font-weight: 600; color: #444;
        }
        .items-table tbody td { padding: 12px 10px; border-bottom: 1px solid #eee; vertical-align: top; }
        .product-name { font-weight: bold; font-size: 12px; margin-bottom: 4px; }
        .item-badge { display: inline-block; padding: 1px 8px; border: 1px solid #ccc; border-radius: 10px; font-size: 10px; color: #555; margin-right: 5px; }
        .product-img-box { float: left; width: 42px; height: 42px; border-radius: 5px; margin-right: 10px; object-fit: cover; }
        .summary-wrapper {
            background-color: #e5e7eb !important; -webkit-print-color-adjust: exact; print-color-adjust: exact;
            border-radius: 15px; padding: 20px; width: 95%; box-sizing: border-box;
        }
        .summary-left { float: left; width: 58%; }
        .summary-right { float: right; width: 40%; }
        .summary-table { width: 100%; border-collapse: collapse; }
        .summary-table td { padding: 4px 0; font-size: 12px; }
        .s-label { width: 155px; font-weight: 600; vertical-align: top; }
        .sr-label { text-align: left; white-space: nowrap; padding-right: 16px; vertical-align: top; }
        .sr-value { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
        .total-mrp-row td { font-size: 15px; font-weight: 800; }
        .footer-msg { margin-top: 50px; text-align: center; font-size: 13px; font-style: italic; color: #444; clear: both; }
    `;

    const win = window.open('', '_blank');
    win.document.write(`<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>Purchase Invoice ${invoice.value?.purchase?.full_invoice_number || ''}</title>
<style>${css}</style>
</head>
<body>
${el.innerHTML}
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
        <app-breadcrumb :page-title="$t('purchase_details_preview')">
            <template #breadcrumb-actions>
                <button v-if="invoice" class="btn btn-primary btn-sm" @click="printInvoice">
                    <i class="bi bi-printer me-1"></i> {{ $t('print_invoice') }}
                </button>
            </template>
        </app-breadcrumb>

        <div class="d-flex justify-content-center py-5" v-if="preloader">
            <app-loader></app-loader>
        </div>

        <div v-else-if="invoice" id="purchase-invoice-print" class="purchase-invoice">
            <!-- Supplier Info + Invoice Info -->
            <div class="meta-container clearfix">
                <div class="bill-to">
                    <h3 class="bill-title">{{ $t('supplier_info') }}</h3>
                    <table class="bill-table">
                        <tr>
                            <td class="label-col">{{ $t('name') }}</td>
                            <td class="sep-col">:</td>
                            <td>{{ invoice.supplier.name || '-' }}</td>
                        </tr>
                        <tr>
                            <td class="label-col">{{ $t('phone') }}</td>
                            <td class="sep-col">:</td>
                            <td>{{ invoice.supplier.phone || '-' }}</td>
                        </tr>
                        <tr>
                            <td class="label-col">{{ $t('email') }}</td>
                            <td class="sep-col">:</td>
                            <td>{{ invoice.supplier.email || '-' }}</td>
                        </tr>
                        <tr>
                            <td class="label-col">{{ $t('address') }}</td>
                            <td class="sep-col">:</td>
                            <td>{{ invoice.supplier.address || '-' }}</td>
                        </tr>
                    </table>
                </div>
                <div class="invoice-info">
                    <h1 class="invoice-heading">{{ $t('purchase_payments') }}</h1>
                    <div class="info-row"><b>{{ $t('date') }} :</b> {{ invoice.purchase.date }}</div>
                    <div class="info-row"><b>{{ $t('status') }} :</b> {{ ucfirst(invoice.purchase.status) }}</div>
                    <div class="barcode-area">
                        <img class="barcode-img" :src="invoice.barcode" alt="barcode">
                        <div style="font-size: 10px; margin-top: 3px;">{{ invoice.purchase.full_invoice_number }}</div>
                    </div>
                </div>
            </div>

            <div class="orange-divider"></div>

            <!-- Items Table -->
            <table class="items-table">
                <thead>
                    <tr>
                        <th style="width: 30px;">#</th>
                        <th>{{ $t('product') }}</th>
                        <th style="width: 110px;">{{ $t('serial_imei') }}</th>
                        <th style="width: 50px; text-align: center;">{{ $t('qty') }}</th>
                        <th style="width: 80px;">{{ $t('unit_price') }}</th>
                        <th style="width: 70px;">{{ $t('discount') }}</th>
                        <th style="width: 80px;">{{ $t('total') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(row, idx) in invoice.items" :key="idx">
                        <td style="font-weight: bold;">{{ pad(idx + 1) }}</td>
                        <td class="clearfix">
                            <img v-if="row.product_image && invoice.items_count < 10"
                                :src="row.product_image" class="product-img-box">
                            <div style="float: left; width: 80%;">
                                <div class="product-name">{{ row.product_name }}</div>
                                <span v-for="attr in row.attributes" :key="attr" class="item-badge">{{ attr }}</span>
                            </div>
                        </td>
                        <td>
                            <div v-for="(line, li) in row.lines" :key="li">{{ line.serial_number || '-' }}</div>
                        </td>
                        <td style="text-align: center;">{{ row.total_qty }}</td>
                        <td>
                            <div v-for="(line, li) in row.lines" :key="li">{{ fmt(line.unit_price) }}</div>
                        </td>
                        <td>
                            <div v-for="(line, li) in row.lines" :key="li">{{ fmt(line.discount_amount) }}</div>
                        </td>
                        <td>
                            <div v-for="(line, li) in row.lines" :key="li">{{ fmt(line.line_total, 0) }}</div>
                        </td>
                    </tr>
                </tbody>
            </table>

            <!-- Summary -->
            <div class="summary-wrapper clearfix">
                <div class="summary-left">
                    <table class="summary-table">
                        <tr>
                            <td class="s-label">{{ $t('total_quantity') }}</td>
                            <td>: {{ invoice.total_quantity }} PCS</td>
                        </tr>
                        <tr>
                            <td class="s-label">
                                {{ $t('payment_method_2') }}<br>({{ ucfirst(invoice.purchase.status) }})
                            </td>
                            <td v-if="invoice.payment_summary.length === 0">: ৳ 0.00</td>
                            <td v-else>
                                <div v-for="(p, pi) in invoice.payment_summary" :key="pi">
                                    : ৳ {{ fmt(p.amount) }} ({{ p.method }})
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <td class="s-label">{{ $t('shipping_cost') }}</td>
                            <td>: ৳ {{ fmt(invoice.purchase.shipping_cost) }}</td>
                        </tr>
                        <tr>
                            <td class="s-label">{{ $t('order_tax') }}</td>
                            <td>: ৳ {{ fmt(invoice.purchase.order_tax) }}</td>
                        </tr>
                        <tr v-if="invoice.purchase.note">
                            <td class="s-label">{{ $t('note') }}</td>
                            <td>: {{ invoice.purchase.note }}</td>
                        </tr>
                    </table>
                </div>
                <div class="summary-right">
                    <table class="summary-table">
                        <tr class="total-mrp-row">
                            <td class="sr-label">{{ $t('total_mrp') }} :</td>
                            <td class="sr-value">৳ {{ fmt(invoice.total_unit_price) }}</td>
                        </tr>
                        <tr>
                            <td class="sr-label" style="font-weight: 600;">{{ $t('total_discount') }} (-) :</td>
                            <td class="sr-value">৳ {{ fmt(invoice.total_discount) }}</td>
                        </tr>
                        <tr>
                            <td class="sr-label" style="font-weight: 600;">Grand Total (=) :</td>
                            <td class="sr-value" style="font-weight: 600;">৳ {{ fmt(invoice.purchase.grand_total) }}</td>
                        </tr>
                        <tr>
                            <td class="sr-label" style="font-weight: bold; padding-top: 10px;">{{ $t('paid') }} :</td>
                            <td class="sr-value" style="font-weight: 600; padding-top: 10px;">৳ {{ fmt(invoice.received_amount) }}</td>
                        </tr>
                        <tr>
                            <td class="sr-label" style="font-weight: bold;">{{ $t('due') }} :</td>
                            <td class="sr-value" style="font-weight: 600;">৳ {{ fmt(invoice.due_amount) }}</td>
                        </tr>
                    </table>
                </div>
            </div>

            <div class="footer-msg">{{ $t('thank_you_for_your_business') }}</div>
        </div>
    </div>
</template>

<style scoped lang="scss">
.purchase-invoice {
    width: 210mm;
    font-family: 'Arial', sans-serif;
    font-size: 11px;
    color: #333;
    background: #fff;
    line-height: 1.4;
    padding: 20px 15mm;
    margin: 20px auto;
    box-shadow: 0 2px 12px rgba(0, 0, 0, .08);
    box-sizing: border-box;
}

.clearfix::after {
    content: "";
    display: table;
    clear: both;
}

.meta-container {
    width: 100%;
    margin-bottom: 25px;
}

.bill-to {
    float: left;
    width: 60%;
    border: none;
    outline: none;
    padding: 15px;
}

.bill-title {
    font-size: 13px;
    margin-bottom: 8px;
    color: #555;
    font-weight: 600;
}

.bill-table {
    border-collapse: collapse;

    td {
        padding: 2px 0;
        font-size: 12px;
        vertical-align: top;
    }
}

.label-col {
    width: 65px;
    font-weight: 600;
}

.sep-col {
    width: 15px;
    text-align: center;
}

.invoice-info {
    float: right;
    width: 40%;
    text-align: right;
    border: none;
    outline: none;
    padding: 15px;
}

.invoice-heading {
    font-size: 30px;
    font-weight: 500;
    margin-bottom: 5px;
    color: #000;
    text-transform: uppercase;
}

.info-row {
    font-size: 12px;
    margin-bottom: 3px;
}

.barcode-area {
    margin-top: 10px;
    text-align: right;
}

.barcode-img {
    height: 30px;
    width: 150px;
}

.orange-divider {
    height: 3px;
    background-color: #f39233;
    width: calc(100% + 30mm);
    margin-left: -15mm;
    margin-bottom: 10px;
    clear: both;
    display: block;
}

.items-table {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 20px;

    thead th {
        background-color: #dce1e5;
        padding: 10px;
        text-align: left;
        font-weight: 600;
        color: #444;
    }

    tbody td {
        padding: 12px 10px;
        border-bottom: 1px solid #eee;
        vertical-align: top;
    }
}

.product-name {
    font-weight: bold;
    font-size: 12px;
    margin-bottom: 4px;
}

.item-badge {
    display: inline-block;
    padding: 1px 8px;
    border: 1px solid #ccc;
    border-radius: 10px;
    font-size: 10px;
    color: #555;
    margin-right: 5px;
}

.product-img-box {
    float: left;
    width: 42px;
    height: 42px;
    border-radius: 5px;
    margin-right: 10px;
    object-fit: cover;
}

.summary-wrapper {
    padding: 20px;
    width: 100%;
}

.summary-left {
    float: left;
    width: 50%;
}

.summary-right {
    float: right;
    width: 50%;
}

.summary-table {
    width: 100%;
    border-collapse: collapse;
    border: none;

    td {
        padding: 4px 0;
        font-size: 12px;
        border: none;
    }
}

.s-label {
    width: 155px;
    font-weight: 600;
    vertical-align: top;
}

.sr-label {
    text-align: left;
    white-space: nowrap;
    padding-right: 16px;
    vertical-align: top;
}

.sr-value {
    text-align: right;
    white-space: nowrap;
    font-variant-numeric: tabular-nums;
}

.total-mrp-row td {
    font-size: 15px;
    font-weight: 800;
}

.footer-msg {
    margin-top: 50px;
    text-align: center;
    font-size: 13px;
    font-style: italic;
    color: #444;
    clear: both;
}
</style>

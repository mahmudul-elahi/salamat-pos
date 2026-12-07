<script setup>
import { onMounted, ref } from "vue";
import { useToast } from "vue-toastification";
import { ORDER_INVOICE_DATA } from "@/services/endpoints/Ecommerce.js";
import Axios from "@/services/axios/index.js";
import invoiceCss from "./orderInvoice.scss?inline";

const props = defineProps({ id: {} });
const toast = useToast();
const preloader = ref(false);
const invoice = ref(null);

const fmt = (n, d = 2) => Number(n || 0).toLocaleString('en-IN', {
    minimumFractionDigits: d,
    maximumFractionDigits: d,
});
const pad = (n) => String(n).padStart(2, '0');

const loadInvoiceData = () => {
    preloader.value = true;
    Axios.get(`${ORDER_INVOICE_DATA}/${props.id}`)
        .then(({ data }) => { invoice.value = data; })
        .catch(() => toast.error("Failed to load invoice data."))
        .finally(() => { preloader.value = false; });
};

const printInvoice = () => {
    const el = document.getElementById('order-invoice-print');
    if (!el) return;

    // No page margin, so the browser has no room for its own date/"about:blank" lines.
    // The invoice's padding is the margin instead, repeated on every page.
    const css = `
        @page { size: A4 portrait; margin: 0; }
        body { margin: 0; }
        .order-invoice { padding: 14mm 15mm; -webkit-box-decoration-break: clone; box-decoration-break: clone; }
        ${invoiceCss}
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
<div class="order-invoice">${el.innerHTML}</div>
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
                    <i class="bi bi-printer me-1"></i> Print Invoice
                </button>
            </template>
        </app-breadcrumb>

        <div class="d-flex justify-content-center py-5" v-if="preloader">
            <app-loader></app-loader>
        </div>

        <div v-else-if="invoice" id="order-invoice-print" class="order-invoice">

            <!-- Header -->
            <div class="inv-row inv-header">
                <div>
                    <img :src="invoice.logo" alt="Logo" class="logo-img">
                    <div class="website">www.tekzo.com.bd</div>
                </div>
                <div class="contact-info">
                    <div>Phone : +8801897-715222</div>
                    <div>Mail : hello@tekzo.com.bd</div>
                </div>
            </div>

            <!-- Bill To + Invoice Info -->
            <div class="inv-row inv-meta">
                <div class="bill-to">
                    <h3 class="inv-label">Bill To</h3>
                    <table>
                        <tbody>
                            <tr><td>Name</td><td class="customer-name">{{ invoice.customer.name || '-' }}</td></tr>
                            <tr><td>Phone</td><td>{{ invoice.customer.phone || '-' }}</td></tr>
                            <tr><td>Email</td><td>{{ invoice.customer.email || '-' }}</td></tr>
                            <tr><td>Address</td><td>{{ invoice.customer.address || '-' }}</td></tr>
                            <tr v-if="invoice.recipient"><td>Deliver To</td><td>{{ invoice.recipient.name }}, {{ invoice.recipient.phone }}</td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="invoice-info">
                    <h1 class="invoice-heading">INVOICE</h1>
                    <div class="info-row"><span>Date :</span> {{ invoice.order.date }}</div>
                    <div class="info-row"><span>Tracking No :</span> {{ invoice.order.invoice_number }}</div>
                    <img class="barcode-img" :src="invoice.barcode" alt="barcode">
                </div>
            </div>

            <!-- Items Table -->
            <table class="items-table">
                <thead>
                    <tr>
                        <th style="width: 34px;">#</th>
                        <th>Product</th>
                        <th class="qty" style="width: 70px;">Quantity</th>
                        <th class="num" style="width: 90px;">MRP</th>
                        <th class="num" style="width: 90px;">Discount</th>
                        <th class="num" style="width: 95px;">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(item, idx) in invoice.items" :key="idx">
                        <td>{{ pad(idx + 1) }}</td>
                        <td>
                            <div class="inv-product">
                                <img v-if="item.product_image" :src="item.product_image" class="product-img-box">
                                <div>
                                    <div class="product-name">{{ item.product_name }}</div>
                                    <span v-for="attr in item.attributes" :key="attr" class="inv-badge">{{ attr }}</span>
                                    <div v-if="item.warranty_day" class="warranty">Warranty Days: {{ item.warranty_day }}</div>
                                    <div v-if="item.product_care" class="warranty">Product Care: {{ item.product_care }} ×{{ item.quantity }}</div>
                                    <div v-if="item.pre_owned_care" class="warranty">Product Care: {{ item.pre_owned_care }} ×{{ item.quantity }}</div>
                                </div>
                            </div>
                            <div v-if="item.gift" class="inv-product">
                                <img :src="item.gift.product_image" class="product-img-box">
                                <div>
                                    <div class="product-name">Gift Item x {{ item.gift.quantity }}</div>
                                    <div>{{ item.gift.product_name }}</div>
                                    <span v-for="ga in item.gift.attributes" :key="ga" class="inv-badge">{{ ga }}</span>
                                </div>
                            </div>
                        </td>
                        <td class="qty">{{ item.quantity }}</td>
                        <td class="num">{{ fmt(item.product_price) }}</td>
                        <td class="num">{{ fmt(item.discount_amount) }}</td>
                        <td class="num strong">{{ fmt(item.line_total) }}</td>
                    </tr>
                </tbody>
            </table>

            <!-- Summary -->
            <div class="inv-row inv-summary">
                <table class="inv-extra">
                    <tbody>
                        <tr><td>Total Quantity</td><td>{{ invoice.total_quantity }} PCS</td></tr>
                        <tr><td>Gift Item</td><td>{{ invoice.total_gift_quantity }} PCS</td></tr>
                        <tr><td>Point</td><td>{{ invoice.total_purchase_point }}</td></tr>
                    </tbody>
                </table>
                <table class="inv-totals">
                    <tbody>
                        <tr><td>Total MRP</td><td>৳ {{ fmt(invoice.total_unit_price) }}</td></tr>
                        <!-- total_discount already includes the coupon, which has its own row -->
                        <tr><td>Discount (-)</td><td>৳ {{ fmt(invoice.total_discount - invoice.order.discount_total) }}</td></tr>
                        <tr><td>Coupon (-)</td><td>৳ {{ fmt(invoice.order.discount_total) }}</td></tr>
                        <tr><td>Additional Charge (+)</td><td>৳ {{ fmt(invoice.total_care_charge) }}</td></tr>
                        <tr><td>Shipping Charge (+)</td><td>৳ {{ fmt(invoice.order.shipping_charge) }}</td></tr>
                        <tr><td>Order Tax 0% (+)</td><td>৳ 0.00</td></tr>
                        <tr class="grand"><td>Total</td><td>৳ {{ fmt(invoice.order.grand_total) }}</td></tr>
                        <tr><td>Paid</td><td>৳ {{ fmt(invoice.order.payable_amount) }}</td></tr>
                        <tr class="due"><td>Due</td><td>৳ {{ fmt(invoice.order.due) }}</td></tr>
                    </tbody>
                </table>
            </div>

            <!-- Footer -->
            <div class="footer-msg">
                <ul>
                    <li><b>Shipping Policy</b>: Any increase in shipping costs due to order weight increasing by 1 kg or more must be fully covered by the customer.</li>
                    <li><b>Payment Policy</b>: Orders with an advance payment will be shipped via Cash on Delivery (COD), and the customer must pay the remaining balance upon receiving the product.</li>
                    <li><b>Warranty Policy</b>: TEKZO will not cover any product warranty unless it is protected under the "TEKZO Care Protection" plan.</li>
                </ul>
            </div>

        </div>
    </div>
</template>

<style lang="scss" src="./orderInvoice.scss"></style>

<style scoped>
/* The A4 sheet look on the page only */
.order-invoice {
    width: 210mm;
    padding: 12mm 15mm;
    margin: 20px auto;
    box-shadow: 0 2px 12px rgba(0, 0, 0, .08);
}
</style>

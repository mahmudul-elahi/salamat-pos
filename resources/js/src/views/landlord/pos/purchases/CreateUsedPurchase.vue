<script setup>
import appI18n from '@/i18n';
// Buy used devices and list them on the website in one go. Fill a device,
// "Apply" adds it to the table, repeat; "Submit" saves them all as one
// purchase invoice and puts each one on the website. Replaces the old
// three-step routine per device: generate the IMEI barcode, create the
// purchase, then add the pre-owned product.
import { computed, nextTick, ref, watch } from 'vue';
import { onBeforeRouteLeave } from 'vue-router';
import {
    SELECTED_SHOPS, SELECTED_CONTACTS, SELECTED_PRODUCT, SELECTED_PRODUCT_ATTRIBUTE,
    SELECTED_ATTRIBUTES, SELECTED_ATTRIBUTE_VALUES, USED_PURCHASES, PRODUCT_PRINT_BARCODES,
} from '@/services/endpoints/landlord.js';
import Axios from "@/services/axios/index.js";
import { numberWithCurrencySymbol, serverDateFormat } from "@/utils/helper.js";
import { useToast } from "vue-toastification";
import Attachment from "@/views/global/input/uploader/Attachment.vue";
import InputLabel from "@/views/global/input/label/InputLabel.vue";
import MediaModal from "@/views/landlord/pos/mediaModal/MediaModal.vue";
import SupplierModal from "@/views/landlord/pos/people/suppliers/SupplierModal.vue";
import { EditPencil, Trash } from '@iconoir/vue';
import { useProfileStore } from "@/stores/profile/profile.js";
import { storeToRefs } from "pinia";
import usePermission from "@/composable/permission/usePermission.js";

const toast = useToast();
const { profileData } = storeToRefs(useProfileStore());
const { canAccess } = usePermission();

// ================= Purchase (shared by every device) =================
const purchase = ref({
    tenant_id: null,
    contact_id: null,
    date: new Date(),
    invoice_bill: '',
});
const billKey = ref(0);
const isSupplierModalActive = ref(false);
const onSupplierCreated = (supplier) => {
    purchase.value.contact_id = supplier.id;
};

// ================= Device form =================
const emptyDevice = () => ({
    product_id: null,
    product_variant_id: null,
    serial_number: '',
    purchase_price: '',
    price: '',
    battery_health: '',
    booking_amount: '',
    purchase_point: '',
    box: 0,
    charging_time: '',
    official_service_warranty: '',
});
const device = ref(emptyDevice());
const deviceErrors = ref({});
// Remounts the product picker so it shows the right label after a reset/edit.
const productKey = ref(0);

const variantOptions = ref([]);
const variantLoading = ref(false);
// While a table row is being loaded back into the form for editing, the
// product/variant watchers must restore its values instead of resetting them.
let restoring = null;

watch(() => device.value.product_id, async (productId) => {
    variantOptions.value = [];
    if (!restoring) device.value.product_variant_id = null;
    if (!productId) return;
    variantLoading.value = true;
    try {
        const { data } = await Axios.get(`${SELECTED_PRODUCT_ATTRIBUTE}/${productId}`);
        variantOptions.value = Array.isArray(data) ? data : (data?.data ?? []);
    } finally {
        variantLoading.value = false;
    }
    if (restoring) {
        const saved = restoring;
        device.value.product_variant_id = saved.product_variant_id;
        await nextTick();
        attributeRows.value = saved.attributeRows;
        restoring = null;
    }
});

// ---------- Website attributes (Color, Storage, Region, Condition...) ----------
const attributeList = ref([]);
Axios.get(SELECTED_ATTRIBUTES).then(({ data }) => { attributeList.value = data || []; });

const attributeValueCache = {};
const loadAttributeValues = async (attributeId) => {
    if (!attributeId) return [];
    if (!attributeValueCache[attributeId]) {
        const { data } = await Axios.get(SELECTED_ATTRIBUTE_VALUES(attributeId));
        attributeValueCache[attributeId] = (data || []).map(v => ({ id: v.id, value: v.value }));
    }
    return attributeValueCache[attributeId];
};

const emptyAttributeRow = () => ({ attribute_id: null, attribute_value_id: null, values: [] });
const attributeRows = ref([emptyAttributeRow()]);

// Start the listing's attributes from the chosen variant; staff can then
// change them or add more (e.g. Region, Condition).
watch(() => device.value.product_variant_id, async (variantId) => {
    if (restoring) return;
    const variant = variantOptions.value.find(v => v.id == variantId);
    const pairs = variant?.attribute_value_pairs ?? [];
    if (!pairs.length) {
        attributeRows.value = [emptyAttributeRow()];
        return;
    }
    attributeRows.value = await Promise.all(pairs.map(async (pair) => ({
        attribute_id: pair.attribute_id,
        attribute_value_id: pair.attribute_value_id,
        values: await loadAttributeValues(pair.attribute_id),
    })));
});

const changeAttribute = async (row) => {
    row.attribute_value_id = null;
    row.values = await loadAttributeValues(row.attribute_id);
};

const availableAttributeOptions = (currentIndex) => {
    const taken = attributeRows.value
        .map((row, i) => (i !== currentIndex ? row.attribute_id : null))
        .filter(Boolean);
    return attributeList.value.filter(attr => !taken.includes(attr.id));
};

const addAttributeRow = () => {
    if (attributeRows.value.length < attributeList.value.length) {
        attributeRows.value.push(emptyAttributeRow());
    }
};

const removeAttributeRow = (index) => {
    if (attributeRows.value.length > 1) attributeRows.value.splice(index, 1);
};

// ---------- Photos (media library) ----------
const photos = ref([]);
const photoKey = ref(0);
const mediaModalActive = ref(false);

const handleMediaSelected = (files) => {
    const urls = Array.isArray(files) ? files : [files];
    photos.value = [...photos.value, ...urls.filter(url => url && !photos.value.includes(url))];
    photoKey.value++;
    mediaModalActive.value = false;
};

const updatePhotos = (files) => {
    photos.value = Array.isArray(files) ? [...files] : [];
};

const closeMediaModal = () => {
    mediaModalActive.value = false;
    document.body.classList.remove('modal-open');
    document.body.style.overflow = 'visible';
    document.body.style.paddingRight = '0px';
};

const blockInvalidKeys = (e) => {
    if (['e', 'E', '+', '-'].includes(e.key)) e.preventDefault();
};

// ================= Device list =================
const devices = ref([]);
const editingIndex = ref(null);

const clearDeviceForm = () => {
    restoring = null;
    device.value = emptyDevice();
    variantOptions.value = [];
    attributeRows.value = [emptyAttributeRow()];
    photos.value = [];
    photoKey.value++;
    productKey.value++;
    deviceErrors.value = {};
    editingIndex.value = null;
};

const validateDevice = () => {
    const d = device.value;
    const required = 'This field is required';
    const found = {};
    if (!d.product_id) found.product_id = [required];
    if (!d.product_variant_id) found.product_variant_id = [required];
    const imei = String(d.serial_number || '').replace(/\s+/g, '');
    if (!imei) found.serial_number = [required];
    else if (devices.value.some((row, i) => i !== editingIndex.value && row.serial_number === imei)) {
        found.serial_number = ['This IMEI is already in the list'];
    }
    if (d.purchase_price === '' || d.purchase_price === null) found.purchase_price = [required];
    if (d.price === '' || d.price === null) found.price = [required];
    if (!attributeRows.value.some(row => row.attribute_id && row.attribute_value_id)) {
        found.variant_attributes = ['Choose at least one attribute and its value'];
    }
    deviceErrors.value = found;
    return Object.keys(found).length === 0;
};

const applyDevice = () => {
    if (!validateDevice()) return;

    const variant = variantOptions.value.find(v => v.id == device.value.product_variant_id);
    const row = {
        ...device.value,
        serial_number: String(device.value.serial_number).replace(/\s+/g, ''),
        product_name: variant?.product_name ?? '',
        variant_name: variant?.attributes ?? '',
        attributeRows: attributeRows.value
            .filter(r => r.attribute_id && r.attribute_value_id)
            .map(r => ({ ...r })),
        photos: [...photos.value],
    };

    if (editingIndex.value !== null) {
        devices.value.splice(editingIndex.value, 1, row);
    } else {
        devices.value.push(row);
    }
    clearDeviceForm();
};

const editDevice = async (index) => {
    const row = devices.value[index];
    // Empty the form first so the product watcher always fires, even when
    // the row has the same product as what the form currently holds.
    clearDeviceForm();
    await nextTick();
    editingIndex.value = index;
    restoring = { product_variant_id: row.product_variant_id, attributeRows: row.attributeRows.map(r => ({ ...r })) };
    const { product_name, variant_name, attributeRows: _rows, photos: rowPhotos, ...fields } = row;
    device.value = { ...emptyDevice(), ...fields };
    photos.value = [...rowPhotos];
    photoKey.value++;
    productKey.value++;
    window.scrollTo({ top: document.getElementById('device-form')?.offsetTop ?? 0, behavior: 'smooth' });
};

const removeDevice = (index) => {
    devices.value.splice(index, 1);
    if (editingIndex.value === index) clearDeviceForm();
    else if (editingIndex.value !== null && editingIndex.value > index) editingIndex.value--;
    errors.value = {};
};

const totalPurchasePrice = computed(() => devices.value.reduce((sum, d) => sum + (Number(d.purchase_price) || 0), 0));
const totalSalePrice = computed(() => devices.value.reduce((sum, d) => sum + (Number(d.price) || 0), 0));

// ================= Submit =================
const errors = ref({});
const preloader = ref(false);

// Server errors for one table row (keys look like devices.2.price).
const rowErrors = (index) => Object.entries(errors.value)
    .filter(([key]) => key.startsWith(`devices.${index}.`))
    .flatMap(([, messages]) => messages);

const buildFormData = () => {
    const data = new FormData();
    const append = (key, value) => {
        if (value === null || value === undefined || value === '') return;
        data.append(key, value);
    };

    append('tenant_id', purchase.value.tenant_id);
    append('contact_id', purchase.value.contact_id);
    append('date', purchase.value.date ? serverDateFormat(purchase.value.date) : '');
    if (purchase.value.invoice_bill instanceof File) data.append('invoice_bill', purchase.value.invoice_bill);

    devices.value.forEach((row, i) => {
        Object.keys(emptyDevice()).forEach(key => append(`devices[${i}][${key}]`, row[key]));
        row.attributeRows.forEach((attr, j) => {
            append(`devices[${i}][variant_attributes][${j}][attribute_id]`, attr.attribute_id);
            append(`devices[${i}][variant_attributes][${j}][attribute_value_id]`, attr.attribute_value_id);
        });
        row.photos.forEach((url, k) => append(`devices[${i}][attachments][${k}]`, url));
    });

    return data;
};

const submit = async () => {
    if (!devices.value.length) {
        toast.error(appI18n.global.t('add_at_least_one_device_with_the_apply_button'));
        return;
    }
    if (editingIndex.value !== null) {
        toast.error(appI18n.global.t('finish_editing_the_device_first_click_apply_or_cancel'));
        return;
    }
    preloader.value = true;
    errors.value = {};
    try {
        const { data } = await Axios.post(USED_PURCHASES, buildFormData(), {
            headers: { 'Content-Type': 'multipart/form-data' },
        });
        toast.success(data?.message);
        // Remember what was just saved so its barcode labels can be printed.
        savedDevices.value = devices.value.map(row => ({
            product_variant_id: row.product_variant_id,
            serial_number: row.serial_number,
            max_retail_price: row.price,
        }));
        devices.value = [];
        clearDeviceForm();
        // Keep warehouse and date for the next purchase; supplier and bill belong to this one.
        purchase.value.contact_id = null;
        purchase.value.invoice_bill = '';
        billKey.value++;
    } catch (error) {
        if (error.response?.status === 422 && error.response.data?.errors) {
            errors.value = error.response.data.errors;
            toast.error(error.response.data.message);
        } else {
            toast.error(error.response?.data?.message || 'Used purchase failed');
        }
    } finally {
        preloader.value = false;
    }
};

// ================= Print barcodes of the devices just saved =================
const savedDevices = ref([]);
const printing = ref(false);

const printSavedBarcodes = async () => {
    // Opened right on the click, before the request, so popup blockers allow it.
    const printWindow = window.open('', '', 'width=700,height=500');
    if (!printWindow) {
        toast.error(appI18n.global.t('allow_pop_ups_for_this_site_to_print_barcodes'));
        return;
    }
    printing.value = true;
    try {
        const { data } = await Axios.post(PRODUCT_PRINT_BARCODES,
            { items: savedDevices.value },
            { responseType: 'text' });
        // Same as the Print Barcode page.
        printWindow.document.open();
        printWindow.document.write(data);
        printWindow.document.close();
        printWindow.focus();
        setTimeout(() => printWindow.print(), 500);
    } catch (error) {
        printWindow.close();
        toast.error(error.response?.status === 403 ? "You don't have permission to print barcodes" : 'Print failed');
    } finally {
        printing.value = false;
    }
};

onBeforeRouteLeave(() => {
    if (devices.value.length && !preloader.value) {
        return window.confirm('The devices in the list are not saved yet. Leave anyway?');
    }
    return true;
});
</script>

<template>
    <div class="content-wrapper">
        <app-breadcrumb :page-title="$t('used_purchase')" />

        <!-- PURCHASE -->
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="mb-0">{{ $t('purchase_info') }}</h5>
            </div>
            <div class="card-body">
                <div class="row g-4">
                    <div class="col-md-6" v-if="!profileData?.tenant">
                        <app-input type="advance-search-select" id="tenant_id" :label="$t('warehouse_or_store_name')"
                            label-required list-value-field="name" v-model="purchase.tenant_id" :loading-length="10"
                            :fetch-url="SELECTED_SHOPS" :choose-label="$t('choose_a_shop')"
                            :errors="$errors(errors, 'tenant_id')" />
                    </div>

                    <div class="col-md-6">
                        <div class="d-flex gap-2 align-items-stretch">
                            <div class="flex-grow-1 min-w-0">
                                <app-input :key="purchase.contact_id" type="advance-search-select" id="supplier"
                                    :label="$t('supplier')" list-key-field="id" list-value-field="name"
                                    :loading-length="10" v-model="purchase.contact_id" :fetch-url="SELECTED_CONTACTS"
                                    :choose-label="$t('choose_a_supplier')" :errors="$errors(errors, 'contact_id')"
                                    :row-per-load="10" />
                            </div>
                            <div v-if="canAccess('create_suppliers')" class="flex-shrink-0 d-flex flex-column">
                                <label class="mb-2 invisible" aria-hidden="true">_</label>
                                <button class="btn btn-primary flex-grow-1" type="button"
                                    @click="isSupplierModalActive = true">
                                    {{ $t('add_supplier') }}
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <app-input type="date" id="date" :label="$t('date')" label-required v-model="purchase.date"
                            :errors="$errors(errors, 'date')" auto-apply :enable-time-picker="false"
                            :placeholder="$t('dd/mm/yy')" />
                    </div>

                    <div class="col-md-6" :key="`bill-${billKey}`">
                        <Attachment :label="$t('invoice_bill')" id="invoice_bill" v-model="purchase.invoice_bill"
                            @changeFile="file => purchase.invoice_bill = file"
                            :error="$errors(errors, 'invoice_bill')"
                            :recommended-size="$t('logo_recommended_size')"
                            :recommended-file-size="$t('setting_file_size')" />
                    </div>
                </div>
            </div>
        </div>

        <!-- DEVICE FORM -->
        <div class="card mb-4" id="device-form">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0">
                    {{ editingIndex !== null ? $t('edit_device', { number: editingIndex + 1 }) : $t('add_device') }}
                </h5>
            </div>
            <div class="card-body">
                <div class="row g-4">
                    <div class="col-md-6" :key="`product-${productKey}`">
                        <app-input type="advance-search-select" id="product_id" :label="$t('product')" label-required
                            list-value-field="name" :loading-length="10" v-model="device.product_id"
                            :fetch-url="SELECTED_PRODUCT" :choose-label="$t('choose_a_product')"
                            :errors="$errors(deviceErrors, 'product_id')" />
                    </div>

                    <div class="col-md-6">
                        <app-input type="select" id="product_variant_id" :label="$t('variant')" label-required
                            :options="variantOptions" list-value-field="attributes"
                            :choose-label="variantLoading ? $t('loading') : $t('choose_a_variant')"
                            :disabled="!variantOptions.length" v-model="device.product_variant_id"
                            :errors="$errors(deviceErrors, 'product_variant_id')" />
                    </div>

                    <div class="col-md-6">
                        <app-input type="text" id="serial_number" :label="$t('serial_imei_no')" label-required
                            v-model="device.serial_number" :placeholder="$t('serial_imei_no')"
                            :errors="$errors(deviceErrors, 'serial_number')" />
                    </div>

                    <div class="col-md-3">
                        <app-input type="number" id="purchase_price" :label="$t('purchase_price')" label-required
                            v-model="device.purchase_price" min="0" @keydown="blockInvalidKeys"
                            :placeholder="$t('purchase_price')" :errors="$errors(deviceErrors, 'purchase_price')" />
                    </div>

                    <div class="col-md-3">
                        <app-input type="number" id="price" :label="$t('sale_price')" label-required
                            v-model="device.price" min="0" @keydown="blockInvalidKeys"
                            :placeholder="$t('sale_price')" :errors="$errors(deviceErrors, 'price')" />
                    </div>

                    <div class="col-md-4">
                        <app-input type="text" id="battery_health" :label="$t('battery_health')"
                            v-model="device.battery_health" placeholder="e.g. 89%" />
                    </div>

                    <div class="col-md-4">
                        <app-input type="number" id="booking_amount" :label="$t('booking_amount')"
                            v-model="device.booking_amount" min="0" @keydown="blockInvalidKeys"
                            :placeholder="$t('booking_amount')" />
                    </div>

                    <div class="col-md-4">
                        <app-input type="number" id="purchase_point" :label="$t('purchase_point')"
                            v-model="device.purchase_point" min="0" @keydown="blockInvalidKeys"
                            :placeholder="$t('purchase_point')" />
                    </div>

                    <div class="col-md-4">
                        <div class="mb-2">
                            <input-label label-id="box" :label="$t('box')" />
                        </div>
                        <div>
                            <app-input type="radio" id="box" list-value-field="label" list-key-field="value"
                                radio-checkbox-name="box" name="box" v-model="device.box"
                                :options="[{ label: $t('yes'), value: 1 }, { label: $t('no'), value: 0 }]" />
                        </div>
                    </div>

                    <div class="col-md-4">
                        <app-input type="text" id="charging_time" :label="$t('charging_time')"
                            v-model="device.charging_time" :placeholder="$t('charging_time')" />
                    </div>

                    <div class="col-md-4">
                        <app-input type="text" id="official_service_warranty" :label="$t('warranty')"
                            v-model="device.official_service_warranty" :placeholder="$t('warranty')" />
                    </div>

                    <div class="col-12">
                        <div class="row mb-2">
                            <div class="col-md-4"><input-label :label="$t('attribute_name')" required /></div>
                            <div class="col-md-7"><input-label :label="$t('attribute_value')" required /></div>
                        </div>
                        <div class="row g-3 mb-3" v-for="(row, index) in attributeRows" :key="index">
                            <div class="col-md-4">
                                <app-input type="select" :id="`attribute_${index}`"
                                    :options="availableAttributeOptions(index)" list-value-field="name"
                                    :choose-label="$t('choose_a_attribute')" v-model="row.attribute_id"
                                    @selectInput="changeAttribute(row)" />
                            </div>
                            <div class="col-md-7">
                                <app-input type="select" :id="`attribute_value_${index}`" list-value-field="value"
                                    v-model="row.attribute_value_id" :options="row.values" :show-search="true"
                                    :choose-label="$t('choose_a_attribute_value')" :selected-disable="false" />
                            </div>
                            <div class="col-md-1 d-flex align-items-center" v-if="attributeRows.length > 1">
                                <a href="" class="text-danger" @click.prevent="removeAttributeRow(index)">
                                    <Trash />
                                </a>
                            </div>
                        </div>
                        <small v-if="deviceErrors.variant_attributes" class="text-danger d-block mb-2">
                            {{ deviceErrors.variant_attributes[0] }}
                        </small>
                        <button class="btn btn-primary-outline mt-1" type="button" @click="addAttributeRow">
                            {{ $t('add_another_option') }}
                        </button>
                    </div>

                    <div class="col-12">
                        <div @click="mediaModalActive = true">
                            <app-input :key="photoKey" type="multi-image-uploader" id="attachments"
                                :label="$t('photos')" :showInput="false" :initial-files="photos"
                                @getFiles="updatePhotos" />
                        </div>
                        <small class="text-muted">{{ $t('used_purchase_photos_hint') }}</small>
                    </div>

                    <div class="col-12 d-flex justify-content-end gap-2">
                        <button v-if="editingIndex !== null" class="btn btn-outline-secondary" type="button"
                            @click="clearDeviceForm">
                            {{ $t('cancel') }}
                        </button>
                        <button class="btn btn-primary" type="button" @click="applyDevice">
                            {{ editingIndex !== null ? $t('update_device') : $t('apply') }}
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- PRINT LABELS OF THE LAST SAVED PURCHASE -->
        <div v-if="savedDevices.length" class="alert alert-success d-flex flex-wrap align-items-center justify-content-between gap-2">
            <span>{{ $t('print_barcodes_of_saved_devices', { count: savedDevices.length }) }}</span>
            <div class="d-flex gap-2">
                <button v-if="canAccess('product_print_barcodes')" class="btn btn-primary" type="button"
                    :disabled="printing" @click="printSavedBarcodes">
                    <app-button-loader v-if="printing" />
                    {{ $t('print_barcodes') }} ({{ savedDevices.length }})
                </button>
                <button class="btn btn-light" type="button" @click="savedDevices = []">{{ $t('close') }}</button>
            </div>
        </div>

        <!-- DEVICE LIST + SUBMIT -->
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0">{{ $t('devices_in_this_purchase') }} ({{ devices.length }})</h5>
            </div>
            <div class="card-body">
                <small v-if="errors.devices" class="text-danger d-block mb-2">{{ errors.devices[0] }}</small>
                <div class="table-responsive">
                    <table class="table purchase-table align-middle">
                        <thead>
                            <tr>
                                <th>{{ $t('sl') }}</th>
                                <th>{{ $t('product_name') }}</th>
                                <th>{{ $t('serial_imei_no') }}</th>
                                <th>{{ $t('battery_health') }}</th>
                                <th>{{ $t('box') }}</th>
                                <th>{{ $t('photos') }}</th>
                                <th class="text-end">{{ $t('purchase_price') }}</th>
                                <th class="text-end">{{ $t('sale_price') }}</th>
                                <th class="text-end">{{ $t('action') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template v-if="devices.length">
                                <tr v-for="(row, index) in devices" :key="row.serial_number"
                                    :class="{ 'table-warning': editingIndex === index }">
                                    <td>{{ index + 1 }}</td>
                                    <td>
                                        {{ row.product_name }}
                                        <div v-if="row.variant_name" class="badge-square-light bg-success">
                                            {{ row.variant_name }}
                                        </div>
                                        <div v-for="message in rowErrors(index)" :key="message" class="text-danger">
                                            <small>{{ message }}</small>
                                        </div>
                                    </td>
                                    <td><span class="badge-square-light bg-success">{{ row.serial_number }}</span></td>
                                    <td>{{ row.battery_health || '-' }}</td>
                                    <td>{{ Number(row.box) ? $t('yes') : $t('no') }}</td>
                                    <td>{{ row.photos.length }}</td>
                                    <td class="text-end">{{ numberWithCurrencySymbol(row.purchase_price) }}</td>
                                    <td class="text-end">{{ numberWithCurrencySymbol(row.price) }}</td>
                                    <td class="text-end text-nowrap">
                                        <button class="btn btn-sm btn-primary me-1" type="button"
                                            :title="$t('edit')" @click="editDevice(index)">
                                            <EditPencil />
                                        </button>
                                        <button class="del-btn" type="button" :title="$t('delete')"
                                            @click="removeDevice(index)">
                                            <Trash />
                                        </button>
                                    </td>
                                </tr>
                            </template>
                            <tr v-else>
                                <td colspan="9" class="text-center text-muted">{{ $t('no_devices_added') }}</td>
                            </tr>
                        </tbody>
                        <tfoot v-if="devices.length">
                            <tr>
                                <th colspan="6" class="text-end">{{ $t('grand_total') }}</th>
                                <th class="text-end text-primary">{{ numberWithCurrencySymbol(totalPurchasePrice) }}</th>
                                <th class="text-end">{{ numberWithCurrencySymbol(totalSalePrice) }}</th>
                                <th></th>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <div class="d-flex justify-content-end mt-3">
                    <button class="btn btn-success text-white" :disabled="preloader || !devices.length"
                        @click.prevent="submit">
                        <app-button-loader v-if="preloader" />
                        {{ $t('submit_used_purchase', { count: devices.length }) }}
                    </button>
                </div>
            </div>
        </div>

        <media-modal v-if="mediaModalActive" modal-id="used-purchase-media-modal" selection-mode="multi"
            @selected="handleMediaSelected" @close="closeMediaModal" />

        <supplier-modal v-if="isSupplierModalActive" modal-id="used-purchase-supplier-modal"
            @created="onSupplierCreated" @close="isSupplierModalActive = false" />
    </div>
</template>

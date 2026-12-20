<script setup>
import { ref, computed, onMounted, watch } from 'vue';
import {
    CARRYBEE_STORES,
    CARRYBEE_CITIES,
    CARRYBEE_ZONES,
    CARRYBEE_AREAS,
    CARRYBEE_CREATE_ORDER,
    CARRYBEE_ADDRESS_DETAILS,
} from '@/services/endpoints/landlord.js';
import Axios from "@/services/axios/index.js";
import { useToast } from "vue-toastification";
import { useI18n } from "vue-i18n";
import useEmitter from "@/composable/emitter/useEmitter.js";
import usePermission from "@/composable/permission/usePermission.js";

const props = defineProps({
    modalId: String,
    tableId: String,
    sale: { type: Object, required: true },
});

const emit = defineEmits(['close']);

const { t } = useI18n();
const toast = useToast();
const emitter = useEmitter();
const { canAccess } = usePermission();
const errors = ref({});
const preloader = ref(false);

const stores = ref([]);
const cities = ref([]);
const zones = ref([]);
const areas = ref([]);

const form = ref({
    store_id: null,
    recipient_name: props.sale.recipient_name || props.sale.contact?.name || '',
    recipient_phone: props.sale.recipient_phone || props.sale.contact?.phone || '',
    recipient_alternative_phone: '',
    recipient_address: props.sale.address || '',
    recipient_city_id: null,
    recipient_zone_id: null,
    recipient_area_id: null,
    item_type: 1,
    delivery_type: 1,
    item_quantity: 1,
    item_weight: 0.5,
    // CarryBee only takes whole Taka.
    amount_to_collect: Math.round(Number(props.sale.due_amount ?? props.sale.grand_total ?? 0)),
    item_description: '',
    special_instruction: '',
});

const itemTypeOptions = [
    { id: 1, name: t('parcel') },
    { id: 2, name: t('book') },
    { id: 3, name: t('document') },
];

const deliveryTypeOptions = [
    { id: 1, name: t('normal_delivery') },
    { id: 2, name: t('express_delivery') },
];

const load = async (url, target, label) => {
    try {
        const { data } = await Axios.get(url);
        target.value = data.data || [];
    } catch (error) {
        toast.error(error?.response?.data?.message || t('something_went_wrong'));
    }
};

// Zone found by address detection, applied once the city's zones have loaded.
let pendingZoneId = null;

watch(() => form.value.recipient_city_id, async (cityId) => {
    zones.value = [];
    areas.value = [];
    form.value.recipient_zone_id = null;
    form.value.recipient_area_id = null;

    if (cityId) await load(CARRYBEE_ZONES(cityId), zones, 'zones');

    if (pendingZoneId && zones.value.some(zone => zone.id === pendingZoneId)) {
        form.value.recipient_zone_id = pendingZoneId;
    }
    pendingZoneId = null;
});

watch(() => form.value.recipient_zone_id, async (zoneId) => {
    areas.value = [];
    form.value.recipient_area_id = null;

    if (zoneId) await load(CARRYBEE_AREAS(form.value.recipient_city_id, zoneId), areas, 'areas');
});

const canDetect = canAccess('view_carrybee_address_details');
const detecting = ref(false);

// Asks CarryBee which city and zone the typed address belongs to.
const detectAddress = async (silent = false) => {
    const address = (form.value.recipient_address || '').trim();
    if (address.length < 10) {
        if (!silent) toast.warning(t('address_too_short_to_detect'));
        return;
    }

    detecting.value = true;
    try {
        const { data } = await Axios.post(CARRYBEE_ADDRESS_DETAILS, { address });
        const { city_id: cityId, zone_id: zoneId } = data.data || {};

        if (!cityId || !cities.value.some(city => city.id === cityId)) {
            if (!silent) toast.warning(t('could_not_detect_address'));
            return;
        }

        pendingZoneId = zoneId || null;
        if (form.value.recipient_city_id === cityId) {
            // Same city: zones are already loaded, so set the zone directly.
            if (pendingZoneId && zones.value.some(zone => zone.id === pendingZoneId)) {
                form.value.recipient_zone_id = pendingZoneId;
            }
            pendingZoneId = null;
        } else {
            form.value.recipient_city_id = cityId;
        }
        if (!silent) toast.success(t('city_zone_detected'));
    } catch (error) {
        if (!silent) toast.warning(error?.response?.data?.message || t('could_not_detect_address'));
    } finally {
        detecting.value = false;
    }
};

onMounted(async () => {
    await Promise.all([
        load(CARRYBEE_STORES, stores, 'stores'),
        load(CARRYBEE_CITIES, cities, 'cities'),
    ]);

    // Most merchants have exactly one pickup store; preselect it.
    if (stores.value.length === 1) {
        form.value.store_id = stores.value[0].id;
    }

    // Fill city and zone from the sale's address so most parcels need no picking.
    if (canDetect) await detectAddress(true);
});

const nameOf = (list, id) => list.find(item => item.id === id)?.name || '';

const selectedStoreName = computed(() => nameOf(stores.value, form.value.store_id));
const selectedCityName = computed(() => nameOf(cities.value, form.value.recipient_city_id));
const selectedZoneName = computed(() => nameOf(zones.value, form.value.recipient_zone_id));
const selectedAreaName = computed(() => nameOf(areas.value, form.value.recipient_area_id));

const submit = () => {
    preloader.value = true;
    errors.value = {};

    Axios.post(CARRYBEE_CREATE_ORDER(props.sale.id), {
        ...form.value,
        store_name: selectedStoreName.value,
        recipient_city_name: selectedCityName.value,
        recipient_zone_name: selectedZoneName.value,
        recipient_area_name: selectedAreaName.value,
    })
        .then(({ data }) => {
            toast.success(data.message || 'CarryBee order created successfully');
            emitter.emit('reload-' + props.tableId, true);
            emit('close');
        })
        .catch(({ response }) => {
            if (response?.status === 422) {
                errors.value = response.data.errors || {};
            }
            toast.error(response?.data?.message || t('something_went_wrong'));
        })
        .finally(() => {
            preloader.value = false;
        });
};
</script>

<template>
    <app-modal :modal-id="modalId" modal-size="large" :title="$t('send_via_carrybee_courier')" :save-button-label="$t('send')"
        :preloader="preloader" scrollable @submit="submit" @close="$emit('close')">
        <template #body>
            <div class="row g-3">
                <div class="col-md-6">
                    <app-input type="select" id="carrybee_store_id" :label="$t('store')" list-key-field="id"
                        list-value-field="name" v-model="form.store_id" :options="stores"
                        :choose-label="$t('choose_a_store')" :errors="$errors(errors, 'store_id')" />
                </div>
                <div class="col-md-6">
                    <app-input type="text" id="carrybee_recipient_name" :label="$t('recipient_name')" label-required
                        maxlength="99" v-model="form.recipient_name" :errors="$errors(errors, 'recipient_name')" />
                </div>
                <div class="col-md-6">
                    <app-input type="text" id="carrybee_recipient_phone" :label="$t('recipient_phone')" label-required
                        v-model="form.recipient_phone" :errors="$errors(errors, 'recipient_phone')" />
                </div>
                <div class="col-md-6">
                    <app-input type="text" id="carrybee_recipient_alternative_phone" :label="$t('secondary_phone')"
                        v-model="form.recipient_alternative_phone"
                        :errors="$errors(errors, 'recipient_alternative_phone')" />
                </div>
                <div class="col-md-12">
                    <app-input type="textarea" id="carrybee_recipient_address" :label="$t('recipient_address')" label-required
                        maxlength="200" v-model="form.recipient_address" :errors="$errors(errors, 'recipient_address')" />
                    <button v-if="canDetect" type="button" class="btn btn-sm btn-outline-primary mt-2"
                        :disabled="detecting" @click="detectAddress(false)">
                        <span v-if="detecting" class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>
                        {{ $t('detect_from_address') }}
                    </button>
                </div>
                <div class="col-md-4">
                    <app-input type="select" id="carrybee_city" :label="$t('city')" label-required list-key-field="id"
                        list-value-field="name" show-search v-model="form.recipient_city_id" :options="cities"
                        :choose-label="$t('choose_a_city')" :errors="$errors(errors, 'recipient_city_id')" />
                </div>
                <div class="col-md-4">
                    <app-input type="select" id="carrybee_zone" :label="$t('zone')" label-required list-key-field="id"
                        list-value-field="name" show-search v-model="form.recipient_zone_id" :options="zones"
                        :choose-label="$t('choose_a_zone')" :errors="$errors(errors, 'recipient_zone_id')" />
                </div>
                <div class="col-md-4">
                    <app-input type="select" id="carrybee_area" :label="$t('area')" list-key-field="id"
                        list-value-field="name" show-search v-model="form.recipient_area_id" :options="areas"
                        :choose-label="$t('choose_an_area')" :errors="$errors(errors, 'recipient_area_id')" />
                </div>
                <div class="col-md-4">
                    <app-input type="select" id="carrybee_item_type" :label="$t('product_type')" label-required
                        list-key-field="id" list-value-field="name" v-model="form.item_type" :options="itemTypeOptions"
                        :choose-label="$t('choose_product_type')" :errors="$errors(errors, 'item_type')" />
                </div>
                <div class="col-md-4">
                    <app-input type="select" id="carrybee_delivery_type" :label="$t('delivery_type')" label-required
                        list-key-field="id" list-value-field="name" v-model="form.delivery_type"
                        :options="deliveryTypeOptions" :choose-label="$t('choose_delivery_type')"
                        :errors="$errors(errors, 'delivery_type')" />
                </div>
                <div class="col-md-4">
                    <app-input type="number" id="carrybee_amount_to_collect" :label="$t('amount_to_collect')" label-required
                        v-model="form.amount_to_collect" :errors="$errors(errors, 'amount_to_collect')" />
                </div>
                <div class="col-md-4">
                    <app-input type="number" id="carrybee_item_weight" :label="$t('item_weight_kg')" label-required
                        v-model="form.item_weight" :errors="$errors(errors, 'item_weight')" />
                </div>
                <div class="col-md-4">
                    <app-input type="number" id="carrybee_item_quantity" :label="$t('item_quantity')" label-required
                        v-model="form.item_quantity" :errors="$errors(errors, 'item_quantity')" />
                </div>
                <div class="col-md-4">
                    <app-input type="text" id="carrybee_item_description" :label="$t('product_description')"
                        maxlength="254" v-model="form.item_description"
                        :errors="$errors(errors, 'item_description')" />
                </div>
                <div class="col-md-12">
                    <app-input type="textarea" id="carrybee_special_instruction" :label="$t('special_instruction')"
                        maxlength="254" v-model="form.special_instruction" :errors="$errors(errors, 'special_instruction')" />
                </div>
            </div>
        </template>
    </app-modal>
</template>

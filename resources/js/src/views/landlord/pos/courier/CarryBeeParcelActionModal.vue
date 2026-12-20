<script setup>
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useToast } from 'vue-toastification';
import Axios from '@/services/axios/index.js';
import useEmitter from '@/composable/emitter/useEmitter.js';
import { CARRYBEE_CANCEL, CARRYBEE_EXCHANGE, CARRYBEE_REVERSE_PICKUP } from '@/services/endpoints/landlord.js';

// One modal for the three follow-up actions on a CarryBee parcel.
const props = defineProps({
    modalId: String,
    tableId: String,
    mode: { type: String, required: true }, // 'cancel' | 'reverse_pickup' | 'exchange'
    order: { type: Object, required: true },
});

const emit = defineEmits(['close']);

const { t } = useI18n();
const toast = useToast();
const emitter = useEmitter();
const errors = ref({});
const preloader = ref(false);

const form = ref({
    cancellation_reason: '',
    customer_name: '',
    customer_phone: '',
    customer_address: '',
    item_weight: '',
    item_quantity: '',
    product_value: '',
    collectable_amount: '',
    product_description: '',
    special_instruction: '',
});

const config = computed(() => ({
    cancel: {
        title: t('cancel_carrybee_parcel'),
        button: t('cancel_parcel'),
        hint: t('cancel_parcel_hint'),
        url: CARRYBEE_CANCEL(props.order.id),
        fields: ['cancellation_reason'],
    },
    reverse_pickup: {
        title: t('create_return_pickup'),
        button: t('create_return_pickup'),
        hint: t('return_pickup_hint'),
        url: CARRYBEE_REVERSE_PICKUP(props.order.id),
        fields: ['customer_name', 'customer_phone', 'customer_address', 'item_weight', 'item_quantity', 'product_value', 'product_description', 'special_instruction'],
    },
    exchange: {
        title: t('create_exchange'),
        button: t('create_exchange'),
        hint: t('exchange_hint'),
        url: CARRYBEE_EXCHANGE(props.order.id),
        fields: ['collectable_amount', 'item_weight', 'item_quantity', 'product_description', 'special_instruction'],
    },
}[props.mode]));

const has = (field) => config.value.fields.includes(field);

const submit = () => {
    preloader.value = true;
    errors.value = {};

    // Blank fields are left out so CarryBee falls back to the original order.
    const payload = Object.fromEntries(
        config.value.fields
            .map((field) => [field, form.value[field]])
            .filter(([, value]) => value !== '' && value !== null),
    );

    Axios.post(config.value.url, payload)
        .then(({ data }) => {
            toast.success(data.message);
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
    <app-modal :modal-id="modalId" :modal-size="mode === 'cancel' ? 'default' : 'large'" :title="config.title"
        :save-button-label="config.button" :preloader="preloader" scrollable @submit="submit" @close="$emit('close')">
        <template #body>
            <div class="cb-parcel mb-3">
                <div class="fw-semibold">{{ order.consignment_id }}</div>
                <div class="text-muted small">{{ order.recipient_name }} · {{ order.recipient_phone }}</div>
            </div>
            <p class="text-muted small mb-3">
                {{ config.hint }}
                <template v-if="mode !== 'cancel'"> {{ $t('leave_blank_to_keep_original') }}</template>
            </p>

            <div class="row g-3">
                <div v-if="has('cancellation_reason')" class="col-12">
                    <app-input type="textarea" id="cb_cancellation_reason" :label="$t('cancellation_reason')" label-required
                        maxlength="199" :placeholder="$t('cancellation_reason_placeholder')"
                        v-model="form.cancellation_reason" :errors="$errors(errors, 'cancellation_reason')" />
                </div>
                <div v-if="has('customer_name')" class="col-md-6">
                    <app-input type="text" id="cb_customer_name" :label="$t('recipient_customer_name')"
                        :placeholder="order.recipient_name" v-model="form.customer_name"
                        :errors="$errors(errors, 'customer_name')" />
                </div>
                <div v-if="has('customer_phone')" class="col-md-6">
                    <app-input type="text" id="cb_customer_phone" :label="$t('customer_phone')"
                        :placeholder="order.recipient_phone" v-model="form.customer_phone"
                        :errors="$errors(errors, 'customer_phone')" />
                </div>
                <div v-if="has('customer_address')" class="col-12">
                    <app-input type="textarea" id="cb_customer_address" :label="$t('customer_address')" maxlength="200"
                        :placeholder="order.address" v-model="form.customer_address"
                        :errors="$errors(errors, 'customer_address')" />
                </div>
                <div v-if="has('collectable_amount')" class="col-md-4">
                    <app-input type="number" id="cb_collectable_amount" :label="$t('amount_to_collect')"
                        v-model="form.collectable_amount" :errors="$errors(errors, 'collectable_amount')" />
                </div>
                <div v-if="has('product_value')" class="col-md-4">
                    <app-input type="number" id="cb_product_value" :label="$t('product_value')"
                        v-model="form.product_value" :errors="$errors(errors, 'product_value')" />
                </div>
                <div v-if="has('item_weight')" class="col-md-4">
                    <app-input type="number" id="cb_item_weight" :label="$t('item_weight_kg')"
                        v-model="form.item_weight" :errors="$errors(errors, 'item_weight')" />
                </div>
                <div v-if="has('item_quantity')" class="col-md-4">
                    <app-input type="number" id="cb_item_quantity" :label="$t('item_quantity')"
                        v-model="form.item_quantity" :errors="$errors(errors, 'item_quantity')" />
                </div>
                <div v-if="has('product_description')" class="col-12">
                    <app-input type="text" id="cb_product_description" :label="$t('product_description')" maxlength="254"
                        v-model="form.product_description" :errors="$errors(errors, 'product_description')" />
                </div>
                <div v-if="has('special_instruction')" class="col-12">
                    <app-input type="textarea" id="cb_special_instruction" :label="$t('special_instruction')" maxlength="254"
                        v-model="form.special_instruction" :errors="$errors(errors, 'special_instruction')" />
                </div>
            </div>
        </template>
    </app-modal>
</template>

<style scoped lang="scss">
.cb-parcel {
    padding: 10px 14px;
    border-radius: 10px;
    background: color-mix(in srgb, var(--bs-primary, #2b8768) 8%, transparent);
}
</style>

<script setup>
import appI18n from '@/i18n';
import { ref, watch } from 'vue';
import { useToast } from 'vue-toastification';
import Axios from '@/services/axios/index.js';
import { SELECTED_PRODUCT, SELECTED_PRODUCT_ATTRIBUTE } from '@/services/endpoints/landlord.js';

const props = defineProps({
    products: { type: Array, required: true },
    errors: {},
});

const emit = defineEmits(['add']);

const toast = useToast();

const productId = ref(null);
const variantId = ref(null);
const variants = ref([]);
const variantsLoading = ref(false);

watch(productId, async (id) => {
    variantId.value = null;
    variants.value = [];
    variantsLoading.value = !!id;
    if (!id) return;

    let loaded = [];
    try {
        const { data } = await Axios.get(`${SELECTED_PRODUCT_ATTRIBUTE}/${id}`);
        loaded = Array.isArray(data) ? data : (data?.data ?? []);
    } catch {
        if (productId.value === id) {
            toast.error(appI18n.global.t('failed_to_load_the_variants'));
        }
    }

    // A slow answer for a product that is no longer the chosen one is dropped.
    if (productId.value === id) {
        variants.value = loaded;
        variantsLoading.value = false;
    }
});

const addVariant = () => {
    if (!productId.value) {
        toast.error(appI18n.global.t('please_select_a_product'));
        return;
    }

    const variant = variants.value.find(({ id }) => id === variantId.value);
    if (!variant) {
        toast.error(appI18n.global.t('please_select_a_variant'));
        return;
    }

    if (props.products.some((row) => Number(row.product_variant_id) === Number(variant.id))) {
        toast.error(appI18n.global.t('this_product_variant_is_already_added'));
        return;
    }

    emit('add', [{
        id: null,
        product_id: Number(variant.product_id),
        product_name: variant.product_name,
        product_variant_id: variant.id,
        variant_label: variant.attributes,
        base_price: variant.max_retail_price ?? 0,
        price_without_offer: variant.price_without_offer,
        discount_type: 'fixed',
        discount_amount: 0,
        special_price: null,
        sku: variant.sku,
    }]);

    // The product stays chosen, so its next variant can be added right away.
    variantId.value = null;
};
</script>

<template>
    <div class="row g-4">
        <div class="col-md-5">
            <app-input type="advance-search-select" id="add_product" :label="$t('products')" list-value-field="name"
                :loading-length="10" v-model="productId" :fetch-url="SELECTED_PRODUCT"
                :choose-label="$t('select_products')" :errors="errors" />
        </div>
        <div class="col-md-5">
            <app-input type="select" id="add_variant" :label="$t('variant')" :options="variants"
                list-value-field="attributes" v-model="variantId" :selected-disable="false"
                :choose-label="variantsLoading ? $t('loading') : $t('choose_a_variant')" />
        </div>
        <div class="col-md-2">
            <label class="mb-2 invisible d-none d-md-inline-block" aria-hidden="true">_</label>
            <button type="button" class="btn btn-primary picker-button w-100" @click="addVariant">
                {{ $t('add') }}
            </button>
        </div>
    </div>
</template>

<style scoped lang="scss">
/* Same height as the selects beside it, also when an error shows under them. */
.picker-button {
    display: block;
    height: 42px;
}
</style>

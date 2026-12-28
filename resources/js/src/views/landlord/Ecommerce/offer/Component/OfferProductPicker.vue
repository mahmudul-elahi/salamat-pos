<script setup>
import appI18n from '@/i18n';
import { computed, ref } from 'vue';
import { useToast } from 'vue-toastification';
import { SELECTED_PRODUCT } from '@/services/endpoints/landlord.js';
import OfferVariantModal from '@/views/landlord/Ecommerce/offer/Component/OfferVariantModal.vue';

const props = defineProps({
    products: { type: Array, required: true },
    errors: {},
});

const emit = defineEmits(['add']);

const toast = useToast();

const productId = ref(null);
const pickerKey = ref(0);
const isVariantModalActive = ref(false);

const addedVariantIds = computed(() => props.products.map((row) => row.product_variant_id));

const openVariantModal = () => {
    if (!productId.value) {
        toast.error(appI18n.global.t('please_select_a_product'));
        return;
    }
    isVariantModalActive.value = true;
};

const addVariants = (variants) => {
    emit('add', variants.map((variant) => ({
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
    })));
    isVariantModalActive.value = false;

    // The select keeps its own copy of the picked option, so it is remounted
    // to come back empty and ready for the next product.
    productId.value = null;
    pickerKey.value++;
};
</script>

<template>
    <div class="product-picker">
        <div>
            <app-input :key="pickerKey" type="advance-search-select" id="add_product" :label="$t('products')"
                list-value-field="name" :loading-length="10" v-model="productId" :fetch-url="SELECTED_PRODUCT"
                :choose-label="$t('select_products')" :errors="errors" />
        </div>
        <div>
            <label class="mb-2 invisible" aria-hidden="true">_</label>
            <button type="button" class="btn btn-primary picker-button w-100" @click="openVariantModal">
                {{ $t('add') }}
            </button>
        </div>
    </div>

    <offer-variant-modal v-if="isVariantModalActive" modal-id="offer-variant-modal" :product-id="productId"
        :added-variant-ids="addedVariantIds" @add="addVariants" @close="isVariantModalActive = false" />
</template>

<style scoped lang="scss">
/* On wide screens the select ends in line with the two date fields above it. */
.product-picker {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 100px;
    gap: 1rem;

    @media (min-width: 768px) {
        gap: 1.5rem;
        grid-template-columns: calc(50% - .75rem) 160px;
    }

    /* The select's own minimum width would push it over the button on phones. */
    :deep(.multi-select-control) {
        min-width: 0;
    }
}

/* Same height as the select beside it, also when an error shows under it. */
.picker-button {
    display: block;
    height: 42px;
}
</style>

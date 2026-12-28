<script setup>
import { computed, onMounted, ref } from 'vue';
import Axios from '@/services/axios/index.js';
import { SELECTED_PRODUCT_ATTRIBUTE } from '@/services/endpoints/landlord.js';
import { numberWithCurrencySymbol } from '@/utils/helper.js';

const props = defineProps({
    modalId: { type: String, required: true },
    productId: { type: [Number, String], required: true },
    addedVariantIds: { type: Array, default: () => [] },
});

const emit = defineEmits(['close', 'add']);

const loading = ref(true);
const loadFailed = ref(false);
const variants = ref([]);
const selectedIds = ref([]);

const isAdded = (variant) => props.addedVariantIds.some((id) => Number(id) === Number(variant.id));

const availableVariants = computed(() => variants.value.filter((variant) => !isAdded(variant)));

const allSelected = computed({
    get: () => availableVariants.value.length > 0 && selectedIds.value.length === availableVariants.value.length,
    set: (checked) => {
        selectedIds.value = checked ? availableVariants.value.map((variant) => variant.id) : [];
    },
});

const submit = () => {
    emit('add', availableVariants.value.filter((variant) => selectedIds.value.includes(variant.id)));
};

onMounted(async () => {
    try {
        const { data } = await Axios.get(`${SELECTED_PRODUCT_ATTRIBUTE}/${props.productId}`);
        variants.value = Array.isArray(data) ? data : (data?.data ?? []);
        allSelected.value = true;
    } catch {
        loadFailed.value = true;
    } finally {
        loading.value = false;
    }
});
</script>

<template>
    <app-modal :modal-id="modalId" :title="$t('choose_variants')" scrollable
        :save-button-label="`${$t('add')} (${selectedIds.length})`" :save-disabled="!selectedIds.length"
        @submit="submit" @close="emit('close')">
        <template #body>
            <app-loader v-if="loading" class="py-4 w-100" />
            <p v-else-if="loadFailed" class="text-center text-danger py-4 mb-0">{{ $t('failed_to_load_the_variants') }}</p>
            <p v-else-if="!variants.length" class="text-center py-4 mb-0">{{ $t('no_variants_found_for_this_product') }}</p>
            <template v-else>
                <h6 class="mb-3">{{ variants[0].product_name }}</h6>
                <div class="variant-list">
                    <label class="variant-row variant-row--head" for="offer_variant_all">
                        <input id="offer_variant_all" v-model="allSelected" class="form-check-input" type="checkbox"
                            :disabled="!availableVariants.length" />
                        <span class="fw-semibold">{{ $t('select_all') }}</span>
                    </label>
                    <label v-for="variant in variants" :key="variant.id" class="variant-row"
                        :class="{ 'variant-row--added': isAdded(variant) }" :for="`offer_variant_${variant.id}`">
                        <input v-if="isAdded(variant)" :id="`offer_variant_${variant.id}`" class="form-check-input"
                            type="checkbox" checked disabled />
                        <input v-else :id="`offer_variant_${variant.id}`" v-model="selectedIds" class="form-check-input"
                            type="checkbox" :value="variant.id" />
                        <span class="flex-grow-1">
                            <span class="d-block fw-semibold">{{ variant.attributes }}</span>
                            <small>{{ variant.sku }}</small>
                        </span>
                        <span class="text-end text-nowrap">
                            {{ numberWithCurrencySymbol(variant.max_retail_price ?? 0) }}
                            <small v-if="isAdded(variant)" class="d-block">{{ $t('already_added') }}</small>
                        </span>
                    </label>
                </div>
            </template>
        </template>
    </app-modal>
</template>

<style scoped lang="scss">
.variant-list {
    border: 1px solid var(--border-color);
    border-radius: 10px;
    overflow: hidden;
}

.variant-row {
    display: flex;
    align-items: center;
    gap: 12px;
    margin: 0;
    padding: 10px 14px;
    cursor: pointer;

    &:not(:last-child) {
        border-bottom: 1px solid var(--border-color);
    }

    &:hover {
        background: var(--base-color);
    }

    .form-check-input {
        flex-shrink: 0;
        margin: 0;

        &:checked {
            background-color: var(--primary);
            border-color: var(--primary);
        }
    }
}

.variant-row--head {
    background: var(--dashboard-bg);
}

.variant-row--added {
    cursor: default;
    opacity: .6;
}
</style>

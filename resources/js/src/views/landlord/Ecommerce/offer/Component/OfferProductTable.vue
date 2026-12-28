<script setup>
import { Trash } from '@iconoir/vue';
import { numberWithCurrencySymbol } from '@/utils/helper.js';
import SellingPriceInput from '@/views/landlord/Ecommerce/offer/Component/SellingPriceInput.vue';
import { hasInvalidSellingPrice } from '@/views/landlord/Ecommerce/offer/offerProductPrice.js';

defineProps({
    products: { type: Array, required: true },
});

const emit = defineEmits(['remove']);
</script>

<template>
    <div class="offer-products-table-wrap">
        <table class="offer-products-table">
            <thead>
                <tr>
                    <th>{{ $t('product_name') }}</th>
                    <th>{{ $t('sku') }}</th>
                    <th>{{ $t('base_price') }}</th>
                    <th>{{ $t('selling_price') }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="(product, index) in products" :key="`${product.product_id}_${product.product_variant_id}`">
                    <td>
                        <div class="product-cell">
                            <div class="product-name">{{ product.product_name }}</div>
                            <div class="variant-label">{{ product.variant_label }}</div>
                        </div>
                    </td>
                    <td><span class="sku-badge">{{ product.sku }}</span></td>
                    <td><span class="price-text">{{ numberWithCurrencySymbol(product.base_price) }}</span></td>
                    <td>
                        <div class="selling-price-input">
                            <selling-price-input :id="`selling_price_${index}`" v-model="product.selling_price" />
                            <small v-if="hasInvalidSellingPrice(product)" class="text-danger">
                                {{ $t('enter_a_selling_price_lower_than_the_base_price') }}
                            </small>
                        </div>
                    </td>
                    <td class="text-end">
                        <button type="button" class="row-delete-btn" @click="emit('remove', index)">
                            <Trash width="16" height="16" />
                        </button>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>

<style scoped lang="scss">
.offer-products-table-wrap {
    border: 1px solid var(--border-color);
    border-radius: 14px;
    overflow-x: auto;
    box-shadow: 0 1px 3px rgba(16, 24, 40, 0.04);
}

.offer-products-table {
    width: 100%;
    border-collapse: collapse;
    margin: 0;

    thead th {
        background: var(--dashboard-bg);
        color: var(--table-th-font-color);
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .04em;
        padding: 14px 18px;
        border-bottom: 1px solid var(--border-color);
        text-align: left;
        white-space: nowrap;
    }

    tbody tr {
        transition: background-color .15s ease;

        &:hover {
            background: var(--base-color);
        }

        &:not(:last-child) td {
            border-bottom: 1px solid var(--border-color);
        }
    }

    tbody td {
        padding: 14px 18px;
        vertical-align: middle;
        font-size: 13.5px;
        color: var(--font-color);
    }
}

.product-cell {
    .product-name {
        font-weight: 600;
        color: var(--black);
    }

    .variant-label {
        font-size: 12px;
        color: #9ca3af;
        margin-top: 2px;
    }
}

.sku-badge {
    display: inline-block;
    background: var(--dashboard-bg);
    color: var(--font-color);
    font-size: 11.5px;
    font-weight: 600;
    padding: 3px 10px;
    border-radius: 6px;
    letter-spacing: .02em;
    white-space: nowrap;
}

.price-text {
    font-weight: 600;
    color: var(--black);
    white-space: nowrap;
}

.selling-price-input {
    min-width: 120px;
    max-width: 260px;
}

.row-delete-btn {
    width: 34px;
    height: 34px;
    border-radius: 9px;
    border: none;
    background: rgba(239, 68, 68, 0.1);
    color: #ef4444;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: all .15s ease;

    &:hover {
        background: rgba(239, 68, 68, 0.2);
        color: #dc2626;
    }
}
</style>

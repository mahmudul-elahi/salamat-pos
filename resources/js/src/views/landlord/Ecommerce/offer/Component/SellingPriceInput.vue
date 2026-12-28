<script setup>
import { computed, nextTick, ref } from 'vue';

/** The price without commas; the commas are only shown. */
const price = defineModel({ type: [Number, String], default: '' });

const input = ref(null);

// 100000 → 1,00,000, the way numberFormatter groups prices.
const withCommas = (value) => {
    const [whole, ...decimals] = String(value ?? '').split('.');
    const grouped = whole.replace(/\B(?=(\d{2})*\d{3}$)/g, ',');

    return decimals.length ? `${grouped}.${decimals.join('')}` : grouped;
};

const shownPrice = computed(() => withCommas(price.value));

const onlyPrice = (text) => {
    const [whole, ...decimals] = text.replace(/[^\d.]/g, '').split('.');

    return decimals.length ? `${whole}.${decimals.join('')}` : whole;
};

const updatePrice = async ({ target }) => {
    // Commas come and go while typing, so the cursor is put back after the
    // same number of digits instead of jumping to the end.
    const digitsBeforeCursor = target.value.slice(0, target.selectionStart).replace(/[^\d.]/g, '').length;

    price.value = onlyPrice(target.value);
    await nextTick();
    input.value.value = shownPrice.value;

    let cursor = 0;
    for (let digits = 0; digits < digitsBeforeCursor && cursor < shownPrice.value.length; cursor++) {
        if (shownPrice.value[cursor] !== ',') {
            digits++;
        }
    }
    input.value.setSelectionRange(cursor, cursor);
};
</script>

<template>
    <input ref="input" type="text" inputmode="decimal" autocomplete="off" class="form-control" :value="shownPrice"
        @input="updatePrice" />
</template>

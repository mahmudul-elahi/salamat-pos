<script setup>
import { computed } from "vue";

/**
 * Character count under a meta title or description, with a warning when Google may cut it.
 * It only advises: a longer text can still be saved.
 */
const props = defineProps({
    text: String,
    max: { type: Number, required: true },
    min: { type: Number, default: 0 },
})

const length = computed(() => (props.text ?? '').trim().length)
const isTooLong = computed(() => length.value > props.max)
const isTooShort = computed(() => length.value > 0 && length.value < props.min)
</script>

<template>
    <small class="d-block mt-1" :class="isTooLong || isTooShort ? 'text-warning' : 'text-muted'" aria-live="polite">
        {{ length }} / {{ max }}
        <span v-if="isTooLong">&middot; {{ $t('seo_text_too_long') }}</span>
        <span v-else-if="isTooShort">&middot; {{ $t('seo_text_too_short', { min }) }}</span>
    </small>
</template>

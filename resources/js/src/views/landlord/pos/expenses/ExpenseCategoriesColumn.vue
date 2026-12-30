<script setup>
import { computed, ref } from "vue";

const props = defineProps({ rowData: { type: Object, required: true } });

const items = computed(() => props.rowData.items ?? []);
const first = computed(() => items.value[0]?.category);
// Hidden by Vue, never by removing the element: Vue still needs it to draw the next
// rows, and without it the table stopped halfway and mixed old and new rows.
const brokenLogo = ref(null);
const logo = computed(() => first.value?.logo === brokenLogo.value ? null : first.value?.logo);
const names = computed(() => items.value.map((item) => item.category?.name).filter(Boolean).join(', '));
</script>

<template>
    <div v-if="first" class="d-flex align-items-center" :title="names">
        <img v-if="logo" :src="logo" alt="" class="category-logo" @error="brokenLogo = logo" />
        <span>{{ first.name }}</span>
        <span v-if="items.length > 1" class="badge-square-light bg-primary ms-2 text-nowrap">
            +{{ items.length - 1 }}
        </span>
    </div>
    <span v-else>-</span>
</template>

<style scoped lang="scss">
.category-logo {
    width: 22px;
    height: 22px;
    margin-right: 6px;
    border: 1px solid #e5e7eb;
    border-radius: 50%;
    background: #f9fafb;
    object-fit: contain;
    flex-shrink: 0;
}
</style>

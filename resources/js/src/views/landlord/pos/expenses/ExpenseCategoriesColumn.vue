<script setup>
import { computed } from "vue";

const props = defineProps({ rowData: { type: Object, required: true } });

const items = computed(() => props.rowData.items ?? []);
const first = computed(() => items.value[0]?.category);
const names = computed(() => items.value.map((item) => item.category?.name).filter(Boolean).join(', '));
</script>

<template>
    <div v-if="first" class="d-flex align-items-center" :title="names">
        <img v-if="first.logo" :src="first.logo" alt="" class="category-logo" @error="$event.target.remove()" />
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

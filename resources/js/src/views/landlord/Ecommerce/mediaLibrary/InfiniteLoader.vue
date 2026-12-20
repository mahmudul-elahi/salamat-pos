<script setup>
import Observer from "@/views/global/observer/Observer.vue";

defineProps({
    hasMore: { type: Boolean, default: false },
    isLoading: { type: Boolean, default: false },
    hasFailed: { type: Boolean, default: false },
    failedText: { type: String, default: "Could not load the files." },
});
const emit = defineEmits(["load"]);

// Start loading a little before the end of the list is reached.
const observerOptions = { rootMargin: "400px" };
</script>

<template>
    <div v-if="isLoading || hasFailed || hasMore" class="media-infinite-loader" role="status">
        <template v-if="isLoading">
            <span class="spinner-border spinner-border-sm" aria-hidden="true"></span>
            {{ $t('loading') }}...
        </template>
        <template v-else-if="hasFailed">
            {{ failedText }}
            <button type="button" class="btn btn-primary" @click="emit('load')">{{ $t('try_again') }}</button>
        </template>
        <!-- Mounted again after every page, so it also fires when the list doesn't fill the screen yet. -->
        <observer v-else :options="observerOptions" @intersect="emit('load')" />
    </div>
</template>

<script setup>
import Attachment from "@/views/global/input/uploader/Attachment.vue";

// The second picture of a banner, for phones. Opens the media library on click. It can be left
// empty, but the form does not say so on purpose: designers would skip it.
defineProps({
    id: { type: String, required: true },
    label: { type: String, required: true },
    // Without a size the picture keeps the shape of the desktop one.
    recommendedSize: { type: String, default: "" },
    recommendedRatio: { type: String, default: "" },
    error: { type: String, default: "" },
});
const image = defineModel({ type: String, default: null });
const emit = defineEmits(["pick"]);
</script>

<template>
    <Attachment :id="id" :label="label" v-model="image" :error="error" :showInput="false"
        @click="emit('pick')">
        <div class="mobile-image-hint px-2">
            <p class="mb-0">
                {{ recommendedSize ? $t('recommended_size_is', { size: recommendedSize, ratio: recommendedRatio }) : $t('mobile_image_same_shape') }}
                <br />
                {{ $t('mobile_image_hint') }}
            </p>
            <button v-if="image" type="button" class="btn btn-link text-danger p-0 mt-1" @click.stop="image = null">
                {{ $t('remove_mobile_image') }}
            </button>
        </div>
    </Attachment>
</template>

<style scoped lang="scss">
/* Stays beside the picture, also in a half-width column. */
.mobile-image-hint {
    flex: 1 1 200px;
    min-width: 0;
}
</style>

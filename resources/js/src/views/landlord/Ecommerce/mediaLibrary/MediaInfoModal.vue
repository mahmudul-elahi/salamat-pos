<script setup>
import { useSubmitForm } from "@/composable/submit/useSubmitForm.js";

const props = defineProps({
    modalId: String,
    media: Object
})

const emit = defineEmits(['close', 'copy-url'])

const { preloader, pageLoader, formData, errors, save, closeModal } = useSubmitForm(props, emit, 'yes')

</script>

<template>
    <app-modal :modal-id="modalId" modal-size="large" :title="$t('media_image_information')" @close="closeModal">
        <template #body>
            <div v-if="media">
                <div class="text-center mb-3">
                    <img :src="media.url" class="preview-img" alt="Media" />
                </div>

                <ul class="list-group">
                    <li class="list-group-item"><strong>{{ $t('name') }}:</strong> {{ media.name }}</li>
                    <li class="list-group-item"><strong>{{ $t('type') }}:</strong> {{ media.mime_type }}</li>
                    <li class="list-group-item"><strong>{{ $t('size') }}:</strong> {{ (media.size / 1024).toFixed(2) }} KB</li>
                    <li class="list-group-item"><strong>{{ $t('uploaded') }}:</strong> {{ media.created_at }}</li>
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <span><strong>{{ $t('url') }}:</strong> {{ media.url }}</span>
                        <!-- <button class="btn btn-sm btn-primary" @click="$emit('copy-url', media.url)">Copy</button> -->
                    </li>
                </ul>
            </div>
        </template>
    </app-modal>
</template>

<style scoped lang="scss">
.preview-img {
    width: 200px;
    height: auto;
    border-radius: 8px;
    border: 1px solid #ddd;
}
</style>
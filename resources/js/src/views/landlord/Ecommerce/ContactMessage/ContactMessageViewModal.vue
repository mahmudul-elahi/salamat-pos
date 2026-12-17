<script setup>
import { ref, onMounted } from "vue";
import Axios from "@/services/axios";

const props = defineProps({
    modalId: String,
    selectedUrl: String,
});
defineEmits(["close"]);

const contactMessage = ref(null);
const loading = ref(true);

onMounted(async () => {
    try {
        const { data } = await Axios.get(props.selectedUrl);
        contactMessage.value = data;
    } finally {
        loading.value = false;
    }
});
</script>

<template>
    <app-modal :modal-id="modalId" modal-size="large" :title="$t('contact_message')" :show-footer="false"
        @close="$emit('close')">
        <template #body>
            <app-loader v-if="loading" />
            <template v-else-if="contactMessage">
                <div class="row g-3">
                    <div class="col-md-6">
                        <p class="text-muted mb-1 small">{{ $t('name') }}</p>
                        <p class="fw-semibold mb-0">{{ contactMessage.name }}</p>
                    </div>
                    <div class="col-md-6">
                        <p class="text-muted mb-1 small">{{ $t('phone') }}</p>
                        <a v-if="contactMessage.phone" class="fw-semibold" :href="`tel:${contactMessage.phone}`">
                            {{ contactMessage.phone }}
                        </a>
                        <p v-else class="fw-semibold mb-0">-</p>
                    </div>
                    <div class="col-md-6">
                        <p class="text-muted mb-1 small">{{ $t('email') }}</p>
                        <a v-if="contactMessage.email" class="fw-semibold"
                            :href="`mailto:${contactMessage.email}?subject=${encodeURIComponent('Re: ' + (contactMessage.subject ?? ''))}`">
                            {{ contactMessage.email }}
                        </a>
                        <p v-else class="fw-semibold mb-0">-</p>
                    </div>

                    <div class="col-md-6">
                        <p class="text-muted mb-1 small">{{ $t('date') }}</p>
                        <p class="fw-semibold mb-0">{{ contactMessage.created_at ?? '-' }}</p>
                    </div>

                    <div class="col-md-12">
                        <p class="text-muted mb-1 small">{{ $t('subject') }}</p>
                        <p class="fw-semibold mb-0">{{ contactMessage.subject || '-' }}</p>
                    </div>

                    <div class="col-md-12">
                        <p class="text-muted mb-1 small">{{ $t('message') }}</p>
                        <p class="mb-0 p-3 bg-light rounded" style="white-space: pre-wrap; word-break: break-word;">{{ contactMessage.message || '-' }}</p>
                    </div>
                </div>
            </template>
        </template>
    </app-modal>
</template>

<script setup>
import appI18n from '@/i18n';
import {onMounted, ref} from "vue";
import {useToast} from "vue-toastification";
import Axios from "@/services/axios/index.js";
import {WHATSAPP_TEMPLATES} from "@/services/endpoints/landlord.js";
import {useChatStore} from "@/stores/chat/chat.js";

const props = defineProps({
    modalId: {type: String, required: true},
    conversationId: {type: [Number, String], required: true},
});

const emit = defineEmits(["close"]);

const toast = useToast();
const store = useChatStore();
const templates = ref([]);
const selectedTemplateName = ref(null);
const bodyParams = ref("");
const preloader = ref(false);
const loadingTemplates = ref(false);

async function loadTemplates() {
    loadingTemplates.value = true;
    try {
        const {data} = await Axios.get(WHATSAPP_TEMPLATES);
        templates.value = data;
    } catch (error) {
        toast.error(appI18n.global.t('failed_to_load_templates'));
    } finally {
        loadingTemplates.value = false;
    }
}

const submit = async () => {
    if (!selectedTemplateName.value) {
        toast.error(appI18n.global.t('please_choose_a_template'));
        return;
    }

    const template = templates.value.find((t) => t.name === selectedTemplateName.value);

    preloader.value = true;
    try {
        await store.sendMessage(props.conversationId, {
            type: "template",
            template_name: selectedTemplateName.value,
            language_code: template?.language || "en_US",
            body_params: bodyParams.value ? bodyParams.value.split(",").map((p) => p.trim()) : [],
        });

        toast.success(appI18n.global.t('template_message_sent'));
        emit("close");
    } catch (error) {
        toast.error(error?.response?.data?.message || "Failed to send template message");
    } finally {
        preloader.value = false;
    }
};

onMounted(loadTemplates);
</script>

<template>
    <app-modal
        :modal-id="modalId"
        :title="$t('send_template_message')"
        :save-button-label="$t('send')"
        :preloader="preloader"
        @submit="submit"
        @close="$emit('close')"
    >
        <template #body>
            <app-loader v-if="loadingTemplates" />

            <template v-else>
                <div v-if="!templates.length" class="alert alert-warning">
                    {{ $t('no_approved_templates_found_sync_templates_from_meta_once_re') }}
                </div>

                <app-input
                    v-else
                    type="select"
                    id="whatsapp_template_name"
                    :label="$t('template')"
                    label-required
                    :options="templates"
                    list-key-field="name"
                    list-value-field="name"
                    :choose-label="$t('choose_a_template')"
                    v-model="selectedTemplateName"
                />

                <app-input
                    type="text"
                    id="whatsapp_template_params"
                    :label="$t('body_parameters_comma_separated')"
                    :placeholder="$t('e_g_john_12345')"
                    v-model="bodyParams"
                    class="mt-3"
                />
            </template>
        </template>
    </app-modal>
</template>

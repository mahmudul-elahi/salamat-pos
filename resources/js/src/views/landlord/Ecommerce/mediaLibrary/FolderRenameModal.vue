<script setup>
import { useSubmitForm } from "@/composable/submit/useSubmitForm.js";
import Axios from "@/services/axios/index.js";
import { MEDIA_FOLDER } from "@/services/endpoints/Ecommerce.js";

const props = defineProps({
    modalId: String,
    folder: { type: Object, required: true },
});
const emit = defineEmits(["renamed", "close"]);
const { preloader, formData, errors, closeModal, afterSuccess, afterError, afterFinalResponse } =
    useSubmitForm(props, emit, "no");

formData.value.name = props.folder.name;

const submit = () => {
    const name = formData.value.name?.trim();
    if (!name || preloader.value) return;

    errors.value = {};
    preloader.value = true;
    Axios.patch(`${MEDIA_FOLDER}/${props.folder.id}`, { name })
        .then((response) => {
            emit("renamed", name);
            afterSuccess(response);
        })
        .catch(({ response }) => afterError(response))
        .finally(() => afterFinalResponse());
};
</script>

<template>
    <app-modal :modal-id="modalId" :title="$t('rename_folder')" :preloader="preloader" @submit="submit" @close="closeModal">
        <template v-slot:body>
            <div class="mb-4" @keydown.enter.prevent="submit">
                <app-input type="text" id="rename_folder_name" :label="$t('folder_name')" label-required
                    :placeholder="$t('folder_name')" v-model="formData.name" :errors="$errors(errors, 'name')" />
            </div>
        </template>
    </app-modal>
</template>

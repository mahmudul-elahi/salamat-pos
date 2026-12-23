<script setup>
import { ref } from "vue";
import { useI18n } from "vue-i18n";
import { useToast } from "vue-toastification";
import Axios from "@/services/axios/index.js";
import useEmitter from "@/composable/emitter/useEmitter.js";
import usePermission from "@/composable/permission/usePermission.js";
import { OFFERS } from "@/services/endpoints/Ecommerce.js";

// Checkbox that puts an offer's products on the website's flash sale slider.
const props = defineProps({
    tableId: [String],
    value: [Boolean, Number],
    rowData: {
        type: Object,
        required: true,
    },
});

const { t } = useI18n();
const { canAccess } = usePermission();
const toast = useToast();
const emitter = useEmitter();
const saving = ref(false);

const save = async (event) => {
    const checkbox = event.target;
    saving.value = true;
    try {
        const { data } = await Axios.patch(`${OFFERS}/${props.rowData.id}`, { show_on_slider: checkbox.checked });
        toast.success(data.message);
        emitter.emit(`reload-${props.tableId}`);
    } catch (err) {
        checkbox.checked = !!props.value;
        toast.error(err?.response?.data?.message ?? 'Something went wrong');
    } finally {
        saving.value = false;
    }
};
</script>

<template>
    <input type="checkbox" class="form-check-input m-0" :checked="!!value"
        :disabled="saving || !canAccess('update_offers')" :aria-label="`${t('show_on_slider')}: ${rowData.title}`"
        @change="save">
</template>

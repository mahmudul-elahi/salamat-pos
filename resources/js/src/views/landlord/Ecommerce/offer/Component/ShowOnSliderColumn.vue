<script setup>
import { ref } from "vue";
import { useI18n } from "vue-i18n";
import { useToast } from "vue-toastification";
import Axios from "@/services/axios/index.js";
import useEmitter from "@/composable/emitter/useEmitter.js";
import usePermission from "@/composable/permission/usePermission.js";
import { OFFERS } from "@/services/endpoints/Ecommerce.js";

// Switch that puts an offer's products on the website's flash sale slider.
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
    <div class="form-check form-switch slider-switch">
        <input type="checkbox" role="switch" class="form-check-input" :checked="!!value"
            :disabled="saving || !canAccess('update_offers')" :aria-label="`${t('show_on_slider')}: ${rowData.title}`"
            @change="save">
    </div>
</template>

<style scoped lang="scss">
.slider-switch {
    display: inline-block;
    min-height: 0;
    margin: 0;
    vertical-align: middle;

    .form-check-input {
        width: 2.5rem;
        height: 1.25rem;
        margin-top: 0;
        cursor: pointer;

        &:checked {
            background-color: var(--primary);
            border-color: var(--primary);
        }

        &:disabled {
            cursor: not-allowed;
        }
    }
}
</style>

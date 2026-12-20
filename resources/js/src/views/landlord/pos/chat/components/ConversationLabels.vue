<script setup>
import {computed, ref} from "vue";
import {useToast} from "vue-toastification";
import {Check, Plus, Xmark} from "@iconoir/vue";
import {useChatStore} from "@/stores/chat/chat.js";
import usePermission from "@/composable/permission/usePermission.js";

const props = defineProps({
    conversation: {type: Object, required: true},
    canEdit: {type: Boolean, default: false},
});

const DEFAULT_COLOR = "#637381";
const NEW_LABEL_COLORS = ["#2563a8", "#8a4f9e", "#b4532a", "#2b7a5d", "#a33b5e", "#5a5fb0", "#7a6a1f"];

const toast = useToast();
const store = useChatStore();
const {canAccess} = usePermission();

const allLabels = ref([]);
const isPickerOpen = ref(false);
const isSaving = ref(false);
const newName = ref("");

const attached = computed(() => props.conversation.labels ?? []);
const isAttached = (label) => attached.value.some(({id}) => id === label.id);

async function save(action) {
    isSaving.value = true;
    try {
        await action();
    } catch (error) {
        toast.error(error?.response?.data?.message || "The labels could not be saved.");
    } finally {
        isSaving.value = false;
    }
}

const toggle = (label) =>
    save(() => {
        const ids = attached.value.map(({id}) => id);
        return store.syncLabels(props.conversation.id, isAttached(label) ? ids.filter((id) => id !== label.id) : [...ids, label.id]);
    });

const openPicker = () =>
    save(async () => {
        allLabels.value = await store.fetchLabels();
        isPickerOpen.value = true;
    });

const create = () =>
    save(async () => {
        const name = newName.value.trim();
        if (!name) return;

        const color = NEW_LABEL_COLORS[allLabels.value.length % NEW_LABEL_COLORS.length];
        const label = await store.createLabel({name, color});
        allLabels.value.push(label);
        newName.value = "";
        await store.syncLabels(props.conversation.id, [...attached.value.map(({id}) => id), label.id]);
    });
</script>

<template>
    <div class="labels">
        <span v-for="label in attached" :key="label.id" class="label-chip" :style="{background: label.color || DEFAULT_COLOR}">
            {{ label.name }}
            <button v-if="canEdit" type="button" :aria-label="`Remove ${label.name}`" :disabled="isSaving" @click="toggle(label)">
                <Xmark width="14" height="14" />
            </button>
        </span>
        <span v-if="!attached.length && !canEdit">{{ $t('no_labels') }}</span>
        <button v-if="canEdit && !isPickerOpen" type="button" class="label-add" :disabled="isSaving" @click="openPicker">
            <Plus width="16" height="16" /> {{ $t('add_label') }}
        </button>
    </div>

    <div v-if="canEdit && isPickerOpen" class="label-picker">
        <button
            v-for="label in allLabels"
            :key="label.id"
            type="button"
            class="label-option"
            :aria-pressed="isAttached(label)"
            :disabled="isSaving"
            @click="toggle(label)"
        >
            <span class="label-dot" :style="{background: label.color || DEFAULT_COLOR}"></span>
            <span class="flex-grow-1">{{ label.name }}</span>
            <Check v-if="isAttached(label)" width="17" height="17" />
        </button>
        <form v-if="canAccess('create_chat_labels')" class="label-new" @submit.prevent="create">
            <input v-model="newName" type="text" maxlength="255" :placeholder="$t('new_label')" :aria-label="$t('new_label')" />
            <button type="submit" class="btn btn-primary" :disabled="isSaving || !newName.trim()">{{ $t('add') }}</button>
        </form>
        <button type="button" class="label-done" @click="isPickerOpen = false">{{ $t('done') }}</button>
    </div>
</template>

<style scoped lang="scss">
.labels {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-top: 10px;
}

.label-chip,
.label-add {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 4px 12px;
    border: 0;
    border-radius: 999px;
    color: #fff;
    font-size: 13px;
    font-weight: 600;
}

.label-chip button {
    display: grid;
    place-items: center;
    margin-right: -6px;
    padding: 2px;
    border: 0;
    background: none;
    color: inherit;
}

.label-add {
    background: var(--primary);
}

.label-picker {
    margin-top: 10px;
    padding: 6px;
    border-radius: 12px;
    background: var(--dashboard-bg);
}

.label-option {
    display: flex;
    align-items: center;
    gap: 10px;
    width: 100%;
    padding: 8px 10px;
    border: 0;
    border-radius: 8px;
    background: none;
    color: var(--font-color);
    font-size: 14px;
    text-align: left;

    &:hover {
        background: var(--white);
    }
}

.label-dot {
    width: 12px;
    height: 12px;
    border-radius: 50%;
}

.label-new {
    display: flex;
    gap: 6px;
    padding: 6px;

    input {
        flex: 1;
        min-width: 0;
        padding: 7px 12px;
        border: 1px solid var(--border-color);
        border-radius: 8px;
        background: var(--white);
        color: var(--font-color);
        font-size: 14px;
    }

    .btn {
        padding: 6px 14px;
        border-radius: 8px;
        font-size: 14px;
    }
}

.label-done {
    display: block;
    margin: 2px 0 4px 6px;
    padding: 4px;
    border: 0;
    background: none;
    color: var(--primary);
    font-size: 13px;
    font-weight: 600;
}
</style>

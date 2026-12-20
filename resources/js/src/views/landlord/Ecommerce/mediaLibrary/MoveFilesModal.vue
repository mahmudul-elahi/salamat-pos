<script setup>
import appI18n from '@/i18n';
import { computed, onMounted, ref, watch } from "vue";
import { Folder, NavArrowDown, NavArrowRight } from "@iconoir/vue";
import { useToast } from "vue-toastification";
import { useSubmitForm } from "@/composable/submit/useSubmitForm.js";
import Axios from "@/services/axios/index.js";
import { MEDIA_FOLDER, MEDIAS_MOVE } from "@/services/endpoints/Ecommerce.js";

// Files uploaded outside any folder are stored in the root folder.
const ROOT_FOLDER_ID = 1;

const props = defineProps({
    modalId: String,
    mediaIds: { type: Array, required: true },
    currentFolder: Object,
});
const emit = defineEmits(["moved", "close"]);
const toast = useToast();
const { preloader, closeModal, afterSuccess, afterError, afterFinalResponse } = useSubmitForm(props, emit, "no");

const folderPath = ref([]);
const folders = ref([]);
const folderFilter = ref("");
const isLoading = ref(false);
let latestRequest = 0;

const targetFolder = computed(() => folderPath.value.at(-1) ?? null);
const isCurrentFolder = computed(() => Boolean(targetFolder.value) && targetFolder.value.id === props.currentFolder?.id);
const canMove = computed(() => Boolean(targetFolder.value) && !isCurrentFolder.value && !isLoading.value);

const visibleFolders = computed(() => {
    const filter = folderFilter.value.trim().toLowerCase();
    return folders.value.filter((folder) => folderLabel(folder).toLowerCase().includes(filter));
});

const folderLabel = (folder) => (folder.id === ROOT_FOLDER_ID ? "No folder (root)" : folder.name);

// The list hides its scrollbar, so an arrow shows when there are more folders below.
const folderList = ref(null);
const hasMoreBelow = ref(false);

const updateHasMoreBelow = () => {
    const list = folderList.value;
    hasMoreBelow.value = Boolean(list) && list.scrollTop + list.clientHeight < list.scrollHeight - 4;
};

const scrollDown = () => {
    folderList.value.scrollBy({ top: folderList.value.clientHeight * 0.8, behavior: "smooth" });
};

watch(visibleFolders, updateHasMoreBelow, { flush: "post" });

/**
 * Open the last folder of the given path, which also makes it the destination.
 */
const openPath = async (path) => {
    const requestId = ++latestRequest;
    isLoading.value = true;
    try {
        const parentId = path.at(-1)?.id;
        const { data } = await Axios.get(MEDIA_FOLDER, { params: parentId ? { parent_id: parentId } : {} });
        if (requestId !== latestRequest) return;
        folderPath.value = path;
        folders.value = data;
        folderFilter.value = "";
    } catch (error) {
        if (requestId === latestRequest) toast.error(appI18n.global.t('failed_to_load_the_folders'));
        console.error(error);
    } finally {
        if (requestId === latestRequest) isLoading.value = false;
    }
};

const submit = () => {
    if (!canMove.value || preloader.value) return;

    preloader.value = true;
    Axios.post(MEDIAS_MOVE, { ids: props.mediaIds, folder_id: targetFolder.value.id })
        .then((response) => {
            emit("moved");
            afterSuccess(response);
        })
        .catch(({ response }) => {
            afterError(response);
            if (response?.status === 422) toast.error(response.data?.message);
        })
        .finally(() => afterFinalResponse());
};

onMounted(() => openPath([]));
</script>

<template>
    <app-modal :modal-id="modalId" :title="`Move ${mediaIds.length} file${mediaIds.length === 1 ? '' : 's'}`"
        :save-button-label="$t('move_here')" :preloader="preloader" :save-disabled="!canMove" @submit="submit" @close="closeModal">
        <template v-slot:body>
            <div class="move-files">
                <nav class="breadcrumb mb-3">
                    <button type="button" class="breadcrumb-item move-files-crumb" :disabled="!targetFolder"
                        @click="openPath([])">
                        {{ $t('all_folders') }}
                    </button>
                    <button v-for="(folder, index) in folderPath" :key="folder.id" type="button"
                        class="breadcrumb-item move-files-crumb" :disabled="index === folderPath.length - 1"
                        @click="openPath(folderPath.slice(0, index + 1))">
                        {{ folderLabel(folder) }}
                    </button>
                </nav>

                <input v-if="folders.length > 8" v-model="folderFilter" type="text" class="form-control mb-2"
                    :placeholder="$t('find_a_folder')" :aria-label="$t('find_a_folder')" autocomplete="off" />

                <div class="move-files-box">
                    <ul ref="folderList" class="move-files-list" :class="{ 'is-loading': isLoading }"
                        @scroll.passive="updateHasMoreBelow">
                        <li v-for="folder in visibleFolders" :key="folder.id">
                            <button type="button" class="move-files-folder" @click="openPath([...folderPath, folder])">
                                <Folder />
                                <span>{{ folderLabel(folder) }}</span>
                                <NavArrowRight />
                            </button>
                        </li>
                        <li v-if="!visibleFolders.length" class="move-files-empty">
                            <template v-if="isLoading">{{ $t('loading') }}...</template>
                            <template v-else-if="folderFilter.trim()">{{ $t('no_folders_found') }}</template>
                            <template v-else>{{ $t('no_more_folders_inside_this_one') }}</template>
                        </li>
                    </ul>
                    <button v-if="hasMoreBelow" type="button" class="move-files-more" :aria-label="$t('show_more_folders')"
                        :title="$t('show_more_folders')" @click="scrollDown">
                        <NavArrowDown />
                    </button>
                </div>

                <p class="move-files-target mb-0">
                    <template v-if="isCurrentFolder">{{ $t('the_files_are_already_in_this_folder') }}</template>
                    <template v-else-if="targetFolder">
                        {{ $t('move_to') }} <strong>{{ folderPath.map(folderLabel).join(" / ") }}</strong>
                    </template>
                    <template v-else>{{ $t('open_the_folder_you_want_to_move_to') }}</template>
                </p>
            </div>
        </template>
    </app-modal>
</template>

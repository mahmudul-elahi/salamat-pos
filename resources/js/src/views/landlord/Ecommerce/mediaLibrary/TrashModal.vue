<script setup>
import { computed, onMounted, ref } from "vue";
import { Page, Trash, Undo } from "@iconoir/vue";
import { useToast } from "vue-toastification";
import { useSubmitForm } from "@/composable/submit/useSubmitForm.js";
import usePermission from "@/composable/permission/usePermission.js";
import Axios from "@/services/axios/index.js";
import { MEDIAS, MEDIAS_FORCE_DELETE, MEDIAS_RESTORE } from "@/services/endpoints/Ecommerce.js";

const props = defineProps({
    modalId: String,
});
const emit = defineEmits(["restored", "close"]);
const toast = useToast();
const { canAccess } = usePermission();
const { closeModal } = useSubmitForm(props, emit, "no");

const files = ref([]);
const selectedIds = ref([]);
const currentPage = ref(1);
const lastPage = ref(1);
const isLoading = ref(false);
const isRestoring = ref(false);
const isConfirmingDelete = ref(false);

const areAllSelected = computed(() => files.value.length > 0 && selectedIds.value.length === files.value.length);

const toggleAll = () => {
    selectedIds.value = areAllSelected.value ? [] : files.value.map((file) => file.id);
};

const fetchTrash = async (page = 1) => {
    isLoading.value = true;
    try {
        const { data } = await Axios.get(MEDIAS, { params: { trashed: 1, page } });
        files.value = page === 1 ? data.data : [...files.value, ...data.data];
        currentPage.value = data.current_page;
        lastPage.value = data.last_page;
        if (page === 1) selectedIds.value = [];
    } catch (error) {
        toast.error(error?.response?.data?.message || "Failed to load the trash.");
    } finally {
        isLoading.value = false;
    }
};

const restoreSelected = async () => {
    isRestoring.value = true;
    try {
        const { data } = await Axios.post(MEDIAS_RESTORE, { ids: selectedIds.value });
        toast.success(data.message);
        emit("restored");
        await fetchTrash();
    } catch (error) {
        toast.error(error?.response?.data?.message || "Failed to restore the files.");
    } finally {
        isRestoring.value = false;
    }
};

onMounted(() => fetchTrash());
</script>

<template>
    <app-modal :modal-id="modalId" modal-size="extra-large" title="Trash" :show-footer="false" scrollable
        @close="closeModal">
        <template v-slot:body>
            <div class="media-trash">
                <p class="media-trash-note">
                    Files here still work wherever they are used. They are only removed when you delete them permanently.
                </p>

                <div v-if="files.length" class="media-toolbar justify-content-start mb-3">
                    <button class="btn media-toolbar-trash" type="button" @click="toggleAll">
                        {{ areAllSelected ? 'Clear selection' : `Select all (${files.length})` }}
                    </button>
                    <button v-if="canAccess('restore_medias')" class="btn btn-primary" type="button"
                        :disabled="!selectedIds.length || isRestoring" @click="restoreSelected">
                        <Undo />
                        Restore ({{ selectedIds.length }})
                    </button>
                    <button v-if="canAccess('force_delete_medias')" class="btn btn-primary-danger-outline" type="button"
                        :disabled="!selectedIds.length || isRestoring" @click="isConfirmingDelete = true">
                        <Trash />
                        Delete permanently ({{ selectedIds.length }})
                    </button>
                </div>

                <div class="media-trash-files">
                    <label v-for="file in files" :key="file.id" class="media-trash-file"
                        :class="{ selected: selectedIds.includes(file.id) }">
                        <input v-model="selectedIds" class="form-check-input" type="checkbox" :value="file.id" />
                        <span class="media-trash-picture">
                            <img v-if="file.mime_type?.includes('image')" :src="file.url" alt="" loading="lazy" />
                            <Page v-else />
                        </span>
                        <span class="media-trash-name">{{ file.name }}</span>
                    </label>
                </div>

                <p v-if="!files.length" class="text-muted text-center my-5">
                    {{ isLoading ? 'Loading...' : 'The trash is empty.' }}
                </p>

                <div v-if="currentPage < lastPage" class="text-center mt-3">
                    <button class="btn btn-primary-outline" type="button" :disabled="isLoading"
                        @click="fetchTrash(currentPage + 1)">
                        {{ isLoading ? 'Loading...' : 'Load More' }}
                    </button>
                </div>
            </div>

            <app-delete-modal v-if="isConfirmingDelete" modal-id="trash-delete-modal"
                :title="`Permanently delete ${selectedIds.length} file${selectedIds.length === 1 ? '' : 's'}?`"
                message="This can't be undone. Any product, slider or page that still uses them will lose the file."
                first-button-name="Delete permanently" :bulk-url="MEDIAS_FORCE_DELETE"
                :bulk-payload="{ ids: selectedIds }" call-back-emit @confirm-success="fetchTrash()"
                @cancelled="isConfirmingDelete = false" />
        </template>
        <template v-slot:footer>
            <button class="btn btn-primary-outline" type="button" @click="closeModal">{{ $t('close') }}</button>
        </template>
    </app-modal>
</template>

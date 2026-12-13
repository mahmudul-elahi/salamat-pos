<script setup>
import { computed } from "vue";
import { Folder, MoreVert, Trash } from "@iconoir/vue";
import usePermission from "@/composable/permission/usePermission.js";

// Uploads made outside any folder are stored in the root folder, so it can't be deleted.
const ROOT_FOLDER_ID = 1;

const props = defineProps({
    folder: { type: Object, required: true },
});
const emit = defineEmits(["open", "delete"]);
const { canAccess } = usePermission();

const canDelete = computed(() => props.folder.id !== ROOT_FOLDER_ID && canAccess("delete_media_folders"));

// The ⋮ menu sits inside the tile; clicking it must not open the folder.
const openFolder = (event) => {
    if (event.target.closest(".folder-dropdown")) return;
    emit("open", props.folder);
};
</script>

<template>
    <li class="folder-item flex items-center gap-2" style="cursor: pointer;" @click="openFolder">
        <div v-if="canDelete" class="dropdown folder-dropdown">
            <button class="btn folder-menu-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false"
                aria-label="Folder options">
                <MoreVert />
            </button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li>
                    <button class="dropdown-item folder-menu-delete" type="button" @click="emit('delete', folder)">
                        <Trash />
                        Delete
                    </button>
                </li>
            </ul>
        </div>
        <div class="d-flex gap-2 flex-column">
            <Folder />
            <span>{{ folder.name }}</span>
        </div>
    </li>
</template>

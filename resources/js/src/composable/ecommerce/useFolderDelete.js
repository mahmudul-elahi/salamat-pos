import { computed, ref } from "vue";
import { MEDIA_FOLDERS_DELETE } from "@/services/endpoints/Ecommerce.js";

/**
 * Confirming and applying a folder delete, shared by the media library page and popup.
 */
export const useFolderDelete = ({ mediaFolders, folderMap, selectedFolder, folderBreadcrumbs }) => {
    const folderToDelete = ref(null);

    const folderDeleteUrl = computed(() =>
        folderToDelete.value ? `${MEDIA_FOLDERS_DELETE}/${folderToDelete.value.id}` : ""
    );

    const askFolderDelete = (folder) => {
        folderToDelete.value = folder;
    };

    const cancelFolderDelete = () => {
        folderToDelete.value = null;
    };

    const removeDeletedFolder = () => {
        const { id, parent_id: parentId } = folderToDelete.value;
        const siblingsKey = parentId ?? "root";

        // A search can delete a folder above the open one; leave it before it disappears.
        if (folderBreadcrumbs.value.some((folder) => folder.id === id)) {
            selectedFolder.value = null;
        }

        mediaFolders.value = mediaFolders.value.filter((folder) => folder.id !== id);
        if (folderMap.value[siblingsKey]) {
            folderMap.value[siblingsKey] = folderMap.value[siblingsKey].filter((folder) => folder.id !== id);
        }
        delete folderMap.value[id];
    };

    return { folderToDelete, folderDeleteUrl, askFolderDelete, cancelFolderDelete, removeDeletedFolder };
};

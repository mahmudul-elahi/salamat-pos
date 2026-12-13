import { computed, ref } from "vue";
import { MEDIA_FOLDER } from "@/services/endpoints/Ecommerce.js";

/**
 * Renaming and deleting folders, shared by the media library page and popup.
 */
export const useFolderActions = ({ mediaFolders, folderMap, selectedFolder, folderBreadcrumbs }) => {
    const folderToRename = ref(null);
    const folderToDelete = ref(null);

    const askFolderRename = (folder) => {
        folderToRename.value = folder;
    };

    const cancelFolderRename = () => {
        folderToRename.value = null;
    };

    // The same folder can be held by several lists, and by the open folder's breadcrumb.
    const applyFolderName = (name) => {
        const { id } = folderToRename.value;

        [...mediaFolders.value, ...Object.values(folderMap.value).flat(), selectedFolder.value]
            .filter((folder) => folder?.id === id)
            .forEach((folder) => {
                folder.name = name;
            });
    };

    const folderDeleteUrl = computed(() =>
        folderToDelete.value ? `${MEDIA_FOLDER}/${folderToDelete.value.id}` : ""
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

    return {
        folderToRename,
        askFolderRename,
        cancelFolderRename,
        applyFolderName,
        folderToDelete,
        folderDeleteUrl,
        askFolderDelete,
        cancelFolderDelete,
        removeDeletedFolder,
    };
};

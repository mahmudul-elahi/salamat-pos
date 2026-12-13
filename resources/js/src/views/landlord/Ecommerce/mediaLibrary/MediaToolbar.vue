<script setup>
import { computed } from "vue";
import { CloudUpload, FolderPlus, Trash, VideoCamera } from "@iconoir/vue";
import usePermission from "@/composable/permission/usePermission.js";

defineProps({
    filesCount: { type: Number, default: 0 },
    allowVideo: { type: Boolean, default: false },
});
const emit = defineEmits(["open-trash", "delete-all", "create-folder", "upload", "upload-video"]);
const { canAccess } = usePermission();

const canUseTrash = computed(() => canAccess("restore_medias") || canAccess("force_delete_medias"));
</script>

<template>
    <div class="media-toolbar">
        <button v-if="canUseTrash" class="btn media-toolbar-trash" type="button" @click="emit('open-trash')">
            <Trash />
            Trash
        </button>
        <button v-if="canAccess('bulk_delete_medias')" class="btn btn-primary-danger-outline" type="button"
            :disabled="filesCount === 0" @click="emit('delete-all')">
            <Trash />
            Delete All ({{ filesCount }})
        </button>
        <button v-if="canAccess('create_media_folders')" class="btn btn-primary-outline" type="button"
            @click="emit('create-folder')">
            <FolderPlus />
            {{ $t('create_folder') }}
        </button>
        <template v-if="allowVideo && canAccess('upload_medias_video')">
            <button class="btn btn-primary-outline" type="button" @click="$refs.videoInput.click()">
                <VideoCamera />
                Upload Video
            </button>
            <input ref="videoInput" type="file" class="d-none" accept="video/*" @change="emit('upload-video', $event)" />
        </template>
        <template v-if="canAccess('update_medias')">
            <button class="btn btn-primary" type="button" @click="$refs.fileInput.click()">
                <CloudUpload />
                Upload Files
            </button>
            <input ref="fileInput" type="file" class="d-none" multiple @change="emit('upload', $event)" />
        </template>
    </div>
</template>

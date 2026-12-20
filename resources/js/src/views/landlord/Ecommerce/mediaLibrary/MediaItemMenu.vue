<script setup>
import { Copy, Eye, FolderPlus, MoreVert, Text, Trash } from "@iconoir/vue";
import usePermission from "@/composable/permission/usePermission.js";

defineProps({
    media: { type: Object, required: true },
});
const emit = defineEmits(["view", "alt-text", "copy-url", "move", "delete"]);
const { canAccess } = usePermission();
</script>

<template>
    <div class="dropdown image-dropdown">
        <button class="btn media-menu-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false"
            :aria-label="$t('file_options')">
            <MoreVert />
        </button>
        <ul class="dropdown-menu dropdown-menu-end">
            <li v-if="canAccess('view_medias')">
                <button class="dropdown-item media-menu-item" type="button" @click="emit('view', media)">
                    <Eye />
                    {{ $t('view') }}
                </button>
            </li>
            <li v-if="canAccess('create_media_alt_text')">
                <button class="dropdown-item media-menu-item" type="button" @click="emit('alt-text', media)">
                    <Text />
                    {{ $t('alt_text_2') }}
                </button>
            </li>
            <li>
                <button class="dropdown-item media-menu-item" type="button" @click="emit('copy-url', media.url)">
                    <Copy />
                    {{ $t('copy_url') }}
                </button>
            </li>
            <li v-if="canAccess('move_medias')">
                <button class="dropdown-item media-menu-item" type="button" @click="emit('move', media.id)">
                    <FolderPlus />
                    {{ $t('move') }}
                </button>
            </li>
            <li v-if="canAccess('delete_medias')">
                <button class="dropdown-item media-menu-item media-menu-danger" type="button"
                    @click="emit('delete', media.id)">
                    <Trash />
                    {{ $t('delete') }}
                </button>
            </li>
        </ul>
    </div>
</template>

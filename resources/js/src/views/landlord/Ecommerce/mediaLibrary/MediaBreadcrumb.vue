<script setup>
import { Folder, MediaImageList, NavArrowLeft, NavArrowRight } from "@iconoir/vue";

defineProps({
    // The open folder and the folders above it, from the top down. Empty on All Media.
    folders: { type: Array, default: () => [] },
});
const emit = defineEmits(["back", "open-root", "open"]);
</script>

<template>
    <div class="media-breadcrumb">
        <button v-if="folders.length" class="btn btn-secondary" type="button" @click="emit('back')">
            <NavArrowLeft />
            {{ $t('back_2') }}
        </button>
        <nav :aria-label="$t('folder_path')">
            <ol>
                <li>
                    <button type="button" class="media-crumb" :disabled="!folders.length"
                        :aria-current="folders.length ? null : 'page'" @click="emit('open-root')">
                        <MediaImageList />
                        <span>{{ $t('all_media') }}</span>
                    </button>
                </li>
                <li v-for="(folder, index) in folders" :key="folder.id">
                    <NavArrowRight class="media-crumb-separator" />
                    <button type="button" class="media-crumb" :disabled="index === folders.length - 1"
                        :aria-current="index === folders.length - 1 ? 'page' : null" :title="folder.name"
                        @click="emit('open', folder)">
                        <Folder />
                        <span>{{ folder.name }}</span>
                    </button>
                </li>
            </ol>
        </nav>
    </div>
</template>

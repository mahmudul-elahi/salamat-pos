<script setup>
import { ref } from "vue";
import Attachment from "@/views/global/input/uploader/Attachment.vue";
import MediaModal from "@/views/landlord/pos/mediaModal/MediaModal.vue";
import TiptapEditor from "@/views/global/input/types/TiptapEditor.vue";
import BorderControls from "./BorderControls.vue";
import MarginPaddingControls from "./MarginPaddingControls.vue";
import { BLOCK_TYPES } from "./blocks.js";

const props = defineProps({
    node: { type: Object, required: true },
})
const emit = defineEmits(['delete'])

const mediaModalActive = ref(false);
const activeImageField = ref('url');
const openMediaLibrary = (field = 'url') => {
    activeImageField.value = field;
    mediaModalActive.value = true;
}
const handleMediaSelected = (url) => {
    props.node.props[activeImageField.value] = url
    mediaModalActive.value = false
}
</script>

<template>
    <div class="inspector">
        <div class="inspector__header">
            <h6 class="mb-0">{{ BLOCK_TYPES[node.type].label }} settings</h6>
            <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" id="block-active" v-model="node.is_active" />
                <label class="form-check-label" for="block-active">{{ $t('visible') }}</label>
            </div>
        </div>

        <template v-if="node.type === 'tab'">
            <div class="mb-3">
                <label class="form-label">{{ $t('tab_label') }}</label>
                <input type="text" class="form-control" v-model="node.props.label" />
            </div>
        </template>

        <template v-else-if="node.type === 'tabs'">
            <p class="text-muted mb-0">{{ $t('add_tabs_below_then_select_a_tab_to_edit_its_label_and_conte') }}</p>
        </template>

        <template v-else-if="node.type === 'section'">
            <div class="mb-3">
                <label class="form-label">{{ $t('background_color') }}</label>
                <input type="color" class="form-control form-control-color" v-model="node.props.background_color" />
            </div>
            <div class="mb-3">
                <label class="form-label">{{ $t('padding') }}</label>
                <select class="form-select" v-model="node.props.padding">
                    <option value="sm">{{ $t('small') }}</option>
                    <option value="md">{{ $t('medium') }}</option>
                    <option value="lg">{{ $t('large') }}</option>
                </select>
            </div>
        </template>

        <template v-else-if="node.type === 'heading'">
            <div class="mb-3">
                <label class="form-label">{{ $t('text') }}</label>
                <input type="text" class="form-control" v-model="node.props.text" />
            </div>
            <div class="mb-3">
                <label class="form-label">{{ $t('level') }}</label>
                <select class="form-select" v-model="node.props.level">
                    <option value="h1">H1</option>
                    <option value="h2">H2</option>
                    <option value="h3">H3</option>
                    <option value="h4">H4</option>
                </select>
            </div>
            <div class="mb-3">
                <label class="form-label">{{ $t('align') }}</label>
                <select class="form-select" v-model="node.props.align">
                    <option value="left">{{ $t('left') }}</option>
                    <option value="center">{{ $t('center') }}</option>
                    <option value="right">{{ $t('right') }}</option>
                </select>
            </div>
            <div class="mb-3">
                <label class="form-label">Color (blank = default)</label>
                <div class="d-flex gap-2">
                    <input type="color" class="form-control form-control-color"
                           :value="node.props.color || '#000000'" @input="node.props.color = $event.target.value" />
                    <button type="button" class="btn btn-sm btn-outline-secondary" @click="node.props.color = ''">{{ $t('clear') }}</button>
                </div>
            </div>
            <div class="mb-3">
                <label class="form-label">Font size (px, blank = default)</label>
                <input type="number" min="8" class="form-control" v-model="node.props.font_size" placeholder="e.g. 32" />
            </div>
            <div class="form-check form-switch mb-2">
                <input class="form-check-input" type="checkbox" id="heading-accent" v-model="node.props.accent_underline" />
                <label class="form-check-label" for="heading-accent">{{ $t('show_accent_underline') }}</label>
            </div>
            <div v-if="node.props.accent_underline" class="d-flex gap-2 mb-3">
                <div>
                    <label class="form-label small mb-1">{{ $t('color') }}</label>
                    <input type="color" class="form-control form-control-color" v-model="node.props.accent_color" />
                </div>
                <div class="flex-grow-1">
                    <label class="form-label small mb-1">{{ $t('width_px') }}</label>
                    <input type="number" min="10" class="form-control" v-model="node.props.accent_width" />
                </div>
            </div>
        </template>

        <template v-else-if="node.type === 'paragraph'">
            <div class="mb-3">
                <label class="form-label">{{ $t('text') }}</label>
                <TiptapEditor v-model="node.props.text" />
                <small class="text-muted">{{ $t('select_text_to_bold_it_color_it_turn_it_into_a_link_etc') }}</small>
            </div>
            <div class="mb-3">
                <label class="form-label">{{ $t('tag') }}</label>
                <select class="form-select" v-model="node.props.tag">
                    <option value="p">Paragraph (&lt;p&gt;, block)</option>
                    <option value="span">Span (&lt;span&gt;, inline)</option>
                </select>
            </div>
            <div class="mb-3">
                <label class="form-label">Color (blank = default)</label>
                <div class="d-flex gap-2">
                    <input type="color" class="form-control form-control-color"
                           :value="node.props.color || '#000000'" @input="node.props.color = $event.target.value" />
                    <button type="button" class="btn btn-sm btn-outline-secondary" @click="node.props.color = ''">{{ $t('clear') }}</button>
                </div>
            </div>
            <div class="mb-3">
                <label class="form-label">Font size (px, blank = default)</label>
                <input type="number" min="8" class="form-control" v-model="node.props.font_size" placeholder="e.g. 16" />
            </div>
            <div class="mb-3">
                <label class="form-label">{{ $t('align') }}</label>
                <select class="form-select" v-model="node.props.align">
                    <option value="left">{{ $t('left') }}</option>
                    <option value="center">{{ $t('center') }}</option>
                    <option value="right">{{ $t('right') }}</option>
                </select>
            </div>
        </template>

        <template v-else-if="node.type === 'image'">
            <div class="mb-3">
                <Attachment :label="$t('image')" id="block-image" v-model="node.props.url" :show-input="false"
                            @click="openMediaLibrary" />
            </div>
            <div class="mb-3">
                <label class="form-label">{{ $t('alt_text_2') }}</label>
                <input type="text" class="form-control" v-model="node.props.alt" />
            </div>
        </template>

        <template v-else-if="node.type === 'button'">
            <div class="mb-3">
                <label class="form-label">{{ $t('label') }}</label>
                <input type="text" class="form-control" v-model="node.props.label" />
            </div>
            <div class="mb-3">
                <label class="form-label">{{ $t('link_url') }}</label>
                <input type="text" class="form-control" v-model="node.props.url" />
            </div>
            <div class="mb-3">
                <label class="form-label">{{ $t('style') }}</label>
                <select class="form-select" v-model="node.props.style">
                    <option value="primary">{{ $t('primary') }}</option>
                    <option value="outline">{{ $t('outline') }}</option>
                </select>
            </div>
        </template>

        <template v-else-if="node.type === 'profile_card'">
            <div class="mb-3">
                <Attachment :label="$t('photo')" id="block-profile-image" v-model="node.props.image_url" :show-input="false"
                            @click="openMediaLibrary('image_url')" />
            </div>
            <div class="mb-3">
                <label class="form-label">{{ $t('name') }}</label>
                <input type="text" class="form-control" v-model="node.props.name" />
            </div>
            <div class="mb-3">
                <label class="form-label">{{ $t('title') }}</label>
                <input type="text" class="form-control" v-model="node.props.title" />
            </div>
        </template>

        <template v-else-if="node.type === 'feature_item'">
            <div class="mb-3">
                <label class="form-label">{{ $t('title') }}</label>
                <input type="text" class="form-control" v-model="node.props.title" />
            </div>
            <div class="mb-3">
                <label class="form-label">{{ $t('text') }}</label>
                <textarea class="form-control" rows="3" v-model="node.props.text"></textarea>
            </div>
            <div class="mb-3">
                <label class="form-label">{{ $t('bullet_color') }}</label>
                <input type="color" class="form-control form-control-color" v-model="node.props.bullet_color" />
            </div>
        </template>

        <template v-else-if="node.type === 'divider'">
            <p class="text-muted mb-0">{{ $t('a_plain_horizontal_divider_line_no_settings') }}</p>
        </template>

        <template v-else-if="node.type === 'cards'">
            <div class="mb-3">
                <label class="form-label">{{ $t('minimum_card_width_px') }}</label>
                <input type="number" min="120" step="10" class="form-control" v-model="node.props.min_width" />
                <small class="text-muted">{{ $t('cards_wrap_to_a_new_row_automatically_once_they_can_t_fit_at') }}</small>
            </div>
        </template>

        <template v-else-if="node.type === 'card'">
            <div class="mb-3">
                <label class="form-label">{{ $t('background_color') }}</label>
                <input type="color" class="form-control form-control-color" v-model="node.props.background_color" />
            </div>
        </template>

        <template v-else-if="node.type === 'row'">
            <p class="text-muted mb-0">{{ $t('add_columns_below_then_select_a_column_to_set_its_width_and') }}</p>
        </template>

        <template v-else-if="node.type === 'column'">
            <div class="mb-3">
                <label class="form-label">Width % (blank = equal share)</label>
                <input type="number" min="1" max="100" class="form-control" v-model="node.props.width" placeholder="e.g. 50" />
            </div>
        </template>

        <template v-else-if="node.type === 'timeline'">
            <p class="text-muted mb-0">{{ $t('add_timeline_items_below_each_renders_as_a_dot_on_the_timeli') }}</p>
        </template>

        <template v-else-if="node.type === 'timeline_item'">
            <p class="text-muted mb-0">{{ $t('add_a_heading_and_or_paragraph_below_for_this_milestone_s_co') }}</p>
        </template>

        <hr class="my-3" />
        <MarginPaddingControls :node="node" />
        <BorderControls :node="node" />

        <button type="button" class="btn btn-sm btn-outline-danger w-100 mt-2" @click="emit('delete', node)">
            {{ $t('delete_block') }}
        </button>

        <media-modal v-if="mediaModalActive" modal-id="block-media-modal" @selected="handleMediaSelected"
                     @close="mediaModalActive = false" />
    </div>
</template>

<style scoped lang="scss">
.inspector {
    &__header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 16px;
    }
}
</style>

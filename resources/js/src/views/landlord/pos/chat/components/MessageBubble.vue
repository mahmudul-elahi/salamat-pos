<script setup>
import {computed, ref} from "vue";
import {useToast} from "vue-toastification";
import {Check, Clock, DoubleCheck, OpenNewWindow, Page, Reply, WarningCircle} from "@iconoir/vue";
import {useChatStore} from "@/stores/chat/chat.js";
import {useTimezone} from "@/utils/useTimezone.js";
import {customerName, messagePreview, typeLabel} from "../support/messages.js";

const props = defineProps({
    message: {type: Object, required: true},
    conversation: {type: Object, required: true},
});
defineEmits(["show-quoted"]);

const STATUS_ICONS = {
    queued: {icon: Clock, label: "Sending"},
    sent: {icon: Check, label: "Sent"},
    delivered: {icon: DoubleCheck, label: "Delivered"},
    read: {icon: DoubleCheck, label: "Read"},
};
const MEDIA_TAGS = {image: "img", sticker: "img", ephemeral: "img", video: "video", audio: "audio"};

const toast = useToast();
const store = useChatStore();
const {formatTime} = useTimezone();

const isRetrying = ref(false);
const isMediaBroken = ref(false);

const isOurs = computed(() => props.message.direction === "outbound");
const isDeleted = computed(() => props.message.type === "deleted");
const status = computed(() => (isOurs.value ? STATUS_ICONS[props.message.status] : null));
const mediaTag = computed(() => (props.message.media_url && !isMediaBroken.value ? MEDIA_TAGS[props.message.type] : null));
// Anything that can't be shown as a picture, a player or text gets a line that says what it is.
const showsLabel = computed(() => !mediaTag.value && (props.message.type !== "text" || !props.message.body));
const canQuote = computed(() => !isDeleted.value && !["queued", "failed"].includes(props.message.status));

const quoteAuthor = computed(() =>
    props.message.reply_to?.direction === "outbound" ? "You" : customerName(props.conversation)
);

async function retry() {
    isRetrying.value = true;
    try {
        await store.retryMessage(props.message.id);
    } catch (error) {
        toast.error(error?.response?.data?.message || "The message could not be sent again.");
    } finally {
        isRetrying.value = false;
    }
}
</script>

<template>
    <div class="message-row" :class="{ours: isOurs}">
        <div class="message-bubble">
            <button v-if="message.reply_to" type="button" class="message-quote" @click="$emit('show-quoted', message.reply_to.id)">
                <strong>{{ quoteAuthor }}</strong>
                <span>{{ messagePreview(message.reply_to) }}</span>
            </button>

            <a v-if="mediaTag === 'img'" :href="message.media_url" target="_blank" rel="noopener">
                <img :src="message.media_url" :alt="typeLabel(message)" class="message-media" @error="isMediaBroken = true" />
            </a>
            <component
                :is="mediaTag"
                v-else-if="mediaTag"
                :src="message.media_url"
                controls
                preload="metadata"
                class="message-media"
                @error="isMediaBroken = true"
            />

            <div v-if="showsLabel" class="message-label">
                <Page v-if="message.type === 'document'" width="18" height="18" />
                <span>{{ typeLabel(message) }}<template v-if="message.template_name">: {{ message.template_name }}</template></span>
                <span v-if="isMediaBroken">is no longer available</span>
                <a v-else-if="message.media_url" :href="message.media_url" target="_blank" rel="noopener">
                    Open <OpenNewWindow width="14" height="14" />
                </a>
            </div>

            <div v-if="message.body && !isDeleted" class="message-text">{{ message.body }}</div>

            <div class="message-meta">
                <span v-if="isOurs && message.sender">{{ message.sender.name }}</span>
                <time :datetime="message.created_at">{{ formatTime(message.created_at) }}</time>
                <component
                    :is="status.icon"
                    v-if="status"
                    width="15"
                    height="15"
                    class="message-status"
                    :class="message.status"
                    role="img"
                    :aria-label="status.label"
                />
            </div>
        </div>

        <button v-if="canQuote" type="button" class="quote-button" title="Reply to this message" @click="store.replyingTo = message">
            <Reply width="17" height="17" />
            <span class="visually-hidden">Reply to this message</span>
        </button>

        <div v-if="message.status === 'failed'" class="message-failed">
            <WarningCircle width="16" height="16" class="flex-shrink-0" />
            <span>Not sent. {{ message.error_message }}</span>
            <button type="button" :disabled="isRetrying" @click="retry">Try again</button>
        </div>
    </div>
</template>

<style scoped lang="scss">
.message-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 4px 8px;
    border-radius: 12px;

    &.ours {
        flex-direction: row-reverse;
    }
}

.message-bubble {
    max-width: min(72%, 560px);
    padding: 8px 12px;
    border-radius: 4px 14px 14px 14px;
    background: var(--white);
    box-shadow: 0 1px 2px rgba(0, 0, 0, 0.08);
    font-size: 14px;
    line-height: 1.45;

    .ours & {
        border-radius: 14px 4px 14px 14px;
        background: var(--primary);
        color: #fff;
    }
}

.message-text {
    overflow-wrap: anywhere;
    white-space: pre-wrap;
}

.message-media {
    display: block;
    max-width: 100%;
    max-height: 280px;
    margin-bottom: 4px;
    border-radius: 8px;
}

audio.message-media {
    width: 260px;
}

.message-label {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
    font-style: italic;

    a {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        color: inherit;
        font-style: normal;
        font-weight: 600;
        text-decoration: underline;
    }
}

.message-quote {
    display: grid;
    width: 100%;
    margin-bottom: 6px;
    padding: 6px 10px;
    border: 0;
    border-left: 3px solid var(--primary);
    border-radius: 6px;
    background: rgba(128, 128, 128, 0.14);
    color: inherit;
    font-size: 12px;
    text-align: left;

    .ours & {
        border-left-color: #fff;
        background: rgba(0, 0, 0, 0.16);
    }

    span {
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
}

.message-meta {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 6px;
    margin-top: 2px;
    font-size: 11px;
}

.message-status.read {
    color: #8fe3ff;
}

.quote-button {
    display: grid;
    place-items: center;
    width: 32px;
    height: 32px;
    padding: 0;
    border: 0;
    border-radius: 50%;
    background: var(--white);
    color: var(--font-color);
    opacity: 0;

    .message-row:hover &,
    &:focus-visible {
        opacity: 1;
    }

    // Touch screens can't hover.
    @media (hover: none) {
        opacity: 1;
    }
}

.message-failed {
    display: flex;
    flex-basis: 100%;
    align-items: center;
    justify-content: flex-end;
    gap: 6px;
    color: #dc3545;
    font-size: 12px;

    button {
        flex-shrink: 0;
        padding: 3px 10px;
        border: 0;
        border-radius: 6px;
        background: #c02636;
        color: #fff;
    }
}
</style>

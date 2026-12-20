<script setup>
import {computed, nextTick, onMounted, ref, useTemplateRef, watch} from "vue";
import {useToast} from "vue-toastification";
import {Attachment, Clock, Microphone, Reply, SendDiagonal, Trash, Xmark} from "@iconoir/vue";
import {useChatStore} from "@/stores/chat/chat.js";
import {useProfileStore} from "@/stores/profile/profile.js";
import {useVoiceRecorder} from "@/composable/chat/useVoiceRecorder.js";
import usePermission from "@/composable/permission/usePermission.js";
import {channelFor} from "../support/channels.js";
import {customerName, messagePreview} from "../support/messages.js";
import EmojiPicker from "./EmojiPicker.vue";
import TemplatePickerModal from "./TemplatePickerModal.vue";

const props = defineProps({
    conversation: {type: Object, required: true},
});

const DAY_IN_MS = 24 * 60 * 60 * 1000;
const MAX_FILE_MB = {image: 5, video: 16, audio: 16, document: 100};

const toast = useToast();
const store = useChatStore();
const profileStore = useProfileStore();
const {canAccess, isSupperAdmin} = usePermission();
const recorder = useVoiceRecorder();

const textarea = useTemplateRef("textarea");
const fileInput = useTemplateRef("fileInput");
const text = ref(store.drafts[props.conversation.id] ?? "");
const file = ref(null);
const isSending = ref(false);
const showTemplateModal = ref(false);

const channel = computed(() => channelFor(props.conversation.channel));
const isWhatsApp = computed(() => props.conversation.channel === "whatsapp");
const isUnassigned = computed(() => !props.conversation.assigned_agent_id);
const canSend = computed(() => Boolean(text.value.trim() || file.value) && !isSending.value);

const isWindowOpen = computed(() => {
    const last = props.conversation.last_customer_message_at;
    return Boolean(last) && Date.now() - new Date(last).getTime() < DAY_IN_MS;
});

/** Why this agent can't answer here, or null when they can. */
const blockedReason = computed(() => {
    if (!canAccess("create_chat_messages")) return "You don't have permission to answer customers.";
    if (isSupperAdmin() || props.conversation.assigned_agent_id === profileStore.profileData?.id) return null;
    if (!isUnassigned.value) {
        return `${props.conversation.assigned_agent?.name ?? "Another agent"} is answering this conversation.`;
    }
    return canAccess("claim_chat_conversations") ? null : "An admin needs to assign this conversation to you first.";
});

function resize() {
    const element = textarea.value;
    if (!element) return;
    element.style.height = "auto";
    element.style.height = `${Math.min(element.scrollHeight, 140)}px`;
}

watch(text, (value) => {
    store.drafts[props.conversation.id] = value;
    nextTick(resize);
});
watch(() => store.replyingTo, (message) => message && textarea.value?.focus());
onMounted(() => {
    resize();
    textarea.value?.focus({preventScroll: true});
});

function insertEmoji(emoji) {
    const {selectionStart, selectionEnd} = textarea.value;
    text.value = text.value.slice(0, selectionStart) + emoji + text.value.slice(selectionEnd);
    nextTick(() => {
        textarea.value.focus();
        textarea.value.setSelectionRange(selectionStart + emoji.length, selectionStart + emoji.length);
    });
}

function chooseFile(chosen) {
    if (!chosen) return;

    const kind = chosen.type.split("/")[0];
    const limit = MAX_FILE_MB[kind] ?? MAX_FILE_MB.document;
    if (chosen.size > limit * 1024 * 1024) {
        toast.error(`This file is too big. The limit is ${limit} MB.`);
        return;
    }
    file.value = chosen;
}

function onFileInput(event) {
    chooseFile(event.target.files[0]);
    event.target.value = "";
}

function onPaste(event) {
    const pasted = event.clipboardData.files[0];
    if (!pasted) return;
    event.preventDefault();
    chooseFile(pasted);
}

async function send() {
    if (!canSend.value) return;

    const id = props.conversation.id;
    isSending.value = true;
    try {
        const quotedId = store.replyingTo?.id ?? null;
        if (file.value) {
            await store.sendAttachment(id, file.value, quotedId);
            file.value = null;
            store.replyingTo = null;
        }
        if (text.value.trim()) {
            await store.sendMessage(id, {type: "text", body: text.value.trim(), reply_to_message_id: store.replyingTo?.id ?? null});
            text.value = "";
            store.replyingTo = null;
        }
    } catch (error) {
        toast.error(error?.response?.data?.message || "The message could not be sent.");
    } finally {
        isSending.value = false;
        nextTick(() => textarea.value?.focus());
    }
}

async function startRecording() {
    try {
        await recorder.start();
    } catch {
        toast.error("The microphone can't be used. Please allow it in the browser.");
    }
}

async function sendRecording() {
    file.value = await recorder.stop();
    await send();
}
</script>

<template>
    <footer class="composer">
        <p v-if="blockedReason" class="composer-notice">{{ blockedReason }}</p>

        <div v-else-if="!isWindowOpen" class="composer-notice">
            <Clock width="18" height="18" class="flex-shrink-0" />
            <span v-if="isWhatsApp">{{ $t('more_than_24_hours_since_the_last_message_whatsapp_now_only') }}</span>
            <span v-else>
                More than 24 hours since the last message. You can reply on {{ channel.label }} once the customer writes again.
            </span>
            <button v-if="isWhatsApp" type="button" class="btn btn-primary" @click="showTemplateModal = true">{{ $t('send_a_template') }}</button>
        </div>

        <template v-else>
            <div v-if="store.replyingTo" class="composer-context">
                <Reply width="18" height="18" class="flex-shrink-0" />
                <div class="context-text">
                    <strong>Reply to {{ store.replyingTo.direction === "outbound" ? "your message" : customerName(conversation) }}</strong>
                    <span>{{ messagePreview(store.replyingTo) }}</span>
                </div>
                <button type="button" class="icon-button" :aria-label="$t('don_t_reply_to_this_message')" @click="store.replyingTo = null">
                    <Xmark width="18" height="18" />
                </button>
            </div>

            <div v-if="file && !recorder.isRecording.value" class="composer-context">
                <Attachment width="18" height="18" class="flex-shrink-0" />
                <div class="context-text">
                    <strong>{{ file.name }}</strong>
                    <span>{{ (file.size / 1024 / 1024).toFixed(1) }} MB</span>
                </div>
                <button type="button" class="icon-button" :aria-label="$t('remove_the_file')" :disabled="isSending" @click="file = null">
                    <Xmark width="18" height="18" />
                </button>
            </div>

            <div v-if="recorder.isRecording.value" class="composer-row">
                <span class="recording-dot"></span>
                <span class="flex-grow-1">Recording {{ recorder.duration.value }}</span>
                <button type="button" class="icon-button" :aria-label="$t('delete_the_recording')" @click="recorder.cancel">
                    <Trash width="20" height="20" />
                </button>
                <button type="button" class="send-button" :aria-label="$t('send_the_recording')" @click="sendRecording">
                    <SendDiagonal width="19" height="19" />
                </button>
            </div>

            <form v-else class="composer-row" @submit.prevent="send">
                <EmojiPicker @select="insertEmoji" />
                <button type="button" class="icon-button" :title="$t('attach_a_file')" :aria-label="$t('attach_a_file')" :disabled="isSending" @click="fileInput.click()">
                    <Attachment width="20" height="20" />
                </button>
                <input ref="fileInput" type="file" class="d-none" @change="onFileInput" />
                <textarea
                    ref="textarea"
                    v-model="text"
                    rows="1"
                    :maxlength="channel.maxLength"
                    :placeholder="$t('write_a_reply')"
                    :aria-label="`Reply on ${channel.label}`"
                    @keydown.enter.exact="!$event.isComposing && ($event.preventDefault(), send())"
                    @keydown.esc="store.replyingTo = null"
                    @paste="onPaste"
                ></textarea>
                <button
                    v-if="!text.trim() && !file"
                    type="button"
                    class="icon-button"
                    :title="$t('record_a_voice_message')"
                    :aria-label="$t('record_a_voice_message')"
                    @click="startRecording"
                >
                    <Microphone width="20" height="20" />
                </button>
                <button type="submit" class="send-button" :aria-label="$t('send')" :disabled="!canSend">
                    <span v-if="isSending" class="spinner-border spinner-border-sm" aria-hidden="true"></span>
                    <SendDiagonal v-else width="19" height="19" />
                </button>
            </form>

            <p v-if="isUnassigned && !isSupperAdmin()" class="composer-hint">{{ $t('your_reply_assigns_this_conversation_to_you') }}</p>
        </template>

        <TemplatePickerModal
            v-if="showTemplateModal"
            modal-id="chat-template-picker-modal"
            :conversation-id="conversation.id"
            @close="showTemplateModal = false"
        />
    </footer>
</template>

<style scoped lang="scss">
.composer {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 8px;
    padding: 12px max(16px, (100% - 960px) / 2);
    border-top: 1px solid var(--border-color);
}

.composer-row {
    display: flex;
    align-items: flex-end;
    gap: 6px;

    textarea {
        flex: 1;
        min-width: 0;
        padding: 9px 16px;
        border: 1px solid transparent;
        border-radius: 20px;
        outline: 0;
        background: var(--dashboard-bg);
        color: var(--font-color);
        font-size: 14px;
        line-height: 20px;
        resize: none;

        &:focus {
            border-color: var(--primary);
        }
    }
}

.composer-notice {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 40px;
    margin: 0;
    font-size: 13.5px;
}

.composer-hint {
    margin: 0;
    font-size: 12px;
}

.composer-context {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 8px 8px 8px 12px;
    border-left: 3px solid var(--primary);
    border-radius: 6px;
    background: var(--dashboard-bg);
}

.context-text {
    display: grid;
    flex: 1;
    min-width: 0;
    font-size: 13px;

    strong,
    span {
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
}

.icon-button,
.send-button {
    display: grid;
    flex-shrink: 0;
    place-items: center;
    width: 40px;
    height: 40px;
    padding: 0;
    border: 0;
    border-radius: 50%;
    background: transparent;
    color: var(--font-color);
}

.icon-button:hover {
    background: var(--dashboard-bg);
}

.send-button {
    background: var(--primary);
    color: #fff;

    &:disabled {
        opacity: 0.5;
    }
}

.recording-dot {
    align-self: center;
    width: 10px;
    height: 10px;
    border-radius: 50%;
    background: #c02636;
}
</style>

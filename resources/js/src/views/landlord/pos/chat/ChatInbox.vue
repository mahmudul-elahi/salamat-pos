<script setup>
import {computed, onBeforeUnmount, onMounted, ref} from "vue";
import {useChatStore} from "@/stores/chat/chat.js";
import {useChatRealtime} from "@/composable/chat/useChatRealtime.js";
import ConnectionNotice from "./components/ConnectionNotice.vue";
import ConversationList from "./components/ConversationList.vue";
import ChatPanel from "./components/ChatPanel.vue";
import ContactInfoPanel from "./components/ContactInfoPanel.vue";

const store = useChatStore();
useChatRealtime();

const channel = ref(null);
const showInfoPanel = ref(false);
const conversation = computed(() => store.activeConversation);

onMounted(() => store.fetchChannels().catch(console.error));
onBeforeUnmount(store.closeConversation);
</script>

<template>
    <div class="content-wrapper chat-page">
        <div class="chat-shell" :class="{'has-conversation': conversation}">
            <ConnectionNotice :channels="store.channels" :selected="channel" />

            <div class="chat-columns">
                <ConversationList v-model:channel="channel" />
                <ChatPanel
                    :conversation="conversation"
                    :show-info-panel="showInfoPanel"
                    @toggle-info="showInfoPanel = !showInfoPanel"
                />
                <ContactInfoPanel
                    v-if="showInfoPanel && conversation"
                    :key="conversation.id"
                    :conversation="conversation"
                    @close="showInfoPanel = false"
                />
            </div>
        </div>
    </div>
</template>

<style scoped lang="scss">
// Fills the window (the padding on top makes room for the navbar), so the reply box is always in sight.
.chat-page {
    height: 100dvh;
    min-height: 560px;
}

.chat-shell {
    display: flex;
    flex-direction: column;
    height: 100%;
    overflow: hidden;
    border-radius: 14px;
    background: var(--white);
    box-shadow: 0 2px 14px rgba(15, 23, 42, 0.08);
}

.chat-columns {
    position: relative;
    display: flex;
    flex: 1;
    min-height: 0;
}

// A phone shows either the list or the conversation.
@media (max-width: 991.98px) {
    .has-conversation :deep(.conversation-list),
    .chat-shell:not(.has-conversation) :deep(.chat-panel) {
        display: none;
    }
}
</style>

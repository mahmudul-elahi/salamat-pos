<script setup>
import {computed, onBeforeUnmount, onMounted, ref} from "vue";
import {useChatStore} from "@/stores/chat/chat.js";
import {useChatRealtime} from "@/composable/chat/useChatRealtime.js";
import ChannelRail from "./components/ChannelRail.vue";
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
        <app-breadcrumb page-title="Chat" />

        <ConnectionNotice :channels="store.channels" :selected="channel" />

        <div class="chat-shell" :class="{'has-conversation': conversation}">
            <ChannelRail v-model="channel" :channels="store.channels" />
            <ConversationList :channel="channel" />
            <ChatPanel
                :conversation="conversation"
                :show-info-panel="showInfoPanel"
                @toggle-info="showInfoPanel = !showInfoPanel"
            />
            <ContactInfoPanel v-if="showInfoPanel && conversation" :conversation="conversation" @close="showInfoPanel = false" />
        </div>
    </div>
</template>

<style scoped lang="scss">
// Fills the window (the padding on top makes room for the navbar), so the reply box is always in sight.
.chat-page {
    display: flex;
    flex-direction: column;
    height: 100dvh;
    min-height: 560px;
}

.chat-shell {
    position: relative;
    display: flex;
    flex: 1;
    min-height: 0;
    overflow: hidden;
    border: 1px solid var(--border-color);
    border-radius: 12px;
    background: var(--white);
}

// A phone shows either the list or the conversation.
@media (max-width: 991.98px) {
    .chat-shell {
        flex-direction: column;

        &.has-conversation :deep(.channel-rail),
        &.has-conversation :deep(.conversation-list),
        &:not(.has-conversation) :deep(.chat-panel) {
            display: none;
        }
    }
}
</style>

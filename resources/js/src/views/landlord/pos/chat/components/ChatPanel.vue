<script setup>
import {ChatBubbleEmpty} from "@iconoir/vue";
import ChatHeader from "./ChatHeader.vue";
import MessageThread from "./MessageThread.vue";
import MessageComposer from "./MessageComposer.vue";

defineProps({
    conversation: {type: Object, default: null},
    showInfoPanel: {type: Boolean, default: false},
});
defineEmits(["toggle-info"]);
</script>

<template>
    <section class="chat-panel" :aria-label="$t('conversation')">
        <div v-if="!conversation" class="chat-welcome">
            <ChatBubbleEmpty width="52" height="52" />
            <h5>{{ $t('choose_a_conversation') }}</h5>
            <p>{{ $t('read_what_the_customer_wrote_and_answer_from_here') }}</p>
        </div>
        <template v-else>
            <ChatHeader :conversation="conversation" :show-info-panel="showInfoPanel" @toggle-info="$emit('toggle-info')" />
            <MessageThread :key="conversation.id" :conversation="conversation" />
            <MessageComposer :key="conversation.id" :conversation="conversation" />
        </template>
    </section>
</template>

<style scoped lang="scss">
.chat-panel {
    display: flex;
    flex: 1;
    flex-direction: column;
    min-width: 0;
    min-height: 0;

    &:has(.chat-welcome) {
        background: color-mix(in srgb, var(--primary) 5%, var(--dashboard-bg));
    }
}

.chat-welcome {
    display: grid;
    justify-items: center;
    margin: auto;
    padding: 24px;
    text-align: center;

    svg {
        margin-bottom: 14px;
        color: var(--primary);
    }

    p {
        margin: 0;
    }
}
</style>

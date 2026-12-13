<script setup>
import {computed, nextTick, ref} from "vue";
import {isToday, isYesterday} from "date-fns";
import {useChatStore} from "@/stores/chat/chat.js";
import {useTimezone} from "@/utils/useTimezone.js";
import InfiniteLoader from "@/views/landlord/Ecommerce/mediaLibrary/InfiniteLoader.vue";
import MessageBubble from "./MessageBubble.vue";

defineProps({
    conversation: {type: Object, required: true},
});

const store = useChatStore();
const list = store.messageList;
const {formatDate, toUserTz} = useTimezone();
const highlightedId = ref(null);

const dayOf = (message) => formatDate(message.created_at, "yyyy-MM-dd");

const dayLabel = (message) => {
    const date = toUserTz(message.created_at);
    if (isToday(date)) return "Today";
    if (isYesterday(date)) return "Yesterday";
    return formatDate(message.created_at, "EEEE, dd MMM yyyy");
};

// Newest first; a day starts where the next, older message is from another day.
const rows = computed(() =>
    list.items.map((message, index) => {
        const older = list.items[index + 1];
        const startsDay = older ? dayOf(older) !== dayOf(message) : !list.hasMore;

        return {message, day: startsDay ? dayLabel(message) : null};
    })
);

async function showQuoted(messageId) {
    highlightedId.value = null;
    await nextTick();
    highlightedId.value = messageId;
    document.getElementById(`chat-message-${messageId}`)?.scrollIntoView({block: "center", behavior: "smooth"});
}
</script>

<template>
    <!-- Turned upside down by CSS: it opens at the newest message and stays in place while older ones load. -->
    <div class="message-thread" role="log">
        <template v-for="{message, day} in rows" :key="message.id">
            <MessageBubble
                :id="`chat-message-${message.id}`"
                :message="message"
                :conversation="conversation"
                :class="{highlighted: highlightedId === message.id}"
                @show-quoted="showQuoted"
            />
            <div v-if="day" class="thread-day">
                <span>{{ day }}</span>
            </div>
        </template>
        <p v-if="!list.items.length && !list.isLoading && !list.hasFailed" class="m-auto">No messages yet.</p>
        <InfiniteLoader
            :has-more="list.hasMore"
            :is-loading="list.isLoading"
            :has-failed="list.hasFailed"
            failed-text="Could not load the messages."
            @load="list.loadMore"
        />
    </div>
</template>

<style scoped lang="scss">
.message-thread {
    display: flex;
    flex: 1;
    flex-direction: column-reverse;
    gap: 8px;
    min-height: 0;
    padding: 16px 20px;
    overflow-y: auto;
    background: var(--dashboard-bg);
}

.thread-day {
    margin: 10px 0 4px;
    text-align: center;

    span {
        display: inline-block;
        padding: 4px 12px;
        border-radius: 999px;
        background: var(--white);
        font-size: 12px;
    }
}

.highlighted {
    animation: highlight 1.6s ease-out;
}

@keyframes highlight {
    0%,
    50% {
        background: color-mix(in srgb, var(--primary) 22%, transparent);
    }
}
</style>

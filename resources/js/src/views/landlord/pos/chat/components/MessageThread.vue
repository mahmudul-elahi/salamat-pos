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

const GROUP_WITHIN_MS = 10 * 60 * 1000;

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

/** Messages one side sends shortly after each other are shown as one group. */
const belongTogether = (message, other) =>
    Boolean(other) &&
    message.direction === other.direction &&
    message.sender?.id === other.sender?.id &&
    dayOf(message) === dayOf(other) &&
    Math.abs(new Date(message.created_at) - new Date(other.created_at)) < GROUP_WITHIN_MS;

// Newest first; a day starts where the next, older message is from another day.
const rows = computed(() =>
    list.items.map((message, index) => {
        const older = list.items[index + 1];
        const startsDay = older ? dayOf(older) !== dayOf(message) : !list.hasMore;

        return {
            message,
            day: startsDay ? dayLabel(message) : null,
            startsGroup: !belongTogether(message, older),
            endsGroup: !belongTogether(message, list.items[index - 1]),
        };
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
        <template v-for="{message, day, startsGroup, endsGroup} in rows" :key="message.id">
            <MessageBubble
                :id="`chat-message-${message.id}`"
                :message="message"
                :conversation="conversation"
                :starts-group="startsGroup"
                :ends-group="endsGroup"
                :class="{highlighted: highlightedId === message.id}"
                @show-quoted="showQuoted"
            />
            <div v-if="day" class="thread-day">
                <span>{{ day }}</span>
            </div>
        </template>
        <p v-if="!list.items.length && !list.isLoading && !list.hasFailed" class="m-auto">{{ $t('no_messages_yet') }}</p>
        <InfiniteLoader
            :has-more="list.hasMore"
            :is-loading="list.isLoading"
            :has-failed="list.hasFailed"
            :failed-text="$t('could_not_load_the_messages')"
            @load="list.loadMore"
        />
    </div>
</template>

<style scoped lang="scss">
.message-thread {
    display: flex;
    flex: 1;
    flex-direction: column-reverse;
    gap: 3px;
    min-height: 0;
    // On a wide screen the conversation stays a readable column in the middle.
    padding: 20px max(20px, (100% - 920px) / 2);
    overflow-y: auto;
    background-color: color-mix(in srgb, var(--primary) 5%, var(--dashboard-bg));
    background-image: radial-gradient(color-mix(in srgb, var(--primary) 12%, transparent) 1px, transparent 1px);
    background-size: 22px 22px;
    scrollbar-width: thin;
}

.thread-day {
    margin: 14px 0 2px;
    text-align: center;

    span {
        display: inline-block;
        padding: 4px 12px;
        border-radius: 999px;
        background: var(--white);
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.08);
        font-size: 12px;
        font-weight: 500;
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

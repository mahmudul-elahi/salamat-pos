<script setup>
import {onBeforeUnmount, ref, watch} from "vue";
import {Search} from "@iconoir/vue";
import {useChatStore} from "@/stores/chat/chat.js";
import InfiniteLoader from "@/views/landlord/Ecommerce/mediaLibrary/InfiniteLoader.vue";
import {ALL_CHANNELS, channelFor} from "../support/channels.js";
import ConversationRow from "./ConversationRow.vue";

const props = defineProps({
    channel: {type: String, default: null},
});

const VIEWS = [
    {key: "all", label: "All", filters: {}},
    {key: "unread", label: "Unread", filters: {unread: 1}},
    {key: "unassigned", label: "Unassigned", filters: {unassigned: 1}},
    {key: "mine", label: "Mine", filters: {assigned_to_me: 1}},
    {key: "closed", label: "Closed", filters: {status: "closed"}},
];

const store = useChatStore();
const list = store.conversationList;
const view = ref(VIEWS[0]);
const search = ref("");
let searchTimer = null;

function applyFilters() {
    clearTimeout(searchTimer);
    store.applyFilters({
        ...view.value.filters,
        ...(props.channel && {channel: props.channel}),
        ...(search.value.trim() && {search: search.value.trim()}),
    });
}

watch([() => props.channel, view], applyFilters, {immediate: true});
watch(search, () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(applyFilters, 350);
});
onBeforeUnmount(() => clearTimeout(searchTimer));
</script>

<template>
    <section class="conversation-list" aria-label="Conversations">
        <header class="list-header">
            <h5 class="mb-0">{{ channel ? channelFor(channel).label : `${ALL_CHANNELS.label} messages` }}</h5>
            <label class="list-search">
                <Search width="17" height="17" />
                <input v-model="search" type="search" placeholder="Search by name or phone" aria-label="Search conversations" />
            </label>
            <div class="list-views">
                <button
                    v-for="item in VIEWS"
                    :key="item.key"
                    type="button"
                    :class="{active: view.key === item.key}"
                    :aria-pressed="view.key === item.key"
                    @click="view = item"
                >
                    {{ item.label }}
                </button>
            </div>
        </header>

        <div class="list-rows">
            <ConversationRow
                v-for="conversation in list.items"
                :key="conversation.id"
                :conversation="conversation"
                :is-active="store.activeConversation?.id === conversation.id"
                @click="store.openConversation(conversation)"
            />
            <p v-if="!list.items.length && !list.isLoading && !list.hasFailed" class="list-empty">
                {{ search ? "Nobody found with this name or phone." : "No conversations here." }}
            </p>
            <InfiniteLoader
                :has-more="list.hasMore"
                :is-loading="list.isLoading"
                :has-failed="list.hasFailed"
                failed-text="Could not load the conversations."
                @load="list.loadMore"
            />
        </div>
    </section>
</template>

<style scoped lang="scss">
.conversation-list {
    display: flex;
    flex-direction: column;
    flex-shrink: 0;
    width: 350px;
    min-height: 0;
    border-right: 1px solid var(--border-color);
}

.list-header {
    display: grid;
    gap: 12px;
    padding: 16px 14px 12px;
    border-bottom: 1px solid var(--border-color);
}

.list-search {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 0 12px;
    border: 1px solid transparent;
    border-radius: 8px;
    background: var(--dashboard-bg);

    &:focus-within {
        border-color: var(--primary);
    }

    input {
        flex: 1;
        min-width: 0;
        height: 38px;
        border: 0;
        outline: 0;
        background: transparent;
        color: var(--font-color);
        font-size: 14px;
    }
}

.list-views {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;

    button {
        padding: 5px 10px;
        border: 0;
        border-radius: 999px;
        background: var(--dashboard-bg);
        color: var(--font-color);
        font-size: 12px;

        &.active {
            background: var(--primary);
            color: #fff;
        }
    }
}

.list-rows {
    flex: 1;
    min-height: 0;
    overflow-y: auto;
}

.list-empty {
    margin: 0;
    padding: 40px 16px;
    text-align: center;
}

@media (max-width: 1399.98px) {
    .conversation-list {
        width: 310px;
    }
}

@media (max-width: 991.98px) {
    .conversation-list {
        flex: 1;
        width: 100%;
        border-right: 0;
    }
}
</style>

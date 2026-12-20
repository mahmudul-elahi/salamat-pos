<script setup>
import appI18n from '@/i18n';
import {onBeforeUnmount, ref, watch} from "vue";
import {Search} from "@iconoir/vue";
import {useChatStore} from "@/stores/chat/chat.js";
import InfiniteLoader from "@/views/landlord/Ecommerce/mediaLibrary/InfiniteLoader.vue";
import ChannelTabs from "./ChannelTabs.vue";
import ConversationRow from "./ConversationRow.vue";

const channel = defineModel("channel", {type: String, default: null});

const VIEWS = [
    {key: "all", label: appI18n.global.t('all'), filters: {}},
    {key: "unread", label: appI18n.global.t('unread'), filters: {unread: 1}},
    {key: "unassigned", label: appI18n.global.t('unassigned'), filters: {unassigned: 1}},
    {key: "mine", label: appI18n.global.t('mine'), filters: {assigned_to_me: 1}},
    {key: "closed", label: appI18n.global.t('closed'), filters: {status: "closed"}},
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
        ...(channel.value && {channel: channel.value}),
        ...(search.value.trim() && {search: search.value.trim()}),
    });
}

watch([channel, view], applyFilters, {immediate: true});
watch(search, () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(applyFilters, 350);
});
onBeforeUnmount(() => clearTimeout(searchTimer));
</script>

<template>
    <section class="conversation-list" :aria-label="$t('conversations')">
        <header class="list-header">
            <h4>{{ $t('chat') }}</h4>
            <ChannelTabs v-model="channel" />
            <label class="list-search">
                <Search width="17" height="17" />
                <input v-model="search" type="search" :placeholder="$t('search_by_name_or_phone')" :aria-label="$t('search_conversations')" />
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
                :failed-text="$t('could_not_load_the_conversations')"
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
    width: 380px;
    min-height: 0;
    border-right: 1px solid var(--border-color);
}

.list-header {
    display: grid;
    gap: 14px;
    padding: 18px 16px 0;
    border-bottom: 1px solid var(--border-color);

    h4 {
        margin: 0 4px;
        font-size: 20px;
        font-weight: 700;
    }
}

.list-search {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 0 14px;
    border: 1px solid transparent;
    border-radius: 999px;
    background: var(--dashboard-bg);

    &:focus-within {
        border-color: var(--primary);
    }

    input {
        flex: 1;
        min-width: 0;
        height: 40px;
        border: 0;
        outline: 0;
        background: transparent;
        color: var(--font-color);
        font-size: 14px;
    }
}

.list-views {
    display: flex;
    justify-content: space-between;
    margin: 0 4px;

    button {
        margin-bottom: -1px;
        padding: 4px 2px 10px;
        border: 0;
        border-bottom: 2px solid transparent;
        background: none;
        color: var(--font-color);
        font-size: 13px;

        &:hover {
            color: var(--primary);
        }

        &.active {
            border-color: var(--primary);
            color: var(--primary);
            font-weight: 600;
        }
    }
}

.list-rows {
    flex: 1;
    min-height: 0;
    padding: 8px;
    overflow-y: auto;
    scrollbar-width: thin;
}

.list-empty {
    margin: 0;
    padding: 40px 16px;
    text-align: center;
}

@media (max-width: 1399.98px) {
    .conversation-list {
        width: 330px;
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

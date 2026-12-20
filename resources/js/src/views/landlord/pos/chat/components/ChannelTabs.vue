<script setup>
import {computed} from "vue";
import {useChatStore} from "@/stores/chat/chat.js";
import {ALL_CHANNELS, CHANNELS} from "../support/channels.js";

const selected = defineModel({type: String, default: null});

const store = useChatStore();

const items = computed(() => {
    const unread = new Map(store.channels.map((channel) => [channel.key, channel.unread_conversations]));
    const channels = CHANNELS.map((channel) => ({...channel, unread: unread.get(channel.key) ?? 0}));

    return [{...ALL_CHANNELS, unread: channels.reduce((sum, channel) => sum + channel.unread, 0)}, ...channels];
});
</script>

<template>
    <div class="channel-tabs" role="group" :aria-label="$t('chat_apps')">
        <button
            v-for="item in items"
            :key="item.label"
            type="button"
            class="channel-tab"
            :class="{active: selected === item.key}"
            :style="{'--channel': item.color}"
            :aria-pressed="selected === item.key"
            :title="`${item.label}: ${item.unread} unread`"
            @click="selected = item.key"
        >
            <span class="channel-icon" :style="{background: item.background}">
                <component :is="item.icon" />
                <span v-if="item.unread" class="channel-unread">{{ item.unread > 99 ? "99+" : item.unread }}</span>
            </span>
            <span class="channel-label">{{ item.label }}</span>
        </button>
    </div>
</template>

<style scoped lang="scss">
.channel-tabs {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 4px;
}

.channel-tab {
    display: grid;
    justify-items: center;
    gap: 6px;
    padding: 10px 2px 8px;
    border: 0;
    border-radius: 12px;
    background: transparent;
    color: var(--font-color);
    font-size: 11.5px;

    &:hover {
        background: var(--dashboard-bg);
    }

    &.active {
        background: color-mix(in srgb, var(--channel) 12%, var(--white));
        font-weight: 600;
    }
}

.channel-icon {
    position: relative;
    display: grid;
    place-items: center;
    width: 38px;
    height: 38px;
    border-radius: 50%;
    color: #fff;

    svg {
        width: 20px;
        height: 20px;
    }
}

.channel-unread {
    position: absolute;
    top: -5px;
    left: 24px;
    min-width: 18px;
    padding: 0 5px;
    border-radius: 999px;
    background: #e02d3c;
    box-shadow: 0 0 0 2px var(--white);
    color: #fff;
    font-size: 10px;
    font-weight: 700;
    line-height: 18px;
}
</style>

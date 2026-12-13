<script setup>
import {computed} from "vue";
import {ALL_CHANNELS, CHANNELS} from "../support/channels.js";

const props = defineProps({
    channels: {type: Array, default: () => []},
});
const selected = defineModel({type: String, default: null});

const items = computed(() => {
    const states = new Map(props.channels.map((channel) => [channel.key, channel]));
    const channels = CHANNELS.map((channel) => ({
        ...channel,
        unread: states.get(channel.key)?.unread_conversations ?? 0,
        isOffline: ["disconnected", "not_configured"].includes(states.get(channel.key)?.connection.status),
    }));

    return [{...ALL_CHANNELS, unread: channels.reduce((sum, {unread}) => sum + unread, 0), isOffline: false}, ...channels];
});
</script>

<template>
    <nav class="channel-rail" aria-label="Chat apps">
        <button
            v-for="item in items"
            :key="item.label"
            type="button"
            class="channel-button"
            :class="{active: selected === item.key}"
            :aria-pressed="selected === item.key"
            :title="item.isOffline ? `${item.label} is not connected` : item.label"
            @click="selected = item.key"
        >
            <span class="channel-icon" :style="{background: item.background}">
                <component :is="item.icon" width="22" height="22" />
                <span v-if="item.unread" class="channel-unread">{{ item.unread > 99 ? "99+" : item.unread }}</span>
                <span v-if="item.isOffline" class="channel-offline">!</span>
            </span>
            <span class="channel-label">{{ item.label }}</span>
        </button>
    </nav>
</template>

<style scoped lang="scss">
.channel-rail {
    display: flex;
    flex-direction: column;
    flex-shrink: 0;
    gap: 6px;
    width: 92px;
    padding: 12px 8px;
    border-right: 1px solid var(--border-color);
    background: var(--dashboard-bg);
}

.channel-button {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 6px;
    padding: 10px 4px 8px;
    border: 0;
    border-radius: 10px;
    background: transparent;
    color: var(--font-color);
    font-size: 12px;

    &:hover {
        background: rgba(128, 128, 128, 0.12);
    }

    &.active {
        background: var(--white);
        box-shadow: 0 1px 4px rgba(0, 0, 0, 0.12);
        font-weight: 600;
    }
}

.channel-icon {
    position: relative;
    display: grid;
    place-items: center;
    width: 42px;
    height: 42px;
    border-radius: 12px;
    color: #fff;

    svg {
        width: 22px;
        height: 22px;
    }
}

.channel-unread,
.channel-offline {
    position: absolute;
    display: grid;
    place-items: center;
    min-width: 20px;
    height: 20px;
    padding: 0 5px;
    border: 2px solid var(--dashboard-bg);
    border-radius: 999px;
    background: #e02d3c;
    color: #fff;
    font-size: 10px;
    font-weight: 700;
    line-height: 1;
}

.channel-unread {
    top: -8px;
    right: -12px;
}

.channel-offline {
    right: -8px;
    bottom: -6px;
    background: #b45309;
}

@media (max-width: 991.98px) {
    .channel-rail {
        flex-direction: row;
        width: 100%;
        border-right: 0;
        border-bottom: 1px solid var(--border-color);
    }

    .channel-button {
        flex: 1;
        min-width: 0;
    }
}
</style>

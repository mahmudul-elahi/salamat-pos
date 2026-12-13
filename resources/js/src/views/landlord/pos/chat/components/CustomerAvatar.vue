<script setup>
import {computed} from "vue";
import {User} from "@iconoir/vue";
import {channelFor} from "../support/channels.js";
import {customerName, hasCustomerName} from "../support/messages.js";

const props = defineProps({
    conversation: {type: Object, required: true},
    showChannel: {type: Boolean, default: true},
});

const COLORS = ["#2f6f9f", "#8a4f9e", "#b4532a", "#2b7a5d", "#a33b5e", "#5a5fb0", "#7a6a1f"];

const channel = computed(() => channelFor(props.conversation.channel));
const color = computed(() => COLORS[props.conversation.id % COLORS.length]);
const initials = computed(() => {
    if (!hasCustomerName(props.conversation)) return null;

    const words = customerName(props.conversation).trim().split(/\s+/);
    return [words[0], words.length > 1 ? words.at(-1) : ""].map((word) => [...word][0] ?? "").join("").toUpperCase();
});
</script>

<template>
    <span class="customer-avatar" :style="{background: color}">
        <img v-if="conversation.contact?.profile_picture" :src="conversation.contact.profile_picture" alt="" />
        <template v-else-if="initials">{{ initials }}</template>
        <User v-else width="22" height="22" />
        <span v-if="showChannel" class="avatar-channel" :style="{background: channel.background}" :title="channel.label">
            <component :is="channel.icon" />
        </span>
    </span>
</template>

<style scoped lang="scss">
.customer-avatar {
    position: relative;
    display: grid;
    flex-shrink: 0;
    place-items: center;
    width: 44px;
    height: 44px;
    border-radius: 50%;
    color: #fff;
    font-size: 14px;
    font-weight: 600;

    > img {
        width: 100%;
        height: 100%;
        border-radius: 50%;
        object-fit: cover;
    }
}

.avatar-channel {
    position: absolute;
    right: -4px;
    bottom: -3px;
    display: grid;
    place-items: center;
    width: 20px;
    height: 20px;
    border: 2px solid var(--white);
    border-radius: 50%;

    svg {
        width: 11px;
        height: 11px;
        stroke-width: 2;
    }
}
</style>

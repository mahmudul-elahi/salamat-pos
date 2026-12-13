<script setup>
import {computed} from "vue";
import {User} from "@iconoir/vue";
import {channelFor} from "../support/channels.js";
import {customerName, hasCustomerName} from "../support/messages.js";

const props = defineProps({
    conversation: {type: Object, required: true},
    showChannel: {type: Boolean, default: true},
    size: {type: Number, default: 46},
});

const channel = computed(() => channelFor(props.conversation.channel));
const initials = computed(() => {
    if (!hasCustomerName(props.conversation)) return null;

    const words = customerName(props.conversation).trim().split(/\s+/);
    return [words[0], words.length > 1 ? words.at(-1) : ""].map((word) => [...word][0] ?? "").join("").toUpperCase();
});
</script>

<template>
    <span class="customer-avatar" :style="{'--channel': channel.color, '--size': `${size}px`}">
        <img v-if="conversation.contact?.profile_picture" :src="conversation.contact.profile_picture" alt="" />
        <template v-else-if="initials">{{ initials }}</template>
        <User v-else class="avatar-person" />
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
    width: var(--size);
    height: var(--size);
    border-radius: 50%;
    background: color-mix(in srgb, var(--channel) 14%, var(--white));
    color: color-mix(in srgb, var(--channel) 78%, var(--font-color));
    font-size: calc(var(--size) * 0.33);
    font-weight: 600;

    > img {
        width: 100%;
        height: 100%;
        border-radius: 50%;
        object-fit: cover;
    }
}

.avatar-person {
    width: 48%;
    height: 48%;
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
    color: #fff;

    svg {
        width: 11px;
        height: 11px;
        stroke-width: 2;
    }
}
</style>

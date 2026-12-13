<script setup>
import {computed} from "vue";
import {WarningTriangle} from "@iconoir/vue";
import {useTimezone} from "@/utils/useTimezone.js";
import {channelFor} from "../support/channels.js";

const props = defineProps({
    channels: {type: Array, default: () => []},
    selected: {type: String, default: null},
});

const {formatDateTime} = useTimezone();
const joinNames = new Intl.ListFormat("en", {type: "conjunction"});

const offlineChannels = computed(() =>
    props.channels.filter(
        ({key, connection}) =>
            (!props.selected || key === props.selected) &&
            // An app that was never set up is only worth a warning when it is opened.
            (connection.status === "disconnected" || (connection.status === "not_configured" && props.selected))
    )
);

const names = computed(() => joinNames.format(offlineChannels.value.map(({key}) => channelFor(key).label)));
const reasons = computed(() => [...new Set(offlineChannels.value.map(({connection}) => connection.error).filter(Boolean))]);
const lastMessageAt = computed(
    () =>
        offlineChannels.value
            .map((channel) => channel.last_customer_message_at)
            .filter(Boolean)
            .sort()
            .at(-1) ?? null
);
</script>

<template>
    <div v-if="offlineChannels.length" class="connection-notice" role="alert">
        <WarningTriangle width="22" height="22" class="flex-shrink-0" />
        <div>
            <strong>{{ names }} {{ offlineChannels.length === 1 ? "is" : "are" }} not connected.</strong>
            New messages don't arrive and replies can't be sent until the connection is renewed in Meta.
            <div class="connection-details">
                <span v-if="reasons.length">Meta says: {{ reasons.join(" ") }}</span>
                <span v-if="lastMessageAt">Last customer message: {{ formatDateTime(lastMessageAt) }}</span>
            </div>
        </div>
    </div>
</template>

<style scoped lang="scss">
.connection-notice {
    display: flex;
    gap: 12px;
    margin-bottom: 12px;
    padding: 12px 16px;
    border-radius: 10px;
    background: #fef3c7;
    color: #78350f;
    font-size: 14px;
}

.connection-details {
    display: flex;
    flex-wrap: wrap;
    gap: 2px 18px;
    margin-top: 2px;
    font-size: 13px;
}
</style>

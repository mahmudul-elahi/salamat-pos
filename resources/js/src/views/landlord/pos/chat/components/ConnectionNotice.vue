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
    <details v-if="offlineChannels.length" class="connection-notice">
        <summary>
            <WarningTriangle width="17" height="17" class="flex-shrink-0" />
            <span>
                <strong>{{ names }} {{ offlineChannels.length === 1 ? "is" : "are" }} disconnected.</strong>
                {{ $t('new_messages_and_replies_are_paused') }}
            </span>
            <span class="notice-toggle">{{ $t('why') }}</span>
        </summary>
        <p>
            {{ $t('the_connection_has_to_be_renewed_in_meta') }}
            <template v-if="reasons.length">Meta says: {{ reasons.join(" ") }}</template>
            <template v-if="lastMessageAt"> The last customer message came on {{ formatDateTime(lastMessageAt) }}.</template>
        </p>
    </details>
</template>

<style scoped lang="scss">
.connection-notice {
    padding: 9px 18px;
    background: #fff4d6;
    color: #6b3f06;
    font-size: 13px;

    summary {
        display: flex;
        align-items: center;
        gap: 10px;
        cursor: pointer;
        list-style: none;

        &::-webkit-details-marker {
            display: none;
        }
    }

    p {
        margin: 4px 0 0 27px;
    }
}

.notice-toggle {
    flex-shrink: 0;
    font-weight: 600;
    text-decoration: underline;
}
</style>

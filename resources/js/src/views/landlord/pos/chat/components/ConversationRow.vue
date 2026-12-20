<script setup>
import {computed} from "vue";
import {isSameWeek, isToday, isYesterday} from "date-fns";
import {Reply} from "@iconoir/vue";
import {useTimezone} from "@/utils/useTimezone.js";
import {customerName, isDescribed, messagePreview} from "../support/messages.js";
import CustomerAvatar from "./CustomerAvatar.vue";

const props = defineProps({
    conversation: {type: Object, required: true},
    isActive: {type: Boolean, default: false},
});

const {formatTime, formatDate, toUserTz} = useTimezone();

const time = computed(() => {
    const value = props.conversation.last_message_at;
    if (!value) return "";

    const date = toUserTz(value);
    if (isToday(date)) return formatTime(value);
    if (isYesterday(date)) return "Yesterday";
    if (isSameWeek(date, new Date())) return formatDate(value, "EEE");
    return formatDate(value, date.getFullYear() === new Date().getFullYear() ? "dd MMM" : "dd MMM yyyy");
});
</script>

<template>
    <button type="button" class="conversation-row" :class="{active: isActive, unread: conversation.unread_count}">
        <CustomerAvatar :conversation="conversation" />
        <span class="row-text">
            <span class="row-line">
                <span class="row-name">{{ customerName(conversation) }}</span>
                <span class="row-time">{{ time }}</span>
            </span>
            <span class="row-line">
                <span class="row-preview" :class="{described: isDescribed(conversation.latest_message)}">
                    <Reply v-if="conversation.latest_message?.direction === 'outbound'" width="14" height="14" :title="$t('our_reply')" />
                    {{ messagePreview(conversation.latest_message) }}
                </span>
                <span v-if="conversation.priority" class="tag" :class="`tag-${conversation.priority}`">{{ conversation.priority }}</span>
                <span v-if="conversation.status === 'closed'" class="tag">{{ $t('closed') }}</span>
                <span v-if="conversation.assigned_agent" class="row-agent" :title="`Assigned to ${conversation.assigned_agent.name}`">
                    {{ conversation.assigned_agent.name.split(" ")[0] }}
                </span>
                <span v-if="conversation.unread_count" class="row-unread">{{ conversation.unread_count }}</span>
            </span>
        </span>
    </button>
</template>

<style scoped lang="scss">
.conversation-row {
    display: flex;
    align-items: center;
    gap: 14px;
    width: 100%;
    padding: 11px 12px;
    border: 0;
    border-radius: 12px;
    background: transparent;
    color: var(--font-color);
    text-align: left;

    &:hover {
        background: var(--dashboard-bg);
    }

    &.active {
        background: color-mix(in srgb, var(--primary) 13%, var(--white));
    }
}

.row-text {
    display: grid;
    flex: 1;
    gap: 4px;
    min-width: 0;
}

.row-line {
    display: flex;
    align-items: center;
    gap: 6px;
    min-width: 0;
}

.row-name,
.row-preview {
    flex: 1;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.row-name {
    font-size: 14.5px;
    font-weight: 600;
}

.row-preview {
    font-size: 13.5px;

    &.described {
        font-style: italic;
    }

    .unread & {
        font-weight: 600;
    }
}

.row-time {
    flex-shrink: 0;
    font-size: 12px;

    .unread & {
        color: var(--primary);
        font-weight: 600;
    }
}

.row-unread {
    flex-shrink: 0;
    min-width: 20px;
    padding: 0 6px;
    border-radius: 999px;
    background: var(--primary);
    color: #fff;
    font-size: 11px;
    font-weight: 700;
    line-height: 20px;
    text-align: center;
}

.tag,
.row-agent {
    flex-shrink: 0;
    padding: 0 8px;
    border-radius: 999px;
    font-size: 11px;
    font-weight: 600;
    line-height: 20px;
}

.row-agent {
    background: color-mix(in srgb, var(--primary) 15%, var(--white));
    color: color-mix(in srgb, var(--primary) 55%, var(--font-color));
}

.tag {
    background: #637381;
    color: #fff;
    text-transform: capitalize;

    &.tag-medium {
        background: #2563a8;
    }

    &.tag-high {
        background: #b45309;
    }

    &.tag-urgent {
        background: #c02636;
    }
}
</style>

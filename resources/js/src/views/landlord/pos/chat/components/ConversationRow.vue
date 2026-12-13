<script setup>
import {computed} from "vue";
import {isSameWeek, isToday, isYesterday} from "date-fns";
import {Reply} from "@iconoir/vue";
import {useTimezone} from "@/utils/useTimezone.js";
import {customerName, messagePreview} from "../support/messages.js";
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
                <span class="row-preview">
                    <Reply v-if="conversation.latest_message?.direction === 'outbound'" width="14" height="14" title="Our reply" />
                    {{ messagePreview(conversation.latest_message) }}
                </span>
                <span v-if="conversation.unread_count" class="row-unread">{{ conversation.unread_count }}</span>
            </span>
            <span v-if="conversation.assigned_agent || conversation.priority || conversation.status === 'closed'" class="row-tags">
                <span v-if="conversation.status === 'closed'" class="tag">Closed</span>
                <span v-if="conversation.priority" class="tag" :class="`tag-${conversation.priority}`">{{ conversation.priority }}</span>
                <span v-if="conversation.assigned_agent" class="row-agent">{{ conversation.assigned_agent.name }}</span>
            </span>
        </span>
    </button>
</template>

<style scoped lang="scss">
.conversation-row {
    display: flex;
    gap: 12px;
    width: 100%;
    padding: 12px 14px;
    border: 0;
    border-bottom: 1px solid var(--border-color);
    background: transparent;
    color: var(--font-color);
    text-align: left;

    &:hover {
        background: var(--dashboard-bg);
    }

    &.active {
        background: color-mix(in srgb, var(--primary) 12%, var(--white));
    }

    &.unread .row-name,
    &.unread .row-preview {
        font-weight: 600;
    }
}

.row-text {
    display: grid;
    flex: 1;
    align-content: center;
    gap: 3px;
    min-width: 0;
}

.row-line {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    min-width: 0;
}

.row-name,
.row-preview {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.row-name {
    font-size: 14px;
    font-weight: 500;
}

.row-preview {
    font-size: 13px;
}

.row-time {
    flex-shrink: 0;
    font-size: 11px;
}

.row-unread {
    flex-shrink: 0;
    min-width: 20px;
    padding: 0 6px;
    border-radius: 999px;
    background: var(--primary);
    color: #fff;
    font-size: 11px;
    font-weight: 600;
    line-height: 20px;
    text-align: center;
}

.row-tags {
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: 11px;
}

.row-agent {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.tag {
    padding: 1px 8px;
    border-radius: 999px;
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

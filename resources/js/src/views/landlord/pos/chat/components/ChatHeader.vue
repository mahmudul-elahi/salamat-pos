<script setup>
import {computed, ref} from "vue";
import {useToast} from "vue-toastification";
import {Check, InfoCircle, NavArrowLeft, Refresh, UserBadgeCheck, UserPlus} from "@iconoir/vue";
import {useChatStore} from "@/stores/chat/chat.js";
import {useProfileStore} from "@/stores/profile/profile.js";
import usePermission from "@/composable/permission/usePermission.js";
import {channelFor} from "../support/channels.js";
import {customerName} from "../support/messages.js";
import AssignAgentModal from "./AssignAgentModal.vue";
import CustomerAvatar from "./CustomerAvatar.vue";

const props = defineProps({
    conversation: {type: Object, required: true},
    showInfoPanel: {type: Boolean, default: false},
});
defineEmits(["toggle-info"]);

const toast = useToast();
const store = useChatStore();
const profileStore = useProfileStore();
const {canAccess, isSupperAdmin} = usePermission();

const isBusy = ref(false);
const showAssignModal = ref(false);

const isMine = computed(() => props.conversation.assigned_agent_id === profileStore.profileData?.id);
const isClosed = computed(() => props.conversation.status === "closed");
const canClaim = computed(() => !props.conversation.assigned_agent_id && canAccess("claim_chat_conversations"));
// Only an admin may assign anybody; an agent may hand over an own conversation.
const canAssign = computed(() => isSupperAdmin() || (isMine.value && canAccess("reassign_chat_conversations")));
const canClose = computed(() => (isSupperAdmin() || isMine.value) && canAccess("close_chat_conversations"));
const canReopen = computed(() => canAccess("reopen_chat_conversations"));

async function run(action) {
    isBusy.value = true;
    try {
        await action(props.conversation.id);
    } catch (error) {
        toast.error(error?.response?.data?.message || "That didn't work. Please try again.");
    } finally {
        isBusy.value = false;
    }
}
</script>

<template>
    <header class="chat-header">
        <button type="button" class="icon-button back-button" :aria-label="$t('back_to_the_conversations')" @click="store.closeConversation">
            <NavArrowLeft width="22" height="22" />
        </button>
        <CustomerAvatar :conversation="conversation" />
        <div class="header-text">
            <div class="header-name">{{ customerName(conversation) }}</div>
            <div class="header-details">
                {{ channelFor(conversation.channel).label }} ·
                {{ conversation.assigned_agent ? `Assigned to ${conversation.assigned_agent.name}` : "Unassigned" }}
            </div>
        </div>

        <div class="header-actions">
            <button v-if="canClaim" type="button" class="btn btn-primary" :disabled="isBusy" @click="run(store.claim)">
                <UserBadgeCheck width="17" height="17" /> {{ $t('claim') }}
            </button>
            <button v-if="canAssign" type="button" class="btn btn-assign" :disabled="isBusy" @click="showAssignModal = true">
                <UserPlus width="17" height="17" /> {{ $t('assign') }}
            </button>
            <button v-if="isClosed && canReopen" type="button" class="btn btn-reopen" :disabled="isBusy" @click="run(store.reopen)">
                <Refresh width="17" height="17" /> {{ $t('reopen') }}
            </button>
            <button v-else-if="!isClosed && canClose" type="button" class="btn btn-close-chat" :disabled="isBusy" @click="run(store.close)">
                <Check width="17" height="17" /> {{ $t('close') }}
            </button>
            <button
                type="button"
                class="icon-button"
                :class="{active: showInfoPanel}"
                :aria-pressed="showInfoPanel"
                :aria-label="$t('customer_details')"
                :title="$t('customer_details')"
                @click="$emit('toggle-info')"
            >
                <InfoCircle width="20" height="20" />
            </button>
        </div>

        <AssignAgentModal
            v-if="showAssignModal"
            modal-id="chat-assign-agent-modal"
            :conversation-id="conversation.id"
            :mode="isSupperAdmin() ? 'assign' : 'reassign'"
            :current-agent-id="conversation.assigned_agent_id"
            @close="showAssignModal = false"
        />
    </header>
</template>

<style scoped lang="scss">
.chat-header {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px 12px;
    padding: 12px 20px;
    border-bottom: 1px solid var(--border-color);
}

.header-text {
    flex: 1;
    min-width: 140px;
}

.header-name {
    font-size: 16px;
    font-weight: 600;
}

.header-details {
    font-size: 13px;
}

.header-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;

    .btn {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 8px 16px;
        border-radius: 999px;
        color: #fff;
        font-size: 13px;
    }
}

.btn-assign {
    background: #2563a8;

    &:hover {
        background: #1d4f87;
    }
}

.btn-close-chat {
    background: #475569;

    &:hover {
        background: #334155;
    }
}

.btn-reopen {
    background: #b45309;

    &:hover {
        background: #92400e;
    }
}

.icon-button {
    display: grid;
    place-items: center;
    width: 36px;
    height: 36px;
    padding: 0;
    border: 0;
    border-radius: 50%;
    background: var(--dashboard-bg);
    color: var(--font-color);

    &.active {
        background: var(--primary);
        color: #fff;
    }
}

.back-button {
    display: none;
}

@media (max-width: 991.98px) {
    .back-button {
        display: grid;
    }
}
</style>

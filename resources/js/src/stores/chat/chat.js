import {defineStore} from "pinia";
import {computed, reactive, ref} from "vue";
import Axios from "@/services/axios/index.js";
import {useCursorList} from "@/composable/ecommerce/useCursorList.js";
import {useProfileStore} from "@/stores/profile/profile.js";
import {
    CHAT_CONVERSATIONS,
    CHAT_CONVERSATION_DETAILS,
    CHAT_CONVERSATION_MESSAGES,
    CHAT_CONVERSATION_READ,
    CHAT_MESSAGE_RETRY,
    CHAT_CHANNELS,
    CHAT_CONVERSATION_ASSIGN,
    CHAT_CONVERSATION_CLAIM,
    CHAT_CONVERSATION_REASSIGN,
    CHAT_CONVERSATION_CLOSE,
    CHAT_CONVERSATION_REOPEN,
    CHAT_CONVERSATION_ASSIGN_TEAM,
    CHAT_CONVERSATION_PRIORITY,
    CHAT_CONVERSATION_LABELS,
    CHAT_CONVERSATION_ATTACH_CONTACT,
    CHAT_TEAMS,
    CHAT_LABELS,
} from "@/services/endpoints/landlord.js";

const EMPTY_PAGE = {data: [], next_cursor: null};

export const useChatStore = defineStore("chat", () => {
    const profileStore = useProfileStore();

    const channels = ref([]);
    const filters = ref({});
    const activeConversation = ref(null);
    const replyingTo = ref(null);
    const drafts = reactive({});

    const conversationList = reactive(
        useCursorList(async (cursor) => {
            const {data} = await Axios.get(CHAT_CONVERSATIONS, {params: {...filters.value, cursor}});
            return data;
        })
    );

    // Newest first, the way the API sends them.
    const messageList = reactive(
        useCursorList(async (cursor) => {
            const {data} = await Axios.get(CHAT_CONVERSATION_MESSAGES(activeConversation.value.id), {params: {cursor}});
            return data;
        })
    );

    const activeChannel = computed(() => channels.value.find((channel) => channel.key === activeConversation.value?.channel));

    async function fetchChannels() {
        const {data} = await Axios.get(CHAT_CHANNELS);
        channels.value = data;
    }

    let channelTimer = null;
    function refreshChannelsSoon() {
        clearTimeout(channelTimer);
        channelTimer = setTimeout(() => fetchChannels().catch(console.error), 1500);
    }

    function applyFilters(newFilters) {
        filters.value = newFilters;
        conversationList.showFirstPage(EMPTY_PAGE);
        return conversationList.reload();
    }

    async function openConversation(conversation) {
        if (activeConversation.value?.id === conversation.id) return;

        activeConversation.value = conversation;
        replyingTo.value = null;
        messageList.showFirstPage(EMPTY_PAGE);

        await Promise.all([messageList.reload(), fetchConversationDetails(conversation.id)]);
        updateConversation({id: conversation.id, unread_count: 0});
        refreshChannelsSoon();
    }

    function closeConversation() {
        activeConversation.value = null;
        replyingTo.value = null;
    }

    async function fetchConversationDetails(conversationId) {
        try {
            const {data} = await Axios.get(CHAT_CONVERSATION_DETAILS(conversationId));
            updateConversation({...data, unread_count: 0});
        } catch (error) {
            console.error(error);
        }
    }

    /** Catches up after the live connection was lost. */
    function refresh() {
        conversationList.reload();
        if (activeConversation.value) messageList.reload();
        refreshChannelsSoon();
    }

    async function markActiveAsRead() {
        const conversation = activeConversation.value;
        if (!conversation?.unread_count) return;

        updateConversation({id: conversation.id, unread_count: 0});
        await Axios.post(CHAT_CONVERSATION_READ(conversation.id)).catch(console.error);
        refreshChannelsSoon();
    }

    async function sendMessage(conversationId, payload) {
        const {data} = await Axios.post(CHAT_CONVERSATION_MESSAGES(conversationId), payload);
        showOwnMessage(data.result);
        return data.result;
    }

    async function sendAttachment(conversationId, file, replyToMessageId = null) {
        const formData = new FormData();
        formData.append("attachment", file);
        if (replyToMessageId) formData.append("reply_to_message_id", replyToMessageId);

        // Without a Content-Type of its own, the browser adds the one with the boundary.
        const {data} = await Axios.post(CHAT_CONVERSATION_MESSAGES(conversationId), formData, {
            headers: {"Content-Type": undefined},
        });
        showOwnMessage(data.result);
        return data.result;
    }

    async function retryMessage(messageId) {
        const {data} = await Axios.post(CHAT_MESSAGE_RETRY(messageId));
        updateMessage(data.result);
    }

    async function claim(conversationId) {
        const {data} = await Axios.post(CHAT_CONVERSATION_CLAIM(conversationId));
        updateConversation(data.result);
        return data.result;
    }

    async function assign(conversationId, agentId) {
        const {data} = await Axios.post(CHAT_CONVERSATION_ASSIGN(conversationId), {agent_id: agentId});
        updateConversation(data.result);
        return data.result;
    }

    async function reassign(conversationId, agentId) {
        const {data} = await Axios.post(CHAT_CONVERSATION_REASSIGN(conversationId), {agent_id: agentId});
        updateConversation(data.result);
        return data.result;
    }

    async function close(conversationId) {
        const {data} = await Axios.post(CHAT_CONVERSATION_CLOSE(conversationId));
        updateConversation(data.result);
        return data.result;
    }

    async function reopen(conversationId) {
        const {data} = await Axios.post(CHAT_CONVERSATION_REOPEN(conversationId));
        updateConversation(data.result);
        return data.result;
    }

    async function assignTeam(conversationId, teamId) {
        const {data} = await Axios.post(CHAT_CONVERSATION_ASSIGN_TEAM(conversationId), {team_id: teamId});
        updateConversation(data.result);
        return data.result;
    }

    async function setPriority(conversationId, priority) {
        const {data} = await Axios.patch(CHAT_CONVERSATION_PRIORITY(conversationId), {priority});
        updateConversation(data.result);
        return data.result;
    }

    async function syncLabels(conversationId, labelIds) {
        const {data} = await Axios.put(CHAT_CONVERSATION_LABELS(conversationId), {label_ids: labelIds});
        updateConversation(data.result);
        return data.result;
    }

    async function attachContact(conversationId, contactId) {
        const {data} = await Axios.patch(CHAT_CONVERSATION_ATTACH_CONTACT(conversationId), {contact_id: contactId});
        updateConversation(data.result);
        return data.result;
    }

    async function fetchTeams() {
        const {data} = await Axios.get(CHAT_TEAMS);
        return data;
    }

    async function fetchLabels() {
        const {data} = await Axios.get(CHAT_LABELS);
        return data;
    }

    async function createLabel(payload) {
        const {data} = await Axios.post(CHAT_LABELS, payload);
        return data.result;
    }

    function matchesFilters(conversation) {
        const {channel, status, unread, unassigned, assigned_to_me: assignedToMe, search} = filters.value;

        return (
            !search &&
            (!channel || conversation.channel === channel) &&
            (!status || conversation.status === status) &&
            (!unread || conversation.unread_count > 0) &&
            (!unassigned || !conversation.assigned_agent_id) &&
            (!assignedToMe || conversation.assigned_agent_id === profileStore.profileData?.id)
        );
    }

    /** Adds a message, or updates it when the live connection was faster than the answer. */
    function showMessage(message) {
        if (message.conversation_id !== activeConversation.value?.id) return;

        if (messageList.items.some((item) => item.id === message.id)) {
            updateMessage(message);
        } else {
            messageList.items.unshift(message);
        }
    }

    function showOwnMessage(message) {
        const wasUnassigned = !activeConversation.value?.assigned_agent_id;

        showMessage(message);
        updateConversation({id: message.conversation_id, latest_message: message, last_message_at: message.created_at, unread_count: 0});
        // The first reply can assign the conversation to the agent.
        if (wasUnassigned) fetchConversationDetails(message.conversation_id);
    }

    function updateMessage(message) {
        const current = messageList.items.find((item) => item.id === message.id);
        if (current) Object.assign(current, message);

        const conversation = conversationList.items.find((item) => item.latest_message?.id === message.id);
        if (conversation) Object.assign(conversation.latest_message, message);
    }

    function updateConversation(changes) {
        const listed = conversationList.items.find((item) => item.id === changes.id);
        if (listed) Object.assign(listed, changes);

        if (activeConversation.value?.id === changes.id) {
            activeConversation.value = {...activeConversation.value, ...changes};
        }
    }

    function applyIncomingMessage({message, conversation}) {
        showMessage(message);

        const listed = conversationList.items.find((item) => item.id === conversation.id);
        const updated = {...listed, ...conversation, latest_message: message};

        updateConversation(updated);
        if (listed || matchesFilters(updated)) {
            conversationList.items = [updated, ...conversationList.items.filter((item) => item.id !== conversation.id)];
        }

        if (document.visibilityState === "visible") markActiveAsRead();
        refreshChannelsSoon();
    }

    return {
        channels,
        activeChannel,
        filters,
        conversationList,
        activeConversation,
        messageList,
        replyingTo,
        drafts,
        fetchChannels,
        fetchConversationDetails,
        applyFilters,
        openConversation,
        closeConversation,
        refresh,
        markActiveAsRead,
        sendMessage,
        sendAttachment,
        retryMessage,
        claim,
        assign,
        reassign,
        close,
        reopen,
        assignTeam,
        setPriority,
        syncLabels,
        attachContact,
        fetchTeams,
        fetchLabels,
        createLabel,
        updateMessage,
        updateConversation,
        applyIncomingMessage,
    };
});

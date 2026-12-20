<script setup>
import appI18n from '@/i18n';
import {computed, onMounted, ref} from "vue";
import {useToast} from "vue-toastification";
import {Building, EditPencil, Mail, MapPin, Phone, UserPlus, Xmark} from "@iconoir/vue";
import {CUSTOMERS} from "@/services/endpoints/landlord.js";
import {useChatStore} from "@/stores/chat/chat.js";
import {useProfileStore} from "@/stores/profile/profile.js";
import {useTimezone} from "@/utils/useTimezone.js";
import usePermission from "@/composable/permission/usePermission.js";
import CustomerModal from "@/views/landlord/pos/people/customers/CustomerModal.vue";
import {channelFor} from "../support/channels.js";
import {customerName, hasCustomerName} from "../support/messages.js";
import ConversationLabels from "./ConversationLabels.vue";
import CustomerAvatar from "./CustomerAvatar.vue";

const props = defineProps({
    conversation: {type: Object, required: true},
});
defineEmits(["close"]);

const PRIORITIES = [
    {value: null, label: appI18n.global.t('none'), color: "#637381"},
    {value: "low", label: appI18n.global.t('low'), color: "#2b7a5d"},
    {value: "medium", label: appI18n.global.t('medium'), color: "#2563a8"},
    {value: "high", label: appI18n.global.t('high'), color: "#b45309"},
    {value: "urgent", label: appI18n.global.t('urgent'), color: "#c02636"},
];

const toast = useToast();
const store = useChatStore();
const profileStore = useProfileStore();
const {canAccess, isSupperAdmin} = usePermission();
const {formatDateTime} = useTimezone();

const teams = ref([]);
const isSaving = ref(false);
const showEditContactModal = ref(false);
const showAddContactModal = ref(false);

const contact = computed(() => props.conversation.contact ?? null);
const channel = computed(() => channelFor(props.conversation.channel));
// Like replying, changes are for the assigned agent and admins.
const canEdit = computed(() => isSupperAdmin() || props.conversation.assigned_agent_id === profileStore.profileData?.id);

const contactDetails = computed(() => {
    if (!contact.value) return [];

    const {phone, email, business_name: company, district, area, address} = contact.value;
    return [
        {icon: Phone, label: appI18n.global.t('phone'), value: phone, href: `tel:${phone}`},
        {icon: Mail, label: appI18n.global.t('email'), value: email, href: `mailto:${email}`},
        {icon: Building, label: appI18n.global.t('company'), value: company},
        {icon: MapPin, label: appI18n.global.t('address'), value: [address, area?.name, district?.name].filter(Boolean).join(", ")},
    ].filter(({value}) => value);
});

// Only WhatsApp's customer id is a phone number.
const prefillPhone = computed(() => (props.conversation.channel === "whatsapp" ? props.conversation.external_id : null));

const facts = computed(() => [
    {label: appI18n.global.t('app'), value: channel.value.label},
    {label: appI18n.global.t('first_contact'), value: formatDateTime(props.conversation.created_at)},
    {label: appI18n.global.t('last_customer_message'), value: formatDateTime(props.conversation.last_customer_message_at)},
    {label: appI18n.global.t('customer_id'), value: props.conversation.external_id},
]);

async function save(action) {
    isSaving.value = true;
    try {
        await action();
    } catch (error) {
        toast.error(error?.response?.data?.message || "The change could not be saved.");
    } finally {
        isSaving.value = false;
    }
}

const linkContact = (created) => {
    showAddContactModal.value = false;
    return save(() => store.attachContact(props.conversation.id, created.id));
};

const closeEditContact = () => {
    showEditContactModal.value = false;
    store.fetchConversationDetails(props.conversation.id);
};

onMounted(async () => {
    if (!isSupperAdmin()) return;
    teams.value = await store.fetchTeams().catch(() => []);
});
</script>

<template>
    <aside class="info-panel" :aria-label="$t('customer_details')">
        <header class="info-header">
            <h6>{{ $t('customer_details') }}</h6>
            <button type="button" class="round-button" :aria-label="$t('close_the_details')" @click="$emit('close')">
                <Xmark width="20" height="20" />
            </button>
        </header>

        <section class="info-profile">
            <CustomerAvatar :conversation="conversation" :size="76" />
            <div class="profile-name">{{ customerName(conversation) }}</div>
            <div class="profile-status">
                {{ contact ? "Saved in Contacts" : "Not saved in Contacts" }}
            </div>
            <button v-if="contact" type="button" class="btn btn-primary" @click="showEditContactModal = true">
                <EditPencil width="17" height="17" /> {{ $t('edit_contact') }}
            </button>
            <button v-else-if="canEdit" type="button" class="btn btn-primary" @click="showAddContactModal = true">
                <UserPlus width="17" height="17" /> {{ $t('add_to_contacts') }}
            </button>
        </section>

        <section v-if="contactDetails.length" class="info-card">
            <div v-for="detail in contactDetails" :key="detail.label" class="contact-detail">
                <component :is="detail.icon" width="18" height="18" :aria-label="detail.label" />
                <a v-if="detail.href" :href="detail.href">{{ detail.value }}</a>
                <span v-else>{{ detail.value }}</span>
            </div>
        </section>

        <section class="info-card">
            <div class="info-field">
                <div class="field-name">{{ $t('agent') }}</div>
                <div class="field-agent">
                    <span v-if="conversation.assigned_agent" class="agent-initial">{{ [...conversation.assigned_agent.name][0] }}</span>
                    {{ conversation.assigned_agent?.name ?? "Nobody yet" }}
                </div>
            </div>

            <div class="info-field">
                <label class="field-name" for="chat-team">{{ $t('team') }}</label>
                <select
                    v-if="isSupperAdmin() && teams.length"
                    id="chat-team"
                    class="form-select"
                    :value="conversation.assigned_team_id ?? ''"
                    :disabled="isSaving"
                    @change="save(() => store.assignTeam(conversation.id, $event.target.value))"
                >
                    <option value="" disabled>{{ $t('choose_a_team') }}</option>
                    <option v-for="team in teams" :key="team.id" :value="team.id">{{ team.icon }} {{ team.name }}</option>
                </select>
                <div v-else>{{ conversation.assigned_team?.name ?? "No team" }}</div>
            </div>
        </section>

        <section class="info-card">
            <div class="field-name">{{ $t('priority') }}</div>
            <div class="priority-options" role="group" :aria-label="$t('priority')">
                <button
                    v-for="priority in PRIORITIES"
                    :key="priority.label"
                    type="button"
                    :class="{active: (conversation.priority ?? null) === priority.value}"
                    :style="{'--color': priority.color}"
                    :aria-pressed="(conversation.priority ?? null) === priority.value"
                    :disabled="isSaving || !canEdit || !canAccess('priority_chat_conversations')"
                    @click="save(() => store.setPriority(conversation.id, priority.value))"
                >
                    {{ priority.label }}
                </button>
            </div>

            <div class="field-name mt-3">{{ $t('labels') }}</div>
            <ConversationLabels :conversation="conversation" :can-edit="canEdit && canAccess('labels_chat_conversations')" />

            <p v-if="!canEdit" class="info-hint">{{ $t('claim_this_conversation_to_change_its_priority_and_labels') }}</p>
        </section>

        <section class="info-card">
            <dl class="info-facts">
                <template v-for="fact in facts" :key="fact.label">
                    <dt>{{ fact.label }}</dt>
                    <dd>{{ fact.value }}</dd>
                </template>
            </dl>
        </section>

        <CustomerModal
            v-if="showEditContactModal && contact"
            modal-id="chat-contact-edit-modal"
            table-id="chat-contact-edit"
            :selected-url="`${CUSTOMERS}/${contact.id}`"
            @close="closeEditContact"
        />
        <CustomerModal
            v-if="showAddContactModal"
            modal-id="chat-contact-add-modal"
            table-id="chat-contact-add"
            :name="hasCustomerName(conversation) ? conversation.profile_name : ''"
            :phone-number="prefillPhone"
            @close="showAddContactModal = false"
            @created="linkContact"
        />
    </aside>
</template>

<style scoped lang="scss">
.info-panel {
    display: flex;
    flex-direction: column;
    flex-shrink: 0;
    gap: 12px;
    width: 340px;
    padding: 0 14px 16px;
    overflow-y: auto;
    border-left: 1px solid var(--border-color);
    background: var(--dashboard-bg);
    font-size: 14px;
    scrollbar-width: thin;

    // Lies over the conversation when there is no room next to it.
    @media (max-width: 1399.98px) {
        position: absolute;
        inset: 0 0 0 auto;
        z-index: 5;
        max-width: 100%;
        box-shadow: -6px 0 20px rgba(15, 23, 42, 0.18);
    }

    @media (max-width: 575.98px) {
        width: 100%;
    }
}

.info-header {
    position: sticky;
    top: 0;
    z-index: 1;
    display: flex;
    flex-shrink: 0;
    align-items: center;
    justify-content: space-between;
    margin: 0 -14px;
    padding: 0 14px 0 20px;
    height: 70px;
    border-bottom: 1px solid var(--border-color);
    background: var(--white);

    h6 {
        margin: 0;
        font-size: 16px;
        font-weight: 600;
    }
}

.round-button {
    display: grid;
    place-items: center;
    width: 36px;
    height: 36px;
    padding: 0;
    border: 0;
    border-radius: 50%;
    background: var(--dashboard-bg);
    color: var(--font-color);
}

.info-profile,
.info-card {
    flex-shrink: 0;
    padding: 16px;
    border-radius: 14px;
    background: var(--white);
}

.info-profile {
    display: grid;
    justify-items: center;
    padding: 22px 16px 18px;

    .btn {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        width: 100%;
        margin-top: 16px;
        padding: 9px;
        border-radius: 999px;
        font-size: 14px;
    }
}

.profile-name {
    margin-top: 14px;
    font-size: 18px;
    font-weight: 600;
    overflow-wrap: anywhere;
    text-align: center;
}

.profile-status {
    font-size: 13px;
}

.contact-detail {
    display: flex;
    gap: 12px;
    overflow-wrap: anywhere;

    & + & {
        margin-top: 12px;
    }

    svg {
        flex-shrink: 0;
        margin-top: 2px;
        color: var(--primary);
    }

    a {
        color: inherit;

        &:hover {
            color: var(--primary);
        }
    }
}

.info-field {
    display: grid;
    grid-template-columns: 64px minmax(0, 1fr);
    align-items: center;
    min-height: 38px;

    & + & {
        margin-top: 8px;
    }

    .form-select {
        border-radius: 10px;
        font-size: 14px;
    }
}

.field-name {
    font-weight: 600;
}

.field-agent {
    display: flex;
    align-items: center;
    gap: 10px;
}

.agent-initial {
    display: grid;
    place-items: center;
    width: 30px;
    height: 30px;
    border-radius: 50%;
    background: var(--primary);
    color: #fff;
    font-size: 13px;
    font-weight: 600;
    text-transform: uppercase;
}

.priority-options {
    display: flex;
    flex-wrap: wrap;
    gap: 4px;
    margin-top: 10px;

    button {
        flex: 1 0 auto;
        padding: 6px 7px;
        border: 0;
        border-radius: 999px;
        background: color-mix(in srgb, var(--color) 13%, var(--white));
        color: color-mix(in srgb, var(--color) 70%, var(--font-color));
        font-size: 12px;
        font-weight: 600;

        &:hover:not(:disabled) {
            background: color-mix(in srgb, var(--color) 26%, var(--white));
        }

        &:disabled:not(.active) {
            opacity: 0.55;
        }

        &.active {
            background: var(--color);
            color: #fff;
        }
    }
}

.info-hint {
    margin: 14px 0 0;
    font-size: 13px;
}

.info-facts {
    display: grid;
    gap: 2px;
    margin: 0;
    font-size: 13px;

    dt {
        font-weight: 600;
    }

    dd {
        margin: 0 0 10px;
        overflow-wrap: anywhere;

        &:last-child {
            margin: 0;
        }
    }
}
</style>

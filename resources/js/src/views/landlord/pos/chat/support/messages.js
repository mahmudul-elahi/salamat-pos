/** Names for messages that are more than text, as shown in the list and in quotes. */
const TYPE_LABELS = {
    image: "Photo",
    sticker: "Sticker",
    video: "Video",
    audio: "Voice message",
    document: "File",
    location: "Location",
    contacts: "Contact card",
    reaction: "Reaction",
    template: "Template message",
    fallback: "Link",
    share: "Shared post",
    ig_post: "Instagram post",
    ig_reel: "Instagram reel",
    reel: "Reel",
    story_mention: "Mentioned you in a story",
    ephemeral: "Disappearing photo",
    deleted: "This message was deleted",
};

const UNSUPPORTED_LABEL = "Unsupported message";

/** Whether the list shows a description instead of the customer's own words. */
export const isDescribed = (message) => Boolean(message) && !message.body;

export const typeLabel = (message) => TYPE_LABELS[message.type] ?? UNSUPPORTED_LABEL;

export const messagePreview = (message) => {
    if (!message) return "No messages yet";
    if (message.type === "text") return message.body || UNSUPPORTED_LABEL;

    return message.body && message.type !== "deleted" ? `${typeLabel(message)}: ${message.body}` : typeLabel(message);
};

/** Meta doesn't share every customer's name. */
export const hasCustomerName = (conversation) =>
    Boolean(conversation.contact?.name || (conversation.profile_name && !conversation.profile_name.includes(" User #")));

export const customerName = (conversation) =>
    conversation.contact?.name ||
    (hasCustomerName(conversation) && conversation.profile_name) ||
    `Customer ${String(conversation.external_id ?? "").slice(-4)}`;

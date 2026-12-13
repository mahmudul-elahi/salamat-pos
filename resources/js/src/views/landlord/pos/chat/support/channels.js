import {ChatLines, Instagram, Whatsapp} from "@iconoir/vue";
import MessengerIcon from "./MessengerIcon.vue";

/**
 * Every app the inbox can show. To add one, add it here and in
 * app/Services/Chat/ChatChannelRegistry.php.
 */
export const CHANNELS = [
    {key: "whatsapp", label: "WhatsApp", icon: Whatsapp, background: "#1fa855", maxLength: 4096},
    {key: "messenger", label: "Messenger", icon: MessengerIcon, background: "#0a7cff", maxLength: 2000},
    {
        key: "instagram",
        label: "Instagram",
        icon: Instagram,
        background: "linear-gradient(45deg, #f09433, #dc2743 50%, #bc1888)",
        maxLength: 1000,
    },
];

export const ALL_CHANNELS = {key: null, label: "All", icon: ChatLines, background: "var(--primary)"};

const UNKNOWN_CHANNEL = {label: "Chat", icon: ChatLines, background: "#637381", maxLength: 1000};

export const channelFor = (key) => CHANNELS.find((channel) => channel.key === key) ?? UNKNOWN_CHANNEL;

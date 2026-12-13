import {onBeforeUnmount, onMounted} from "vue";
import {getEcho} from "@/plugins/echo.js";
import {useChatStore} from "@/stores/chat/chat.js";

/** Keeps the inbox live while the page is open. */
export function useChatRealtime() {
    const store = useChatStore();
    let connection = null;

    let wasConnected = false;

    const onStateChange = ({current}) => {
        if (current !== "connected") return;

        // Messages may have arrived while the connection was gone.
        if (wasConnected) store.refresh();
        wasConnected = true;
    };

    const onVisibilityChange = () => {
        if (document.visibilityState === "visible") store.markActiveAsRead();
    };

    onMounted(() => {
        const echo = getEcho();

        echo.private("chat-inbox")
            .listen(".message.received", store.applyIncomingMessage)
            .listen(".message.updated", store.updateMessage)
            .listen(".conversation.updated", store.updateConversation);

        connection = echo.connector.pusher.connection;
        wasConnected = connection.state === "connected";
        connection.bind("state_change", onStateChange);
        document.addEventListener("visibilitychange", onVisibilityChange);
    });

    onBeforeUnmount(() => {
        getEcho().leave("chat-inbox");
        connection?.unbind("state_change", onStateChange);
        document.removeEventListener("visibilitychange", onVisibilityChange);
    });
}

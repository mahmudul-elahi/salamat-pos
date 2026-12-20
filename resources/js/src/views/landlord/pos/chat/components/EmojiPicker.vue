<script setup>
import {ref} from "vue";
import {EmojiSatisfied} from "@iconoir/vue";

const emit = defineEmits(["select"]);

const isOpen = ref(false);

const emojis = [
    "😀", "😁", "😂", "🤣", "😊", "😍", "😘", "😉", "😎", "🤩",
    "🙂", "🙃", "😇", "😅", "😢", "😭", "😡", "😱", "🤔", "🙄",
    "😴", "🤗", "🤝", "👍", "👎", "👏", "🙏", "💪", "👌", "✌️",
    "❤️", "🧡", "💛", "💚", "💙", "💜", "🖤", "💔", "💯", "🔥",
    "🎉", "🎊", "✅", "❌", "⚠️", "❓", "❗", "⭐", "📌", "📎",
    "📷", "🎁", "☕", "🍕", "🚀", "⏰", "📅", "💰", "🛒", "📦",
];

function selectEmoji(emoji) {
    emit("select", emoji);
    isOpen.value = false;
}
</script>

<template>
    <div class="emoji-picker position-relative">
        <button type="button" class="emoji-toggle" :title="$t('emoji')" :aria-label="$t('emoji')" :aria-expanded="isOpen" @click="isOpen = !isOpen">
            <EmojiSatisfied width="20" height="20" />
        </button>

        <div v-if="isOpen" class="emoji-popover shadow rounded p-2">
            <button
                v-for="emoji in emojis"
                :key="emoji"
                type="button"
                class="emoji-btn"
                @click="selectEmoji(emoji)"
            >
                {{ emoji }}
            </button>
        </div>
    </div>
</template>

<style scoped lang="scss">
.emoji-toggle {
    display: grid;
    place-items: center;
    width: 40px;
    height: 40px;
    padding: 0;
    border: 0;
    border-radius: 10px;
    background: transparent;
    color: var(--font-color);

    &:hover {
        background: var(--dashboard-bg);
    }
}

.emoji-popover {
    background: var(--white);
    position: absolute;
    bottom: 100%;
    left: 0;
    z-index: 50;
    width: 260px;
    display: grid;
    grid-template-columns: repeat(8, 1fr);
    max-height: 220px;
    overflow-y: auto;
}

.emoji-btn {
    background: none;
    border: none;
    font-size: 1.1rem;
    padding: 4px;
    cursor: pointer;
    border-radius: 4px;

    &:hover {
        background: rgba(0, 0, 0, 0.06);
    }
}
</style>

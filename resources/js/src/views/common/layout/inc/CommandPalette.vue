<script setup>
// Hidden page search ("command palette"). Opens with Ctrl+K, or Win/⌘+K where
// the OS lets the browser see that key; nothing in the UI points to it.
// Lists the same pages as the sidebar, with the same permission checks.
import { ref, computed, watch, nextTick, onMounted, onBeforeUnmount } from 'vue';
import { useRouter, useRoute } from 'vue-router';
import { Search, ArrowRight } from '@iconoir/vue';
import useSidebarMenu, { flattenMenu, searchPages } from '@/composable/sidebar/useSidebarMenu.js';

const router = useRouter();
const route = useRoute();
const menu = useSidebarMenu();

const open = ref(false);
const query = ref('');
const active = ref(0);
const input = ref(null);
const list = ref(null);

const pages = computed(() => flattenMenu(menu.value));
const results = computed(() => searchPages(pages.value, query.value));

watch(query, () => { active.value = 0; });

const show = async () => {
    open.value = true;
    query.value = '';
    active.value = 0;
    await nextTick();
    input.value?.focus();
};
const hide = () => { open.value = false; };

const go = (page) => {
    if (!page) return;
    hide();
    if (page.url !== route.path) router.push(page.url);
};

const move = async (step) => {
    const count = results.value.length;
    if (!count) return;
    active.value = (active.value + step + count) % count;
    await nextTick();
    list.value?.querySelector('.cp-item.is-active')?.scrollIntoView({ block: 'nearest' });
};

const onKeydown = (event) => {
    if ((event.ctrlKey || event.metaKey) && !event.altKey && event.key?.toLowerCase() === 'k') {
        event.preventDefault();
        open.value ? hide() : show();
        return;
    }
    if (!open.value) return;
    if (event.key === 'Escape') { event.preventDefault(); hide(); }
    else if (event.key === 'ArrowDown') { event.preventDefault(); move(1); }
    else if (event.key === 'ArrowUp') { event.preventDefault(); move(-1); }
    else if (event.key === 'Enter') { event.preventDefault(); go(results.value[active.value]); }
};

onMounted(() => window.addEventListener('keydown', onKeydown));
onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown));
</script>

<template>
    <Teleport to="body">
        <transition name="cp">
            <div v-if="open" class="cp-overlay" @mousedown.self="hide">
                <div class="cp-panel" role="dialog" aria-modal="true" :aria-label="$t('search_pages')">
                    <div class="cp-search">
                        <Search class="cp-search-icon" />
                        <input ref="input" v-model="query" type="text" class="cp-input"
                            :placeholder="$t('search_pages')" autocomplete="off" spellcheck="false" />
                        <kbd class="cp-kbd">Esc</kbd>
                    </div>

                    <ul ref="list" class="cp-list">
                        <li v-for="(page, index) in results" :key="page.url" class="cp-item"
                            :class="{ 'is-active': index === active, 'is-current': page.url === route.path }"
                            @mousemove="active = index" @click="go(page)">
                            <span class="cp-icon"><component :is="page.icon" /></span>
                            <span class="cp-text">
                                <span class="cp-name">{{ page.name }}</span>
                                <span v-if="page.parent" class="cp-parent">{{ page.parent }}</span>
                            </span>
                            <ArrowRight class="cp-go" />
                        </li>
                        <li v-if="!results.length" class="cp-empty">{{ $t('no_pages_found') }}</li>
                    </ul>

                    <div class="cp-footer">
                        <span><kbd class="cp-kbd">↑</kbd><kbd class="cp-kbd">↓</kbd> {{ $t('to_navigate') }}</span>
                        <span><kbd class="cp-kbd">↵</kbd> {{ $t('to_open') }}</span>
                        <span><kbd class="cp-kbd">Esc</kbd> {{ $t('to_close') }}</span>
                    </div>
                </div>
            </div>
        </transition>
    </Teleport>
</template>

<style scoped lang="scss">
.cp-overlay {
    position: fixed;
    inset: 0;
    z-index: 10060;
    display: flex;
    justify-content: center;
    align-items: flex-start;
    padding: 12vh 16px 16px;
    background: rgba(15, 23, 42, 0.35);
    backdrop-filter: blur(4px);
}

.cp-panel {
    width: 100%;
    max-width: 620px;
    max-height: 70vh;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    border-radius: 6px;
    background: var(--white);
    border: 1px solid var(--dropdown-border-color);
    box-shadow: 0 24px 60px rgba(15, 23, 42, 0.25), 0 2px 6px rgba(15, 23, 42, 0.08);
}

.cp-search {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 14px 16px;
    border-bottom: 1px solid var(--dropdown-border-color);

    .cp-search-icon {
        width: 20px;
        height: 20px;
        flex-shrink: 0;
        color: var(--primary);
    }
}

.cp-input {
    flex: 1;
    min-width: 0;
    border: 0;
    outline: none;
    background: transparent;
    color: var(--font-color);
    font-size: 16px;

    &::placeholder {
        color: var(--form-placeholder);
    }
}

.cp-list {
    list-style: none;
    margin: 0;
    padding: 8px;
    overflow-y: auto;

    @supports not selector(::-webkit-scrollbar) {
        scrollbar-width: thin;
        scrollbar-color: var(--scroll-bg) transparent;
    }

    &::-webkit-scrollbar {
        width: 6px;
    }

    &::-webkit-scrollbar-button {
        display: none;
    }

    &::-webkit-scrollbar-thumb {
        border-radius: 10px;
        background-color: var(--scroll-bg);
    }
}

.cp-item {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 9px 10px;
    border-radius: 6px;
    cursor: pointer;
    color: var(--font-color);

    .cp-icon {
        display: flex;
        align-items: center;
        justify-content: center;
        width: 34px;
        height: 34px;
        flex-shrink: 0;
        border-radius: 6px;
        background: color-mix(in srgb, var(--font-color) 6%, transparent);
        color: var(--menu-font-title-color);

        :deep(svg) {
            width: 18px;
            height: 18px;
        }
    }

    .cp-text {
        display: flex;
        flex-direction: column;
        min-width: 0;
        flex: 1;
    }

    .cp-name {
        font-size: 14px;
        font-weight: 500;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .cp-parent {
        font-size: 12px;
        color: var(--menu-font-title-color);
    }

    .cp-go {
        width: 16px;
        height: 16px;
        opacity: 0;
        color: var(--primary);
        transform: translateX(-4px);
        transition: opacity 0.15s ease, transform 0.15s ease;
    }

    &.is-active {
        background: #2b876814;

        .cp-icon {
            background: var(--primary);
            color: #fff;
        }

        .cp-name {
            color: var(--primary);
        }

        .cp-go {
            opacity: 1;
            transform: none;
        }
    }

    &.is-current .cp-name::after {
        content: "•";
        margin-left: 6px;
        color: var(--primary);
    }
}

.cp-empty {
    padding: 28px 12px;
    text-align: center;
    font-size: 14px;
    color: var(--menu-font-title-color);
}

.cp-footer {
    display: flex;
    gap: 18px;
    padding: 10px 16px;
    border-top: 1px solid var(--dropdown-border-color);
    font-size: 12px;
    color: var(--menu-font-title-color);

    @media (max-width: 575px) {
        display: none;
    }
}

.cp-kbd {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 22px;
    height: 20px;
    padding: 0 5px;
    margin-right: 3px;
    border-radius: 4px;
    border: 1px solid var(--dropdown-border-color);
    background: color-mix(in srgb, var(--font-color) 6%, transparent);
    color: var(--menu-font-title-color);
    font-family: inherit;
    font-size: 11px;
    box-shadow: none;
}

.cp-enter-active,
.cp-leave-active {
    transition: opacity 0.16s ease;

    .cp-panel {
        transition: transform 0.16s ease, opacity 0.16s ease;
    }
}

.cp-enter-from,
.cp-leave-to {
    opacity: 0;

    .cp-panel {
        opacity: 0;
        transform: translateY(-8px) scale(0.98);
    }
}

@media (prefers-reduced-motion: reduce) {
    .cp-enter-active,
    .cp-leave-active,
    .cp-enter-active .cp-panel,
    .cp-leave-active .cp-panel {
        transition: none;
    }
}
</style>

<script setup>
// Floating page scrollbar. The browser's own page scrollbar is hidden (zero
// width, see _global.scss), so the page never changes width when it appears,
// disappears or is locked by a modal: no sideways shake anywhere. This thin
// thumb floats over the right edge instead: it shows while scrolling or when
// the mouse is near the edge, and can be dragged or clicked like a scrollbar.
import { ref, onMounted, onBeforeUnmount } from 'vue';

const MIN_THUMB = 40;

const visible = ref(false);   // page is taller than the window
const active = ref(false);    // recently scrolled, hovered or dragging
const dragging = ref(false);
const thumbTop = ref(0);
const thumbHeight = ref(0);

let hideTimer = null;
let frame = 0;
let observer = null;

const metrics = () => {
    const viewport = window.innerHeight;
    const content = document.documentElement.scrollHeight;
    return { viewport, content, maxScroll: Math.max(content - viewport, 0) };
};

const update = () => {
    frame = 0;
    const { viewport, content, maxScroll } = metrics();
    visible.value = maxScroll > 1;
    if (!visible.value) return;
    const height = Math.max(MIN_THUMB, (viewport * viewport) / content);
    thumbHeight.value = height;
    thumbTop.value = (window.scrollY / maxScroll) * (viewport - height);
};

const schedule = () => {
    if (!frame) frame = requestAnimationFrame(update);
};

const flash = () => {
    active.value = true;
    clearTimeout(hideTimer);
    hideTimer = setTimeout(() => {
        if (!dragging.value) active.value = false;
    }, 1200);
};

const onScroll = () => {
    schedule();
    flash();
};

// Dragging the thumb: page scroll follows the pointer proportionally.
let startY = 0;
let startScroll = 0;

const onDragMove = (event) => {
    const { viewport, maxScroll } = metrics();
    const track = viewport - thumbHeight.value;
    if (track <= 0) return;
    window.scrollTo({ top: startScroll + ((event.clientY - startY) / track) * maxScroll, behavior: 'instant' });
};

const onDragEnd = () => {
    dragging.value = false;
    document.documentElement.classList.remove('page-scrollbar-dragging');
    window.removeEventListener('pointermove', onDragMove);
    window.removeEventListener('pointerup', onDragEnd);
    flash();
};

const onThumbDown = (event) => {
    if (event.button !== 0) return;
    event.preventDefault();
    dragging.value = true;
    active.value = true;
    startY = event.clientY;
    startScroll = window.scrollY;
    document.documentElement.classList.add('page-scrollbar-dragging');
    window.addEventListener('pointermove', onDragMove);
    window.addEventListener('pointerup', onDragEnd);
};

// Clicking the track jumps one screen towards the click, like a native bar.
const onTrackDown = (event) => {
    if (event.button !== 0 || event.target !== event.currentTarget) return;
    const direction = event.clientY < thumbTop.value ? -1 : 1;
    window.scrollBy({ top: direction * window.innerHeight * 0.9, behavior: 'smooth' });
};

onMounted(() => {
    update();
    window.addEventListener('scroll', onScroll, { passive: true });
    window.addEventListener('resize', schedule);
    // Page height changes with data loading, route changes, open accordions...
    observer = new ResizeObserver(schedule);
    observer.observe(document.body);
});

onBeforeUnmount(() => {
    window.removeEventListener('scroll', onScroll);
    window.removeEventListener('resize', schedule);
    observer?.disconnect();
    onDragEnd();
    clearTimeout(hideTimer);
    if (frame) cancelAnimationFrame(frame);
});
</script>

<template>
    <div v-show="visible" class="page-scrollbar" :class="{ 'is-active': active || dragging, 'is-dragging': dragging }"
        aria-hidden="true" @pointerdown="onTrackDown" @mouseenter="active = true" @mouseleave="flash">
        <div class="page-scrollbar-thumb" :style="{ height: `${thumbHeight}px`, transform: `translateY(${thumbTop}px)` }"
            @pointerdown="onThumbDown" />
    </div>
</template>

<style lang="scss">
.page-scrollbar {
    position: fixed;
    top: 0;
    right: 0;
    bottom: 0;
    width: 12px;
    z-index: 1040; // above the header (1000), below Bootstrap modals (1050+)
    opacity: 0;
    transition: opacity 0.25s ease;

    &.is-active,
    &:hover {
        opacity: 1;
    }

    .page-scrollbar-thumb {
        position: absolute;
        top: 0;
        right: 3px;
        width: 6px;
        border-radius: 10px;
        background: var(--scroll-bg);
        cursor: default;
        transition: width 0.15s ease, background-color 0.15s ease;
    }

    &:hover .page-scrollbar-thumb,
    &.is-dragging .page-scrollbar-thumb {
        width: 8px;
        right: 2px;
        background: var(--menu-font-title-color);
    }

    // Touch screens scroll by swiping; the bar is only an indicator there.
    @media (pointer: coarse) {
        pointer-events: none;
    }
}

// Behind a modal the page can't scroll, so there's nothing to show.
body.modal-open .page-scrollbar {
    display: none;
}

html.page-scrollbar-dragging,
html.page-scrollbar-dragging * {
    user-select: none !important;
}
</style>

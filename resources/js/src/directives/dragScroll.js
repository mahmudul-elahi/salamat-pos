// v-drag-scroll: press the mouse anywhere in a horizontally scrollable box and
// drag left/right to scroll it.
//
// - Only the left mouse button; touch and pens already scroll natively.
// - Nothing happens until the pointer has moved DRAG_THRESHOLD px, so a plain
//   click on a row, link, button or dropdown still works.
// - After a real drag, the click that the browser fires on release is
//   swallowed, so dragging across a link or button doesn't activate it.
// - Never starts inside form fields, so typing and selecting text in them
//   keeps working.
const DRAG_THRESHOLD = 5;
const IGNORE = 'input, textarea, select, option, [contenteditable=""], [contenteditable="true"], .dropdown-menu, [data-no-drag-scroll]';

const mount = (el) => {
    let startX = 0;
    let startScroll = 0;
    let dragging = false;

    const onMove = (event) => {
        const dx = event.clientX - startX;
        if (!dragging) {
            if (Math.abs(dx) < DRAG_THRESHOLD) return;
            dragging = true;
            el.classList.add('is-drag-scrolling');
            window.getSelection()?.removeAllRanges();
        }
        el.scrollLeft = startScroll - dx;
        event.preventDefault();
    };

    const swallowClick = (event) => {
        event.stopPropagation();
        event.preventDefault();
    };

    const onUp = () => {
        window.removeEventListener('mousemove', onMove);
        window.removeEventListener('mouseup', onUp);
        if (!dragging) return;
        dragging = false;
        el.classList.remove('is-drag-scrolling');
        // The click from this release lands right after mouseup; eat only that one.
        el.addEventListener('click', swallowClick, { capture: true, once: true });
        setTimeout(() => el.removeEventListener('click', swallowClick, { capture: true }), 0);
    };

    const onDown = (event) => {
        if (event.button !== 0 || el.scrollWidth <= el.clientWidth) return;
        if (event.target.closest?.(IGNORE)) return;
        startX = event.clientX;
        startScroll = el.scrollLeft;
        window.addEventListener('mousemove', onMove);
        window.addEventListener('mouseup', onUp);
    };

    // Stop the browser's own link/image drag ghost from taking over.
    const onDragStart = (event) => {
        if (el.scrollWidth > el.clientWidth) event.preventDefault();
    };

    el.addEventListener('mousedown', onDown);
    el.addEventListener('dragstart', onDragStart);
    el._dragScrollCleanup = () => {
        el.removeEventListener('mousedown', onDown);
        el.removeEventListener('dragstart', onDragStart);
        window.removeEventListener('mousemove', onMove);
        window.removeEventListener('mouseup', onUp);
    };
};

export default {
    mounted: mount,
    unmounted: (el) => el._dragScrollCleanup?.(),
};

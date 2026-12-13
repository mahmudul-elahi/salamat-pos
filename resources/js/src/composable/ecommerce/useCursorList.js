import { computed, ref } from "vue";

/**
 * A list that loads page by page with cursor pagination. `requestPage(cursor)` returns
 * the API response; `onReplaced` runs when the list starts again from its first page.
 */
export const useCursorList = (requestPage, onReplaced = () => {}) => {
    const items = ref([]);
    const nextCursor = ref(null);
    const isLoading = ref(false);
    const hasFailed = ref(false);
    const hasMore = computed(() => Boolean(nextCursor.value));
    let latestRequest = 0;

    const showFirstPage = (page) => {
        latestRequest++;
        items.value = page.data;
        nextCursor.value = page.next_cursor;
        hasFailed.value = false;
        onReplaced();
    };

    const load = async (cursor = null) => {
        const requestId = ++latestRequest;
        isLoading.value = true;
        hasFailed.value = false;
        try {
            const page = await requestPage(cursor);
            // A newer search, folder or refresh has taken over.
            if (requestId !== latestRequest) return;

            if (cursor) {
                items.value = [...items.value, ...page.data];
                nextCursor.value = page.next_cursor;
            } else {
                showFirstPage(page);
                isLoading.value = false;
            }
        } catch (error) {
            if (requestId === latestRequest) hasFailed.value = true;
            console.error(error);
        } finally {
            if (requestId === latestRequest) isLoading.value = false;
        }
    };

    const reload = () => load();

    const loadMore = () => {
        if (!isLoading.value) load(nextCursor.value);
    };

    const removeItems = (ids) => {
        items.value = items.value.filter((item) => !ids.includes(item.id));
    };

    return { items, hasMore, isLoading, hasFailed, showFirstPage, reload, loadMore, removeItems };
};

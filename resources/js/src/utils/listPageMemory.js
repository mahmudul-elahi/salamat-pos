// Remembers which page each list was on, so leaving a list to edit or view a
// row and then coming back lands on the same page instead of page 1.

// list path -> last query string written by its datatable
const listQueries = new Map();

// Path of the list the current edit/details page was opened from
let originListPath = null;

// Update the query string in the address bar without navigating. vue-router
// rewrites this history entry from history.state.current when leaving the page,
// so that must be updated too or the browser's back button loses the query.
export const replaceUrlQuery = (query) => {
    const url = `${window.location.pathname}?${query}`;
    history.replaceState({ ...history.state, current: url }, document.title, url);
};

export const rememberListQuery = (query) => {
    listQueries.set(window.location.pathname, query);
};

// Call after every successful navigation. Pages with route params are
// edit/details pages, so moving between those keeps the original list.
export const trackListOrigin = (to, from) => {
    if (to.path !== from.path && Object.keys(from.params).length === 0) {
        originListPath = from.path;
    }
};

// Returns the query to restore when `to` is the list the user came from, else null.
export const getListQueryToRestore = (to, from) => {
    if (Object.keys(to.query).length > 0 || !listQueries.has(to.path)) return null;

    const isSameList = to.path === from.path;
    const isReturning = Object.keys(from.params).length > 0 && to.path === originListPath;
    if (!isSameList && !isReturning) return null;

    return Object.fromEntries(new URLSearchParams(listQueries.get(to.path)));
};

/*
 * Sufra admin sidebar: sections open when pressed, one at a time. The section
 * of the current page opens on every visit; pressing another closes the rest.
 */
(() => {
    const sidebar = () => window.Alpine && window.Alpine.store('sidebar');

    const groups = () =>
        // Named sections only: the unnamed top group (the dashboard) always shows.
        Array.from(document.querySelectorAll('.fi-main-sidebar .fi-sidebar-group.fi-collapsible[data-group-label]'))
            .filter((group) => group.dataset.groupLabel !== '');

    const openOnly = (label) => {
        const store = sidebar();
        if (!store) return;
        store.collapsedGroups = groups()
            .map((group) => group.dataset.groupLabel)
            .filter((other) => other !== label);
    };

    const openCurrent = () => {
        const active = groups().find((group) => group.classList.contains('fi-active'));
        openOnly(active ? active.dataset.groupLabel : null);
    };

    document.addEventListener('click', (event) => {
        const header = event.target.closest('.fi-main-sidebar .fi-sidebar-group.fi-collapsible > div:first-child');
        if (!header) return;
        const group = header.closest('.fi-sidebar-group');
        if (!group.dataset.groupLabel) return;
        // Filament has just toggled it; keep it as the only open one when it opened.
        queueMicrotask(() => {
            const store = sidebar();
            if (store && !store.groupIsCollapsed(group.dataset.groupLabel)) {
                openOnly(group.dataset.groupLabel);
            }
        });
    });

    document.addEventListener('alpine:initialized', openCurrent);
    document.addEventListener('livewire:navigated', openCurrent);
})();

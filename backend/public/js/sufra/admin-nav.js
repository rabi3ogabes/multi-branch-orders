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

/*
 * The pin. Pinned (the default), the rail stays open beside the page.
 * Unpinned, it rests as icons and opens over the page while the pointer is
 * on it, then glides shut, so the page never shifts. The choice is kept in
 * this browser. Filament's own collapse button in the top bar pins and
 * unpins too, so the two never disagree.
 */
(() => {
    const KEY = 'sufra.sidebar.pinned';
    const root = document.documentElement;
    const desktop = window.matchMedia('(min-width: 64rem)');
    const store = () => window.Alpine && window.Alpine.store('sidebar');
    const arabic = () => (root.lang || '').startsWith('ar');
    const words = () => (arabic()
        ? { pin: 'تثبيت القائمة', unpin: 'إلغاء التثبيت' }
        : { pin: 'Pin menu', unpin: 'Unpin' });

    let pinned = localStorage.getItem(KEY) !== '0';
    let ours = false; // the store changed because of this script
    let peeking = false;
    let enterTimer = null;
    let leaveTimer = null;

    // Animations run only while the rail moves, never on page load.
    let movingTimer = null;
    const moving = () => {
        root.classList.add('sufra-rail-moving');
        clearTimeout(movingTimer);
        movingTimer = setTimeout(() => root.classList.remove('sufra-rail-moving'), 520);
    };

    const setOpen = (open) => {
        const s = store();
        if (!s || s.isOpen === open) return;
        ours = true;
        moving();
        open ? s.open() : s.close();
        setTimeout(() => { ours = false; }, 0);
    };

    const button = () => document.querySelector('.fi-main-sidebar .sufra-pin');

    const paint = () => {
        const b = button();
        if (!b) return;
        const w = words();
        b.setAttribute('aria-pressed', pinned ? 'true' : 'false');
        b.setAttribute('aria-label', pinned ? w.unpin : w.pin);
        b.title = pinned ? w.unpin : w.pin;
        b.querySelector('.sufra-pin-label').textContent = pinned ? w.unpin : w.pin;
    };

    const setPinned = (value) => {
        pinned = value;
        localStorage.setItem(KEY, value ? '1' : '0');
        paint();
    };

    const endPeek = () => {
        peeking = false;
        root.classList.remove('sufra-peek');
    };

    const mount = () => {
        const sidebar = document.querySelector('.fi-main-sidebar');
        if (!sidebar || sidebar.querySelector('.sufra-pin')) return;

        const bar = document.createElement('div');
        bar.className = 'sufra-pin-bar';
        bar.innerHTML = '<button type="button" class="sufra-pin">'
            + '<svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M12.6 2.3a1 1 0 0 1 1.4 0l3.7 3.7a1 1 0 0 1 0 1.4l-1.3 1.3a1 1 0 0 1-1 .25l-.6-.2-2.6 2.6.4 2.4a1 1 0 0 1-.28.88l-.9.9a1 1 0 0 1-1.4 0L7.6 13 4.3 16.3a.75.75 0 1 1-1.06-1.06L6.54 12 4 9.4a1 1 0 0 1 0-1.4l.9-.9a1 1 0 0 1 .88-.28l2.4.4L10.8 4.6l-.2-.6a1 1 0 0 1 .25-1Z"/></svg>'
            + '<span class="sufra-pin-label"></span></button>';
        sidebar.prepend(bar);
        paint();

        bar.querySelector('.sufra-pin').addEventListener('click', () => {
            if (pinned) {
                // Unpin: keep it open while the pointer is here, then let it go.
                setPinned(false);
                peeking = true;
                root.classList.add('sufra-peek');
            } else {
                setPinned(true);
                endPeek();
                setOpen(true);
            }
        });

        sidebar.addEventListener('mouseenter', () => {
            clearTimeout(leaveTimer);
            if (pinned || !desktop.matches || peeking) return;
            enterTimer = setTimeout(() => {
                peeking = true;
                root.classList.add('sufra-peek');
                setOpen(true);
            }, 90);
        });

        sidebar.addEventListener('mouseleave', () => {
            clearTimeout(enterTimer);
            if (pinned || !peeking) return;
            leaveTimer = setTimeout(() => {
                setOpen(false);
                setTimeout(endPeek, 380);
            }, 160);
        });

        // Leaving for another page while peeking: close first, so the next
        // page starts as icons.
        sidebar.addEventListener('click', (event) => {
            if (peeking && event.target.closest('a.fi-sidebar-item-btn')) {
                setOpen(false);
            }
        });
    };

    const start = () => {
        mount();
        if (desktop.matches && !pinned) {
            setOpen(false);
        }
        const s = store();
        if (!s || start.watching) return;
        start.watching = true;
        // Filament's own collapse button in the top bar pins and unpins.
        window.Alpine.effect(() => {
            const open = s.isOpen;
            if (ours || peeking || !desktop.matches) return;
            if (open !== pinned) {
                moving();
                setPinned(open);
            }
        });
    };

    // Section headers animate their items as they open.
    document.addEventListener('click', (event) => {
        if (event.target.closest('.fi-main-sidebar .fi-sidebar-group > div:first-child, .fi-topbar-open-collapse-sidebar-btn, .fi-topbar-close-collapse-sidebar-btn')) {
            moving();
        }
    }, true);

    document.addEventListener('alpine:initialized', start);
    document.addEventListener('livewire:navigated', start);
    if (window.Alpine && window.Alpine.store && window.Alpine.store('sidebar')) start();
})();

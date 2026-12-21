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
    if (window.self !== window.top) return; // a page inside the side panel has no menu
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

/*
 * The side panel. A link inside an element marked data-sufra-panel-links
 * (the areas listed on My access) opens its page in a panel that slides in
 * over the current page, instead of leaving it. It is the real page, shown
 * without the menu and top bar: its buttons, forms and links work as usual.
 * Ctrl/Cmd-click still opens the page in full, and the panel has a button
 * for it.
 */
(() => {
    const root = document.documentElement;

    // This page is the one inside the panel: no menu or top bar, and Escape
    // (when no dialog of its own is open) closes the panel.
    if (window.self !== window.top) {
        root.classList.add('sufra-embedded');
        document.addEventListener('keydown', (event) => {
            if (event.key !== 'Escape') return;
            const modalOpen = Array.from(document.querySelectorAll('.fi-modal-window')).some((el) => el.offsetParent !== null);
            if (!modalOpen) window.parent.postMessage('sufra-panel:close', location.origin);
        });
        return;
    }

    const arabic = () => (root.lang || '').startsWith('ar');
    const words = () => (arabic()
        ? { close: 'إغلاق', full: 'فتح الصفحة كاملة' }
        : { close: 'Close', full: 'Open the full page' });

    let panel = null;
    let returnFocus = null;

    const close = () => {
        if (!panel || !panel.classList.contains('is-open')) return;
        panel.classList.remove('is-open');
        panel.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
        if (returnFocus && returnFocus.isConnected && returnFocus.focus) returnFocus.focus({ preventScroll: true });
    };

    const build = () => {
        const w = words();
        const el = document.createElement('div');
        el.className = 'sufra-panel';
        el.setAttribute('aria-hidden', 'true');
        el.innerHTML = '<div class="sufra-panel-scrim" data-close></div>'
            + '<section class="sufra-panel-sheet" role="dialog" aria-modal="true" aria-labelledby="sufra-panel-title">'
            + '<header class="sufra-panel-head">'
            + '<h2 class="sufra-panel-title" id="sufra-panel-title"></h2>'
            + '<a class="sufra-panel-btn" data-full title="' + w.full + '" aria-label="' + w.full + '">'
            + '<svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M4.25 5.5a.75.75 0 0 0-.75.75v8.5c0 .41.34.75.75.75h8.5a.75.75 0 0 0 .75-.75v-4a.75.75 0 0 1 1.5 0v4A2.25 2.25 0 0 1 12.75 17h-8.5A2.25 2.25 0 0 1 2 14.75v-8.5A2.25 2.25 0 0 1 4.25 4h5a.75.75 0 0 1 0 1.5h-5Zm7.25-.75a.75.75 0 0 1 .75-.75h3.5a.75.75 0 0 1 .75.75v3.5a.75.75 0 0 1-1.5 0V6.56l-5.22 5.22a.75.75 0 1 1-1.06-1.06l5.22-5.22h-1.69a.75.75 0 0 1-.75-.75Z"/></svg></a>'
            + '<button type="button" class="sufra-panel-btn" data-close title="' + w.close + '" aria-label="' + w.close + '">'
            + '<svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z"/></svg></button>'
            + '</header>'
            + '<div class="sufra-panel-body"><div class="sufra-panel-skeleton" aria-hidden="true"><span></span><span></span><span></span></div></div>'
            + '</section>';
        el.addEventListener('click', (event) => {
            if (event.target.closest('[data-close]')) close();
        });
        // The full-page button opens the page the panel shows now, wherever
        // the person went inside it.
        el.querySelector('[data-full]').addEventListener('click', (event) => {
            const frame = el.querySelector('iframe');
            try {
                if (frame && frame.contentWindow) {
                    event.preventDefault();
                    location.href = frame.contentWindow.location.href;
                }
            } catch (e) { /* not readable: follow the link as it is */ }
        });
        document.body.appendChild(el);
        return el;
    };

    const open = (url, title, trigger) => {
        panel = panel && document.body.contains(panel) ? panel : build();
        returnFocus = trigger;
        panel.querySelector('.sufra-panel-title').textContent = title;
        panel.querySelector('[data-full]').href = url;

        const body = panel.querySelector('.sufra-panel-body');
        let frame = body.querySelector('iframe');
        if (frame) frame.remove();
        body.classList.remove('is-ready');
        frame = document.createElement('iframe');
        frame.title = title;
        frame.addEventListener('load', () => body.classList.add('is-ready'));
        frame.src = url;
        body.appendChild(frame);

        panel.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
        // Next frame, so the slide plays.
        requestAnimationFrame(() => requestAnimationFrame(() => panel.classList.add('is-open')));
        panel.querySelector('button[data-close]').focus({ preventScroll: true });
    };

    document.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        const link = event.target.closest('[data-sufra-panel-links] a[href]');
        if (!link || link.target === '_blank') return;
        const url = new URL(link.href, location.href);
        if (url.origin !== location.origin || url.pathname === location.pathname) return;
        event.preventDefault();
        event.stopPropagation();
        const title = link.textContent.replace(/[\u2190\u2192]/g, '').trim();
        open(url.pathname + url.search + url.hash, title, link);
    }, true);

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') close();
    });

    // Livewire navigation replaces the page: drop a panel left open.
    document.addEventListener('livewire:navigating', () => {
        close();
        if (panel) panel.remove();
        panel = null;
    });

    // The page inside the panel asks to close it (Escape pressed in there).
    window.addEventListener('message', (event) => {
        if (event.origin === location.origin && event.data === 'sufra-panel:close') close();
    });
})();

const mobileMenu = document.querySelector('.mobile-menu');

if (mobileMenu) {
    const summary = mobileMenu.querySelector('summary');

    mobileMenu.addEventListener('click', (event) => {
        if (event.target instanceof Element && event.target.closest('a')) {
            mobileMenu.open = false;
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && mobileMenu.open) {
            mobileMenu.open = false;
            summary.focus();
        }
    });

    document.addEventListener('click', (event) => {
        if (event.target instanceof Node && !mobileMenu.contains(event.target)) {
            mobileMenu.open = false;
        }
    });

    window.matchMedia('(min-width: 901px)').addEventListener('change', (event) => {
        if (event.matches) {
            mobileMenu.open = false;
        }
    });
}

const demoDialog = document.querySelector('#history-demo');
const demoOpener = document.querySelector('[data-demo-open]');

if (demoDialog && demoOpener) {
    const tabList = demoDialog.querySelector('[role="tablist"]');
    const tabs = [...tabList.querySelectorAll('[role="tab"]')];
    const panels = [...demoDialog.querySelectorAll('[role="tabpanel"]')];
    const demoBody = demoDialog.querySelector('.demo-body');

    const selectTab = (selectedTab, focus = false) => {
        tabs.forEach((tab) => {
            const selected = tab === selectedTab;
            tab.setAttribute('aria-selected', String(selected));
            tab.tabIndex = selected ? 0 : -1;
        });
        panels.forEach((panel) => {
            panel.hidden = panel.id !== selectedTab.getAttribute('aria-controls');
        });
        demoBody.scrollTop = 0;
        if (focus) {
            selectedTab.focus({ preventScroll: true });
            selectedTab.scrollIntoView({ block: 'nearest', inline: 'nearest' });
        }
    };

    demoOpener.addEventListener('click', () => {
        if (mobileMenu) {
            mobileMenu.open = false;
        }
        selectTab(tabs[0]);
        document.documentElement.classList.add('demo-open');
        demoDialog.showModal();
        demoBody.scrollTop = 0;
    });

    demoDialog.querySelectorAll('[data-demo-close]').forEach((button) => {
        button.addEventListener('click', () => demoDialog.close());
    });

    demoDialog.addEventListener('close', () => {
        document.documentElement.classList.remove('demo-open');
        demoOpener.focus({ preventScroll: true });
    });

    demoDialog.addEventListener('keydown', (event) => {
        if (event.key !== 'Tab') {
            return;
        }
        const focusable = [...demoDialog.querySelectorAll('button:not(:disabled), [tabindex]')]
            .filter((element) => element.tabIndex >= 0 && element.getClientRects().length > 0);
        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    });

    demoDialog.addEventListener('click', (event) => {
        if (event.target === demoDialog) {
            const bounds = demoDialog.getBoundingClientRect();
            if (event.clientX < bounds.left || event.clientX > bounds.right
                || event.clientY < bounds.top || event.clientY > bounds.bottom) {
                demoDialog.close();
            }
        }
    });

    tabs.forEach((tab) => {
        tab.addEventListener('click', () => selectTab(tab));
    });

    tabList.addEventListener('keydown', (event) => {
        const index = tabs.indexOf(event.target);
        if (index === -1) {
            return;
        }
        let next;
        switch (event.key) {
            case 'ArrowRight':
                next = (index + 1) % tabs.length;
                break;
            case 'ArrowLeft':
                next = (index - 1 + tabs.length) % tabs.length;
                break;
            case 'Home':
                next = 0;
                break;
            case 'End':
                next = tabs.length - 1;
                break;
            default:
                return;
        }
        event.preventDefault();
        selectTab(tabs[next], true);
    });

    demoDialog.querySelectorAll('[data-demo-go]').forEach((button) => {
        button.addEventListener('click', () => {
            selectTab(document.getElementById(`demo-tab-${button.dataset.demoGo}`), true);
        });
    });
}

document.querySelector('#year').textContent = new Date().getFullYear();

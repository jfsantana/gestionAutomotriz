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

document.querySelector('#year').textContent = new Date().getFullYear();

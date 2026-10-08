// FECAPME public shell: mega menus (hover/focus open them in CSS; the chevron
// buttons add click + keyboard control here) and the condensed sticky header
// once the page scrolls past the top of the header.
document.addEventListener('DOMContentLoaded', () => {
    const items = [...document.querySelectorAll('[data-fx-nav-item]')];

    const setOpen = (item, open) => {
        item.classList.toggle('is-open', open);
        item.classList.toggle('is-closed', !open);
        item.querySelector('[data-fx-mega-toggle]')?.setAttribute('aria-expanded', open ? 'true' : 'false');
    };

    const closeAll = (except = null) => {
        items.forEach((item) => {
            if (item !== except && item.classList.contains('is-open')) {
                setOpen(item, false);
                item.classList.remove('is-closed');
            }
        });
    };

    items.forEach((item) => {
        const toggle = item.querySelector('[data-fx-mega-toggle]');

        if (!toggle) {
            return;
        }

        toggle.addEventListener('click', () => {
            const open = !item.classList.contains('is-open');
            closeAll(item);
            setOpen(item, open);
        });

        item.addEventListener('mouseleave', () => item.classList.remove('is-closed'));

        item.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                setOpen(item, false);
                toggle.focus();
            }
        });

        item.addEventListener('focusout', (event) => {
            if (!item.contains(event.relatedTarget)) {
                item.classList.remove('is-open', 'is-closed');
                toggle.setAttribute('aria-expanded', 'false');
            }
        });
    });

    document.addEventListener('click', (event) => {
        if (!event.target.closest('[data-fx-nav-item]')) {
            closeAll();
        }
    });

    const header = document.querySelector('[data-fx-header]');

    if (header) {
        let ticking = false;
        const update = () => {
            header.classList.toggle('is-condensed', window.scrollY > 160);
            ticking = false;
        };

        window.addEventListener('scroll', () => {
            if (!ticking) {
                ticking = true;
                window.requestAnimationFrame(update);
            }
        }, { passive: true });

        update();
    }
});

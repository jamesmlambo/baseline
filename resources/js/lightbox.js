/**
 * Photo viewer: click or tap a photo marked with data-lightbox to see it large.
 * Close with the X, Esc or a click outside the photo; step through the same group with the
 * arrows, the arrow keys or a swipe. Focus returns to the photo that was opened.
 */
export function initLightbox() {
    const dialog = document.getElementById('lightbox');
    if (!dialog || typeof dialog.showModal !== 'function') {
        return;
    }

    const image = dialog.querySelector('[data-lightbox-image]');
    const caption = dialog.querySelector('[data-lightbox-caption]');
    const counter = dialog.querySelector('[data-lightbox-counter]');
    const prev = dialog.querySelector('[data-lightbox-prev]');
    const next = dialog.querySelector('[data-lightbox-next]');
    let photos = [];
    let index = 0;
    let opener = null;

    const show = (i) => {
        index = (i + photos.length) % photos.length;
        const photo = photos[index];
        image.src = photo.dataset.full || photo.currentSrc || photo.src;
        image.alt = photo.alt || '';
        caption.textContent = photo.dataset.caption || '';
        caption.hidden = !photo.dataset.caption;
        counter.textContent = photos.length > 1 ? `${index + 1} / ${photos.length}` : '';
        prev.hidden = next.hidden = photos.length < 2;
    };

    const open = (photo) => {
        const group = photo.dataset.lightbox;
        photos = [...document.querySelectorAll('[data-lightbox]')].filter((el) => el.dataset.lightbox === group);
        opener = photo;
        show(Math.max(0, photos.indexOf(photo)));
        dialog.showModal();
        document.documentElement.style.overflow = 'hidden';
    };

    dialog.addEventListener('close', () => {
        document.documentElement.style.overflow = '';
        image.src = 'data:,';
        opener?.focus();
    });

    document.querySelectorAll('[data-lightbox]').forEach((photo) => {
        photo.setAttribute('tabindex', '0');
        photo.setAttribute('role', 'button');
        photo.setAttribute('aria-haspopup', 'dialog');
        photo.setAttribute('aria-label', `View larger: ${photo.alt || 'photo'}`);
        photo.classList.add('cursor-zoom-in');
        photo.addEventListener('click', () => open(photo));
        photo.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                open(photo);
            }
        });
    });

    dialog.querySelector('[data-lightbox-close]').addEventListener('click', () => dialog.close());
    prev.addEventListener('click', () => show(index - 1));
    next.addEventListener('click', () => show(index + 1));

    // A click on the dark background (not the photo or a button) closes the viewer.
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog || event.target.hasAttribute('data-lightbox-stage')) {
            dialog.close();
        }
    });

    dialog.addEventListener('keydown', (event) => {
        if (photos.length < 2) {
            return;
        }
        if (event.key === 'ArrowLeft') {
            show(index - 1);
        } else if (event.key === 'ArrowRight') {
            show(index + 1);
        }
    });

    let touchStartX = null;
    dialog.addEventListener('touchstart', (event) => {
        touchStartX = event.touches[0].clientX;
    }, { passive: true });
    dialog.addEventListener('touchend', (event) => {
        if (touchStartX === null || photos.length < 2) {
            return;
        }
        const distance = event.changedTouches[0].clientX - touchStartX;
        touchStartX = null;
        if (Math.abs(distance) > 50) {
            show(distance < 0 ? index + 1 : index - 1);
        }
    });
}

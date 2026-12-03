import { initLightbox } from './lightbox';
import { initReveal } from './reveal';

function init() {
    initLightbox();
    initReveal();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}

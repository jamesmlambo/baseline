/**
 * Fades sections up as they scroll into view. Content stays visible without JavaScript,
 * because the hidden starting state only applies once the "js" class is on <html>.
 */
export function initReveal() {
    const items = document.querySelectorAll('[data-reveal]');

    if (!('IntersectionObserver' in window)) {
        items.forEach((item) => item.classList.add('is-visible'));

        return;
    }

    const observer = new IntersectionObserver(
        (entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-visible');
                    observer.unobserve(entry.target);
                }
            });
        },
        { rootMargin: '0px 0px -60px 0px', threshold: 0.08 },
    );

    items.forEach((item) => observer.observe(item));
}

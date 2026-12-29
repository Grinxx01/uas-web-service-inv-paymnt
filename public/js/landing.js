/* Landing page interactions: sticky nav shadow, reveal on scroll, count-up numbers */
(function () {
    'use strict';

    const nav = document.getElementById('siteNav');
    const onScroll = () => {
        if (!nav) return;
        nav.classList.toggle('scrolled', window.scrollY > 12);
    };
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();

    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // Reveal sections on scroll
    const revealItems = document.querySelectorAll('.reveal');
    if (revealItems.length) {
        if (reduceMotion || !('IntersectionObserver' in window)) {
            revealItems.forEach((el) => el.classList.add('in'));
        } else {
            const io = new IntersectionObserver((entries) => {
                entries.forEach((entry) => {
                    if (entry.isIntersecting) {
                        entry.target.classList.add('in');
                        io.unobserve(entry.target);
                    }
                });
            }, { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });
            revealItems.forEach((el, idx) => {
                el.style.transitionDelay = `${Math.min(idx % 4, 4) * 60}ms`;
                io.observe(el);
            });
        }
    }

    // Count-up stats
    const counters = document.querySelectorAll('[data-count]');
    const animateCount = (el) => {
        const target = parseInt(el.getAttribute('data-count'), 10);
        if (Number.isNaN(target) || reduceMotion) {
            el.textContent = String(target || 0);
            return;
        }
        const duration = 900;
        const start = performance.now();
        const tick = (now) => {
            const progress = Math.min(1, (now - start) / duration);
            const eased = 1 - Math.pow(1 - progress, 3);
            el.textContent = String(Math.round(target * eased));
            if (progress < 1) requestAnimationFrame(tick);
        };
        requestAnimationFrame(tick);
    };

    if (counters.length) {
        if (!('IntersectionObserver' in window)) {
            counters.forEach(animateCount);
        } else {
            const cio = new IntersectionObserver((entries) => {
                entries.forEach((entry) => {
                    if (entry.isIntersecting) {
                        animateCount(entry.target);
                        cio.unobserve(entry.target);
                    }
                });
            }, { threshold: 0.4 });
            counters.forEach((el) => cio.observe(el));
        }
    }

    // Close mobile navbar after clicking an anchor link
    const collapseEl = document.getElementById('navMenu');
    if (collapseEl && window.bootstrap) {
        document.querySelectorAll('#navMenu a[href^="#"]').forEach((link) => {
            link.addEventListener('click', () => {
                if (collapseEl.classList.contains('show')) {
                    window.bootstrap.Collapse.getOrCreateInstance(collapseEl).hide();
                }
            });
        });
    }
})();

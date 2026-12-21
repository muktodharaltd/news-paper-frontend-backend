/**
 * পোস্ট বিবরণের স্লাইডার (.post-slider) — তীর, ডট ও "২/৫" counter যোগ করে।
 * স্লাইডারটি আসলে CSS scroll-snap; JS না চললেও swipe/scroll কাজ করে।
 * Auto-play নেই (পড়ার সময় ছবি নিজে সরলে বিরক্তিকর)।
 */
const BN = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
const bn = (n) => String(n).replace(/\d/g, (d) => BN[d]);

function enhance(track) {
    if (track.dataset.sliderReady) {
        return;
    }
    const slides = Array.from(track.querySelectorAll(':scope > img'));
    if (slides.length < 2) {
        return;
    }
    track.dataset.sliderReady = '1';

    const wrap = document.createElement('div');
    wrap.className = 'post-slider-wrap is-enhanced';
    track.parentNode.insertBefore(wrap, track);
    wrap.appendChild(track);

    track.tabIndex = 0;
    track.setAttribute('role', 'group');
    track.setAttribute('aria-roledescription', 'স্লাইডার');
    track.setAttribute('aria-label', 'ছবির স্লাইডার');

    const mk = (cls, label, html) => {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = cls;
        b.setAttribute('aria-label', label);
        b.innerHTML = html;
        return b;
    };

    const prev = mk('post-slider__nav post-slider__nav--prev', 'আগের ছবি', '‹');
    const next = mk('post-slider__nav post-slider__nav--next', 'পরের ছবি', '›');
    const counter = document.createElement('span');
    counter.className = 'post-slider__counter';
    counter.setAttribute('aria-live', 'polite');
    const dots = document.createElement('div');
    dots.className = 'post-slider__dots';

    const dotEls = slides.map((_, i) => {
        const d = mk('post-slider__dot', 'ছবি ' + bn(i + 1), '');
        d.addEventListener('click', () => go(i));
        dots.appendChild(d);
        return d;
    });

    wrap.append(prev, next, counter, dots);

    let index = 0;

    function go(i) {
        const target = Math.max(0, Math.min(slides.length - 1, i));
        track.scrollTo({ left: target * track.clientWidth, behavior: 'smooth' });
    }

    function sync() {
        const w = track.clientWidth || 1;
        index = Math.max(0, Math.min(slides.length - 1, Math.round(track.scrollLeft / w)));
        counter.textContent = bn(index + 1) + '/' + bn(slides.length);
        dotEls.forEach((d, i) => d.classList.toggle('is-active', i === index));
        prev.disabled = index === 0;
        next.disabled = index === slides.length - 1;
    }

    let ticking = false;
    track.addEventListener('scroll', () => {
        if (!ticking) {
            ticking = true;
            requestAnimationFrame(() => {
                ticking = false;
                sync();
            });
        }
    }, { passive: true });

    prev.addEventListener('click', () => go(index - 1));
    next.addEventListener('click', () => go(index + 1));
    track.addEventListener('keydown', (e) => {
        if (e.key === 'ArrowLeft') {
            e.preventDefault();
            go(index - 1);
        } else if (e.key === 'ArrowRight') {
            e.preventDefault();
            go(index + 1);
        }
    });
    window.addEventListener('resize', () => {
        track.scrollTo({ left: index * track.clientWidth });
    });

    sync();
}

function init() {
    document.querySelectorAll('.post-description .post-slider').forEach(enhance);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init, { once: true });
} else {
    init();
}

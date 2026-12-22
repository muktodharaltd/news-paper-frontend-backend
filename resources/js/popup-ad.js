/**
 * সাইটে ঢুকলে মাঝখানে পপআপ বিজ্ঞাপন।
 * ডেটা আসে layout এর <script type="application/json" id="popup-ads-data"> থেকে (সার্ভার ঠিক করে দেয় কখন/কোথায়/কয়টা)।
 * ইউজার ✕ চাপলে পরের অ্যাড; সব শেষ হলে সেটিং অনুযায়ী আবার না দেখানোর স্মৃতি রাখা হয়।
 */
(function () {
    var dataEl = document.getElementById('popup-ads-data');
    if (!dataEl) {
        return;
    }

    var cfg;
    try {
        cfg = JSON.parse(dataEl.textContent || '');
    } catch (e) {
        return;
    }
    if (!cfg || !Array.isArray(cfg.ads) || cfg.ads.length === 0) {
        return;
    }

    var KEY = 'popupAdState';
    var ads = cfg.ads;
    var useStore = cfg.repeat === 'session' ? 'sessionStorage' : cfg.repeat === 'hours' ? 'localStorage' : null;
    var state = { v: cfg.v, next: 0, doneAt: 0 };

    function store() {
        if (!useStore) {
            return null;
        }
        try {
            return window[useStore];
        } catch (e) {
            return null;
        }
    }

    function loadState() {
        var s = store();
        if (!s) {
            return;
        }
        try {
            var saved = JSON.parse(s.getItem(KEY) || 'null');
            if (saved && saved.v === cfg.v) {
                state = { v: cfg.v, next: Math.max(0, saved.next | 0), doneAt: Number(saved.doneAt) || 0 };
            }
        } catch (e) { /* ignore */ }
    }

    function saveState() {
        var s = store();
        if (!s) {
            return;
        }
        try {
            s.setItem(KEY, JSON.stringify(state));
        } catch (e) { /* ignore */ }
    }

    loadState();

    if (state.doneAt) {
        var expired = cfg.repeat === 'hours' && Date.now() - state.doneAt >= cfg.hours * 3600 * 1000;
        if (!expired) {
            return;
        }
        state = { v: cfg.v, next: 0, doneAt: 0 };
        saveState();
    }
    if (state.next >= ads.length) {
        return;
    }

    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    var prevFocus = null;
    var prevOverflow = '';
    var overlay = null;
    var current = -1;

    function countView(ad) {
        try {
            fetch(ad.view, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                credentials: 'same-origin',
                keepalive: true,
            }).catch(function () {});
        } catch (e) { /* ignore */ }
    }

    function preload(ad) {
        if (!ad) {
            return;
        }
        [ad.img, ad.imgMobile].forEach(function (src) {
            if (src) {
                var im = new Image();
                im.decoding = 'async';
                im.src = src;
            }
        });
    }

    function finishAll() {
        state.next = ads.length;
        state.doneAt = Date.now();
        saveState();
    }

    function closeOverlay() {
        if (!overlay) {
            return;
        }
        document.removeEventListener('keydown', onKey, true);
        overlay.remove();
        overlay = null;
        document.documentElement.style.overflow = prevOverflow;
        if (prevFocus && typeof prevFocus.focus === 'function') {
            try { prevFocus.focus({ preventScroll: true }); } catch (e) { /* ignore */ }
        }
    }

    function dismiss() {
        closeOverlay();
        var nextIndex = current + 1;
        state.next = nextIndex;
        if (nextIndex >= ads.length) {
            finishAll();
            return;
        }
        saveState();
        setTimeout(function () { show(nextIndex); }, cfg.gap || 0);
    }

    function onKey(e) {
        if (!overlay) {
            return;
        }
        if (e.key === 'Escape') {
            e.preventDefault();
            e.stopPropagation();
            dismiss();
            return;
        }
        if (e.key === 'Tab') {
            // ফোকাস পপআপের ভেতরেই ঘুরবে
            var f = overlay.querySelectorAll('a[href], button');
            if (!f.length) {
                return;
            }
            var first = f[0];
            var last = f[f.length - 1];
            if (e.shiftKey && document.activeElement === first) {
                e.preventDefault();
                last.focus();
            } else if (!e.shiftKey && document.activeElement === last) {
                e.preventDefault();
                first.focus();
            }
        }
    }

    function build(ad) {
        var root = document.createElement('div');
        root.className = 'popup-ad';
        root.setAttribute('role', 'dialog');
        root.setAttribute('aria-modal', 'true');
        root.setAttribute('aria-label', 'বিজ্ঞাপন');

        var backdrop = document.createElement('div');
        backdrop.className = 'popup-ad__backdrop';
        backdrop.addEventListener('click', dismiss);

        var box = document.createElement('div');
        box.className = 'popup-ad__box';

        var close = document.createElement('button');
        close.type = 'button';
        close.className = 'popup-ad__close';
        close.setAttribute('aria-label', 'বিজ্ঞাপন বন্ধ করুন');
        close.innerHTML = '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" fill="none"/></svg>';
        close.addEventListener('click', dismiss);

        var img = document.createElement('img');
        img.className = 'popup-ad__img';
        img.alt = 'বিজ্ঞাপন';
        img.decoding = 'async';
        img.src = pickSrc(ad);

        var holder;
        if (ad.href) {
            holder = document.createElement('a');
            holder.href = ad.href;
            holder.target = '_blank';
            holder.rel = 'noopener noreferrer sponsored';
            // ইউজার অ্যাডে ক্লিক করেছে — বাকি অ্যাড আর জোর করে দেখানো হবে না
            holder.addEventListener('click', function () {
                finishAll();
                closeOverlay();
            });
        } else {
            holder = document.createElement('div');
        }
        holder.className = 'popup-ad__link';
        holder.appendChild(img);

        box.appendChild(close);
        box.appendChild(holder);
        root.appendChild(backdrop);
        root.appendChild(box);

        return { root: root, close: close };
    }

    function pickSrc(ad) {
        return ad.imgMobile && window.matchMedia('(max-width: 767px)').matches ? ad.imgMobile : ad.img;
    }

    function skipBroken(i) {
        state.next = i + 1;
        if (state.next >= ads.length) {
            finishAll();
        } else {
            saveState();
            show(i + 1);
        }
    }

    function show(i) {
        if (i >= ads.length) {
            finishAll();
            return;
        }
        var ad = ads[i];
        current = i;

        // ছবি আগে লোড হবে, তারপরেই পপআপ দেখানো হবে (ফাঁকা বাক্স নয়); ছবি না এলে পরের অ্যাডে যাবে
        var probe = new Image();
        probe.onerror = function () { skipBroken(i); };
        probe.onload = function () {
            var parts = build(ad);
            overlay = parts.root;
            prevFocus = document.activeElement;
            prevOverflow = document.documentElement.style.overflow;
            document.documentElement.style.overflow = 'hidden';
            document.body.appendChild(overlay);
            requestAnimationFrame(function () { overlay && overlay.classList.add('is-open'); });
            document.addEventListener('keydown', onKey, true);
            try { parts.close.focus({ preventScroll: true }); } catch (e) { /* ignore */ }
            countView(ad);
            preload(ads[i + 1]);
        };
        probe.src = pickSrc(ad);
    }

    function start() {
        if (cfg.delay > 0) {
            setTimeout(function () { show(state.next); }, cfg.delay);
        } else {
            show(state.next);
        }
    }

    // পুরো পেজ লোডের জন্য অপেক্ষা না করে HTML প্রস্তুত হলেই গোনা শুরু (ছবি নিজে থেকেই আগে লোড হয়)
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start, { once: true });
    } else {
        start();
    }
})();

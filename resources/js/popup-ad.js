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

    // সব অ্যাডের ছবি আগেই নামিয়ে রাখা হয়, যাতে ✕ চাপলেই পরেরটা বসে যায়
    var pics = [];

    function pickSrc(ad) {
        return ad.imgMobile && window.matchMedia('(max-width: 767px)').matches ? ad.imgMobile : ad.img;
    }

    function pic(i) {
        if (!pics[i]) {
            var im = new Image();
            im.decoding = 'async';
            pics[i] = { im: im, ok: false, failed: false, waiters: [] };
            im.onload = function () {
                // ছবি ডিকোডও হয়ে থাকুক, যাতে পর্দায় আসার মুহূর্তে কোনো দেরি না হয়
                var done = function () {
                    pics[i].ok = true;
                    pics[i].waiters.splice(0).forEach(function (fn) { fn(true); });
                };
                if (typeof im.decode === 'function') {
                    im.decode().then(done, done);
                } else {
                    done();
                }
            };
            im.onerror = function () {
                pics[i].failed = true;
                pics[i].waiters.splice(0).forEach(function (fn) { fn(false); });
            };
            im.src = pickSrc(ads[i]);
        }
        return pics[i];
    }

    /** ছবি তৈরি থাকলে সাথে সাথে (একই মুহূর্তে) cb চলে; নইলে লোড হলে। */
    function whenReady(i, cb) {
        var p = pic(i);
        if (p.ok) {
            cb(true);
        } else if (p.failed) {
            cb(false);
        } else {
            p.waiters.push(cb);
        }
    }

    function preloadAll(from) {
        for (var k = from; k < ads.length; k++) {
            pic(k);
        }
    }

    function finishAll() {
        state.next = ads.length;
        state.doneAt = Date.now();
        saveState();
    }

    var stage = null;    // পুরো স্ক্রিনের কালো পর্দা (সব অ্যাডে একই থাকে)
    var box = null;      // এখন যে অ্যাড দেখা যাচ্ছে
    var timer = null;

    function closeStage() {
        clearTimeout(timer);
        document.removeEventListener('keydown', onKey, true);
        if (stage) {
            stage.remove();
            stage = null;
            box = null;
            document.documentElement.style.overflow = prevOverflow;
            if (prevFocus && typeof prevFocus.focus === 'function') {
                try { prevFocus.focus({ preventScroll: true }); } catch (e) { /* ignore */ }
            }
        }
    }

    function dismiss() {
        if (!stage) {
            return;
        }
        var nextIndex = current + 1;
        state.next = nextIndex;
        if (nextIndex >= ads.length) {
            finishAll();
            closeStage();
            return;
        }
        saveState();
        if (box) {
            box.remove();
            box = null;
        }
        // কালো পর্দা থেকে যায় — শুধু ভেতরের অ্যাড বদলায়, মাঝে কোনো ফাঁক দেখা যায় না
        if (cfg.gap > 0) {
            timer = setTimeout(function () { render(nextIndex); }, cfg.gap);
        } else {
            render(nextIndex);
        }
    }

    function onKey(e) {
        if (!stage) {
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
            var f = stage.querySelectorAll('a[href], button');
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

    function buildBox(ad) {
        var b = document.createElement('div');
        b.className = 'popup-ad__box';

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
                closeStage();
            });
        } else {
            holder = document.createElement('div');
        }
        holder.className = 'popup-ad__link';
        holder.appendChild(img);

        b.appendChild(close);
        b.appendChild(holder);

        return { box: b, close: close };
    }

    function openStage() {
        stage = document.createElement('div');
        stage.className = 'popup-ad';
        stage.setAttribute('role', 'dialog');
        stage.setAttribute('aria-modal', 'true');
        stage.setAttribute('aria-label', 'বিজ্ঞাপন');

        var backdrop = document.createElement('div');
        backdrop.className = 'popup-ad__backdrop';
        backdrop.addEventListener('click', dismiss);
        stage.appendChild(backdrop);

        prevFocus = document.activeElement;
        prevOverflow = document.documentElement.style.overflow;
        document.documentElement.style.overflow = 'hidden';
        document.body.appendChild(stage);
        requestAnimationFrame(function () { stage && stage.classList.add('is-open'); });
        document.addEventListener('keydown', onKey, true);
    }

    /** i নম্বর অ্যাড কালো পর্দার ভেতরে বসায় (পর্দা না থাকলে প্রথমবার খোলে)। */
    function render(i) {
        if (i >= ads.length) {
            finishAll();
            closeStage();
            return;
        }
        whenReady(i, function (ok) {
            if (!ok) {
                // ছবি আসেনি — এটা বাদ দিয়ে পরেরটায়
                state.next = i + 1;
                if (state.next >= ads.length) {
                    finishAll();
                    closeStage();
                } else {
                    saveState();
                    render(i + 1);
                }
                return;
            }
            if (!stage) {
                openStage();
            }
            current = i;
            var parts = buildBox(ads[i]);
            box = parts.box;
            stage.appendChild(box);
            try { parts.close.focus({ preventScroll: true }); } catch (e) { /* ignore */ }
            countView(ads[i]);
            preloadAll(i + 1);
        });
    }

    /**
     * প্রথম অ্যাড দেখানোর আগে সবগুলোর ছবি তৈরি হওয়া পর্যন্ত অপেক্ষা (সর্বোচ্চ WAIT_ALL_MS),
     * যাতে ✕ চাপার সাথে সাথে পরেরটা বসে — মাঝে কোনো অপেক্ষা না থাকে।
     */
    var WAIT_ALL_MS = 3000;

    function launch() {
        var first = state.next;
        var remaining = ads.length - first;
        var started = false;
        var go = function () {
            if (started) {
                return;
            }
            started = true;
            clearTimeout(cap);
            render(first);
        };
        var cap = setTimeout(go, WAIT_ALL_MS);
        for (var k = first; k < ads.length; k++) {
            whenReady(k, function () {
                remaining--;
                if (remaining <= 0) {
                    go();
                }
            });
        }
    }

    function start() {
        // সব অ্যাডের ছবি এখনই নামতে শুরু করুক
        preloadAll(state.next);
        if (cfg.delay > 0) {
            setTimeout(launch, cfg.delay);
        } else {
            launch();
        }
    }

    // পুরো পেজ লোডের জন্য অপেক্ষা না করে HTML প্রস্তুত হলেই গোনা শুরু (ছবি নিজে থেকেই আগে লোড হয়)
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start, { once: true });
    } else {
        start();
    }
})();

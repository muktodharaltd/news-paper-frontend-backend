/**
 * পোস্ট বিবরণে ছবি / স্লাইডার যোগ (create + edit পেজ)।
 *
 * - "ছবি যোগ করুন" বাটন: ১টি ছবি → একক ছবি, একসাথে ২+ ছবি → স্লাইডার।
 * - ছবি browser এ ছোট (প্রস্থ সর্বোচ্চ ৯০০px) করে server এ আপলোড হয়; server আবার re-encode করে।
 * - Desktop (CKEditor): কার্সারের জায়গায় বসে; ছবিতে ক্লিক করলে ছোট toolbar (সাজানো/সরানো/মোছা)।
 *   drag-drop ও paste ও কাজ করে।
 * - Mobile (সাধারণ textarea): ছোট marker বসে — [ছবি:ID] / [স্লাইড:ID1,ID2]; নিচে ছোট preview।
 *   সেভের সময় server marker কে আসল ছবি/স্লাইডারে বদলায়।
 */
(function () {
    'use strict';

    const cfg = window.PostContentImagesConfig;
    if (!cfg) {
        return;
    }

    // main image এর মতো: প্রস্থ সর্বোচ্চ 900px, লম্বা ছবির উচ্চতা সর্বোচ্চ 1200px (ratio ঠিক থাকে)
    const MAX_W = 900;
    const MAX_H = 1200;
    const MAX_FILES = 20;
    const ID_RE = '[a-z0-9]{12}';
    const BN_DIGITS = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];

    const bn = (n) => String(n).replace(/\d/g, (d) => BN_DIGITS[d]);
    const isMobile = () => typeof window.isAdminMobileEditor === 'function' && window.isAdminMobileEditor();

    let editor = null; // CKEditor instance (desktop) অথবা shim (mobile)
    let textarea = null; // শুধু mobile
    let busy = false;
    let targetSlider = null; // "আরও ছবি যোগ" এর লক্ষ্য slider (desktop)
    let statusTimer = null;

    const els = {};

    function $(id) {
        return document.getElementById(id);
    }

    /* ---------------- status ---------------- */

    function setStatus(text, kind) {
        if (!els.status) {
            return;
        }
        clearTimeout(statusTimer);
        els.status.textContent = text || '';
        els.status.className = 'text-xs ' + (
            kind === 'error' ? 'text-rose-600'
                : kind === 'ok' ? 'text-emerald-600'
                    : 'text-slate-500 dark:text-slate-400'
        );
        if (kind === 'ok') {
            statusTimer = setTimeout(() => setStatus(''), 6000);
        }
    }

    function setBusy(state) {
        busy = state;
        if (els.add) {
            els.add.disabled = state;
            els.add.classList.toggle('opacity-60', state);
            els.add.classList.toggle('cursor-wait', state);
        }
    }

    /* ---------------- ছবি ছোট করা + আপলোড ---------------- */

    async function downscale(file) {
        if (!/^image\//.test(file.type)) {
            return file;
        }

        try {
            let source;
            let w;
            let h;
            if (window.createImageBitmap) {
                source = await createImageBitmap(file, { imageOrientation: 'from-image' });
                w = source.width;
                h = source.height;
            } else {
                source = await new Promise((resolve, reject) => {
                    const url = URL.createObjectURL(file);
                    const img = new Image();
                    img.onload = () => {
                        URL.revokeObjectURL(url);
                        resolve(img);
                    };
                    img.onerror = reject;
                    img.src = url;
                });
                w = source.naturalWidth;
                h = source.naturalHeight;
            }

            const scale = Math.min(1, MAX_W / w, MAX_H / h);
            const canvas = document.createElement('canvas');
            canvas.width = Math.max(1, Math.round(w * scale));
            canvas.height = Math.max(1, Math.round(h * scale));
            const ctx = canvas.getContext('2d');
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            ctx.drawImage(source, 0, 0, canvas.width, canvas.height);
            if (source.close) {
                source.close();
            }

            const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.85));

            return blob || file;
        } catch (e) {
            return file; // যেমন আছে তেমন পাঠানো হবে; server যাচাই করবে
        }
    }

    async function uploadOne(file) {
        const blob = await downscale(file);
        const fd = new FormData();
        const base = (file.name || 'image').replace(/\.[^.]+$/, '') || 'image';
        fd.append('image', blob, base + '.jpg');

        let res;
        try {
            res = await fetch(cfg.uploadUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'X-CSRF-TOKEN': cfg.csrf,
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: fd,
            });
        } catch (e) {
            throw new Error('ইন্টারনেট সংযোগ নেই বা সার্ভারে পৌঁছানো যায়নি।');
        }

        let data = null;
        try {
            data = await res.json();
        } catch (e) { /* JSON নয় */ }

        if (!res.ok) {
            let msg = (data && data.errors && data.errors.image && data.errors.image[0])
                || (data && data.message);
            if (res.status === 419) {
                msg = 'সেশন শেষ হয়ে গেছে। পেজ রিলোড করে আবার চেষ্টা করুন (লেখা হারাবে না, draft সেভ আছে)।';
            } else if (res.status === 413) {
                msg = 'ছবি খুব বড়।';
            } else if (res.status === 429) {
                msg = 'অনেক দ্রুত আপলোড হচ্ছে, একটু পরে আবার চেষ্টা করুন।';
            } else if (res.status === 403) {
                msg = 'ছবি আপলোডের অনুমতি নেই।';
            }
            throw new Error(msg || 'আপলোড ব্যর্থ হয়েছে।');
        }

        if (!data || !data.id || !data.url) {
            throw new Error('সার্ভার থেকে ভুল উত্তর এসেছে।');
        }

        return data;
    }

    async function handleFiles(fileList) {
        if (busy) {
            setStatus('আগের ছবিগুলো আপলোড হচ্ছে, একটু অপেক্ষা করুন।', 'error');
            return;
        }

        const files = Array.from(fileList || []).filter((f) => /^image\//.test(f.type) || /\.(jpe?g|png|webp|heic|heif)$/i.test(f.name || ''));
        if (!files.length) {
            setStatus('কোনো ছবি বাছাই হয়নি।', 'error');
            return;
        }

        const batch = files.slice(0, MAX_FILES);
        const skipped = files.length - batch.length;
        const results = [];
        const errors = [];

        setBusy(true);
        for (let i = 0; i < batch.length; i++) {
            setStatus('ছবি আপলোড হচ্ছে… (' + bn(i + 1) + '/' + bn(batch.length) + ')');
            try {
                results.push(await uploadOne(batch[i]));
            } catch (e) {
                errors.push(e.message);
            }
        }
        setBusy(false);

        if (results.length) {
            insertResults(results);
        }

        const parts = [];
        if (results.length) {
            parts.push(results.length === 1 ? '✓ ছবি যোগ হয়েছে।' : '✓ ' + bn(results.length) + 'টি ছবি যোগ হয়েছে।');
        }
        if (errors.length) {
            parts.push(bn(errors.length) + 'টি ছবি যোগ হয়নি: ' + errors[0]);
        }
        if (skipped > 0) {
            parts.push('একসাথে সর্বোচ্চ ' + bn(MAX_FILES) + 'টি ছবি নেওয়া হয়েছে।');
        }
        setStatus(parts.join(' '), errors.length ? 'error' : 'ok');
    }

    /* ---------------- বসানো ---------------- */

    function figureHtml(item) {
        return '<figure class="post-image post-image--full"><img src="' + item.url + '" alt=""></figure>';
    }

    function sliderHtml(items) {
        return '<div class="post-slider">' + items.map((it) => '<img src="' + it.url + '" alt="">').join('') + '</div>';
    }

    function insertResults(items) {
        if (isMobile() && textarea) {
            const marker = items.length === 1
                ? '[ছবি:' + items[0].id + ']'
                : '[স্লাইড:' + items.map((it) => it.id).join(',') + ']';
            insertMarkerAtCaret(marker);
            return;
        }

        if (!editor || !editor.insertHtml) {
            return;
        }

        // বিদ্যমান স্লাইডারে আরও ছবি যোগ
        if (targetSlider && targetSlider.isConnected) {
            snapshot();
            let firstNew = null;
            items.forEach((it) => {
                const img = document.createElement('img');
                img.src = it.url;
                img.alt = '';
                targetSlider.appendChild(img);
                firstNew = firstNew || img;
            });
            refreshSliders(firstNew);
            snapshot();
            targetSlider = null;
            selectImage(firstNew);

            return;
        }
        targetSlider = null;

        editor.focus();
        snapshot();
        editor.insertHtml(items.length === 1 ? figureHtml(items[0]) : sliderHtml(items));
        lockAndPad();
        snapshot();
        focusBelow(items[0].id);
    }

    const BLOCK_SEL = 'figure.post-image, .post-slider';

    function isImageBlock(el) {
        return !!el && el.nodeType === 1 && el.matches && el.matches(BLOCK_SEL);
    }

    /**
     * ছবি/স্লাইডার ব্লকের ভেতরে টাইপ করা যাবে না (caption নেই), এবং ব্লকের আগে-পরে
     * সবসময় একটা ফাঁকা প্যারা থাকবে — যাতে ছবির নিচে/আগে লেখা যায়।
     * ফাঁকা প্যারা সেভের সময় server নিজেই বাদ দেয়।
     */
    function lockAndPad() {
        const root = editor && editor.editable && editor.editable() ? editor.editable().$ : null;
        if (!root) {
            return;
        }

        root.querySelectorAll(BLOCK_SEL).forEach((block) => {
            if (block.getAttribute('contenteditable') !== 'false') {
                block.setAttribute('contenteditable', 'false');
            }

            const makeP = () => {
                const p = document.createElement('p');
                p.innerHTML = '<br>';

                return p;
            };

            if (!block.previousElementSibling) {
                block.parentNode.insertBefore(makeP(), block);
            }
            const next = block.nextElementSibling;
            if (!next || isImageBlock(next)) {
                block.parentNode.insertBefore(makeP(), block.nextSibling);
            }
        });

        refreshSliders();
    }

    /* ---- editor এর ভেতরে স্লাইডার: পোস্টের মতোই (একবারে একটা ছবি + তীর/ডট/counter) ---- */

    function sliderImgs(slider) {
        return Array.from(slider.children).filter((n) => n.tagName === 'IMG');
    }

    function uiButton(cls, label, extra) {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = cls;
        b.tabIndex = -1;
        b.setAttribute('data-pci-ui', '1');
        b.setAttribute('aria-label', label);
        Object.keys(extra || {}).forEach((k) => b.setAttribute(k, extra[k]));

        return b;
    }

    /** UI (তীর/ডট/counter) আবার গড়ে; activeImg দেখানো হবে। এই UI সেভের সময় server বাদ দেয়। */
    function buildSliderUi(slider, activeImg) {
        slider.querySelectorAll('[data-pci-ui]').forEach((n) => n.remove());
        const imgs = sliderImgs(slider);
        if (!imgs.length) {
            return;
        }

        const current = imgs.includes(activeImg) ? activeImg : (imgs.find((i) => i.classList.contains('pci-active')) || imgs[0]);
        imgs.forEach((i) => i.classList.toggle('pci-active', i === current));

        if (imgs.length < 2) {
            return;
        }

        const prev = uiButton('post-slider__nav post-slider__nav--prev', 'আগের ছবি', { 'data-pci-nav': 'prev' });
        prev.textContent = '‹';
        const next = uiButton('post-slider__nav post-slider__nav--next', 'পরের ছবি', { 'data-pci-nav': 'next' });
        next.textContent = '›';
        const counter = uiButton('post-slider__counter', 'ছবি নম্বর', { 'data-pci-counter': '1' });
        const dots = document.createElement('div');
        dots.className = 'post-slider__dots';
        dots.setAttribute('data-pci-ui', '1');
        imgs.forEach((img, i) => {
            dots.appendChild(uiButton('post-slider__dot', 'ছবি ' + bn(i + 1), { 'data-pci-dot': String(i) }));
        });

        slider.append(prev, next, counter, dots);
        syncSliderUi(slider);
    }

    function syncSliderUi(slider) {
        const imgs = sliderImgs(slider);
        const i = Math.max(0, imgs.findIndex((x) => x.classList.contains('pci-active')));
        const counter = slider.querySelector('[data-pci-counter]');
        if (counter) {
            counter.textContent = bn(i + 1) + '/' + bn(imgs.length);
        }
        slider.querySelectorAll('[data-pci-dot]').forEach((d) => d.classList.toggle('is-active', Number(d.getAttribute('data-pci-dot')) === i));
        const prev = slider.querySelector('[data-pci-nav="prev"]');
        const next = slider.querySelector('[data-pci-nav="next"]');
        if (prev) {
            prev.disabled = i === 0;
        }
        if (next) {
            next.disabled = i === imgs.length - 1;
        }
    }

    function showSlide(slider, index) {
        const imgs = sliderImgs(slider);
        if (!imgs.length) {
            return null;
        }
        const target = imgs[Math.max(0, Math.min(imgs.length - 1, index))];
        imgs.forEach((x) => x.classList.toggle('pci-active', x === target));
        syncSliderUi(slider);

        return target;
    }

    /** সব স্লাইডারের UI নতুন করে সাজায়; hintImg যে স্লাইডারে আছে সেখানে ওটাই দেখানো হয় */
    function refreshSliders(hintImg) {
        const root = editor && editor.editable && editor.editable() ? editor.editable().$ : null;
        if (!root) {
            return;
        }
        root.querySelectorAll('.post-slider').forEach((slider) => {
            buildSliderUi(slider, hintImg && slider.contains(hintImg) ? hintImg : null);
        });
    }

    /** নতুন বসানো ছবির ঠিক নিচের প্যারায় কার্সার নেওয়া */
    function focusBelow(id) {
        const root = editor && editor.editable && editor.editable() ? editor.editable().$ : null;
        if (!root || typeof CKEDITOR === 'undefined') {
            return;
        }
        const img = root.querySelector('img[src*="' + id + '"]');
        const block = img ? img.closest(BLOCK_SEL) : null;
        const next = block ? block.nextElementSibling : null;
        if (!next) {
            return;
        }

        try {
            const range = editor.createRange();
            range.moveToElementEditStart(new CKEDITOR.dom.element(next));
            editor.getSelection().selectRanges([range]);
            next.scrollIntoView({ block: 'nearest' });
        } catch (e) { /* কার্সার না সরলেও ছবি বসে গেছে */ }
    }

    function snapshot() {
        if (editor && editor.fire) {
            editor.fire('saveSnapshot');
            editor.fire('change');
        }
    }

    /* ---------------- মোবাইল: textarea + marker ---------------- */

    function insertMarkerAtCaret(marker) {
        const ta = textarea;
        const value = ta.value;
        const start = typeof ta.selectionStart === 'number' ? ta.selectionStart : value.length;
        const end = typeof ta.selectionEnd === 'number' ? ta.selectionEnd : start;
        const before = value.slice(0, start);
        const after = value.slice(end);
        const pre = before && !before.endsWith('\n') ? '\n' : '';
        const post = after && !after.startsWith('\n') ? '\n' : '';

        ta.value = before + pre + marker + post + after;
        const caret = (before + pre + marker + post).length;
        try {
            ta.setSelectionRange(caret, caret);
        } catch (e) { /* ignore */ }
        ta.dispatchEvent(new Event('input', { bubbles: true }));
    }

    /** সংরক্ষিত HTML → marker (মোবাইল textarea তে লম্বা HTML না দেখানোর জন্য) */
    function htmlToMarkers(html) {
        const fig = new RegExp('<figure\\b[^>]*class="([^"]*)"[^>]*>\\s*<img\\b[^>]*src="/posts/content/(' + ID_RE + ')\\.jpg"[^>]*>\\s*</figure>', 'gi');
        html = html.replace(fig, (m, cls, id) => {
            const align = (cls.match(/post-image--(center|left|right)/) || [])[1];

            return '\n[ছবি:' + id + (align ? ':' + align : '') + ']\n';
        });

        const slider = /<div\b[^>]*class="[^"]*post-slider[^"]*"[^>]*>([\s\S]*?)<\/div>/gi;

        return html.replace(slider, (m, inner) => {
            const ids = [];
            const re = new RegExp('/posts/content/(' + ID_RE + ')\\.jpg', 'g');
            let hit;
            while ((hit = re.exec(inner))) {
                ids.push(hit[1]);
            }

            return ids.length ? '\n[স্লাইড:' + ids.join(',') + ']\n' : '';
        });
    }

    function parseMarkers(text) {
        const re = new RegExp('\\[ছবি:(' + ID_RE + ')(?::(?:full|center|left|right))?\\]|\\[স্লাইড:(' + ID_RE + '(?:\\s*,\\s*' + ID_RE + ')*)\\]', 'g');
        const out = [];
        let m;
        while ((m = re.exec(text))) {
            out.push({
                raw: m[0],
                index: m.index,
                ids: m[1] ? [m[1]] : m[2].split(',').map((s) => s.trim()),
                slider: !m[1],
            });
        }

        return out;
    }

    let previewTimer = null;

    function schedulePreview() {
        clearTimeout(previewTimer);
        previewTimer = setTimeout(renderPreview, 250);
    }

    function renderPreview() {
        const box = els.preview;
        if (!box || !textarea) {
            return;
        }

        const markers = parseMarkers(textarea.value);
        box.innerHTML = '';
        box.classList.toggle('hidden', markers.length === 0);
        if (!markers.length) {
            return;
        }

        const title = document.createElement('p');
        title.className = 'text-xs font-medium text-slate-600 dark:text-slate-300 mb-2';
        title.textContent = 'এই লেখায় যোগ করা ছবি (সেভ করলে লেখার ঠিক ওই জায়গায় দেখাবে):';
        box.appendChild(title);

        markers.forEach((mk) => {
            const row = document.createElement('div');
            row.className = 'flex items-center gap-2 mb-2 p-2 rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700';

            const thumbs = document.createElement('div');
            if (mk.slider) {
                // পোস্টের মতো: একবারে একটা ছবি, swipe করে পরেরটা
                thumbs.style.cssText = 'display:flex;overflow-x:auto;scroll-snap-type:x mandatory;aspect-ratio:16/9;background:#f1f5f9;border-radius:6px;flex:1 1 0;min-width:0';
            } else {
                thumbs.className = 'flex gap-1 overflow-x-auto flex-1 min-w-0';
            }
            mk.ids.forEach((id) => {
                const img = document.createElement('img');
                img.src = '/posts/content/' + id + '.jpg';
                img.alt = '';
                if (mk.slider) {
                    img.style.cssText = 'flex:0 0 100%;width:100%;height:100%;object-fit:contain;scroll-snap-align:center';
                } else {
                    img.className = 'h-14 w-auto rounded object-cover flex-none';
                }
                thumbs.appendChild(img);
            });
            row.appendChild(thumbs);

            const label = document.createElement('span');
            label.className = 'text-xs text-slate-500 dark:text-slate-400 flex-none';
            label.textContent = mk.slider ? 'স্লাইড (' + bn(mk.ids.length) + 'টি) — swipe করুন' : 'ছবি';
            row.appendChild(label);

            const del = document.createElement('button');
            del.type = 'button';
            del.className = 'flex-none w-9 h-9 rounded-lg bg-rose-50 text-rose-600 text-lg leading-none';
            del.setAttribute('aria-label', 'মুছুন');
            del.textContent = '✕';
            del.addEventListener('click', () => {
                const idx = textarea.value.indexOf(mk.raw);
                if (idx !== -1) {
                    textarea.value = (textarea.value.slice(0, idx) + textarea.value.slice(idx + mk.raw.length)).replace(/\n{3,}/g, '\n\n');
                    textarea.dispatchEvent(new Event('input', { bubbles: true }));
                }
            });
            row.appendChild(del);

            box.appendChild(row);
        });
    }

    /* ---------------- ডেস্কটপ: ভাসমান toolbar ---------------- */

    let bar = null;
    let selectedImg = null;
    let anchor = null; // সর্বশেষ ক্লিকের জায়গা (পেজের স্থানাঙ্কে) — toolbar এর ঠিক ওপরে বসাতে

    function ensureBar() {
        if (bar) {
            return bar;
        }
        bar = document.createElement('div');
        bar.id = 'pci-bar';
        bar.setAttribute('role', 'toolbar');
        bar.style.cssText = 'position:absolute;z-index:99990;display:none;gap:4px;padding:6px;border-radius:10px;background:#0f172a;box-shadow:0 8px 24px rgba(0,0,0,.25);flex-wrap:wrap;max-width:min(92vw,420px)';
        // বাটনে ক্লিক করলে editor এর selection হারাবে না
        bar.addEventListener('mousedown', (e) => e.preventDefault());
        bar.addEventListener('click', onBarClick);
        document.body.appendChild(bar);

        return bar;
    }

    function btn(action, label, title) {
        return '<button type="button" data-act="' + action + '" title="' + title + '" style="all:unset;cursor:pointer;color:#fff;font-size:12px;line-height:1;padding:7px 9px;border-radius:7px;background:#1e293b;white-space:nowrap">' + label + '</button>';
    }

    function selectImage(img, ev) {
        clearSelected();
        selectedImg = img;
        if (ev && typeof ev.clientX === 'number') {
            anchor = { x: ev.clientX + window.scrollX, y: ev.clientY + window.scrollY };
        }
        img.style.outline = '3px solid #6366f1';
        img.style.outlineOffset = '2px';

        const slider = img.closest('.post-slider');
        const figure = img.closest('figure.post-image');
        let html = '';

        if (slider) {
            html += btn('prev', '◀ আগে', 'এক ধাপ বামে সরান');
            html += btn('next', 'পরে ▶', 'এক ধাপ ডানে সরান');
            html += btn('add', '＋ ছবি', 'এই স্লাইডারে আরও ছবি যোগ করুন');
            html += btn('del', '✕ এই ছবি', 'এই ছবি সরান');
            html += btn('delall', '🗑 স্লাইডার', 'পুরো স্লাইডার মুছুন');
        } else if (figure) {
            html += btn('full', 'পুরো', 'পুরো প্রস্থ');
            html += btn('center', 'মাঝে', 'মাঝে ছোট');
            html += btn('left', 'বামে', 'বামে, পাশে লেখা');
            html += btn('right', 'ডানে', 'ডানে, পাশে লেখা');
            html += btn('del', '✕ মুছুন', 'ছবি মুছুন');
        } else {
            html += btn('del', '✕ মুছুন', 'ছবি মুছুন');
        }

        ensureBar().innerHTML = html;
        bar.style.display = 'flex';
        highlightAlign();
        positionBar();
    }

    function highlightAlign() {
        if (!bar || !selectedImg) {
            return;
        }
        const figure = selectedImg.closest('figure.post-image');
        if (!figure) {
            return;
        }
        const current = (figure.className.match(/post-image--(full|center|left|right)/) || [])[1] || 'full';
        bar.querySelectorAll('button[data-act]').forEach((b) => {
            b.style.background = b.dataset.act === current ? '#4f46e5' : '#1e293b';
        });
    }

    function positionBar() {
        if (!bar || !selectedImg || !selectedImg.isConnected) {
            hideBar();

            return;
        }

        const r = selectedImg.getBoundingClientRect();
        const vw = document.documentElement.clientWidth;
        const w = bar.offsetWidth;
        const h = bar.offsetHeight;

        // যেখানে ক্লিক হয়েছে সেখানে; ক্লিকের জায়গা ছবির বাইরে চলে গেলে (ছবি সরলে) ছবির দেখা যাওয়া অংশে
        let ax = anchor ? anchor.x - window.scrollX : NaN;
        let ay = anchor ? anchor.y - window.scrollY : NaN;
        if (!(ax >= r.left && ax <= r.right && ay >= r.top && ay <= r.bottom)) {
            ax = r.left + r.width / 2;
            ay = Math.min(Math.max(r.top, 70), r.bottom);
        }

        let top = ay - h - 12; // ক্লিকের একটু ওপরে
        if (top < 8) {
            top = ay + 12; // ওপরে জায়গা না থাকলে ক্লিকের একটু নিচে
        }
        const left = Math.max(8, Math.min(ax - w / 2, vw - w - 8));

        bar.style.top = (top + window.scrollY) + 'px';
        bar.style.left = (left + window.scrollX) + 'px';
    }

    function clearSelected() {
        if (selectedImg) {
            selectedImg.style.outline = '';
            selectedImg.style.outlineOffset = '';
            if (selectedImg.getAttribute('style') === '') {
                selectedImg.removeAttribute('style');
            }
        }
        selectedImg = null;
    }

    function hideBar() {
        clearSelected();
        if (bar) {
            bar.style.display = 'none';
        }
    }

    function onBarClick(e) {
        const button = e.target.closest('button[data-act]');
        if (!button || !selectedImg) {
            return;
        }
        const act = button.dataset.act;
        const img = selectedImg;
        const figure = img.closest('figure.post-image');
        const slider = img.closest('.post-slider');

        if (act === 'add' && slider) {
            targetSlider = slider;
            els.file.value = '';
            els.file.click();

            return;
        }

        snapshot();

        if (['full', 'center', 'left', 'right'].includes(act) && figure) {
            figure.className = 'post-image post-image--' + act;
            highlightAlign();
        } else if (act === 'prev' || act === 'next') {
            const sibling = act === 'prev' ? img.previousElementSibling : img.nextElementSibling;
            if (sibling && sibling.tagName === 'IMG') {
                if (act === 'prev') {
                    img.parentNode.insertBefore(img, sibling);
                } else {
                    img.parentNode.insertBefore(sibling, img);
                }
            }
            refreshSliders(img);
        } else if (act === 'del') {
            let keep = null;
            if (figure) {
                figure.remove();
            } else {
                const around = [img.nextElementSibling, img.previousElementSibling].find((n) => n && n.tagName === 'IMG');
                img.remove();
                if (slider && around) {
                    keep = around;
                    refreshSliders(keep);
                }
            }
            if (slider && !slider.querySelector('img')) {
                slider.remove();
            }
            lockAndPad();
            if (keep) {
                snapshot();
                selectImage(keep);

                return;
            }
            hideBar();
        } else if (act === 'delall' && slider) {
            slider.remove();
            hideBar();
        }

        snapshot();
        positionBar();
    }

    function attachDesktop() {
        const editable = editor.editable && editor.editable();
        if (!editable || !editable.$) {
            return;
        }
        const root = editable.$;

        root.addEventListener('mousedown', (e) => {
            // তীর/ডট চাপলে editor এর selection/focus যেন না সরে
            if (e.target && e.target.closest && e.target.closest('[data-pci-ui]')) {
                e.preventDefault();
            }
        });

        root.addEventListener('click', (e) => {
            const ui = e.target && e.target.closest ? e.target.closest('[data-pci-nav],[data-pci-dot]') : null;
            if (ui && root.contains(ui)) {
                e.preventDefault();
                e.stopPropagation();
                const slider = ui.closest('.post-slider');
                const imgs = sliderImgs(slider);
                const cur = Math.max(0, imgs.findIndex((x) => x.classList.contains('pci-active')));
                const nav = ui.getAttribute('data-pci-nav');
                const idx = nav === 'prev' ? cur - 1 : nav === 'next' ? cur + 1 : Number(ui.getAttribute('data-pci-dot'));
                const shown = showSlide(slider, idx);
                if (shown) {
                    selectImage(shown, e);
                }

                return;
            }

            const img = e.target && e.target.closest ? e.target.closest('img') : null;
            if (img && root.contains(img)) {
                selectImage(img, e);
            } else {
                hideBar();
            }
        });

        // drag-drop ও paste (ছবি ফাইল থাকলে)
        const hasFiles = (dt) => dt && dt.types && Array.from(dt.types).includes('Files');
        const imageFiles = (dt) => (dt && dt.files ? Array.from(dt.files).filter((f) => /^image\//.test(f.type)) : []);

        root.addEventListener('dragover', (e) => {
            if (hasFiles(e.dataTransfer)) {
                e.preventDefault();
            }
        }, true);
        root.addEventListener('drop', (e) => {
            const files = imageFiles(e.dataTransfer);
            if (files.length) {
                e.preventDefault();
                e.stopPropagation();
                handleFiles(files);
            }
        }, true);
        root.addEventListener('paste', (e) => {
            const files = imageFiles(e.clipboardData);
            if (files.length) {
                e.preventDefault();
                e.stopPropagation();
                handleFiles(files);
            }
        }, true);

        // আগে সেভ করা পোস্ট/draft লোড হলে একই নিয়ম (ব্লক লক + আগে-পরে ফাঁকা প্যারা)
        lockAndPad();
        editor.on('dataReady', lockAndPad);

        // লেখা বদলালে বা সোর্স মোডে গেলে ভাসমান bar সরানো
        editor.on('mode', hideBar);
        editor.on('key', (evt) => {
            if (evt.data && evt.data.keyCode === 27) {
                hideBar();
            }
        });
        window.addEventListener('scroll', positionBar, { passive: true });
        window.addEventListener('resize', positionBar);
        document.addEventListener('mousedown', (e) => {
            if (bar && bar.style.display !== 'none' && !bar.contains(e.target) && !root.contains(e.target)) {
                hideBar();
            }
        });

        // সেভের আগে ক্লিক-করা ছবির outline style যেন description এ না যায়
        const form = root.closest('form');
        if (form) {
            form.addEventListener('submit', hideBar, true);
        }
    }

    /* ---------------- Facebook পোস্ট ---------------- */

    let fbBusy = false;
    let fbRanges = null; // editor এর শেষ কার্সার/সিলেকশন (ইনপুটে ফোকাস গেলে হারায়, তাই মনে রাখি)

    function rememberCaret() {
        try {
            const sel = editor && editor.getSelection ? editor.getSelection() : null;
            const ranges = sel ? sel.getRanges() : null;
            if (ranges && ranges.length) {
                fbRanges = ranges;
            }
        } catch (e) { /* ignore */ }
    }

    function restoreCaret() {
        if (!fbRanges || !editor || !editor.getSelection) {
            return;
        }
        try {
            editor.focus();
            const sel = editor.getSelection();
            if (sel) {
                sel.selectRanges(fbRanges);
            }
        } catch (e) { /* ignore: কার্সার না মিললে আগের আচরণ */ }
    }

    function toggleFbRow(show) {
        if (!els.fbRow) {
            return;
        }
        els.fbRow.classList.toggle('hidden', !show);
        if (show) {
            els.fbUrl.value = '';
            els.fbUrl.focus();
        }
    }

    /** লিংক server এ যাচাই হয়ে marker হয়ে ফেরে; সেটা কার্সারের জায়গায় বসে। সেভের সময় server আসল iframe বানায়। */
    async function insertFacebook() {
        if (fbBusy) {
            return;
        }
        const raw = (els.fbUrl.value || '').trim();
        if (!raw) {
            setStatus('Facebook পোস্টের লিংক দিন।', 'error');

            return;
        }

        fbBusy = true;
        els.fbInsert.disabled = true;
        setStatus('লিংক যাচাই হচ্ছে…');
        try {
            const body = new FormData();
            body.append('url', raw);
            if (els.fbSize) {
                body.append('size', els.fbSize.value);
            }
            const res = await fetch(cfg.facebookUrl, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': cfg.csrf, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body,
                credentials: 'same-origin',
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok || !data.marker) {
                setStatus(data.message || 'লিংক ঠিক নয়, আবার চেষ্টা করুন।', 'error');

                return;
            }

            if (isMobile() && textarea) {
                insertMarkerAtCaret(data.marker);
            } else if (editor && editor.insertHtml) {
                restoreCaret();
                editor.focus();
                snapshot();
                const esc = data.marker.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                editor.insertHtml('<p>' + esc + '</p>');
                snapshot();
            } else {
                return;
            }
            setStatus('Facebook পোস্ট বসেছে। সেভের পর পোস্ট পেজে দেখা যাবে।', 'ok');
            toggleFbRow(false);
        } catch (e) {
            setStatus('নেটওয়ার্ক সমস্যা, আবার চেষ্টা করুন।', 'error');
        } finally {
            fbBusy = false;
            els.fbInsert.disabled = false;
        }
    }

    /* ---------------- প্রবেশ ---------------- */

    function init() {
        els.fbToggle = $('pci-fb-toggle');
        els.fbRow = $('pci-fb-row');
        els.fbUrl = $('pci-fb-url');
        els.fbSize = $('pci-fb-size');
        els.fbInsert = $('pci-fb-insert');
        els.fbCancel = $('pci-fb-cancel');
        if (els.fbToggle && els.fbRow && els.fbUrl && els.fbInsert && els.fbCancel) {
            els.fbToggle.addEventListener('click', () => toggleFbRow(els.fbRow.classList.contains('hidden')));
            els.fbCancel.addEventListener('click', () => toggleFbRow(false));
            els.fbInsert.addEventListener('click', insertFacebook);
            els.fbUrl.addEventListener('keydown', (e) => {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    insertFacebook();
                } else if (e.key === 'Escape') {
                    toggleFbRow(false);
                }
            });
        }

        els.add = $('pci-add');
        els.file = $('pci-file');
        els.status = $('pci-status');
        els.preview = $('pci-mobile-preview');
        if (!els.add || !els.file) {
            return;
        }

        els.add.addEventListener('click', () => {
            if (busy) {
                return;
            }
            targetSlider = null;
            els.file.value = '';
            els.file.click();
        });
        els.file.addEventListener('change', () => {
            const files = Array.from(els.file.files || []);
            els.file.value = '';
            if (files.length) {
                handleFiles(files);
            } else {
                targetSlider = null;
            }
        });
    }

    /**
     * blade এর editor প্রস্তুত হলে ডাকা হয়। desktop এ CKEditor instance, mobile এ shim আসে।
     */
    function attach(instance) {
        editor = instance;
        if (!els.add) {
            init();
        }

        if (isMobile()) {
            textarea = $(cfg.textareaId || 'editor');
            if (textarea) {
                if (textarea.value.indexOf('/posts/content/') !== -1) {
                    textarea.value = htmlToMarkers(textarea.value).replace(/^\n+/, '').replace(/\n{3,}/g, '\n\n');
                }
                textarea.addEventListener('input', schedulePreview);
                renderPreview();
            }

            return;
        }

        attachDesktop();
        if (editor && editor.on) {
            // কার্সার যেখানেই যাক মনে রাখি — Facebook কার্ড ঠিক ওই জায়গায় বসবে
            editor.on('selectionChange', rememberCaret);
        }
    }

    window.PostContentImages = { attach, htmlToMarkers };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();

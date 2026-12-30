/**
 * পোস্ট বিবরণের Facebook embed — উচ্চতা নিজে নিজে মিলিয়ে নেওয়ার জন্য Facebook এর SDK ব্যবহার।
 *
 * ডাটাবেসে/HTML এ সবসময় সার্ভারের বানানো নিরাপদ (sandboxed) iframe থাকে। JS চললে আমরা সেটাকে
 * হালকা placeholder দিয়ে বদলাই, আর পাঠক কার্ডের কাছাকাছি স্ক্রল করলে তবেই Facebook এর স্ক্রিপ্ট
 * (একবার) লোড করে কার্ড বানাই। তাই:
 *   - যে পেজে Facebook পোস্ট নেই, সেখানে Facebook এর কোনো স্ক্রিপ্ট লোড হয় না;
 *   - যে পেজে আছে, সেখানেও স্ক্রল করে কাছে না এলে লোড হয় না;
 *   - স্ক্রিপ্ট না এলে (adblock/নেটওয়ার্ক) আগের iframe ফেরত আসে, কার্ড ঠিকই দেখায়।
 */
const SDK_VERSION = 'v23.0';
const SDK_URL = 'https://connect.facebook.net/bn_IN/sdk.js';
const NEAR = '600px 0px'; // কার্ডের কতটুকু আগে লোড শুরু
const SDK_TIMEOUT_MS = 12000;
const RENDER_TIMEOUT_MS = 12000;

const items = []; // { wrap, iframe, done }
let sdkState = 'idle'; // idle | loading | ready | failed

function canonicalFacebookUrl(iframe) {
    try {
        const src = new URL(iframe.getAttribute('src') || '', location.href);
        if (src.protocol !== 'https:' || src.hostname !== 'www.facebook.com') {
            return null;
        }
        if (src.pathname !== '/plugins/post.php' && src.pathname !== '/plugins/video.php') {
            return null;
        }
        const href = new URL(src.searchParams.get('href') || '');
        if (href.protocol !== 'https:' || href.hostname !== 'www.facebook.com') {
            return null;
        }
        return { href: href.href, video: src.pathname.endsWith('video.php') };
    } catch (e) {
        return null;
    }
}

function restore(item) {
    if (item.done) {
        return;
    }
    item.done = true;
    if (item.wrap.isConnected) {
        item.wrap.replaceWith(item.iframe);
    }
}

function parseItem(item) {
    if (item.parsed || item.done) {
        return;
    }
    item.parsed = true;
    const box = item.wrap.querySelector('.fb-post, .fb-video');
    if (!box) {
        restore(item);
        return;
    }
    const avail = Math.round(item.wrap.getBoundingClientRect().width) || 500;
    box.setAttribute('data-width', String(Math.max(350, Math.min(500, avail))));

    try {
        window.FB.XFBML.parse(item.wrap);
    } catch (e) {
        restore(item);
        return;
    }

    // Facebook কার্ড না বানালে (iframe না এলে) পুরনো iframe ফেরত
    window.setTimeout(() => {
        if (!item.done && !item.wrap.querySelector('iframe')) {
            restore(item);
        }
    }, RENDER_TIMEOUT_MS);
}

function failAll() {
    sdkState = 'failed';
    items.forEach(restore);
}

function loadSdk() {
    if (sdkState !== 'idle') {
        return;
    }
    sdkState = 'loading';

    if (!document.getElementById('fb-root')) {
        const root = document.createElement('div');
        root.id = 'fb-root';
        document.body.appendChild(root);
    }

    window.fbAsyncInit = function () {
        try {
            window.FB.init({ xfbml: false, version: SDK_VERSION });
        } catch (e) {
            failAll();
            return;
        }
        sdkState = 'ready';
        items.filter((i) => i.visible).forEach(parseItem);
    };

    const s = document.createElement('script');
    s.async = true;
    s.defer = true;
    s.crossOrigin = 'anonymous';
    s.src = SDK_URL;
    s.onerror = failAll;
    document.head.appendChild(s);

    window.setTimeout(() => {
        if (sdkState === 'loading') {
            failAll();
        }
    }, SDK_TIMEOUT_MS);
}

function setup() {
    const iframes = Array.from(document.querySelectorAll('.post-description iframe.post-fb-embed'));
    if (!iframes.length) {
        return;
    }

    const io = 'IntersectionObserver' in window
        ? new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (!entry.isIntersecting) {
                    return;
                }
                const item = items.find((i) => i.wrap === entry.target);
                if (!item) {
                    return;
                }
                io.unobserve(entry.target);
                item.visible = true;
                if (sdkState === 'idle') {
                    loadSdk();
                } else if (sdkState === 'ready') {
                    parseItem(item);
                } else if (sdkState === 'failed') {
                    restore(item);
                }
            });
        }, { rootMargin: NEAR })
        : null;

    iframes.forEach((iframe) => {
        const info = canonicalFacebookUrl(iframe);
        if (!info || !io) {
            return; // বুঝতে না পারলে/পুরনো ব্রাউজারে iframe যেমন আছে তেমনই থাকুক
        }

        const wrap = document.createElement('div');
        wrap.className = 'post-fb-sdk';

        const box = document.createElement('div');
        box.className = info.video ? 'fb-video' : 'fb-post';
        box.setAttribute('data-href', info.href);
        box.setAttribute('data-width', '500');
        box.setAttribute('data-show-text', info.video ? 'false' : 'true');
        if (info.video) {
            box.setAttribute('data-allowfullscreen', 'true');
        }

        // SDK না এলে/আসার আগে — লিংক হিসেবে দেখায়
        const link = document.createElement('a');
        link.href = info.href;
        link.target = '_blank';
        link.rel = 'noopener noreferrer';
        link.textContent = 'Facebook এ দেখুন';
        link.className = 'post-fb-sdk__link';
        box.appendChild(link);

        wrap.appendChild(box);
        iframe.replaceWith(wrap);

        items.push({ wrap, iframe, done: false, parsed: false, visible: false });
        io.observe(wrap);
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', setup, { once: true });
} else {
    setup();
}

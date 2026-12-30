{{-- পোস্ট বিবরণে ছবি / স্লাইডার যোগের বাটন (create + edit)। JS: resources/js/post-content-images.js --}}
<div id="pci-root" class="mb-3">
    <div class="flex flex-wrap items-center gap-3">
        <button type="button" id="pci-add"
            class="inline-flex items-center gap-2 px-4 py-2.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium shadow-sm transition-colors">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 15.75l5.16-5.16a2.25 2.25 0 013.18 0l5.16 5.16m-1.5-1.5l1.41-1.41a2.25 2.25 0 013.18 0l2.25 2.25M3.75 21h16.5A1.5 1.5 0 0021.75 19.5v-15A1.5 1.5 0 0020.25 3H3.75a1.5 1.5 0 00-1.5 1.5v15A1.5 1.5 0 003.75 21zM15.75 8.25h.008v.008h-.008V8.25z"/></svg>
            ছবি যোগ করুন
        </button>
        <button type="button" id="pci-fb-toggle"
            class="inline-flex items-center gap-2 px-4 py-2.5 rounded-lg bg-sky-600 hover:bg-sky-700 text-white text-sm font-medium shadow-sm transition-colors">
            <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path d="M13.5 21v-7.5h2.6l.4-3h-3V8.6c0-.87.24-1.46 1.5-1.46h1.6V4.46A21 21 0 0014.3 4.3c-2.3 0-3.8 1.4-3.8 3.9v2.3H8v3h2.5V21h3z"/></svg>
            Facebook পোস্ট যোগ করুন
        </button>
        <span id="pci-status" class="text-xs text-slate-500 dark:text-slate-400" aria-live="polite"></span>
    </div>
    <div id="pci-fb-row" class="hidden mt-3 flex flex-col gap-2 sm:flex-row sm:items-center">
        <input type="text" id="pci-fb-url" inputmode="url" autocomplete="off" spellcheck="false" maxlength="3000"
            placeholder="Facebook পোস্টের লিংক এখানে বসান (https://www.facebook.com/…)"
            class="flex-1 min-w-0 rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-sm">
        <label class="flex items-center gap-2 text-sm text-slate-600 dark:text-slate-300 whitespace-nowrap">
            কার্ডের উচ্চতা
            <select id="pci-fb-size" class="rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-2 py-2 text-sm">
                <option value="250">খুব ছোট (২৫০)</option>
                <option value="300">৩০০</option>
                <option value="350" selected>ছোট (৩৫০) — ডিফল্ট</option>
                <option value="400">৪০০</option>
                <option value="450">৪৫০</option>
                <option value="500">মাঝারি (৫০০)</option>
                <option value="550">৫৫০</option>
                <option value="600">৬০০</option>
                <option value="640">বড় (৬৪০)</option>
                <option value="700">৭০০</option>
                <option value="800">অনেক বড় (৮০০)</option>
                <option value="1000">খুব বড় (১০০০)</option>
            </select>
        </label>
        <div class="flex gap-2">
            <button type="button" id="pci-fb-insert" class="px-4 py-2 rounded-lg bg-sky-600 hover:bg-sky-700 text-white text-sm font-medium">বসান</button>
            <button type="button" id="pci-fb-cancel" class="px-4 py-2 rounded-lg border border-slate-300 dark:border-slate-700 text-sm">বাতিল</button>
        </div>
    </div>
    <p class="mt-1.5 ml-0.5 text-xs text-slate-500 dark:text-slate-400">
        <span class="block mb-1">কার্ড ডিফল্ট ছোট (৩৫০) বসে। ছবিওয়ালা বা লম্বা পোস্টে নিচের অংশ কেটে গেলে বড় মাপ বেছে নিন; নিচে বেশি ফাঁকা দেখালে ছোট মাপ। সেভ করে পোস্ট পেজে দেখে নিন। ভিডিওতে এটা লাগে না।</span>
        একটি ছবি বাছলে একক ছবি বসবে, একসাথে একাধিক ছবি বাছলে স্লাইডার হবে। ছবি বসবে লেখার কার্সার যেখানে আছে সেখানে।
        <span class="hidden md:inline">ছবিতে ক্লিক করলে সাজানোর অপশন আসবে; ছবি টেনে এনে ছেড়ে দিলেও হয়।</span>
    </p>
    <input type="file" id="pci-file" accept="image/*" multiple class="hidden">
    <div id="pci-mobile-preview" class="hidden mt-3 p-3 rounded-lg bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700"></div>
</div>

<script>
    window.PostContentImagesConfig = {
        uploadUrl: @json(route('admin.posts.content-image')),
        facebookUrl: @json(route('admin.posts.facebook-embed')),
        csrf: @json(csrf_token()),
        textareaId: 'editor',
    };
</script>

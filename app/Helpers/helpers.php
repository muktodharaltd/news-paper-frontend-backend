<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

if (! function_exists('front_home_url')) {
    /**
     * ফ্রন্ট হোমপেজের সম্পূর্ণ URL (সাবডিরেক্টরি যেমন …/public/ সহ)।
     * ওয়েব রিকোয়েস্টে `url('/')` — URL::forceRootUrl() থাকলে লোগো/লিংক ব্রাউজারের হোস্টের সাথে মিলবে।
     * কনসোলে config('app.url') প্রাধান্য।
     */
    function front_home_url(): string
    {
        if (! app()->runningInConsole()) {
            try {
                return rtrim((string) url('/'), '/') . '/';
            } catch (\Throwable) {
                // fall through
            }
        }

        $configured = rtrim((string) config('app.url', ''), '/');
        if ($configured !== '') {
            return $configured . '/';
        }

        if (! app()->runningInConsole()) {
            try {
                $root = request()->root();
                if (is_string($root) && $root !== '') {
                    return rtrim($root, '/') . '/';
                }
            } catch (\Throwable) {
                // fall through
            }
        }

        try {
            return rtrim((string) url('/'), '/') . '/';
        } catch (\Throwable) {
            return '/';
        }
    }
}

if (! function_exists('storage_image_url')) {
    /**
     * ইমেজ URL: নতুন আপলোড public/posts ইত্যাদিতে; পুরনো storage/app/public → /storage/...
     * শুধু is_file() নির্ভর না — কিছু সার্ভারে false হলেও ফাইল public এ থাকে, তখন ভুলে /storage/ চলে যেত।
     */
    function storage_image_url(?string $path): string
    {
        if (! $path) {
            return '';
        }
        if (Str::startsWith($path, ['http://', 'https://'])) {
            return $path;
        }

        $path = ltrim($path, '/');

        $directPublicPrefixes = ['posts/', 'videos/', 'galleries/', 'users/', 'advertisements/', 'pages/', 'meta/', 'photocard-ads/'];
        $isManagedUploadPath = false;
        foreach ($directPublicPrefixes as $prefix) {
            if (str_starts_with($path, $prefix)) {
                $isManagedUploadPath = true;
                break;
            }
        }

        if ($isManagedUploadPath && is_file(public_path($path))) {
            return asset($path);
        }

        if (Storage::disk('public')->exists($path)) {
            return asset('storage/' . $path);
        }

        if ($isManagedUploadPath) {
            return asset($path);
        }

        return asset('storage/' . $path);
    }
}

if (! function_exists('share_og_image_url')) {
    /**
     * Facebook/Open Graph শেয়ার ইমেজ — absolute HTTPS URL।
     * একই ফাইল অনেক পোস্টে থাকলেও FB cache আলাদা রাখতে ?og=&v= যোগ।
     */
    function share_og_image_url(?string $path, int|string|null $entityKey = null, int|string|null $version = null): string
    {
        if (! $path) {
            return '';
        }

        $url = storage_image_url($path);
        if ($url === '') {
            return '';
        }

        if (! Str::startsWith($url, ['http://', 'https://'])) {
            $url = url($url);
        }

        $url = str_replace('http://', 'https://', $url);

        $query = [];
        if ($entityKey !== null && (string) $entityKey !== '') {
            $query['og'] = (string) $entityKey;
        }
        if ($version !== null && (string) $version !== '') {
            $query['v'] = (string) $version;
        }

        if ($query !== []) {
            $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($query);
        }

        return $url;
    }
}

if (! function_exists('storage_image_src')) {
    /**
     * ফ্রন্টএন্ড embed — storage_image_url এর মতোই path (live এ ভুল /storage/ path রোধ)।
     */
    function storage_image_src(?string $path): string
    {
        if (! $path) {
            return '';
        }

        if (Str::startsWith($path, ['http://', 'https://'])) {
            $parts = parse_url($path);

            return ($parts['path'] ?? '/') . (isset($parts['query']) && $parts['query'] !== '' ? '?' . $parts['query'] : '');
        }

        $path = ltrim($path, '/');

        $directPublicPrefixes = ['posts/', 'videos/', 'galleries/', 'users/', 'advertisements/', 'pages/', 'meta/', 'photocard-ads/'];
        $isManagedUploadPath = false;
        foreach ($directPublicPrefixes as $prefix) {
            if (str_starts_with($path, $prefix)) {
                $isManagedUploadPath = true;
                break;
            }
        }

        if ($isManagedUploadPath && is_file(public_path($path))) {
            return '/' . $path;
        }

        if (Storage::disk('public')->exists($path)) {
            return '/storage/' . $path;
        }

        if ($isManagedUploadPath) {
            return '/' . $path;
        }

        return '/storage/' . $path;
    }
}

if (! function_exists('photocard_icon_src')) {
    /**
     * ফটোকার্ড ওয়াটারমার্ক — শুধু সাইট আইকন (favicon); লোগো footer-এ আলাদা।
     */
    function photocard_icon_src(?\App\Models\SiteMeta $meta): string
    {
        if (! $meta || ! filled($meta->site_icon)) {
            return '';
        }

        return storage_image_src($meta->site_icon);
    }
}

if (! function_exists('site_icon_local_path')) {
    /** সাইট আইকন ফাইলের absolute path (public বা storage disk)। */
    function site_icon_local_path(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        if (Str::startsWith($path, ['http://', 'https://'])) {
            return null;
        }

        $path = ltrim($path, '/');
        $publicFile = public_path($path);

        if (is_file($publicFile)) {
            return $publicFile;
        }

        $storageFile = storage_path('app/public/' . $path);

        if (is_file($storageFile)) {
            return $storageFile;
        }

        return null;
    }
}

if (! function_exists('site_icon_embed_payload')) {
    /**
     * Placeholder-এর জন্য ছোট inline icon bytes (GD resize; আলাদা request লাগে না)।
     *
     * @return array{mime: string, bytes: string}|null
     */
    function site_icon_embed_payload(string $full): ?array
    {
        $raw = @file_get_contents($full);

        if ($raw === false || $raw === '') {
            return null;
        }

        $mime = @mime_content_type($full) ?: 'image/png';

        if (str_contains($mime, 'svg')) {
            return ['mime' => 'image/svg+xml', 'bytes' => $raw];
        }

        if (! function_exists('imagecreatefromstring') || ! function_exists('imagepng')) {
            return strlen($raw) <= 120 * 1024 ? ['mime' => $mime, 'bytes' => $raw] : null;
        }

        $src = @imagecreatefromstring($raw);

        if (! $src) {
            return strlen($raw) <= 120 * 1024 ? ['mime' => $mime, 'bytes' => $raw] : null;
        }

        $width = imagesx($src);
        $height = imagesy($src);
        $maxSide = 128;
        $scale = min($maxSide / max(1, $width), $maxSide / max(1, $height), 1);
        $targetW = max(1, (int) round($width * $scale));
        $targetH = max(1, (int) round($height * $scale));

        $dst = imagecreatetruecolor($targetW, $targetH);

        if (! $dst) {
            imagedestroy($src);

            return strlen($raw) <= 120 * 1024 ? ['mime' => $mime, 'bytes' => $raw] : null;
        }

        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
        imagefilledrectangle($dst, 0, 0, $targetW, $targetH, $transparent);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $targetW, $targetH, $width, $height);
        imagedestroy($src);

        ob_start();
        imagepng($dst, null, 7);
        $png = ob_get_clean();
        imagedestroy($dst);

        if (! is_string($png) || $png === '') {
            return null;
        }

        return ['mime' => 'image/png', 'bytes' => $png];
    }
}

if (! function_exists('site_icon_data_uri')) {
    /**
     * সাইট আইকন — inline data URI (আলাদা HTTP request ছাড়া, placeholder তৎক্ষণাৎ)।
     */
    function site_icon_data_uri(?\App\Models\SiteMeta $meta = null): ?string
    {
        static $cache = [];

        $meta = $meta ?? site_meta_record();
        $path = $meta?->site_icon;

        if (! filled($path)) {
            return null;
        }

        $full = site_icon_local_path($path);

        if (! $full) {
            return null;
        }

        $cacheKey = $full . ':' . (string) @filemtime($full);

        if (isset($cache[$cacheKey])) {
            return $cache[$cacheKey];
        }

        $payload = site_icon_embed_payload($full);

        if (! $payload) {
            return $cache[$cacheKey] = null;
        }

        return $cache[$cacheKey] = 'data:' . $payload['mime'] . ';base64,' . base64_encode($payload['bytes']);
    }
}

if (! function_exists('site_icon_placeholder_css')) {
    /** img-placeholder ::before — CSS background-image value (তৎক্ষণাৎ দেখায়)। */
    function site_icon_placeholder_css(?\App\Models\SiteMeta $meta = null): string
    {
        $dataUri = site_icon_data_uri($meta);

        if ($dataUri !== null) {
            return 'url("' . $dataUri . '")';
        }

        $path = ($meta ?? site_meta_record())?->site_icon;

        if (filled($path)) {
            return 'url("' . e(storage_image_url($path)) . '")';
        }

        return 'none';
    }
}

if (! function_exists('store_public_upload')) {
    /**
     * আপলোড ফাইল public/{directory}/ এ সেভ করে DB তে রাখার জন্য রিলেটিভ পাথ রিটার্ন করে।
     */
    function store_public_upload(UploadedFile $file, string $directory): string
    {
        $directory = trim($directory, '/');
        $targetDir = public_path($directory);
        if (! is_dir($targetDir)) {
            mkdir($targetDir, 0755, true);
        }
        $filename = $file->hashName();
        $file->move($targetDir, $filename);

        return $directory . '/' . $filename;
    }
}

if (! function_exists('post_featured_image_spec')) {
    /**
     * পোস্ট ফিচার্ড ইমেজ — ১৬:৯, সাইটে সেভ/দেখানোর স্ট্যান্ডার্ড সাইজ।
     */
    function post_featured_image_spec(): array
    {
        return [
            'width' => 900,
            'height' => 506,
            'jpeg_quality' => 85,
        ];
    }
}

if (! function_exists('apply_exif_orientation_to_gd')) {
    function apply_exif_orientation_to_gd(\GdImage $image, int $orientation): \GdImage
    {
        $rotated = match ($orientation) {
            2 => (imageflip($image, IMG_FLIP_HORIZONTAL) ? $image : $image),
            3 => imagerotate($image, 180, 0),
            4 => (imageflip($image, IMG_FLIP_VERTICAL) ? $image : $image),
            5 => tap(imagerotate($image, -90, 0), function ($img) {
                if ($img instanceof \GdImage) {
                    imageflip($img, IMG_FLIP_HORIZONTAL);
                }
            }),
            6 => imagerotate($image, -90, 0),
            7 => tap(imagerotate($image, 90, 0), function ($img) {
                if ($img instanceof \GdImage) {
                    imageflip($img, IMG_FLIP_HORIZONTAL);
                }
            }),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };

        if ($rotated instanceof \GdImage && $rotated !== $image) {
            imagedestroy($image);

            return $rotated;
        }

        return $image;
    }
}

if (! function_exists('create_gd_image_from_path')) {
    function create_gd_image_from_path(string $path, ?string $mime = null): ?\GdImage
    {
        if (! extension_loaded('gd')) {
            return null;
        }

        $mime = $mime ?: (mime_content_type($path) ?: '');

        $image = match (true) {
            str_contains($mime, 'jpeg'), str_contains($mime, 'jpg') => @imagecreatefromjpeg($path),
            str_contains($mime, 'png') => @imagecreatefrompng($path),
            str_contains($mime, 'webp') => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            str_contains($mime, 'gif') => @imagecreatefromgif($path),
            default => false,
        };

        if (! $image instanceof \GdImage) {
            return null;
        }

        if (
            function_exists('exif_read_data')
            && (str_contains($mime, 'jpeg') || str_contains($mime, 'jpg'))
        ) {
            $exif = @exif_read_data($path);
            $orientation = (int) ($exif['Orientation'] ?? 0);
            if ($orientation > 1) {
                $image = apply_exif_orientation_to_gd($image, $orientation);
            }
        }

        return $image;
    }
}

if (! function_exists('encode_post_featured_jpeg')) {
    function encode_post_featured_jpeg(\GdImage $image): ?string
    {
        ob_start();
        $quality = (int) post_featured_image_spec()['jpeg_quality'];
        $ok = imagejpeg($image, null, $quality);
        $data = ob_get_clean();

        return ($ok && is_string($data) && $data !== '') ? $data : null;
    }
}

if (! function_exists('resize_image_to_post_featured_binary')) {
    /**
     * যেকোনো ইমেজ ১৬:৯ center-cover করে ৬০০×৩৩৮ JPEG বাইনারি রিটার্ন করে।
     */
    function resize_image_to_post_featured_binary(string $sourcePath, ?string $mime = null): ?string
    {
        $image = create_gd_image_from_path($sourcePath, $mime);
        if (! $image instanceof \GdImage) {
            return null;
        }

        $spec = post_featured_image_spec();
        $targetW = (int) $spec['width'];
        $targetH = (int) $spec['height'];
        $targetRatio = $targetW / $targetH;

        $srcW = imagesx($image);
        $srcH = imagesy($image);

        if ($srcW < 1 || $srcH < 1) {
            imagedestroy($image);

            return null;
        }

        $srcRatio = $srcW / $srcH;
        $ratioTolerance = 0.03;

        if (abs($srcRatio - $targetRatio) <= $ratioTolerance) {
            $cropX = 0;
            $cropY = 0;
            $cropW = $srcW;
            $cropH = $srcH;
        } elseif ($srcRatio > $targetRatio) {
            $cropH = $srcH;
            $cropW = (int) round($srcH * $targetRatio);
            $cropX = (int) round(($srcW - $cropW) / 2);
            $cropY = 0;
        } else {
            $cropW = $srcW;
            $cropH = (int) round($srcW / $targetRatio);
            $cropX = 0;
            $cropY = (int) round(($srcH - $cropH) / 2);
        }

        $dest = imagecreatetruecolor($targetW, $targetH);
        if (! $dest instanceof \GdImage) {
            imagedestroy($image);

            return null;
        }

        imagecopyresampled(
            $dest,
            $image,
            0,
            0,
            $cropX,
            $cropY,
            $targetW,
            $targetH,
            $cropW,
            $cropH,
        );
        imagedestroy($image);

        $binary = encode_post_featured_jpeg($dest);
        imagedestroy($dest);

        return $binary;
    }
}

if (! function_exists('store_post_featured_upload')) {
    /**
     * পোস্ট ফিচার্ড ইমেজ আপলোড — ৬০০×৩৩৮ JPEG এ রিসাইজ করে public/posts/ এ সেভ।
     */
    function store_post_featured_upload(UploadedFile $file): string
    {
        $directory = 'posts';
        $targetDir = public_path($directory);
        if (! is_dir($targetDir)) {
            mkdir($targetDir, 0755, true);
        }

        $binary = resize_image_to_post_featured_binary(
            $file->getRealPath() ?: '',
            $file->getMimeType() ?: null,
        );

        if ($binary !== null) {
            $filename = Str::uuid()->toString() . '.jpg';
            file_put_contents($targetDir . '/' . $filename, $binary);

            return $directory . '/' . $filename;
        }

        return store_public_upload($file, $directory);
    }
}

if (! function_exists('delete_uploaded_media')) {
    /**
     * public/ বা পুরনো storage disk — যেখানে ফাইল আছে সেখান থেকে মুছে দেয়।
     */
    function delete_uploaded_media(?string $path): void
    {
        if (! $path || Str::startsWith($path, ['http://', 'https://'])) {
            return;
        }
        $path = ltrim($path, '/');
        $full = public_path($path);
        if (is_file($full)) {
            @unlink($full);

            return;
        }
        if (Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }
}

if (! function_exists('published_at')) {
    /**
     * Format published date/time for detail pages (বাংলা মাস + বাংলা সংখ্যা).
     * Database এ যে মান সেভ আছে সেটাই দেখায় (কোনো টাইমজোন পরিবর্তন নেই).
     * $date null হলে খালি স্ট্রিং রিটার্ন করে।
     */
    function published_at($date, string $format = 'd M Y, H:i'): string
    {
        if (! $date) {
            return '';
        }

        $months = [
            'Jan' => 'জানুয়ারি',
            'Feb' => 'ফেব্রুয়ারি',
            'Mar' => 'মার্চ',
            'Apr' => 'এপ্রিল',
            'May' => 'মে',
            'Jun' => 'জুন',
            'Jul' => 'জুলাই',
            'Aug' => 'আগস্ট',
            'Sep' => 'সেপ্টেম্বর',
            'Oct' => 'অক্টোবর',
            'Nov' => 'নভেম্বর',
            'Dec' => 'ডিসেম্বর',
        ];

        $formatted = $date->format($format);

        foreach ($months as $en => $bn) {
            $formatted = str_replace($en, $bn, $formatted);
        }

        $bnDigits = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];

        return str_replace(range(0, 9), $bnDigits, $formatted);
    }
}

if (! function_exists('bangla_diff_for_humans')) {
    function bangla_diff_for_humans($date): string
    {
        if (! $date) {
            return '';
        }

        \Carbon\Carbon::setLocale('bn');
        $bnDigits = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];

        return str_replace(range(0, 9), $bnDigits, $date->diffForHumans());
    }
}

if (! function_exists('to_bangla_digits')) {
    function to_bangla_digits(string|int $value): string
    {
        return str_replace(range(0, 9), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'], (string) $value);
    }
}

if (! function_exists('list_published_at')) {
    /**
     * তালিকা পেজের তারিখ:
     * - ২৪ ঘণ্টার মধ্যে: "২২ ঘণ্টা ৪ মিনিট আগে"
     * - ২৪ ঘণ্টা পরে: "১২ আগস্ট ২০২৬"
     */
    function list_published_at($date): string
    {
        if (! $date) {
            return '';
        }

        $carbon = $date instanceof \Carbon\Carbon
            ? $date->copy()
            : \Carbon\Carbon::parse($date);

        if ($carbon->greaterThan(now())) {
            return published_at($carbon, 'd M Y');
        }

        $totalMinutes = (int) $carbon->diffInMinutes(now());

        if ($totalMinutes < 24 * 60) {
            if ($totalMinutes < 1) {
                return 'এইমাত্র';
            }

            if ($totalMinutes < 60) {
                return to_bangla_digits($totalMinutes) . ' মিনিট আগে';
            }

            $hours = intdiv($totalMinutes, 60);
            $minutes = $totalMinutes % 60;

            if ($minutes > 0) {
                return to_bangla_digits($hours) . ' ঘণ্টা ' . to_bangla_digits($minutes) . ' মিনিট আগে';
            }

            return to_bangla_digits($hours) . ' ঘণ্টা আগে';
        }

        return published_at($carbon, 'd M Y');
    }
}

if (! function_exists('post_list_meta_parts')) {
    /**
     * তালিকায় meta line-এর অংশগুলো: [ক্যাটাগরি, রিপোর্টার/ডেস্ক, সময়]।
     *
     * @return array<int, string>
     */
    function post_list_meta_parts($post): array
    {
        $parts = [];

        $categoryName = trim((string) optional($post->categories->first())->name);
        if ($categoryName !== '') {
            $parts[] = $categoryName;
        }

        $reporterLabel = reporter_display_label($post->reporter);
        if ($reporterLabel !== '') {
            $parts[] = $reporterLabel;
        }

        if ($post->created_at) {
            $parts[] = list_published_at($post->created_at);
        }

        return $parts;
    }
}

if (! function_exists('post_list_meta_line')) {
    /**
     * তালিকায়: ক্যাটাগরি | রিপোর্টার/ডেস্ক | সময় (বাংলায়)।
     */
    function post_list_meta_line($post): string
    {
        return implode(' | ', post_list_meta_parts($post));
    }
}

if (! function_exists('category_url')) {
    /**
     * Build category listing page URL (parent or child category).
     */
    function category_url($category): string
    {
        if (! $category || ! $category->slug) {
            return url('/');
        }
        if ($category->parent_id && $category->relationLoaded('parent') && $category->parent) {
            return route('category.show.child', [$category->parent->slug, $category->slug]);
        }

        return route('category.show', $category->slug);
    }
}

if (! function_exists('ad_queue_display_get')) {
    function ad_queue_display_get(?\App\Models\Advertisement $ad): ?int
    {
        if (! $ad) {
            return null;
        }
        if (! isset($GLOBALS['__adQueueDisplayMap']) || ! is_array($GLOBALS['__adQueueDisplayMap'])) {
            $GLOBALS['__adQueueDisplayMap'] = [];
        }

        return $GLOBALS['__adQueueDisplayMap'][spl_object_id($ad)] ?? null;
    }
}

if (! function_exists('ad_queue_display_set')) {
    function ad_queue_display_set(\App\Models\Advertisement $ad, int $queueItemId): void
    {
        if (! isset($GLOBALS['__adQueueDisplayMap']) || ! is_array($GLOBALS['__adQueueDisplayMap'])) {
            $GLOBALS['__adQueueDisplayMap'] = [];
        }
        $GLOBALS['__adQueueDisplayMap'][spl_object_id($ad)] = $queueItemId;
    }
}

if (! function_exists('advertisement_bump_view_once')) {
    /**
     * একই HTTP রিকোয়েস্টে একই অ্যাড আইডিতে একবারই views_count বাড়ে।
     */
    function advertisement_bump_view_once(?\App\Models\Advertisement $ad): void
    {
        if (! $ad || app()->runningInConsole()) {
            return;
        }
        $visible = filled($ad->image) || filled($ad->video_youtube_id);
        if (! $visible) {
            return;
        }
        try {
            $req = request();
        } catch (\Throwable) {
            return;
        }
        if (! $req) {
            return;
        }
        $queueId = ad_queue_display_get($ad);
        $key = $queueId !== null ? 'q:' . $queueId : 'a:' . $ad->id;
        $keys = $req->attributes->get('advertisement_view_bumped_keys', []);
        if (! is_array($keys)) {
            $keys = [];
        }
        if (in_array($key, $keys, true)) {
            return;
        }
        $req->attributes->set('advertisement_view_bumped_keys', array_merge($keys, [$key]));
        if ($queueId !== null) {
            \App\Models\AdvertisementQueueItem::query()->whereKey($queueId)->increment('views_count');
        } else {
            \App\Models\Advertisement::query()->whereKey($ad->id)->increment('views_count');
        }
    }
}

if (! function_exists('advertisement_record_views_for_models')) {
    /**
     * @param  iterable<\App\Models\Advertisement>  $advertisements
     */
    function advertisement_record_views_for_models(iterable $advertisements): void
    {
        foreach ($advertisements as $ad) {
            if ($ad instanceof \App\Models\Advertisement) {
                advertisement_bump_view_once($ad);
            }
        }
    }
}

if (! function_exists('advertisement_click_url')) {
    /**
     * ফ্রন্টে অ্যাড ক্লিক ট্র্যাকিং URL (রিলেটিভ)। টার্গেট লিংক খালি হলেও ক্লিক কাউন্ট হবে; রিডাইরেক্ট হোমে।
     */
    function advertisement_click_url(?\App\Models\Advertisement $ad): string
    {
        if (! $ad || ! $ad->id) {
            return '#';
        }
        $queueId = ad_queue_display_get($ad);
        if ($queueId !== null) {
            $sig = hash_hmac('sha256', 'queue:' . (string) $queueId, (string) config('app.key'));

            return route('advertisement.queue-click', ['queueItem' => $queueId, 's' => $sig], false);
        }
        $sig = hash_hmac('sha256', (string) $ad->id, (string) config('app.key'));

        return route('advertisement.click', ['advertisement' => $ad->id, 's' => $sig], false);
    }
}

if (! function_exists('normalize_google_adsense_client')) {
    /**
     * AdSense Publisher ID — pub- / ca-pub- / শুধু সংখ্যা → ca-pub-XXXXXXXX
     */
    function normalize_google_adsense_client(?string $raw): ?string
    {
        $raw = trim((string) ($raw ?? ''));

        if ($raw === '') {
            return null;
        }

        if (preg_match('/^(?:ca-pub-|pub-)(\d+)$/i', preg_replace('/\s+/', '', $raw), $m)) {
            return 'ca-pub-' . $m[1];
        }

        if (preg_match('/^\d+$/', preg_replace('/\s+/', '', $raw))) {
            return 'ca-pub-' . preg_replace('/\s+/', '', $raw);
        }

        return null;
    }
}

if (! function_exists('google_adsense_client')) {
    /**
     * Google AdSense publisher client ID (ca-pub-xxxxxxxx).
     */
    function google_adsense_client(): ?string
    {
        return normalize_google_adsense_client(optional(site_meta_record())->google_adsense_client ?? null);
    }
}

if (! function_exists('google_adsense_configured')) {
    /**
     * SEO & Meta-তে Client ID সেট আছে কিনা।
     */
    function google_adsense_configured(): bool
    {
        return filled(google_adsense_client());
    }
}

if (! function_exists('normalize_google_adsense_slot')) {
    /**
     * AdSense unit Slot ID — শুধু সংখ্যা রাখে।
     */
    function normalize_google_adsense_slot(?string $raw): ?string
    {
        $slot = preg_replace('/\D+/', '', trim((string) ($raw ?? '')));

        return $slot !== '' ? $slot : null;
    }
}

if (! function_exists('google_adsense_default_slot')) {
    /**
     * Strip/banner Slot ID (header, below menu, hero_below ইত্যাদি)।
     */
    function google_adsense_default_slot(): ?string
    {
        return normalize_google_adsense_slot(optional(site_meta_record())->google_adsense_default_slot ?? null);
    }
}

if (! function_exists('google_adsense_strip_slot')) {
    function google_adsense_strip_slot(): ?string
    {
        return google_adsense_default_slot();
    }
}

if (! function_exists('google_adsense_box_slot')) {
    /**
     * Sidebar/box Slot ID (hero_right, details_right ইত্যাদি)।
     */
    function google_adsense_box_slot(): ?string
    {
        return normalize_google_adsense_slot(optional(site_meta_record())->google_adsense_box_slot ?? null)
            ?? google_adsense_strip_slot();
    }
}

if (! function_exists('google_adsense_inline_slot')) {
    /**
     * বিবরণের ভিতর inline Slot ID।
     */
    function google_adsense_inline_slot(): ?string
    {
        return normalize_google_adsense_slot(optional(site_meta_record())->google_adsense_inline_slot ?? null)
            ?? google_adsense_box_slot();
    }
}

if (! function_exists('google_adsense_slot_for')) {
    /**
     * প্রতি advertisement slot-এর নিজস্ব Google Slot ID (Admin-এ save করা)।
     * এক পেজে সব ad দেখাতে প্রতিটি slot-এ আলাদা ID দিন।
     *
     * @param  'strip'|'box'|'inline'  $context  (শুধু ad_show_google dedup-এ ব্যবহার)
     */
    function google_adsense_slot_for(?\App\Models\Advertisement $ad, string $context = 'strip'): ?string
    {
        return normalize_google_adsense_slot($ad?->google_ad_slot ?? null);
    }
}

if (! function_exists('ad_show_google')) {
    /**
     * ফ্রন্টে Google Ad দেখানো।
     * আলাদা Slot ID থাকলে পেজে সব slot দেখাবে; একই ID দুইবার থাকলে শুধু প্রথমটা।
     *
     * @param  'strip'|'box'|'inline'  $context
     */
    function ad_show_google(?\App\Models\Advertisement $ad, string $context = 'strip'): bool
    {
        if (! $ad || ! $ad->displayUsesGoogleAd()) {
            return false;
        }

        static $claimed = [];
        static $usedSlotIds = [];

        $key = (string) ($ad->slug ?? $ad->id);
        if (array_key_exists($key, $claimed)) {
            return $claimed[$key];
        }

        $slotId = google_adsense_slot_for($ad, $context);
        if ($slotId && isset($usedSlotIds[$slotId])) {
            return $claimed[$key] = false;
        }

        if ($slotId) {
            $usedSlotIds[$slotId] = true;
        }

        return $claimed[$key] = true;
    }
}

if (! function_exists('ad_media_spec_dimensions')) {
    /**
     * config/advertisement_slots media_specs.size → ['width' => int, 'height' => int]
     *
     * @param  array{ratio?: string, size?: string, note?: string}|null  $spec
     * @return array{width: int, height: int}|null
     */
    function ad_media_spec_dimensions(?array $spec): ?array
    {
        $size = is_array($spec) ? ($spec['size'] ?? null) : null;
        if (! is_string($size) || $size === '') {
            return null;
        }

        if (! preg_match('/(\d+)\s*[×x]\s*(\d+)/u', $size, $matches)) {
            return null;
        }

        return [
            'width' => (int) $matches[1],
            'height' => (int) $matches[2],
        ];
    }
}

if (! function_exists('ad_slot_box_style')) {
    /**
     * Advertisement slot box — config size = min & max (local + Google একই)।
     *
     * @param  'strip'|'full-strip'|'box'  $layout  strip = container banner; full-strip = site full width; box = sidebar/inline
     */
    function ad_slot_box_style(?\App\Models\Advertisement $ad, string $layout = 'strip'): string
    {
        $dims = ad_media_spec_dimensions($ad?->mediaSpec());
        if (! $dims) {
            $stripMobileH = 90;
            $boxMobileH = 240;

            if ($layout === 'full-strip') {
                return "width:100%;max-width:100%;height:90px;min-height:90px;max-height:90px;--ad-max-width:100%;--ad-max-height:90px;--ad-aspect-ratio:1300/90;--ad-mobile-max-width:100%;--ad-mobile-max-height:{$stripMobileH}px;";
            }

            return $layout === 'strip'
                ? "width:100%;height:90px;min-height:90px;max-height:90px;--ad-max-width:100%;--ad-max-height:90px;--ad-aspect-ratio:1300/90;--ad-mobile-max-width:100%;--ad-mobile-max-height:{$stripMobileH}px;"
                : "width:100%;aspect-ratio:4/3;max-height:240px;--ad-max-width:100%;--ad-max-height:240px;--ad-aspect-ratio:4/3;--ad-mobile-max-width:100%;--ad-mobile-max-height:{$boxMobileH}px;";
        }

        $width = $dims['width'];
        $height = $dims['height'];
        $mobileMaxH = $layout === 'strip' || $layout === 'full-strip' ? $height : min($height, 240);
        $mobileVars = "--ad-mobile-max-width:100%;--ad-mobile-max-height:{$mobileMaxH}px;";
        $aspectVar = "--ad-aspect-ratio:{$width}/{$height};";

        if ($layout === 'full-strip') {
            return "width:100%;max-width:100%;height:{$height}px;min-height:{$height}px;max-height:{$height}px;--ad-max-width:100%;--ad-max-height:{$height}px;{$aspectVar}{$mobileVars}";
        }

        if ($layout === 'strip') {
            return "width:100%;max-width:{$width}px;height:{$height}px;min-height:{$height}px;max-height:{$height}px;margin-left:auto;margin-right:auto;--ad-max-width:{$width}px;--ad-max-height:{$height}px;{$aspectVar}{$mobileVars}";
        }

        return "width:100%;max-width:{$width}px;aspect-ratio:{$width}/{$height};max-height:{$height}px;margin-left:auto;margin-right:auto;--ad-max-width:{$width}px;--ad-max-height:{$height}px;{$aspectVar}{$mobileVars}";
    }
}

if (! function_exists('ad_google_unit_options')) {
    /**
     * Google AdSense unit — responsive; upload spec ≠ request size (sidebar ~300px)।
     *
     * @param  'strip'|'box'  $layout
     * @return array{format: string, responsive: bool, width: ?int, height: ?int, ins_min_height: int}
     */
    function ad_google_unit_options(?\App\Models\Advertisement $ad, string $layout = 'strip'): array
    {
        $dims = ad_media_spec_dimensions($ad?->mediaSpec());

        if ($layout === 'strip') {
            $minH = $dims['height'] ?? 90;

            return [
                'format' => 'auto',
                'responsive' => true,
                'width' => null,
                'height' => null,
                'ins_min_height' => $minH,
            ];
        }

        $specW = max(1, $dims['width'] ?? 300);
        $specH = max(1, $dims['height'] ?? 250);
        $displayW = min(300, $specW);
        $minH = (int) max(90, min(250, round($displayW * $specH / $specW)));

        return [
            'format' => 'auto',
            'responsive' => true,
            'width' => null,
            'height' => null,
            'ins_min_height' => $minH,
        ];
    }
}

if (! function_exists('ad_has_media')) {
    /**
     * অ্যাডে দেখানোর মতো মিডিয়া আছে কিনা (ইমেজ, GIF, ভিডিও ফাইল, YouTube)।
     */
    function ad_has_media(?\App\Models\Advertisement $ad): bool
    {
        if (! $ad) {
            return false;
        }

        return filled($ad->video_youtube_id)
            || filled($ad->video)
            || filled($ad->video_mobile)
            || filled($ad->image)
            || filled($ad->image_mobile);
    }
}

if (! function_exists('ad_should_display')) {
    /** ফ্রন্টে এই স্লটে কিছু দেখানোর যোগ্য কিনা (local বা Google eligible)। */
    function ad_should_display(?\App\Models\Advertisement $ad): bool
    {
        if (! $ad) {
            return false;
        }

        return $ad->displayUsesLocalAd() || $ad->displayUsesGoogleAd();
    }
}

if (! function_exists('ad_slot')) {
    /**
     * Get ad slot by frontend slug for display.
     * Returns the Advertisement model or null.
     */
    function ad_slot(string $slug): ?\App\Models\Advertisement
    {
        $ad = \App\Models\Advertisement::getBySlug($slug);
        if (! $ad) {
            return null;
        }

        if ($ad->displayUsesLocalAd()) {
            advertisement_bump_view_once($ad);
        }

        return ad_should_display($ad) ? $ad : null;
    }
}

if (! function_exists('ad_slot_image_href')) {
    /** Local ad image URL for preload (view count বাড়ায় না)। */
    function ad_slot_image_href(string $slug): ?string
    {
        $ad = \App\Models\Advertisement::getBySlug($slug);
        if (! $ad || ! $ad->displayUsesLocalAd()) {
            return null;
        }

        $path = $ad->image ?: $ad->image_mobile;

        return filled($path) ? storage_image_url($path) : null;
    }
}

if (! function_exists('inject_post_detail_ads_between_paragraphs')) {
    /**
     * বিবরণ HTML-এর ভিতরে ইনলাইন অ্যাড বসায় — প্রতি N প্যারার পর একটি (ডিফল্ট ৩)।
     *
     * @param  string  $html  WYSIWYG বিবরণ HTML
     * @param  array<int, string>  $adBlocks  রেন্ডার করা HTML ব্লক (খালি স্ট্রিং বাদ)
     * @param  int  $paragraphInterval  কত প্যারার পর পর একটি অ্যাড
     */
    function inject_post_detail_ads_between_paragraphs(string $html, array $adBlocks, int $paragraphInterval = 3): string
    {
        $adBlocks = array_values(array_filter(
            $adBlocks,
            static fn ($block) => is_string($block) && $block !== ''
        ));
        if ($adBlocks === []) {
            return $html;
        }

        if (! preg_match_all('/<\/p\s*>/i', $html, $matches, PREG_OFFSET_CAPTURE)) {
            return $html;
        }

        $tagMatches = $matches[0];
        $paragraphCount = count($tagMatches);
        $interval = max(1, $paragraphInterval);
        if ($paragraphCount < $interval) {
            return $html;
        }

        $endAfter = static function (array $m): int {
            return $m[1] + strlen($m[0]);
        };

        /** @var array<int, string> */
        $at = [];
        $adIndex = 0;

        for ($afterParagraph = $interval; $afterParagraph <= $paragraphCount && $adIndex < count($adBlocks); $afterParagraph += $interval) {
            $pos = $endAfter($tagMatches[$afterParagraph - 1]);
            $at[$pos] = ($at[$pos] ?? '') . $adBlocks[$adIndex];
            $adIndex++;
        }

        krsort($at, SORT_NUMERIC);
        foreach ($at as $offset => $fragment) {
            $html = substr($html, 0, $offset) . $fragment . substr($html, $offset);
        }

        return $html;
    }
}

if (! function_exists('detail_inline_ad_blocks')) {
    /**
     * @param  array<int, string>  $slugs
     * @return array<int, string>
     */
    function detail_inline_ad_blocks(array $slugs): array
    {
        $blocks = [];
        foreach ($slugs as $slug) {
            $ad = ad_slot($slug);
            if (ad_should_display($ad)) {
                $blocks[] = view('frontend.partials.detail-inline-ad', ['ad' => $ad])->render();
            }
        }

        return $blocks;
    }
}

if (! function_exists('detail_page_description_with_ads')) {
    function detail_page_description_with_ads(?string $html, string $inlineSlugPrefix): string
    {
        $slugs = [];
        for ($i = 1; $i <= 4; $i++) {
            $slugs[] = "{$inlineSlugPrefix}_inline_{$i}";
        }

        $descRaw = strip_empty_post_description_paragraphs($html ?? '');

        return tighten_post_description_paragraph_spacing(
            inject_post_detail_ads_between_paragraphs($descRaw, detail_inline_ad_blocks($slugs))
        );
    }
}

if (! function_exists('is_empty_description_paragraph_inner')) {
    /**
     * CKEditor-এর খালি প্যারা (<p>&nbsp;</p>, <p><br></p> ইত্যাদি) শনাক্ত করে।
     */
    function is_empty_description_paragraph_inner(string $inner): bool
    {
        // ছবি/ভিডিও এম্বেড থাকলে প্যারাটি খালি নয় (নইলে <p><img></p> মুছে যেত)
        if (preg_match('/<(img|iframe|video)\b/i', $inner)) {
            return false;
        }

        $normalized = preg_replace('/<(br|hr)\b[^>]*\/?>/i', '', $inner) ?? $inner;
        $text = html_entity_decode(strip_tags($normalized), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace(["\xc2\xa0", "\u{00a0}"], '', $text);

        return trim($text) === '';
    }
}

if (! function_exists('strip_empty_post_description_paragraphs')) {
    /**
     * বিবরণ HTML থেকে খালি প্যারা সরায় — live-এ প্যারার মাঝে অতিরিক্ত gap এড়ায়।
     */
    function strip_empty_post_description_paragraphs(string $html): string
    {
        if ($html === '' || ! str_contains(strtolower($html), '<p')) {
            return $html;
        }

        return preg_replace_callback(
            '/<p\b([^>]*)>(.*?)<\/p>/is',
            static function (array $match): string {
                return is_empty_description_paragraph_inner($match[2]) ? '' : $match[0];
            },
            $html
        ) ?? $html;
    }
}

if (! function_exists('strip_post_description_bold_styles')) {
    /**
     * যেকোনো ট্যাগের style attribute থেকে bold font-weight সরায় (CKEditor wrapper div ইত্যাদি)।
     */
    function strip_post_description_bold_styles(string $html): string
    {
        $prev = null;

        while ($prev !== $html) {
            $prev = $html;
            $html = preg_replace_callback(
                '/\sstyle=(["\'])(.*?)\1/i',
                static function (array $m): string {
                    $style = preg_replace(
                        '/(?:^|;\s*)font-weight\s*:\s*(?:bold|700|800|900)\s*;?/i',
                        '',
                        $m[2]
                    ) ?? $m[2];
                    $style = trim($style, '; ');

                    return $style === '' ? '' : ' style="'.$style.'"';
                },
                $html
            ) ?? $html;
        }

        return $html;
    }
}

if (! function_exists('strip_post_description_inline_bold')) {
    /**
     * প্যারার ভিতরের <b>/<strong> ও inline bold style সরায়।
     */
    function strip_post_description_inline_bold(string $inner): string
    {
        $prev = null;
        while ($prev !== $inner) {
            $prev = $inner;
            $inner = preg_replace('/<(b|strong)\b[^>]*>(.*?)<\/\1>/is', '$2', $inner) ?? $inner;
        }

        return preg_replace_callback(
            '/\sstyle=(["\'])(.*?)\1/i',
            static function (array $m): string {
                $style = preg_replace('/(?:^|;\s*)font-weight\s*:\s*(?:bold|700|800|900)\s*/i', '', $m[2]) ?? $m[2];
                $style = trim($style, '; ');
                if ($style === '') {
                    return '';
                }

                return ' style="'.$style.'"';
            },
            $inner
        ) ?? $inner;
    }
}

if (! function_exists('normalize_post_description_rest_paragraph_inner_html')) {
    /** @deprecated Use strip_post_description_inline_bold() */
    function normalize_post_description_rest_paragraph_inner_html(string $inner): string
    {
        return strip_post_description_inline_bold($inner);
    }
}

if (! function_exists('split_post_description_double_br_paragraphs')) {
    /**
     * একটিমাত্র <p>-এর ভিতর <br><br> দিয়ে আলাদা প্যারা থাকলে আলাদা <p>-তে ভাগ করে।
     */
    function split_post_description_double_br_paragraphs(string $html): string
    {
        if ($html === '' || ! str_contains(strtolower($html), '<p')) {
            return $html;
        }

        return preg_replace_callback(
            '/<p\b([^>]*)>(.*?)<\/p>/is',
            static function (array $match): string {
                $attrs = $match[1];
                $inner = strip_post_description_inline_bold($match[2]);

                if (! preg_match('/<br\s*\/?>\s*<br\s*\/?>/i', $inner)) {
                    if (is_empty_description_paragraph_inner($inner)) {
                        return '';
                    }

                    return '<p'.$attrs.'>'.$inner.'</p>';
                }

                $parts = preg_split('/<br\s*\/?>\s*<br\s*\/?>/i', $inner) ?: [];
                $blocks = [];

                foreach ($parts as $part) {
                    $part = trim($part);
                    if ($part === '' || is_empty_description_paragraph_inner($part)) {
                        continue;
                    }
                    $blocks[] = '<p'.$attrs.'>'.$part.'</p>';
                }

                return $blocks === [] ? '' : implode('', $blocks);
            },
            $html
        ) ?? $html;
    }
}

if (! function_exists('sanitize_post_description_for_storage')) {
    /**
     * সেভের আগে বিবরণ পরিষ্কার — ম্যানুয়াল bold সরায়; ফ্রন্টে শুধু প্রথম প্যারা bold হবে।
     */
    function sanitize_post_description_for_storage(string $html): string
    {
        if (trim($html) === '') {
            return $html;
        }

        // মোবাইল marker → ছবি/স্লাইডার, তারপর allowlist sanitizer (script/on*/বাইরের ছবি বাদ)
        $html = expand_post_content_markers($html);
        $html = sanitize_post_description_html($html);

        $html = strip_post_description_bold_styles($html);
        $html = split_post_description_double_br_paragraphs($html);
        $html = strip_empty_post_description_paragraphs($html);

        if ($html === '' || ! str_contains(strtolower($html), '<p')) {
            return $html;
        }

        return preg_replace_callback(
            '/<p\b([^>]*)>(.*?)<\/p>/is',
            static function (array $match): string {
                if (is_empty_description_paragraph_inner($match[2])) {
                    return '';
                }

                $attrs = trim($match[1]);
                $attrs = trim(preg_replace('/\sstyle=(["\']).*?\1/i', '', ' '.$attrs) ?? $attrs);
                $attrs = trim(preg_replace('/\sclass=(["\']).*?\1/i', '', ' '.$attrs) ?? $attrs);
                $inner = strip_post_description_inline_bold($match[2]);
                $attrStr = $attrs !== '' ? ' '.$attrs : '';

                return '<p'.$attrStr.'>'.$inner.'</p>';
            },
            $html
        ) ?? $html;
    }
}

if (! function_exists('tighten_post_description_paragraph_spacing')) {
    /**
     * পোস্ট বিবরণ — প্রথম প্যারা bold, বাকি normal (inline + class; CSS build ছাড়াও কাজ করে)।
     */
    function tighten_post_description_paragraph_spacing(string $html): string
    {
        if ($html === '' || ! str_contains(strtolower($html), '<p')) {
            return $html;
        }

        $html = strip_post_description_bold_styles($html);
        $html = split_post_description_double_br_paragraphs($html);
        $html = strip_empty_post_description_paragraphs($html);
        if ($html === '' || ! str_contains(strtolower($html), '<p')) {
            return $html;
        }

        $index = 0;

        return preg_replace_callback(
            '/<p\b([^>]*)>(.*?)<\/p>/is',
            static function (array $match) use (&$index): string {
                if (is_empty_description_paragraph_inner($match[2])) {
                    return '';
                }

                $index++;
                $isFirst = $index === 1;
                $className = $isFirst ? 'post-desc-p-first' : 'post-desc-p-rest';
                $inner = strip_post_description_inline_bold($match[2]);

                $style = 'margin:0!important;padding:0!important;';
                $style .= $isFirst
                    ? 'font-weight:700!important;'
                    : 'font-weight:400!important;padding-top:0.7em!important;';

                $attrs = trim($match[1]);
                $attrs = trim(preg_replace('/\sstyle=(["\']).*?\1/i', '', ' '.$attrs) ?? $attrs);
                $attrs = trim(preg_replace('/\sclass=(["\']).*?\1/i', '', ' '.$attrs) ?? $attrs);

                $attrStr = ' class="'.$className.'" style="'.$style.'"';
                if ($attrs !== '') {
                    $attrStr .= ' '.$attrs;
                }

                return '<p'.$attrStr.'>'.$inner.'</p>';
            },
            $html
        ) ?? $html;
    }
}

if (! function_exists('share_meta_description')) {
    /**
     * Open Graph share description — article excerpt (title duplicate বাদ)।
     */
    function share_meta_description(?string $html, ?string $title = null, int $limit = 200): string
    {
        $desc = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html ?? ''))) ?? '');

        if ($desc === '') {
            return '';
        }

        if ($title !== null && trim($title) !== '') {
            $normTitle = mb_strtolower(preg_replace('/\s+/u', ' ', trim($title)));
            $normDesc = mb_strtolower(preg_replace('/\s+/u', ' ', $desc));

            if ($normDesc === $normTitle) {
                return '';
            }

            if (str_starts_with($normDesc, $normTitle)) {
                $rest = trim(mb_substr($desc, mb_strlen(trim($title))));
                $rest = ltrim($rest, " \t\n\r\0\x0B.,;:-–—");
                if (mb_strlen($rest) >= 10) {
                    $desc = $rest;
                } else {
                    $sentences = preg_split('/(?<=[।.!?])\s+/u', $desc) ?: [];
                    $desc = '';
                    foreach ($sentences as $sentence) {
                        $sentence = trim($sentence);
                        if ($sentence === '' || mb_strtolower($sentence) === $normTitle) {
                            continue;
                        }
                        $desc = $sentence;
                        break;
                    }
                    if ($desc === '') {
                        return '';
                    }
                }
            }
        }

        $limited = \Illuminate\Support\Str::limit($desc, $limit);

        if ($title !== null && trim($title) !== '' && mb_strtolower(trim($limited)) === mb_strtolower(trim($title))) {
            return '';
        }

        return $limited;
    }
}

if (! function_exists('site_meta_record')) {
    function site_meta_record(): ?\App\Models\SiteMeta
    {
        if (! app()->runningInConsole()) {
            try {
                $shared = view()->shared('siteMeta');
                if ($shared instanceof \App\Models\SiteMeta) {
                    return $shared;
                }
            } catch (\Throwable) {
            }
        }

        return \App\Models\SiteMeta::first();
    }
}

if (! function_exists('site_name')) {
    /** Site metadata থেকে site_name (না থাকলে site_title)। */
    function site_name(): string
    {
        $meta = site_meta_record();
        $name = trim((string) (optional($meta)->site_name ?? ''));

        if ($name !== '') {
            return $name;
        }

        return trim((string) (optional($meta)->site_title ?? ''));
    }
}

if (! function_exists('site_browser_title')) {
    /** Browser tab title — site_title প্রাধান্য, না থাকলে বাংলা site_name_bn, তারপর site_name। */
    function site_browser_title(): string
    {
        $meta = site_meta_record();
        $title = trim((string) (optional($meta)->site_title ?? ''));

        if ($title !== '') {
            return $title;
        }

        return site_name_bn();
    }
}

if (! function_exists('site_search_sitelinks')) {
    /**
     * Google Search sitelinks — গুরুত্বপূর্ণ category লিংক (সর্বশেষ + ৫টি category)।
     *
     * @return array<int, array{name: string, url: string}>
     */
    function site_search_sitelinks(): array
    {
        static $resolved = null;

        if ($resolved !== null) {
            return $resolved;
        }

        $definitions = [
            ['label' => 'সর্বশেষ', 'route' => 'latest'],
            ['label' => 'আন্তর্জাতিক', 'names' => ['আন্তর্জাতিক'], 'slug' => 'international'],
            ['label' => 'জাতীয়', 'names' => ['জাতীয়', 'জাতীয়'], 'slug' => 'national'],
            ['label' => 'চট্টগ্রাম', 'names' => ['চট্টগ্রাম'], 'slug' => 'chattogram'],
            ['label' => 'কক্সবাজার', 'names' => ['কক্সবাজার'], 'slug' => 'coxbazar'],
            ['label' => 'খেলাধুলা', 'names' => ['খেলাধুলা', 'খেলা'], 'slug' => 'sports'],
        ];

        $categories = collect();
        try {
            $categories = \App\Models\Category::query()
                ->where('status', 'active')
                ->where('type', 'post')
                ->get(['name', 'slug']);
        } catch (\Throwable) {
            // DB unavailable (e.g. during install)
        }

        $links = [];

        foreach ($definitions as $definition) {
            if (($definition['route'] ?? '') === 'latest') {
                try {
                    $links[] = [
                        'name' => $definition['label'],
                        'url' => route('latest'),
                    ];
                } catch (\Throwable) {
                    // Route not registered yet
                }

                continue;
            }

            $category = null;
            foreach ($definition['names'] ?? [] as $name) {
                $category = $categories->first(fn ($item) => $item->name === $name);
                if ($category) {
                    break;
                }
            }

            if (! $category && ! empty($definition['slug'])) {
                $category = $categories->first(fn ($item) => $item->slug === $definition['slug']);
            }

            if (! $category) {
                continue;
            }

            try {
                $links[] = [
                    'name' => $definition['label'],
                    'url' => route('category.show', $category->slug),
                ];
            } catch (\Throwable) {
                continue;
            }
        }

        $resolved = $links;

        return $resolved;
    }
}

if (! function_exists('site_structured_data_json')) {
    /**
     * Google Search site name — WebSite + NewsMediaOrganization JSON-LD (বাংলা নাম)।
     */
    function site_structured_data_json(): string
    {
        $meta = site_meta_record();
        $siteUrl = site_base_url() . '/';
        $name = site_name_bn();
        $englishName = trim((string) (optional($meta)->site_name ?? ''));
        $alternateNames = array_values(array_unique(array_filter([
            $englishName !== '' && $englishName !== $name ? $englishName : null,
            ($domain = site_domain()) !== '' && $domain !== $name ? $domain : null,
        ])));

        $website = [
            '@type' => 'WebSite',
            '@id' => $siteUrl . '#website',
            'url' => $siteUrl,
            'name' => $name,
            'publisher' => ['@id' => $siteUrl . '#organization'],
        ];

        if ($alternateNames !== []) {
            $website['alternateName'] = $alternateNames;
        }

        $siteDescription = trim((string) (optional($meta)->site_description ?? ''));
        if ($siteDescription !== '') {
            $website['description'] = $siteDescription;
        }
        $website['inLanguage'] = 'bn';

        // সাইটের নিজস্ব সার্চ বক্স (Google এ সাইট-সার্চ)
        $website['potentialAction'] = [
            '@type' => 'SearchAction',
            'target' => [
                '@type' => 'EntryPoint',
                'urlTemplate' => rtrim($siteUrl, '/') . '/search?q={search_term_string}',
            ],
            'query-input' => 'required name=search_term_string',
        ];

        $sitelinks = site_search_sitelinks();
        if ($sitelinks !== []) {
            $website['hasPart'] = array_map(
                static fn (int $index): array => ['@id' => $siteUrl . '#nav-' . ($index + 1)],
                array_keys($sitelinks),
            );
        }

        $organization = [
            '@type' => 'NewsMediaOrganization',
            '@id' => $siteUrl . '#organization',
            'name' => $name,
            'url' => $siteUrl,
        ];

        if ($alternateNames !== []) {
            $organization['alternateName'] = $alternateNames;
        }

        // সোশ্যাল প্রোফাইল (Google এগুলো দেখে সাইটকে চেনে) — admin meta এর লিংক, শুধু বৈধ https
        $sameAs = [];
        foreach (['facebook_link', 'twitter_link', 'instagram_link', 'youtube_link'] as $field) {
            $link = trim((string) (optional($meta)->{$field} ?? ''));
            // শুধু আসল প্রোফাইল-লিংক (https://x.com/ বা https://youtube.com এর মতো ফাঁকা হোমপেজ নয়)
            $path = trim((string) parse_url($link, PHP_URL_PATH), '/');
            if ($link !== '' && filter_var($link, FILTER_VALIDATE_URL) && preg_match('#^https://#i', $link) && $path !== '') {
                $sameAs[] = $link;
            }
        }
        if ($sameAs !== []) {
            $organization['sameAs'] = array_values(array_unique($sameAs));
        }

        $email = trim((string) (optional($meta)->site_email ?? ''));
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $organization['email'] = $email;
        }
        $phone = trim((string) (optional($meta)->site_number ?? ''));
        if ($phone !== '') {
            $organization['telephone'] = $phone;
        }
        // address_1 ঘরে আপনার সাইটে কপিরাইট নোটিশ আছে, আসল ঠিকানা নয় — তাই schema তে ঠিকানা দেওয়া হয় না

        $logo = trim((string) (optional($meta)->site_logo ?? ''));
        if ($logo !== '') {
            $organization['logo'] = [
                '@type' => 'ImageObject',
                'url' => seo_media_url($logo),
            ];
        }

        $graph = [$website, $organization];

        foreach ($sitelinks as $index => $link) {
            $graph[] = [
                '@type' => 'SiteNavigationElement',
                '@id' => $siteUrl . '#nav-' . ($index + 1),
                'name' => $link['name'],
                'url' => seo_url($link['url']),
                'isPartOf' => ['@id' => $siteUrl . '#website'],
            ];
        }

        if ($sitelinks !== []) {
            $graph[] = [
                '@type' => 'ItemList',
                '@id' => $siteUrl . '#primary-nav',
                'name' => 'মূল বিভাগ',
                'itemListElement' => array_map(
                    static fn (int $index, array $link): array => [
                        '@type' => 'ListItem',
                        'position' => $index + 1,
                        'name' => $link['name'],
                        'url' => seo_url($link['url']),
                    ],
                    array_keys($sitelinks),
                    $sitelinks,
                ),
            ];
        }

        return json_encode([
            '@context' => 'https://schema.org',
            '@graph' => $graph,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}

if (! function_exists('share_site_label')) {
    /**
     * Share preview-তে title-এর নিচে site domain দেখানো (article excerpt নয়)।
     */
    function share_site_label(?string $pageUrl = null): string
    {
        $host = $pageUrl ? parse_url($pageUrl, PHP_URL_HOST) : null;
        if (is_string($host) && $host !== '') {
            return $host;
        }

        $appHost = parse_url(config('app.url', url('/')), PHP_URL_HOST);
        if (is_string($appHost) && $appHost !== '') {
            return $appHost;
        }

        return '';
    }
}

if (! function_exists('photocard_site_domain')) {
    /**
     * Photocard footer-এ domain। $withWww=true হলে www.example.com, false হলে example.com।
     */
    function photocard_site_domain(?string $pageUrl = null, bool $withWww = true): string
    {
        $url = $pageUrl ?? front_home_url();
        $host = parse_url($url, PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            $host = parse_url((string) config('app.url', ''), PHP_URL_HOST);
        }

        if (! is_string($host) || $host === '') {
            return '';
        }

        $host = strtolower($host);
        $host = preg_replace('/^www\./i', '', $host) ?? $host;

        if ($host === 'localhost' || filter_var($host, FILTER_VALIDATE_IP)) {
            return $host;
        }

        if ($withWww) {
            $host = 'www.' . $host;
        }

        return $host;
    }
}

if (! function_exists('photocard_ad_image_for_post')) {
    /**
     * পোস্টের ক্যাটাগরি অনুযায়ী ফটোকার্ড অ্যাড ইমেজ।
     * নিজের ক্যাটাগরির অ্যাড থাকলে সেটা, নাহলে প্যারেন্ট ক্যাটাগরির অ্যাড।
     */
    function photocard_ad_image_for_post($post): string
    {
        if (! $post) {
            return '';
        }

        $categories = $post->categories;
        if ($categories->isEmpty()) {
            return '';
        }

        $ids = $categories->pluck('id')->all();
        $parentIds = $categories->pluck('parent_id')->filter()->all();
        $lookupIds = array_values(array_unique(array_merge($ids, $parentIds)));

        if ($lookupIds === []) {
            return '';
        }

        $ads = \App\Models\PhotocardAd::query()
            ->whereIn('category_id', $lookupIds)
            ->whereNotNull('image')
            ->where('image', '!=', '')
            ->get()
            ->keyBy('category_id');

        foreach ($categories as $category) {
            $own = $ads->get($category->id);
            if ($own && $own->image) {
                return storage_image_src($own->image);
            }

            if ($category->parent_id) {
                $parent = $ads->get($category->parent_id);
                if ($parent && $parent->image) {
                    return storage_image_src($parent->image);
                }
            }
        }

        return '';
    }
}

if (! function_exists('news_url')) {
    /**
     * Build simple news post URL (/{slug}).
     */
    function news_url($post): string
    {
        if (! $post || ! $post->slug) {
            return url('/');
        }

        return route('news.show', [$post->slug]);
    }
}

if (! function_exists('news_photo_url')) {
    /**
     * Full-page featured image URL (/{slug}/photo).
     */
    function news_photo_url($post): string
    {
        if (! $post || ! $post->slug || ! $post->image) {
            return news_url($post);
        }

        return route('news.photo', [$post->slug]);
    }
}

if (! function_exists('news_whatsapp_share_url')) {
    /**
     * WhatsApp শেয়ার লিংক — পোস্ট ID (/{id}), slug নয়।
     */
    function news_whatsapp_share_url($post): string
    {
        if (! $post || ! $post->id) {
            return url('/');
        }

        return url('/' . $post->id);
    }
}

if (! function_exists('person_name_first_word')) {
    function person_name_first_word(?string $name): ?string
    {
        $name = trim((string) $name);
        if ($name === '') {
            return null;
        }

        $parts = preg_split('/\s+/u', $name, 2);

        return $parts[0] ?: null;
    }
}

if (! function_exists('person_name_first_two_words')) {
    function person_name_first_two_words(?string $name): ?string
    {
        $name = trim((string) $name);
        if ($name === '') {
            return null;
        }

        $parts = preg_split('/\s+/u', $name);
        $words = array_slice($parts, 0, 2);

        return $words !== [] ? implode(' ', $words) : null;
    }
}

if (! function_exists('reporter_display_label')) {
    /**
     * পোস্ট/ভিডিও/গ্যালারিতে রিপোর্টার লেবেল — ডেস্ক/ধরন প্রথমে, নাম পরে (লাইভ reporters রেকর্ড থেকে)।
     */
    function reporter_display_label($reporter, ?string $fallback = null): string
    {
        if (! $reporter) {
            return $fallback ?? '';
        }

        $desk = trim((string) ($reporter->desk ?? ''));
        if ($desk !== '') {
            return $desk;
        }

        $name = reporter_person_name($reporter);
        if ($name !== null && $name !== '') {
            return $name;
        }

        return $fallback ?? '';
    }
}

if (! function_exists('reporter_person_name')) {
    /**
     * রিপোর্টার ধরন/ডেস্ক নয় — রিপোর্টার রেকর্ডের ব্যক্তির নাম (name ফিল্ড)।
     */
    function reporter_person_name($reporter): ?string
    {
        if (! $reporter) {
            return null;
        }

        if ($reporter->relationLoaded('subEditor') || $reporter->sub_editor_id) {
            $name = trim((string) optional($reporter->subEditor)->name);
            if ($name !== '') {
                return $name;
            }
        }

        $name = trim((string) ($reporter->name ?? ''));

        return $name !== '' ? $name : null;
    }
}

if (! function_exists('latin_initial_to_bangla')) {
    function latin_initial_to_bangla(string $letter): string
    {
        return match (mb_strtoupper($letter, 'UTF-8')) {
            'A' => 'এ',
            'B' => 'বি',
            'C' => 'সি',
            'D' => 'ডি',
            'E' => 'ই',
            'F' => 'এফ',
            'G' => 'জি',
            'H' => 'এইচ',
            'I' => 'আই',
            'J' => 'জে',
            'K' => 'কে',
            'L' => 'এল',
            'M' => 'এম',
            'N' => 'এন',
            'O' => 'ও',
            'P' => 'পি',
            'Q' => 'কью',
            'R' => 'আর',
            'S' => 'এস',
            'T' => 'টি',
            'U' => 'ইউ',
            'V' => 'ভি',
            'W' => 'ডব্লিউ',
            'X' => 'এক্স',
            'Y' => 'ওয়াই',
            'Z' => 'জিড',
            default => $letter,
        };
    }
}

if (! function_exists('person_name_first_letter')) {
    function person_name_first_letter(?string $name): ?string
    {
        $name = trim((string) $name);
        if ($name === '') {
            return null;
        }

        $first = mb_substr($name, 0, 1, 'UTF-8');

        if (preg_match('/^[A-Za-z]$/', $first)) {
            return latin_initial_to_bangla($first);
        }

        return $first;
    }
}

if (! function_exists('site_name_bn')) {
    /** Site metadata থেকে বাংলা সাইট নাম (না থাকলে site_name)। */
    function site_name_bn(): string
    {
        $meta = site_meta_record();
        $name = trim((string) (optional($meta)->site_name_bn ?? ''));

        if ($name !== '') {
            return $name;
        }

        return site_name();
    }
}

if (! function_exists('site_domain')) {
    /** সাইট ডোমেইন — news24bd.tv (www ছাড়া)। */
    function site_domain(): string
    {
        $configured = normalize_site_url(optional(site_meta_record())->site_url);
        $host = $configured !== null ? (string) parse_url($configured, PHP_URL_HOST) : share_site_label();
        if ($host === '') {
            return '';
        }

        return preg_replace('/^www\./i', '', $host) ?? $host;
    }
}

if (! function_exists('post_credit_line')) {
    /**
     * সাইট নাম (বাংলা) + পোস্টকারীর নামের প্রথম শব্দ — যেমন: কক্সবাজার কণ্ঠ / Md
     */
    function post_credit_line($post): string
    {
        $creatorWord = person_name_first_word(optional($post->creator)->name);
        if ($creatorWord === null || $creatorWord === '') {
            return '';
        }

        $label = site_name_bn();

        return $label !== '' ? $label . ' / ' . $creatorWord : $creatorWord;
    }
}

if (! function_exists('site_role_label')) {
    function site_role_label(string $role, $siteMeta = null): string
    {
        $meta = $siteMeta ?? site_meta_record();
        $defaults = [
            'editor' => 'সম্পাদক',
            'publisher' => 'প্রকাশক',
        ];

        $field = $role === 'publisher' ? 'publisher_label' : 'editor_label';
        $label = trim((string) optional($meta)->{$field});

        if ($label !== '') {
            return $label;
        }

        return $defaults[$role] ?? '';
    }
}

if (! function_exists('site_editor_publisher_lines')) {
    /**
     * সম্পাদক/প্রকাশক ফুটার লাইন — যেটা পূরণ আছে শুধু সেটাই দেখাবে।
     *
     * @return array<int, array{label: string, name: string}>
     */
    function site_editor_publisher_lines($siteMeta = null): array
    {
        $meta = $siteMeta ?? site_meta_record();
        $lines = [];

        $editorName = trim((string) optional($meta)->editor_name);
        if ($editorName !== '') {
            $lines[] = ['label' => site_role_label('editor', $meta), 'name' => $editorName];
        }

        $publisherName = trim((string) optional($meta)->publisher_name);
        if ($publisherName !== '') {
            $lines[] = ['label' => site_role_label('publisher', $meta), 'name' => $publisherName];
        }

        return $lines;
    }
}

if (! function_exists('bangladesh_division_districts_map')) {
    /**
     * বিভাগ অনুযায়ী জেলার তালিকা (বাংলা নাম কী হিসেবে)।
     *
     * @return array<string, list<string>>
     */
    function bangladesh_division_districts_map(): array
    {
        return [
            'ঢাকা' => [
                'ঢাকা',
                'ফরিদপুর',
                'গাজীপুর',
                'গোপালগঞ্জ',
                'কিশোরগঞ্জ',
                'মাদারীপুর',
                'মানিকগঞ্জ',
                'মুন্সিগঞ্জ',
                'নারায়ণগঞ্জ',
                'নরসিংদী',
                'রাজবারী',
                'শরীয়তপুর',
                'টাঙ্গাইল',
            ],
            'চট্টগ্রাম' => [
                'বান্দরবান',
                'ব্রাহ্মণবাড়িয়া',
                'চাঁদপুর',
                'চট্টগ্রাম',
                'কুমিল্লা',
                'কক্সবাজার',
                'ফেনী',
                'খাগড়াছড়ি',
                'লক্ষ্মীপুর',
                'নোয়াখালী',
                'রাঙ্গামাটি',
            ],
            'রাজশাহী' => [
                'বগুড়া',
                'চাঁপাইনবাবগঞ্জ',
                'জয়পুরহাট',
                'নওগাঁ',
                'নাটোর',
                'পাবনা',
                'রাজশাহী',
                'সিরাজগঞ্জ',
            ],
            'খুলনা' => [
                'বাগেরহাট',
                'চুয়াডাঙ্গা',
                'যশোর',
                'ঝিনাইদহ',
                'খুলনা',
                'কুষ্টিয়া',
                'মাগুরা',
                'মেহেরপুর',
                'নড়াইল',
                'সাতক্ষীরা',
            ],
            'বরিশাল' => [
                'বরগুনা',
                'বরিশাল',
                'ভোলা',
                'ঝালকাঠি',
                'পটুয়াখালী',
                'পিরোজপুর',
            ],
            'সিলেট' => [
                'হবিগঞ্জ',
                'মৌলভীবাজার',
                'সুনামগঞ্জ',
                'সিলেট',
            ],
            'রংপুর' => [
                'দিনাজপুর',
                'গাইবান্ধা',
                'কুড়িগ্রাম',
                'লালমনিরহাট',
                'নীলফামারী',
                'পঞ্চগড়',
                'রংপুর',
                'ঠাকুরগাঁও',
            ],
            'ময়মনসিংহ' => [
                'জামালপুর',
                'ময়মনসিংহ',
                'নেত্রকোণা',
                'শেরপুর',
            ],
        ];
    }
}

if (! function_exists('bangladesh_districts_for_division')) {
    /**
     * নির্দিষ্ট বিভাগের জেলা (বাংলা বর্ণানুক্রমিক)।
     *
     * @return list<string>
     */
    function bangladesh_districts_for_division(?string $division): array
    {
        if ($division === null || $division === '') {
            return [];
        }

        $districts = bangladesh_division_districts_map()[$division] ?? [];

        if (class_exists(\Collator::class)) {
            $collator = new \Collator('bn_BD');
            $collator->sort($districts);
        } else {
            sort($districts, SORT_STRING);
        }

        return $districts;
    }
}

if (! function_exists('bangladesh_districts')) {
    /**
     * বাংলাদেশের ৬৪টি জেলার তালিকা (বাংলায়, বর্ণানুক্রমিক)।
     *
     * @return list<string>
     */
    function bangladesh_districts(): array
    {
        $districts = array_merge(...array_values(bangladesh_division_districts_map()));

        if (class_exists(\Collator::class)) {
            $collator = new \Collator('bn_BD');
            $collator->sort($districts);
        } else {
            sort($districts, SORT_STRING);
        }

        return $districts;
    }
}

if (! function_exists('bangladesh_district_upazilas_map')) {
    /**
     * জেলা অনুযায়ী উপজেলার তালিকা (বাংলা নাম কী হিসেবে)।
     *
     * @return array<string, list<string>>
     */
    function bangladesh_district_upazilas_map(): array
    {
        static $map = null;

        if ($map !== null) {
            return $map;
        }

        $path = config_path('bangladesh_district_upazilas.json');
        $decoded = is_readable($path)
            ? json_decode((string) file_get_contents($path), true)
            : null;

        $map = is_array($decoded) ? $decoded : [];

        return $map;
    }
}

if (! function_exists('bangladesh_upazilas_for_district')) {
    /**
     * নির্দিষ্ট জেলার উপজেলা (বাংলা বর্ণানুক্রমিক)।
     *
     * @return list<string>
     */
    function bangladesh_upazilas_for_district(?string $district): array
    {
        if ($district === null || $district === '') {
            return [];
        }

        $map = bangladesh_district_upazilas_map();

        if (isset($map[$district])) {
            $upazilas = $map[$district];
        } else {
            $target = bangladesh_normalize_location_name($district);
            $upazilas = [];

            foreach ($map as $key => $list) {
                if (bangladesh_normalize_location_name($key) === $target) {
                    $upazilas = $list;
                    break;
                }
            }
        }

        if ($upazilas === []) {
            return [];
        }

        $upazilas = array_values($upazilas);

        if (class_exists(\Collator::class)) {
            $collator = new \Collator('bn_BD');
            $collator->sort($upazilas);
        } else {
            sort($upazilas, SORT_STRING);
        }

        return $upazilas;
    }
}

if (! function_exists('bangladesh_regional_search_location_names')) {
    /**
     * এলাকার খবর সার্চ: বিভাগ/জেলা/উপজেলা অনুযায়ী মিলতে হবে এমন সব লোকেশন ট্যাগের নাম।
     *
     * @return list<string>
     */
    function bangladesh_regional_search_location_names(string $division, ?string $district = null, ?string $upazila = null): array
    {
        if ($upazila !== null && $upazila !== '') {
            return [$upazila];
        }

        if ($district !== null && $district !== '') {
            return array_values(array_unique(array_merge([$district], bangladesh_upazilas_for_district($district))));
        }

        $names = [$division];

        foreach (bangladesh_districts_for_division($division) as $districtName) {
            $names[] = $districtName;
            $names = array_merge($names, bangladesh_upazilas_for_district($districtName));
        }

        return array_values(array_unique($names));
    }
}

if (! function_exists('bangladesh_regional_search_label')) {
    /**
     * এলাকার খবর সার্চ রেজাল্ট পেজের শিরোনাম।
     */
    function bangladesh_regional_search_label(string $division, ?string $district = null, ?string $upazila = null): string
    {
        if ($upazila !== null && $upazila !== '') {
            return $upazila;
        }

        if ($district !== null && $district !== '') {
            return $district;
        }

        return $division . ' বিভাগ';
    }
}

if (! function_exists('bangladesh_normalize_location_name')) {
    /**
     * লোকেশন নাম তুলনার জন্য স্বাভাবিকীকরণ (বাংলা ইউনিকোড পার্থক্য সামলাতে)।
     */
    function bangladesh_normalize_location_name(string $name): string
    {
        $name = trim($name);

        if (class_exists(\Normalizer::class)) {
            $name = \Normalizer::normalize($name, \Normalizer::FORM_KD) ?: $name;
            $name = preg_replace('/\p{Mn}/u', '', $name) ?? $name;
        }

        $name = str_replace(['ড়', 'ড়', 'য়', 'য়'], ['র', 'র', 'য', 'য'], $name);

        return mb_strtolower($name, 'UTF-8');
    }
}

if (! function_exists('bangladesh_topic_ids_for_location_names')) {
    /**
     * লোকেশন নাম অনুযায়ী topic id (ইউনিকোড-নিরাপদ মিল)।
     *
     * @param  list<string>  $names
     * @return list<int>
     */
    function bangladesh_topic_ids_for_location_names(array $names): array
    {
        if ($names === []) {
            return [];
        }

        $targets = [];
        foreach ($names as $name) {
            $targets[bangladesh_normalize_location_name($name)] = true;
        }

        $ids = [];
        foreach (\App\Models\Topic::query()->get(['id', 'name']) as $topic) {
            if (isset($targets[bangladesh_normalize_location_name($topic->name)])) {
                $ids[] = (int) $topic->id;
            }
        }

        return array_values(array_unique($ids));
    }
}

/*
|--------------------------------------------------------------------------
| পোস্ট বিবরণের ভেতরের ছবি / স্লাইডার
|--------------------------------------------------------------------------
| ছবি public/posts/content/{12-অক্ষরের-id}.jpg তে সেভ হয় (সবসময় re-encode করা JPEG)।
| বিবরণে সংরক্ষিত HTML:
|   একক ছবি : <figure class="post-image post-image--full"><img src="/posts/content/ID.jpg" alt=""></figure>
|   স্লাইডার: <div class="post-slider"><img ...><img ...></div>
| মোবাইল textarea তে লম্বা HTML এর বদলে ছোট marker: [ছবি:ID] / [ছবি:ID:center] / [স্লাইড:ID1,ID2]
*/

if (! function_exists('post_content_image_dir')) {
    function post_content_image_dir(): string
    {
        return 'posts/content';
    }
}

if (! function_exists('post_content_image_url')) {
    function post_content_image_url(string $id): string
    {
        return '/' . post_content_image_dir() . '/' . $id . '.jpg';
    }
}

if (! function_exists('post_content_image_id_is_valid')) {
    function post_content_image_id_is_valid(string $id): bool
    {
        return (bool) preg_match('/^[a-z0-9]{12}$/', $id);
    }
}

if (! function_exists('post_content_image_exists')) {
    function post_content_image_exists(string $id): bool
    {
        return post_content_image_id_is_valid($id)
            && is_file(public_path(post_content_image_dir() . '/' . $id . '.jpg'));
    }
}

if (! function_exists('store_post_content_image')) {
    /**
     * বিবরণের ছবি আপলোড: আসল ধরন যাচাই → GD দিয়ে re-encode (EXIF/লুকানো কোড মুছে যায়) → প্রস্থ সর্বোচ্চ 900px।
     *
     * @return array{id: string, url: string}
     *
     * @throws \RuntimeException ছবি প্রসেস করা না গেলে (বার্তা সরাসরি admin কে দেখানো যায়)
     */
    function store_post_content_image(UploadedFile $file): array
    {
        $path = $file->getRealPath() ?: '';
        if ($path === '' || ! extension_loaded('gd')) {
            throw new \RuntimeException('ছবি প্রসেস করা যায়নি।');
        }

        // এক্সটেনশন নয়, ফাইলের আসল ভেতরের ধরন দেখা হয়
        $info = @getimagesize($path);
        $mime = is_array($info) ? (string) ($info['mime'] ?? '') : '';
        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new \RuntimeException('শুধু JPG, PNG বা WebP ছবি দেওয়া যাবে।');
        }

        // মেমরি বোমা ঠেকাতে মাপ সীমা
        $srcW = (int) $info[0];
        $srcH = (int) $info[1];
        if ($srcW < 1 || $srcH < 1 || $srcW > 12000 || $srcH > 12000 || ($srcW * $srcH) > 40_000_000) {
            throw new \RuntimeException('ছবির মাপ খুব বড়। ছোট করে আবার দিন।');
        }

        $image = create_gd_image_from_path($path, $mime);
        if (! $image instanceof \GdImage) {
            throw new \RuntimeException('ছবিটি পড়া যায়নি। অন্য ছবি দিন।');
        }

        $w = imagesx($image);
        $h = imagesy($image);
        // main image এর মতো প্রস্থ সর্বোচ্চ 900px (ratio ঠিক রেখে, কাটা হয় না); লম্বা ছবির উচ্চতা সর্বোচ্চ 1200px
        $scale = min(1, 900 / $w, 1200 / $h);
        $newW = max(1, (int) round($w * $scale));
        $newH = max(1, (int) round($h * $scale));

        $canvas = imagecreatetruecolor($newW, $newH);
        if (! $canvas instanceof \GdImage) {
            imagedestroy($image);
            throw new \RuntimeException('ছবি প্রসেস করা যায়নি।');
        }

        // PNG/WebP এর স্বচ্ছ অংশ সাদা হবে
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $newW, $newH, $w, $h);
        imagedestroy($image);

        ob_start();
        $ok = imagejpeg($canvas, null, 85);
        $binary = ob_get_clean();
        imagedestroy($canvas);

        if (! $ok || ! is_string($binary) || $binary === '') {
            throw new \RuntimeException('ছবি সেভ করা যায়নি।');
        }

        $dir = public_path(post_content_image_dir());
        if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new \RuntimeException('ছবি রাখার ফোল্ডার তৈরি করা যায়নি।');
        }

        do {
            $id = Str::lower(Str::random(12));
        } while (is_file($dir . '/' . $id . '.jpg'));

        if (file_put_contents($dir . '/' . $id . '.jpg', $binary) === false) {
            throw new \RuntimeException('ছবি সেভ করা যায়নি।');
        }
        @chmod($dir . '/' . $id . '.jpg', 0644);

        return ['id' => $id, 'url' => post_content_image_url($id)];
    }
}

if (! function_exists('post_content_image_ids_in_html')) {
    /** @return array<int, string> */
    function post_content_image_ids_in_html(?string $html): array
    {
        if (! is_string($html) || $html === '') {
            return [];
        }

        preg_match_all('#/posts/content/([a-z0-9]{12})\.jpg#', $html, $m);

        return array_values(array_unique($m[1] ?? []));
    }
}

if (! function_exists('delete_unreferenced_post_content_images')) {
    /**
     * এই id গুলোর ছবি অন্য কোনো পোস্টে ব্যবহার না হলে মুছে দেয়।
     *
     * @param  array<int, string>  $ids
     */
    function delete_unreferenced_post_content_images(array $ids, ?int $ignorePostId = null): void
    {
        foreach ($ids as $id) {
            if (! is_string($id) || ! post_content_image_id_is_valid($id)) {
                continue;
            }

            $query = \App\Models\Post::query()
                ->where('description', 'like', '%/' . post_content_image_dir() . '/' . $id . '.jpg%');
            if ($ignorePostId) {
                $query->where('id', '!=', $ignorePostId);
            }
            if ($query->exists()) {
                continue;
            }

            $file = public_path(post_content_image_dir() . '/' . $id . '.jpg');
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }
}

if (! function_exists('post_content_figure_html')) {
    function post_content_figure_html(string $id, string $align = 'full'): string
    {
        if (! in_array($align, ['full', 'center', 'left', 'right'], true)) {
            $align = 'full';
        }

        return '<figure class="post-image post-image--' . $align . '">'
            . '<img src="' . post_content_image_url($id) . '" alt="" loading="lazy" decoding="async">'
            . '</figure>';
    }
}

if (! function_exists('post_content_slider_html')) {
    /** @param  array<int, string>  $ids */
    function post_content_slider_html(array $ids): string
    {
        $ids = array_values(array_filter($ids, 'post_content_image_exists'));
        if ($ids === []) {
            return '';
        }
        if (count($ids) === 1) {
            return post_content_figure_html($ids[0]);
        }

        $imgs = '';
        foreach ($ids as $id) {
            $imgs .= '<img src="' . post_content_image_url($id) . '" alt="" loading="lazy" decoding="async">';
        }

        return '<div class="post-slider">' . $imgs . '</div>';
    }
}

if (! function_exists('expand_post_content_markers')) {
    /**
     * মোবাইল admin এর marker ([ছবি:ID], [স্লাইড:ID1,ID2]) কে আসল HTML এ বদলায়।
     * যে id এর ছবি আমাদের folder এ নেই সেই marker চুপচাপ বাদ যায়।
     */
    function expand_post_content_markers(string $html): string
    {
        $html = expand_post_facebook_markers($html);

        if (! str_contains($html, '[ছবি:') && ! str_contains($html, '[স্লাইড:')) {
            return $html;
        }

        $single = static function (array $m): string {
            $id = $m[1];
            if (! post_content_image_exists($id)) {
                return '';
            }

            return post_content_figure_html($id, $m[2] ?? 'full');
        };
        $slider = static function (array $m): string {
            $ids = array_map('trim', explode(',', $m[1]));

            return post_content_slider_html(array_slice($ids, 0, 30));
        };

        $singlePattern = '\[ছবি:([a-z0-9]{12})(?::(full|center|left|right))?\]';
        $sliderPattern = '\[স্লাইড:([a-z0-9]{12}(?:\s*,\s*[a-z0-9]{12})*)\]';

        // marker যদি নিজে <p> এর ভেতরে একা থাকে, <p> সহ বদলাই (figure কে <p> এর ভেতরে রাখা অবৈধ)
        $html = preg_replace_callback('#<p\b[^>]*>\s*(?:<br\s*/?>\s*)*' . $singlePattern . '\s*(?:<br\s*/?>\s*)*</p>#u', $single, $html) ?? $html;
        $html = preg_replace_callback('#<p\b[^>]*>\s*(?:<br\s*/?>\s*)*' . $sliderPattern . '\s*(?:<br\s*/?>\s*)*</p>#u', $slider, $html) ?? $html;
        $html = preg_replace_callback('#' . $singlePattern . '#u', $single, $html) ?? $html;
        $html = preg_replace_callback('#' . $sliderPattern . '#u', $slider, $html) ?? $html;

        return $html;
    }
}

if (! function_exists('sanitize_post_description_html')) {
    /**
     * Allowlist ভিত্তিক HTML sanitizer: শুধু নির্দিষ্ট tag/attribute থাকে।
     * <script>, on* attribute, javascript: লিংক, বাইরের <img src> সব বাদ যায়।
     */
    function sanitize_post_description_html(string $html): string
    {
        if (trim($html) === '') {
            return $html;
        }

        $allowedTags = [
            'p', 'br', 'hr', 'strong', 'b', 'em', 'i', 'u', 's', 'strike', 'sub', 'sup', 'small',
            'a', 'ul', 'ol', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'span', 'pre', 'code',
            'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'caption',
            'img', 'figure', 'figcaption', 'div', 'iframe',
        ];
        // এগুলো ভেতরের লেখাসহ পুরো মুছে যায়
        $dropTags = [
            'script', 'style', 'object', 'embed', 'applet', 'form', 'input', 'button', 'select',
            'textarea', 'svg', 'math', 'link', 'meta', 'base', 'noscript', 'template', 'frame',
            'frameset', 'audio', 'video', 'source', 'canvas', 'head', 'title',
        ];
        $voidTags = ['br', 'hr', 'img'];
        $safeStyleProps = [
            'text-align', 'color', 'background-color', 'font-size', 'font-style', 'text-decoration',
            'line-height', 'margin-left', 'padding-left', 'font-family',
        ];
        $figureClasses = [
            'post-image', 'post-image--full', 'post-image--center', 'post-image--left', 'post-image--right',
        ];
        $iframeHosts = ['www.youtube.com', 'youtube.com', 'www.youtube-nocookie.com', 'player.vimeo.com'];

        $doc = new \DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML(
            '<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>',
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $body = $doc->getElementsByTagName('body')->item(0);
        if (! $body instanceof \DOMElement) {
            return '';
        }

        $cleanStyle = static function (string $style) use ($safeStyleProps): string {
            $out = [];
            foreach (explode(';', $style) as $decl) {
                if (! str_contains($decl, ':')) {
                    continue;
                }
                [$prop, $value] = array_map('trim', explode(':', $decl, 2));
                $prop = strtolower($prop);
                if (! in_array($prop, $safeStyleProps, true)) {
                    continue;
                }
                if ($value === '' || ! preg_match('/^[#a-zA-Z0-9 .,%()\'"\-]+$/u', $value)
                    || preg_match('/url\s*\(|expression|javascript|import/i', $value)) {
                    continue;
                }
                $out[] = $prop . ': ' . $value;
            }

            return implode('; ', $out);
        };

        $safeUrl = static function (string $url): ?string {
            $url = trim($url);
            // কন্ট্রোল/হোয়াইটস্পেস দিয়ে স্কিম লুকানো ঠেকাতে
            $probe = preg_replace('/[\x00-\x20\x7f]+/', '', $url) ?? '';
            if ($probe === '') {
                return null;
            }
            if (preg_match('#^(https?:|mailto:|tel:)#i', $probe) || $probe[0] === '/' || $probe[0] === '#') {
                return $url;
            }

            return null;
        };

        $clean = null;
        $clean = static function (\DOMNode $parent) use (
            &$clean, $doc, $allowedTags, $dropTags, $voidTags, $cleanStyle, $safeUrl, $figureClasses, $iframeHosts
        ): void {
            foreach (iterator_to_array($parent->childNodes) as $node) {
                if ($node instanceof \DOMComment || $node instanceof \DOMProcessingInstruction) {
                    $parent->removeChild($node);

                    continue;
                }
                if (! $node instanceof \DOMElement) {
                    continue;
                }

                $tag = strtolower($node->tagName);

                if (in_array($tag, $dropTags, true)) {
                    $parent->removeChild($node);

                    continue;
                }

                // div: শুধু আমাদের স্লাইডার রাখা হয়, বাকি div খুলে ভেতরের জিনিস রাখা হয়
                $isSlider = $tag === 'div'
                    && in_array('post-slider', preg_split('/\s+/', trim($node->getAttribute('class'))) ?: [], true);

                if (! in_array($tag, $allowedTags, true) || ($tag === 'div' && ! $isSlider)) {
                    $clean($node);
                    while ($node->firstChild) {
                        $parent->insertBefore($node->firstChild, $node);
                    }
                    $parent->removeChild($node);

                    continue;
                }

                // attribute allowlist
                $keep = [];
                switch ($tag) {
                    case 'a':
                        $href = $safeUrl($node->getAttribute('href'));
                        if ($href === null) {
                            // লিংক অবৈধ হলে শুধু ভেতরের লেখা রাখি
                            $clean($node);
                            while ($node->firstChild) {
                                $parent->insertBefore($node->firstChild, $node);
                            }
                            $parent->removeChild($node);

                            continue 2;
                        }
                        $keep['href'] = $href;
                        if (strtolower($node->getAttribute('target')) === '_blank') {
                            $keep['target'] = '_blank';
                            $keep['rel'] = 'noopener noreferrer';
                        }
                        break;

                    case 'img':
                        $src = trim($node->getAttribute('src'));
                        // শুধু আমাদের নিজের folder এর ছবি (পুরো URL এলে path টুকু নেওয়া হয়)
                        if (! preg_match('#^(?:https?://[^/\s]+)?(/posts/content/[a-z0-9]{12}\.jpg)$#', $src, $m)) {
                            $parent->removeChild($node);

                            continue 2;
                        }
                        $keep['src'] = $m[1];
                        $keep['alt'] = mb_substr($node->getAttribute('alt'), 0, 200);
                        $keep['loading'] = 'lazy';
                        $keep['decoding'] = 'async';
                        break;

                    case 'figure':
                        $classes = array_values(array_intersect(
                            preg_split('/\s+/', trim($node->getAttribute('class'))) ?: [],
                            $figureClasses
                        ));
                        if (! in_array('post-image', $classes, true)) {
                            $classes[] = 'post-image';
                        }
                        $keep['class'] = implode(' ', array_unique($classes));
                        break;

                    case 'div': // শুধু slider এ আসে
                        $keep['class'] = 'post-slider';
                        break;

                    case 'iframe':
                        $src = trim($node->getAttribute('src'));
                        $host = strtolower((string) parse_url($src, PHP_URL_HOST));

                        // Facebook: শুধু plugins/post.php বা video.php; পুরো iframe আমরা নিজে নতুন করে বানাই
                        if ($host === 'www.facebook.com' && str_starts_with(strtolower($src), 'https://')
                            && preg_match('#^/plugins/(?:post|video)\.php$#', (string) parse_url($src, PHP_URL_PATH))) {
                            parse_str((string) parse_url($src, PHP_URL_QUERY), $fbQuery);
                            $fbUrl = isset($fbQuery['href']) && is_string($fbQuery['href'])
                                ? facebook_embed_normalize_url($fbQuery['href'])
                                : null;
                            if ($fbUrl === null) {
                                $parent->removeChild($node);

                                continue 2;
                            }
                            $keep = facebook_embed_attrs($fbUrl, (int) $node->getAttribute('height'));
                            break;
                        }

                        if (! str_starts_with(strtolower($src), 'https://') || ! in_array($host, $iframeHosts, true)) {
                            $parent->removeChild($node);

                            continue 2;
                        }
                        $keep['src'] = $src;
                        $keep['allowfullscreen'] = 'allowfullscreen';
                        $keep['frameborder'] = '0';
                        foreach (['width', 'height'] as $dim) {
                            $v = $node->getAttribute($dim);
                            if (preg_match('/^\d{1,4}%?$/', $v)) {
                                $keep[$dim] = $v;
                            }
                        }
                        break;

                    case 'td':
                    case 'th':
                        foreach (['colspan', 'rowspan'] as $span) {
                            $v = $node->getAttribute($span);
                            if (preg_match('/^\d{1,2}$/', $v)) {
                                $keep[$span] = $v;
                            }
                        }
                        break;
                }

                if (! in_array($tag, ['img', 'iframe', 'figure', 'div'], true)) {
                    $style = $cleanStyle($node->getAttribute('style'));
                    if ($style !== '') {
                        $keep['style'] = $style;
                    }
                }

                foreach (iterator_to_array($node->attributes) as $attr) {
                    $node->removeAttributeNode($attr);
                }
                foreach ($keep as $name => $value) {
                    $node->setAttribute($name, $value);
                }

                if (! in_array($tag, $voidTags, true)) {
                    $clean($node);
                }
            }
        };

        $clean($body);

        // স্লাইডার: ভেতরে শুধু <img>; ২টির কম হলে একক ছবি/মুছে ফেলা
        foreach (iterator_to_array($doc->getElementsByTagName('div')) as $div) {
            $imgs = iterator_to_array($div->getElementsByTagName('img'));
            while ($div->firstChild) {
                $div->removeChild($div->firstChild);
            }
            if (count($imgs) >= 2) {
                foreach ($imgs as $img) {
                    $div->appendChild($img);
                }
            } elseif (count($imgs) === 1) {
                $figure = $doc->createElement('figure');
                $figure->setAttribute('class', 'post-image post-image--full');
                $figure->appendChild($imgs[0]);
                $div->parentNode?->replaceChild($figure, $div);
            } else {
                $div->parentNode?->removeChild($div);
            }
        }

        // figure এর ভেতরে শুধু ছবি থাকবে (caption নেই); ছবি ছাড়া figure বাদ।
        // ভেতরে কেউ লেখা টাইপ করে ফেললে সেটা ছবির নিচে সাধারণ প্যারা হয়ে যায় — লেখা হারায় না।
        foreach (iterator_to_array($doc->getElementsByTagName('figure')) as $figure) {
            $img = $figure->getElementsByTagName('img')->item(0);
            if (! $img instanceof \DOMElement) {
                $figure->parentNode?->removeChild($figure);

                continue;
            }

            $extraText = '';
            foreach ($figure->childNodes as $child) {
                if ($child !== $img) {
                    $extraText .= $child->textContent;
                }
            }
            $extraText = trim(str_replace("\xc2\xa0", ' ', $extraText));

            while ($figure->firstChild) {
                $figure->removeChild($figure->firstChild);
            }
            $figure->appendChild($img);

            if ($extraText !== '' && $figure->parentNode) {
                $para = $doc->createElement('p');
                $para->appendChild($doc->createTextNode($extraText));
                $figure->parentNode->insertBefore($para, $figure->nextSibling);
            }
        }

        $out = '';
        foreach ($body->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return $out;
    }
}

/*
|--------------------------------------------------------------------------
| SEO: সাইটের ডোমেইন, sitemap/RSS/structured data এর সাহায্যকারী
|--------------------------------------------------------------------------
*/

if (! function_exists('normalize_site_url')) {
    /**
     * Admin এর "সাইটের ডোমেইন" যাচাই ও স্বাভাবিক রূপ: https://example.com (শেষে / নেই, পাথ নেই)।
     * ভুল হলে null। লাইভে শুধু https; http চলবে কেবল localhost/127.0.0.1 এ।
     */
    function normalize_site_url(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '' || preg_match('/[\s<>"\'\\\\]/u', $value)) {
            return null;
        }

        if (! preg_match('#^https?://#i', $value)) {
            $value = 'https://' . $value;
        }

        $parts = parse_url($value);
        if (! is_array($parts) || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])) {
            return null;
        }

        $path = $parts['path'] ?? '';
        if ($path !== '' && $path !== '/') {
            return null;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? 'https'));
        $host = strtolower((string) $parts['host']);
        $isLocal = in_array($host, ['localhost', '127.0.0.1'], true);

        if (! $isLocal && ! preg_match('/^(?=.{4,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $host)) {
            return null;
        }
        if ($scheme !== 'https' && ! ($scheme === 'http' && $isLocal)) {
            return null;
        }
        if (isset($parts['port']) && ! $isLocal) {
            return null;
        }

        return $scheme . '://' . $host . (isset($parts['port']) ? ':' . (int) $parts['port'] : '');
    }
}

if (! function_exists('site_base_url')) {
    /**
     * SEO লিংকের মূল ডোমেইন (শেষে / ছাড়া)। Admin meta তে দেওয়া থাকলে সেটা, নইলে বর্তমান ডোমেইন।
     */
    function site_base_url(): string
    {
        $configured = normalize_site_url(optional(site_meta_record())->site_url);
        if ($configured !== null) {
            return $configured;
        }

        return rtrim(front_home_url(), '/');
    }
}

if (! function_exists('seo_url')) {
    /**
     * যেকোনো লিংকের ডোমেইনটা admin এর সাইট-ডোমেইনে বদলায় (ঘর ফাঁকা থাকলে যেমন আছে তেমন)।
     * "/path" এর মতো আপেক্ষিক লিংকে ডোমেইন জুড়ে দেয়।
     */
    function seo_url(string $url): string
    {
        $configured = normalize_site_url(optional(site_meta_record())->site_url);
        $url = trim($url);

        if ($url === '') {
            return $url;
        }

        if ($configured === null) {
            return str_starts_with($url, '/') && ! str_starts_with($url, '//') ? rtrim(front_home_url(), '/') . $url : $url;
        }

        if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            return $configured . $url;
        }

        $parts = parse_url($url);
        if (! is_array($parts) || empty($parts['host'])) {
            return $url;
        }

        return $configured
            . ($parts['path'] ?? '/')
            . (isset($parts['query']) ? '?' . $parts['query'] : '')
            . (isset($parts['fragment']) ? '#' . $parts['fragment'] : '');
    }
}

if (! function_exists('seo_media_url')) {
    /** আপলোড করা ছবির পূর্ণ (https) URL, সাইট-ডোমেইন সহ। */
    function seo_media_url(?string $path): string
    {
        $url = storage_image_url($path);
        if ($url === '') {
            return '';
        }

        $url = seo_url($url);

        // লাইভ (https) সাইটে ছবির লিংকও https; local http তে যেমন আছে
        return str_starts_with(site_base_url(), 'https://') ? preg_replace('#^http://#', 'https://', $url) : $url;
    }
}

if (! function_exists('seo_image_size')) {
    /**
     * আপলোড করা ছবির আসল [প্রস্থ, উচ্চতা] — মেটা/schema তে সঠিক মাপ বলার জন্য। না পেলে null।
     *
     * @return array{0: int, 1: int}|null
     */
    function seo_image_size(?string $path): ?array
    {
        $path = trim((string) $path);
        if ($path === '' || str_starts_with($path, 'http') || str_contains($path, '..')) {
            return null;
        }

        $file = public_path(ltrim($path, '/'));
        if (! is_file($file)) {
            return null;
        }

        $info = @getimagesize($file);

        return is_array($info) && $info[0] > 0 && $info[1] > 0 ? [(int) $info[0], (int) $info[1]] : null;
    }
}

if (! function_exists('seo_post_url')) {
    function seo_post_url($post): string
    {
        return site_base_url() . '/' . rawurlencode((string) $post->slug);
    }
}

if (! function_exists('seo_category_url')) {
    function seo_category_url($category): string
    {
        $base = site_base_url();
        $parent = $category->parent_id ? ($category->relationLoaded('parent') ? $category->parent : $category->parent()->first()) : null;

        if ($parent) {
            return $base . '/category/' . rawurlencode((string) $parent->slug) . '/' . rawurlencode((string) $category->slug);
        }

        return $base . '/category/' . rawurlencode((string) $category->slug);
    }
}

if (! function_exists('seo_xml')) {
    /** XML এ নিরাপদ লেখা (অবৈধ কন্ট্রোল অক্ষর বাদ + escape)। */
    function seo_xml(?string $value): string
    {
        $value = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string) $value) ?? '';

        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}

if (! function_exists('site_icon_variant_urls')) {
    /**
     * Google favicon নিয়ম: ৪৮px এর গুণিতক চারকোনা PNG (৪৮/৯৬/১৯২) + apple-touch-icon (১৮০)।
     * admin এ আপলোড করা site_icon থেকে নিজে তৈরি হয় (প্রথমবার দরকারে), পরে ফাইল থেকেই নেয়।
     *
     * @return array<int, string>|null  [size => '/meta/icons/...png'], না হলে null
     */
    function site_icon_variant_urls(): ?array
    {
        static $resolved = false;
        if ($resolved !== false) {
            return $resolved;
        }
        $resolved = null;

        try {
            $icon = trim((string) (optional(site_meta_record())->site_icon ?? ''));
            if ($icon === '' || str_starts_with($icon, 'http')) {
                return null;
            }

            $source = public_path(ltrim($icon, '/'));
            if (! is_file($source) || ! preg_match('/\.(png|jpe?g|webp|gif)$/i', $source) || ! extension_loaded('gd')) {
                return null;
            }

            $key = substr(sha1($icon . '|' . filemtime($source)), 0, 10);
            $dir = public_path('meta/icons');
            $sizes = [48, 96, 192, 180];
            $urls = [];
            $missing = false;

            foreach ($sizes as $size) {
                $name = "icon-{$size}-{$key}.png";
                $urls[$size] = '/meta/icons/' . $name;
                $missing = $missing || ! is_file($dir . '/' . $name);
            }

            if ($missing) {
                if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
                    return null;
                }

                foreach (glob($dir . '/icon-*.png') ?: [] as $old) {
                    @unlink($old);
                }

                $image = create_gd_image_from_path($source);
                if (! $image instanceof \GdImage) {
                    return null;
                }
                $w = imagesx($image);
                $h = imagesy($image);

                foreach ($sizes as $size) {
                    $canvas = imagecreatetruecolor($size, $size);
                    if ($size === 180) {
                        // iOS স্বচ্ছ অংশ কালো দেখায়, তাই সাদা
                        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
                    } else {
                        imagealphablending($canvas, false);
                        imagesavealpha($canvas, true);
                        imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
                        imagealphablending($canvas, true);
                    }

                    $scale = min($size / $w, $size / $h);
                    $dw = max(1, (int) round($w * $scale));
                    $dh = max(1, (int) round($h * $scale));
                    imagecopyresampled($canvas, $image, (int) (($size - $dw) / 2), (int) (($size - $dh) / 2), 0, 0, $dw, $dh, $w, $h);
                    imagepng($canvas, $dir . '/icon-' . $size . '-' . $key . '.png', 9);
                    imagedestroy($canvas);
                }
                imagedestroy($image);
            }

            $resolved = $urls;
        } catch (\Throwable) {
            $resolved = null;
        }

        return $resolved;
    }
}

if (! function_exists('post_structured_data_json')) {
    /**
     * পোস্টের পাতার NewsArticle + BreadcrumbList (Google News / Top stories এর জন্য)।
     */
    function post_structured_data_json($post): string
    {
        $base = site_base_url();
        $url = seo_post_url($post);
        $siteName = site_name_bn();
        $meta = site_meta_record();

        $publisher = ['@type' => 'NewsMediaOrganization', 'name' => $siteName, 'url' => $base . '/'];
        $logo = trim((string) (optional($meta)->site_logo ?? ''));
        if ($logo !== '') {
            $publisher['logo'] = ['@type' => 'ImageObject', 'url' => seo_media_url($logo)];
        }

        $reporterName = trim((string) optional($post->reporter)->name);
        $author = $reporterName !== ''
            ? ['@type' => 'Person', 'name' => $reporterName]
            : ['@type' => 'Organization', 'name' => $siteName, 'url' => $base . '/'];

        $category = $post->categories->first();
        $article = [
            '@type' => 'NewsArticle',
            '@id' => $url . '#article',
            'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $url],
            'url' => $url,
            'headline' => mb_substr((string) $post->title, 0, 110),
            'inLanguage' => 'bn',
            'datePublished' => optional($post->created_at)->toAtomString(),
            'dateModified' => optional($post->updated_at ?? $post->created_at)->toAtomString(),
            'author' => $author,
            'publisher' => $publisher,
        ];

        $image = seo_media_url($post->image);
        if ($image !== '') {
            $imageNode = ['@type' => 'ImageObject', 'url' => $image];
            if ($size = seo_image_size($post->image)) {
                $imageNode['width'] = $size[0];
                $imageNode['height'] = $size[1];
            }
            $article['image'] = $imageNode;
        }

        $description = share_meta_description($post->description, $post->title);
        if ($description !== '') {
            $article['description'] = $description;
        }
        if ($category) {
            $article['articleSection'] = $category->name;
        }
        $keywords = trim((string) $post->seo_keywords);
        if ($keywords !== '') {
            $article['keywords'] = $keywords;
        }

        $crumbs = [['name' => $siteName, 'url' => $base . '/']];
        if ($category) {
            if ($category->parent) {
                $crumbs[] = ['name' => $category->parent->name, 'url' => $base . '/category/' . rawurlencode((string) $category->parent->slug)];
            }
            $crumbs[] = ['name' => $category->name, 'url' => seo_category_url($category)];
        }
        $crumbs[] = ['name' => (string) $post->title, 'url' => $url];

        $breadcrumb = [
            '@type' => 'BreadcrumbList',
            '@id' => $url . '#breadcrumb',
            'itemListElement' => array_map(
                static fn (int $i, array $c): array => [
                    '@type' => 'ListItem',
                    'position' => $i + 1,
                    'name' => $c['name'],
                    'item' => $c['url'],
                ],
                array_keys($crumbs),
                $crumbs,
            ),
        ];

        return json_encode(
            ['@context' => 'https://schema.org', '@graph' => [$article, $breadcrumb]],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP
        ) ?: '{}';
    }
}

// ─────────────────────────────────────────────────────────────
// পপআপ বিজ্ঞাপন (সাইটে ঢুকলে মাঝখানে দেখানো অ্যাড)
// ─────────────────────────────────────────────────────────────

if (! function_exists('popup_ad_defaults')) {
    function popup_ad_defaults(): array
    {
        return [
            'enabled' => false,
            'delay_seconds' => 0,        // সাইট খোলার কত সেকেন্ড পর প্রথম অ্যাড
            'gap_seconds' => 0,          // একটা বন্ধ করার কত সেকেন্ড পর পরেরটা
            'max_ads' => 3,              // এক ভিজিটে সর্বোচ্চ কয়টা
            'repeat_mode' => 'hours',    // always | session | hours
            'repeat_hours' => 24,
            'show_on' => 'home',         // home | all | custom
            'on_home' => true,           // custom: হোম পেজ
            'on_posts' => false,         // custom: পোস্টের বিস্তারিত পেজ
            'category_slugs' => [],      // custom: ক্যাটাগরি পেজ
        ];
    }
}

if (! function_exists('popup_ad_normalize_settings')) {
    /** যেকোনো ইনপুট থেকে নিরাপদ, সীমার মধ্যের সেটিং বানায়। */
    function popup_ad_normalize_settings(array $raw): array
    {
        $d = popup_ad_defaults();
        $clamp = static fn ($v, int $min, int $max, int $fallback): int => is_numeric($v)
            ? max($min, min($max, (int) $v))
            : $fallback;

        $slugs = [];
        foreach ((array) ($raw['category_slugs'] ?? []) as $slug) {
            if (is_string($slug) && preg_match('/^[\p{L}\p{N}_\-]{1,191}$/u', $slug)) {
                $slugs[] = $slug;
            }
        }

        return [
            'enabled' => filter_var($raw['enabled'] ?? $d['enabled'], FILTER_VALIDATE_BOOLEAN),
            'delay_seconds' => $clamp($raw['delay_seconds'] ?? null, 0, 300, $d['delay_seconds']),
            'gap_seconds' => $clamp($raw['gap_seconds'] ?? null, 0, 60, $d['gap_seconds']),
            'max_ads' => $clamp($raw['max_ads'] ?? null, 1, 10, $d['max_ads']),
            'repeat_mode' => in_array($raw['repeat_mode'] ?? '', ['always', 'session', 'hours'], true) ? $raw['repeat_mode'] : $d['repeat_mode'],
            'repeat_hours' => $clamp($raw['repeat_hours'] ?? null, 1, 720, $d['repeat_hours']),
            'show_on' => in_array($raw['show_on'] ?? '', ['home', 'all', 'custom'], true) ? $raw['show_on'] : $d['show_on'],
            'on_home' => filter_var($raw['on_home'] ?? $d['on_home'], FILTER_VALIDATE_BOOLEAN),
            'on_posts' => filter_var($raw['on_posts'] ?? $d['on_posts'], FILTER_VALIDATE_BOOLEAN),
            'category_slugs' => array_values(array_unique($slugs)),
        ];
    }
}

if (! function_exists('popup_ad_settings')) {
    function popup_ad_settings(): array
    {
        try {
            $saved = \App\Models\Setting::getJson('popup_ads_settings', []);
        } catch (\Throwable) {
            $saved = [];
        }

        return popup_ad_normalize_settings(array_merge(popup_ad_defaults(), is_array($saved) ? $saved : []));
    }
}

if (! function_exists('popup_ad_forget_cache')) {
    function popup_ad_forget_cache(): void
    {
        \Illuminate\Support\Facades\Cache::forget('popup_ads:data');
    }
}

if (! function_exists('popup_ad_clean_link')) {
    /** শুধু http/https লিংক (javascript:, data: ইত্যাদি বাদ)। */
    function popup_ad_clean_link(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '' || strlen($url) > 2048) {
            return null;
        }
        if (! preg_match('#^https?://#i', $url) || preg_match('/[\s<>"\'\\\\]/', $url)) {
            return null;
        }
        $host = parse_url($url, PHP_URL_HOST);

        return is_string($host) && $host !== '' ? $url : null;
    }
}

if (! function_exists('popup_ad_click_sig')) {
    function popup_ad_click_sig(int $id): string
    {
        return hash_hmac('sha256', 'popup:' . $id, (string) config('app.key'));
    }
}

if (! function_exists('store_popup_ad_image')) {
    /**
     * পপআপ অ্যাডের ছবি যাচাই করে JPEG হিসেবে নতুন করে বানিয়ে public/popup-ads/ এ রাখে।
     * প্রস্থ সর্বোচ্চ 1000px, উচ্চতা সর্বোচ্চ 1400px (অনুপাত ঠিক থাকে, কাটা হয় না)।
     *
     * @return string DB তে রাখার রিলেটিভ পাথ
     *
     * @throws \RuntimeException
     */
    function store_popup_ad_image(UploadedFile $file): string
    {
        $path = $file->getRealPath() ?: '';
        if ($path === '' || ! extension_loaded('gd')) {
            throw new \RuntimeException('ছবি প্রসেস করা যায়নি।');
        }

        $info = @getimagesize($path);
        $mime = is_array($info) ? (string) ($info['mime'] ?? '') : '';
        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new \RuntimeException('শুধু JPG, PNG বা WebP ছবি দেওয়া যাবে।');
        }

        $srcW = (int) $info[0];
        $srcH = (int) $info[1];
        if ($srcW < 1 || $srcH < 1 || $srcW > 12000 || $srcH > 12000 || ($srcW * $srcH) > 40_000_000) {
            throw new \RuntimeException('ছবির মাপ খুব বড়। ছোট করে আবার দিন।');
        }

        $image = create_gd_image_from_path($path, $mime);
        if (! $image instanceof \GdImage) {
            throw new \RuntimeException('ছবিটি পড়া যায়নি। অন্য ছবি দিন।');
        }

        $w = imagesx($image);
        $h = imagesy($image);
        $scale = min(1, 1000 / $w, 1400 / $h);
        $newW = max(1, (int) round($w * $scale));
        $newH = max(1, (int) round($h * $scale));

        $canvas = imagecreatetruecolor($newW, $newH);
        if (! $canvas instanceof \GdImage) {
            imagedestroy($image);
            throw new \RuntimeException('ছবি প্রসেস করা যায়নি।');
        }
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $newW, $newH, $w, $h);
        imagedestroy($image);

        ob_start();
        $ok = imagejpeg($canvas, null, 88);
        $binary = ob_get_clean();
        imagedestroy($canvas);

        if (! $ok || ! is_string($binary) || $binary === '') {
            throw new \RuntimeException('ছবি সেভ করা যায়নি।');
        }

        $dir = public_path('popup-ads');
        if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new \RuntimeException('ছবি রাখার ফোল্ডার তৈরি করা যায়নি।');
        }

        do {
            $name = Str::lower(Str::random(20)) . '.jpg';
        } while (is_file($dir . '/' . $name));

        if (file_put_contents($dir . '/' . $name, $binary) === false) {
            throw new \RuntimeException('ছবি সেভ করা যায়নি।');
        }
        @chmod($dir . '/' . $name, 0644);

        return 'popup-ads/' . $name;
    }
}

if (! function_exists('delete_popup_ad_image')) {
    /** শুধু public/popup-ads/ এর নিজের ফাইল মোছে। */
    function delete_popup_ad_image(?string $path): void
    {
        if (is_string($path) && preg_match('#^popup-ads/[a-z0-9]{20}\.jpg$#', $path)) {
            @unlink(public_path($path));
        }
    }
}

if (! function_exists('popup_ad_request_matches')) {
    function popup_ad_request_matches(array $settings, \Illuminate\Http\Request $request): bool
    {
        $route = $request->route();
        $name = $route?->getName();

        if ($settings['show_on'] === 'all') {
            return true;
        }
        if ($settings['show_on'] === 'home') {
            return $name === 'home';
        }

        // custom
        if ($name === 'home') {
            return (bool) $settings['on_home'];
        }
        if ($name === 'news.show') {
            return (bool) $settings['on_posts'];
        }
        if (in_array($name, ['category.show', 'category.show.child'], true)) {
            $slugs = $settings['category_slugs'];
            foreach (['slug', 'parentSlug', 'childSlug'] as $param) {
                $val = $route->parameter($param);
                if (is_string($val) && in_array($val, $slugs, true)) {
                    return true;
                }
            }
        }

        return false;
    }
}

if (! function_exists('popup_ads_payload')) {
    /**
     * এই রিকোয়েস্টে পপআপ দেখানোর ডেটা (JSON-এর জন্য অ্যারে), না দেখালে null।
     */
    function popup_ads_payload(?\Illuminate\Http\Request $request = null): ?array
    {
        $request ??= request();

        if (! $request->isMethod('GET') || $request->ajax() || $request->routeIs('search')) {
            return null;
        }

        $ua = (string) $request->userAgent();
        if ($ua === '' || preg_match('/bot|crawl|spider|slurp|facebookexternalhit|lighthouse|pagespeed|headless|preview|monitor/i', $ua)) {
            return null;
        }

        try {
            $data = \Illuminate\Support\Facades\Cache::remember('popup_ads:data', 60, function () {
                $settings = popup_ad_settings();
                if (! $settings['enabled']) {
                    return ['settings' => $settings, 'ads' => []];
                }

                $ads = \App\Models\PopupAd::query()->live()->limit($settings['max_ads'])->get()
                    ->map(fn (\App\Models\PopupAd $ad) => [
                        'id' => $ad->id,
                        'img' => '/' . ltrim($ad->image, '/'),
                        'imgMobile' => $ad->image_mobile ? '/' . ltrim($ad->image_mobile, '/') : null,
                        'href' => popup_ad_clean_link($ad->link)
                            ? route('popup-ad.click', ['popupAd' => $ad->id, 's' => popup_ad_click_sig($ad->id)], false)
                            : null,
                        'view' => route('popup-ad.view', ['popupAd' => $ad->id], false),
                    ])->all();

                return ['settings' => $settings, 'ads' => $ads];
            });
        } catch (\Throwable) {
            return null;
        }

        $settings = $data['settings'];
        if (! $settings['enabled'] || $data['ads'] === [] || ! popup_ad_request_matches($settings, $request)) {
            return null;
        }

        return [
            'delay' => $settings['delay_seconds'] * 1000,
            'gap' => $settings['gap_seconds'] * 1000,
            'repeat' => $settings['repeat_mode'],
            'hours' => $settings['repeat_hours'],
            // সেটিং/অ্যাড বদলালে ব্রাউজারের "দেখা হয়েছে" স্মৃতি নতুন করে শুরু হবে
            'v' => substr(sha1(json_encode([$settings, array_column($data['ads'], 'id')])), 0, 10),
            'ads' => $data['ads'],
        ];
    }
}

if (! function_exists('mini_section_max_items')) {
    /**
     * হোম hero এর ডান কলামের Mini সেকশনে admin এর ঠিক করা সর্বোচ্চ খবর (৩–৮, ডিফল্ট ৩)।
     */
    function mini_section_max_items($section = null): int
    {
        $n = (int) ($section->item_limit ?? 3);

        return max(3, min(8, $n));
    }
}

if (! function_exists('ad_slot_is_showing')) {
    /**
     * এই slot এ এখন সত্যিই কিছু দেখানো হচ্ছে কিনা (local অ্যাড অথবা Google)।
     * ad-slot-display কম্পোনেন্টের সাথে একই নিয়ম।
     */
    function ad_slot_is_showing(string $slug, string $context = 'box'): bool
    {
        $ad = ad_slot($slug);
        if (! $ad) {
            return false;
        }

        return $ad->displayUsesLocalAd() || ad_show_google($ad, $context);
    }
}

if (! function_exists('mini_section_visible_count')) {
    /**
     * ডান কলামে কতটা খবর দেখাবে: তিনটা অ্যাডই চালু = ৩টা; যতগুলো বন্ধ ততটা বেশি
     * (সবগুলো বন্ধ = admin এর সর্বোচ্চ সংখ্যা)।
     *
     * @param  array<int, bool>  $adsShowing  প্রতিটা অ্যাড স্লট দেখাচ্ছে কিনা
     */
    function mini_section_visible_count(int $max, array $adsShowing): int
    {
        $total = max(1, count($adsShowing));
        $off = count(array_filter($adsShowing, fn ($v) => ! $v));

        return min($max, 3 + (int) round(($max - 3) * $off / $total));
    }
}

if (! function_exists('facebook_embed_normalize_url')) {
    /**
     * Facebook পোস্ট/ভিডিওর লিংক (অথবা Facebook এর embed কোড) থেকে নিরাপদ, পরিষ্কার লিংক বের করে।
     * শুধু facebook.com এর লিংক মানে; না মিললে null।
     */
    function facebook_embed_normalize_url(string $input): ?string
    {
        $input = trim(html_entity_decode($input, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($input === '' || strlen($input) > 3000) {
            return null;
        }

        // embed কোড: <iframe src=".../plugins/post.php?href=..."> অথবা data-href="..."
        if (str_contains($input, '<')) {
            if (preg_match('/data-href\s*=\s*["\']([^"\']+)["\']/i', $input, $m)) {
                $input = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            } elseif (preg_match('/\bsrc\s*=\s*["\']([^"\']+)["\']/i', $input, $m)) {
                $input = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            } else {
                return null;
            }
        }

        $input = trim($input);
        if (! preg_match('#^https?://#i', $input)) {
            $input = 'https://' . ltrim($input, '/');
        }
        if (strlen($input) > 1000 || preg_match('/[\s\x00-\x1f\x7f<>"\'\\\\`]/u', $input)) {
            return null;
        }

        $parts = parse_url($input);
        if (! is_array($parts) || ! isset($parts['host'])) {
            return null;
        }

        $host = strtolower($parts['host']);
        $path = $parts['path'] ?? '';

        // plugin লিংক হলে ভেতরের href নেওয়া
        if (in_array($host, ['www.facebook.com', 'facebook.com'], true) && preg_match('#^/plugins/(post|video)\.php$#', $path)) {
            parse_str($parts['query'] ?? '', $q);
            $inner = isset($q['href']) && is_string($q['href']) ? $q['href'] : '';

            return $inner !== '' && ! str_contains(strtolower($inner), '/plugins/')
                ? facebook_embed_normalize_url($inner)
                : null;
        }

        $allowedHosts = ['facebook.com', 'www.facebook.com', 'm.facebook.com', 'web.facebook.com', 'mbasic.facebook.com'];
        if (! in_array($host, $allowedHosts, true)
            || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return null;
        }

        $path = '/' . ltrim(preg_replace('#/{2,}#', '/', $path) ?? '', '/');
        if (strlen($path) < 3 || preg_match('#^/(plugins|dialog|login|l\.php|sharer|share\.php|tr)(/|\.|$)#i', $path)) {
            return null;
        }

        // শুধু পোস্ট চেনার জন্য দরকারি query রাখি (ট্র্যাকিং বাদ)
        parse_str($parts['query'] ?? '', $query);
        $keepKeys = ['story_fbid', 'id', 'fbid', 'v', 'set', 'multi_permalinks'];
        $kept = [];
        foreach ($keepKeys as $key) {
            if (isset($query[$key]) && is_string($query[$key]) && preg_match('/^[A-Za-z0-9._:\-]{1,80}$/', $query[$key])) {
                $kept[$key] = $query[$key];
            }
        }

        return 'https://www.facebook.com' . $path . ($kept ? '?' . http_build_query($kept, '', '&', PHP_QUERY_RFC3986) : '');
    }
}

if (! defined('FACEBOOK_EMBED_DEFAULT_HEIGHT')) {
    /** পোস্ট কার্ডের ডিফল্ট উচ্চতা (px) এবং অনুমোদিত সীমা */
    define('FACEBOOK_EMBED_DEFAULT_HEIGHT', 350);
    define('FACEBOOK_EMBED_MIN_HEIGHT', 150);
    define('FACEBOOK_EMBED_MAX_HEIGHT', 1200);
}

if (! function_exists('facebook_embed_parse_height')) {
    /**
     * marker এর "|…" অংশ → উচ্চতা (px)। "৩৫০", "350", "350px" এবং আগের নাম (ছোট/মাঝারি/বড়) চলে।
     * সীমার বাইরে বা বুঝতে না পারলে null (তখন ডিফল্ট)।
     */
    function facebook_embed_parse_height(?string $label): ?int
    {
        $label = trim((string) $label);
        $names = ['ছোট' => 350, 'মাঝারি' => 500, 'বড়' => 640];
        if (isset($names[$label])) {
            return $names[$label];
        }
        $label = strtr($label, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
        $label = preg_replace('/\s*px$/i', '', $label) ?? $label;
        if (! preg_match('/^\d{3,4}$/', $label)) {
            return null;
        }
        $n = (int) $label;

        return ($n >= FACEBOOK_EMBED_MIN_HEIGHT && $n <= FACEBOOK_EMBED_MAX_HEIGHT) ? $n : null;
    }
}

if (! function_exists('facebook_embed_is_video')) {
    function facebook_embed_is_video(string $canonicalUrl): bool
    {
        return (bool) preg_match('#/(videos?|reel|watch)(/|$|\?)#i', $canonicalUrl)
            || str_contains($canonicalUrl, '/watch');
    }
}

if (! function_exists('facebook_embed_attrs')) {
    /**
     * নিরাপদ iframe এর attribute (সবসময় আমরাই বানাই; admin এর দেওয়া কিছু বিশ্বাস করি না)।
     * sandbox এ top-navigation নেই — Facebook এর ফ্রেম আমাদের পেজ সরিয়ে নিতে পারবে না।
     *
     * @return array<string, string>
     */
    function facebook_embed_attrs(string $canonicalUrl, ?int $height = null): array
    {
        $isVideo = facebook_embed_is_video($canonicalUrl);
        // পোস্ট কার্ডের উচ্চতা শুধু অনুমোদিত সীমার (১৫০–১২০০) পূর্ণসংখ্যা হতে পারে; অন্য কিছু দিলে ডিফল্ট
        $postHeight = ($height !== null && $height >= FACEBOOK_EMBED_MIN_HEIGHT && $height <= FACEBOOK_EMBED_MAX_HEIGHT)
            ? $height
            : FACEBOOK_EMBED_DEFAULT_HEIGHT;

        $src = 'https://www.facebook.com/plugins/' . ($isVideo ? 'video' : 'post') . '.php?'
            . http_build_query([
                'href'      => $canonicalUrl,
                'show_text' => $isVideo ? 'false' : 'true',
                'width'     => '500',
            ], '', '&', PHP_QUERY_RFC3986);

        return [
            'class'          => 'post-fb-embed',
            'src'            => $src,
            'width'          => '500',
            'height'         => $isVideo ? '281' : (string) $postHeight,
            'title'          => 'Facebook',
            'loading'        => 'lazy',
            'frameborder'    => '0',
            'scrolling'      => 'no',
            'allowfullscreen' => 'true',
            'allow'          => 'encrypted-media',
            'referrerpolicy' => 'strict-origin-when-cross-origin',
            'sandbox'        => 'allow-scripts allow-same-origin allow-popups allow-popups-to-escape-sandbox',
        ];
    }
}

if (! function_exists('facebook_embed_iframe_html')) {
    function facebook_embed_iframe_html(string $canonicalUrl, ?int $height = null): string
    {
        $html = '<iframe';
        foreach (facebook_embed_attrs($canonicalUrl, $height) as $name => $value) {
            $html .= ' ' . $name . '="' . e($value) . '"';
        }

        return $html . '></iframe>';
    }
}

if (! function_exists('expand_post_facebook_markers')) {
    /**
     * [ফেসবুক:লিংক] marker → Facebook এর iframe। অবৈধ লিংক হলে marker মুছে যায়।
     */
    function expand_post_facebook_markers(string $html): string
    {
        if (! str_contains($html, '[ফেসবুক:')) {
            return $html;
        }

        $make = static function (array $m): string {
            $raw = html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            // শেষে "|৩৫০" (px) থাকলে মাপ; চেনা না গেলে ডিফল্ট
            $height = null;
            $bar = strrpos($raw, '|');
            if ($bar !== false) {
                $height = facebook_embed_parse_height(substr($raw, $bar + 1));
                $raw = substr($raw, 0, $bar);
            }
            $url = facebook_embed_normalize_url($raw);

            return $url ? facebook_embed_iframe_html($url, $height) : '';
        };

        $inner = '\[ফেসবুক:\s*([^\]]{1,3000}?)\s*\]';
        // marker নিজে <p> এ একা থাকলে <p> সহ বদলাই
        $html = preg_replace_callback('#<p\b[^>]*>\s*(?:<br\s*/?>\s*)*' . $inner . '\s*(?:<br\s*/?>\s*)*</p>#u', $make, $html) ?? $html;

        return preg_replace_callback('#' . $inner . '#u', $make, $html) ?? $html;
    }
}

if (! function_exists('post_description_for_editor')) {
    /**
     * সংরক্ষিত বিবরণ এডিটরে দেখানোর আগে: Facebook iframe → ছোট [ফেসবুক:লিংক] marker।
     */
    function post_description_for_editor(?string $html): string
    {
        $html = (string) $html;
        if ($html === '' || ! str_contains($html, 'facebook.com/plugins/')) {
            return $html;
        }

        return preg_replace_callback(
            '#<iframe\b[^>]*\bsrc="(https://www\.facebook\.com/plugins/(?:post|video)\.php\?[^"]*)"[^>]*>\s*</iframe>#i',
            static function (array $m): string {
                $url = facebook_embed_normalize_url($m[1]);
                if (! $url) {
                    return '';
                }
                $label = '';
                if (! facebook_embed_is_video($url) && preg_match('/\bheight="(\d{1,4})"/i', $m[0], $h)) {
                    $n = (int) $h[1];
                    // ডিফল্ট মাপ লিখি না, marker ছোট থাকে
                    $label = ($n >= FACEBOOK_EMBED_MIN_HEIGHT && $n <= FACEBOOK_EMBED_MAX_HEIGHT && $n !== FACEBOOK_EMBED_DEFAULT_HEIGHT) ? '|' . $n : '';
                }

                return '<p>[ফেসবুক:' . e($url . $label) . ']</p>';
            },
            $html
        ) ?? $html;
    }
}

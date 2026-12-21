<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Gallery;
use App\Models\Page;
use App\Models\Post;
use App\Models\Topic;
use App\Models\Video;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

/**
 * Google এর জন্য: robots.txt, sitemap.xml (index), পোস্ট sitemap, news sitemap (শেষ ৪৮ ঘণ্টা), RSS feed।
 * সব লিংক admin meta এর "সাইটের ডোমেইন" (site_base_url()) থেকে তৈরি — কোডে কোনো ডোমেইন লেখা নেই।
 */
class SeoController extends Controller
{
    /** একটি পোস্ট-sitemap এ সর্বোচ্চ URL (Google এর সীমা ৫০,০০০) */
    private const POSTS_PER_SITEMAP = 1000;

    public function robots(): Response
    {
        $base = site_base_url();

        $lines = [
            'User-agent: *',
            'Disallow: /admin',
            'Disallow: /login',
            'Disallow: /search',
            'Disallow: /ad/',
            'Disallow: /push/',
            'Allow: /',
            '',
            'Sitemap: ' . $base . '/sitemap.xml',
            'Sitemap: ' . $base . '/news-sitemap.xml',
        ];

        return response(implode("\n", $lines) . "\n", 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    /** /sitemap.xml — অন্য sitemap গুলোর সূচি */
    public function index(): Response
    {
        return $this->xml('index', 600, function (string $base): string {
            $latest = Post::query()->where('status', 'published')->max('updated_at');
            $postCount = Post::query()->where('status', 'published')->count();
            $pages = max(1, (int) ceil($postCount / self::POSTS_PER_SITEMAP));

            $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
            $out .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
            $out .= $this->sitemapEntry($base . '/sitemap-static.xml', $latest);
            for ($i = 1; $i <= $pages; $i++) {
                $out .= $this->sitemapEntry($base . '/sitemap-posts-' . $i . '.xml', $latest);
            }
            $out .= $this->sitemapEntry($base . '/news-sitemap.xml', $latest);

            return $out . '</sitemapindex>' . "\n";
        });
    }

    /** /sitemap-static.xml — হোম, ক্যাটাগরি, বিষয় (topic), পেজ, গ্যালারি, ভিডিও */
    public function static(): Response
    {
        return $this->xml('static', 1800, function (string $base): string {
            $urls = [
                ['loc' => $base . '/', 'changefreq' => 'always', 'priority' => '1.0'],
                ['loc' => $base . '/latest', 'changefreq' => 'always', 'priority' => '0.9'],
                ['loc' => $base . '/archive', 'changefreq' => 'daily', 'priority' => '0.5'],
                ['loc' => $base . '/videos', 'changefreq' => 'daily', 'priority' => '0.6'],
                ['loc' => $base . '/gallery', 'changefreq' => 'daily', 'priority' => '0.6'],
                ['loc' => $base . '/terms', 'changefreq' => 'yearly', 'priority' => '0.2'],
                ['loc' => $base . '/privacy-policy', 'changefreq' => 'yearly', 'priority' => '0.2'],
            ];

            Category::query()->with('parent')->where('status', 'active')->orderBy('id')->get()
                ->each(function (Category $category) use (&$urls): void {
                    if ($category->type === 'post' || $category->type === null) {
                        $urls[] = ['loc' => seo_category_url($category), 'changefreq' => 'hourly', 'priority' => $category->parent_id ? '0.7' : '0.8'];
                    } else {
                        $urls[] = ['loc' => site_base_url() . '/category/' . rawurlencode((string) $category->slug), 'changefreq' => 'daily', 'priority' => '0.5'];
                    }
                });

            Topic::query()->orderByDesc('id')->limit(5000)->get(['slug', 'updated_at'])
                ->each(function (Topic $topic) use (&$urls, $base): void {
                    $urls[] = ['loc' => $base . '/topic/' . rawurlencode((string) $topic->slug), 'lastmod' => $topic->updated_at, 'changefreq' => 'daily', 'priority' => '0.5'];
                });

            Page::query()->where('status', 'active')->orderBy('id')->get(['slug', 'updated_at'])
                ->each(function (Page $page) use (&$urls, $base): void {
                    $urls[] = ['loc' => $base . '/page/' . rawurlencode((string) $page->slug), 'lastmod' => $page->updated_at, 'changefreq' => 'monthly', 'priority' => '0.4'];
                });

            Gallery::query()->where('status', 'active')->orderByDesc('id')->limit(5000)->get(['slug', 'updated_at'])
                ->each(function (Gallery $gallery) use (&$urls, $base): void {
                    $urls[] = ['loc' => $base . '/gallery/' . rawurlencode((string) $gallery->slug), 'lastmod' => $gallery->updated_at, 'changefreq' => 'monthly', 'priority' => '0.4'];
                });

            Video::query()->where('status', 'active')->orderByDesc('id')->limit(5000)->get(['slug', 'updated_at'])
                ->each(function (Video $video) use (&$urls, $base): void {
                    $urls[] = ['loc' => $base . '/video/' . rawurlencode((string) $video->slug), 'lastmod' => $video->updated_at, 'changefreq' => 'monthly', 'priority' => '0.4'];
                });

            $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
            $out .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
            foreach ($urls as $u) {
                $out .= $this->urlEntry($u);
            }

            return $out . '</urlset>' . "\n";
        });
    }

    /** /sitemap-posts-{page}.xml — প্রকাশিত পোস্ট, ছবি সহ */
    public function posts(int $page): Response
    {
        abort_if($page < 1, 404);

        $total = Post::query()->where('status', 'published')->count();
        $lastPage = max(1, (int) ceil($total / self::POSTS_PER_SITEMAP));
        abort_if($page > $lastPage, 404);

        return $this->xml('posts-' . $page, 600, function (string $base) use ($page): string {
            $posts = Post::query()
                ->where('status', 'published')
                ->orderBy('id')
                ->forPage($page, self::POSTS_PER_SITEMAP)
                ->get(['id', 'slug', 'title', 'image', 'created_at', 'updated_at']);

            $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
            $out .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";
            foreach ($posts as $post) {
                $entry = ['loc' => seo_post_url($post), 'lastmod' => $post->updated_at ?? $post->created_at];
                $image = seo_media_url($post->image);
                if ($image !== '') {
                    $entry['extra'] = '    <image:image><image:loc>' . seo_xml($image) . '</image:loc><image:title>' . seo_xml($post->title) . '</image:title></image:image>' . "\n";
                }
                $out .= $this->urlEntry($entry);
            }

            return $out . '</urlset>' . "\n";
        });
    }

    /** /news-sitemap.xml — Google News: শেষ ৪৮ ঘণ্টার খবর (সর্বোচ্চ ১০০০) */
    public function news(): Response
    {
        return $this->xml('news', 120, function (string $base): string {
            $publication = seo_xml(site_name_bn());

            $posts = Post::query()
                ->where('status', 'published')
                ->where('created_at', '>=', now()->subHours(48))
                ->orderByDesc('created_at')
                ->limit(1000)
                ->get(['id', 'slug', 'title', 'image', 'created_at', 'updated_at']);

            $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
            $out .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";
            foreach ($posts as $post) {
                $out .= "  <url>\n";
                $out .= '    <loc>' . seo_xml(seo_post_url($post)) . "</loc>\n";
                $out .= '    <lastmod>' . seo_xml(($post->updated_at ?? $post->created_at)->toAtomString()) . "</lastmod>\n";
                $image = seo_media_url($post->image);
                if ($image !== '') {
                    $out .= '    <image:image><image:loc>' . seo_xml($image) . '</image:loc><image:title>' . seo_xml($post->title) . "</image:title></image:image>\n";
                }
                $out .= "    <news:news>\n";
                $out .= '      <news:publication><news:name>' . $publication . '</news:name><news:language>bn</news:language></news:publication>' . "\n";
                $out .= '      <news:publication_date>' . seo_xml($post->created_at->toAtomString()) . "</news:publication_date>\n";
                $out .= '      <news:title>' . seo_xml($post->title) . "</news:title>\n";
                $out .= "    </news:news>\n";
                $out .= "  </url>\n";
            }

            return $out . '</urlset>' . "\n";
        });
    }

    /** /feed — RSS 2.0, নতুন ২০টি খবর */
    public function feed(): Response
    {
        return $this->xml('feed', 120, function (string $base): string {
            $meta = site_meta_record();
            $siteName = site_name_bn();
            $description = trim((string) optional($meta)->site_description) ?: $siteName;

            $posts = Post::query()
                ->with(['categories', 'reporter'])
                ->where('status', 'published')
                ->orderByDesc('created_at')
                ->limit(20)
                ->get();

            $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
            $out .= '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:media="http://search.yahoo.com/mrss/" xmlns:dc="http://purl.org/dc/elements/1.1/">' . "\n";
            $out .= "<channel>\n";
            $out .= '  <title>' . seo_xml($siteName) . "</title>\n";
            $out .= '  <link>' . seo_xml($base . '/') . "</link>\n";
            $out .= '  <description>' . seo_xml($description) . "</description>\n";
            $out .= "  <language>bn</language>\n";
            $out .= '  <lastBuildDate>' . ($posts->first()?->updated_at ?? now())->toRssString() . "</lastBuildDate>\n";
            $out .= '  <atom:link href="' . seo_xml($base . '/feed') . '" rel="self" type="application/rss+xml"/>' . "\n";

            foreach ($posts as $post) {
                $url = seo_post_url($post);
                $out .= "  <item>\n";
                $out .= '    <title>' . seo_xml($post->title) . "</title>\n";
                $out .= '    <link>' . seo_xml($url) . "</link>\n";
                $out .= '    <guid isPermaLink="true">' . seo_xml($url) . "</guid>\n";
                $out .= '    <pubDate>' . $post->created_at->toRssString() . "</pubDate>\n";
                if ($post->reporter && trim((string) $post->reporter->name) !== '') {
                    $out .= '    <dc:creator>' . seo_xml($post->reporter->name) . "</dc:creator>\n";
                }
                foreach ($post->categories->take(3) as $category) {
                    $out .= '    <category>' . seo_xml($category->name) . "</category>\n";
                }
                $excerpt = share_meta_description($post->description, $post->title, 300);
                if ($excerpt !== '') {
                    $out .= '    <description>' . seo_xml($excerpt) . "</description>\n";
                }
                $image = seo_media_url($post->image);
                if ($image !== '') {
                    $out .= '    <media:content url="' . seo_xml($image) . '" medium="image" type="image/jpeg"/>' . "\n";
                }
                $out .= "  </item>\n";
            }

            return $out . "</channel>\n</rss>\n";
        }, 'application/rss+xml');
    }

    /**
     * XML রেসপন্স + ক্যাশ। ক্যাশ কী তে ডোমেইন থাকে, তাই admin এ ডোমেইন বদলালে সাথে সাথে নতুন লিংক আসে।
     */
    private function xml(string $name, int $ttlSeconds, \Closure $build, string $type = 'application/xml'): Response
    {
        $base = site_base_url();
        $key = 'seo:' . $name . ':' . sha1($base);

        $body = Cache::remember($key, $ttlSeconds, fn (): string => $build($base));

        return response($body, 200, [
            'Content-Type' => $type . '; charset=utf-8',
            'Cache-Control' => 'public, max-age=' . min($ttlSeconds, 300),
        ]);
    }

    private function sitemapEntry(string $loc, $lastmod = null): string
    {
        $out = "  <sitemap>\n    <loc>" . seo_xml($loc) . "</loc>\n";
        if ($lastmod) {
            $out .= '    <lastmod>' . seo_xml(\Illuminate\Support\Carbon::parse($lastmod)->toAtomString()) . "</lastmod>\n";
        }

        return $out . "  </sitemap>\n";
    }

    /** @param  array{loc: string, lastmod?: mixed, changefreq?: string, priority?: string, extra?: string}  $u */
    private function urlEntry(array $u): string
    {
        $out = "  <url>\n    <loc>" . seo_xml($u['loc']) . "</loc>\n";
        if (! empty($u['lastmod'])) {
            $out .= '    <lastmod>' . seo_xml(\Illuminate\Support\Carbon::parse($u['lastmod'])->toAtomString()) . "</lastmod>\n";
        }
        if (! empty($u['changefreq'])) {
            $out .= '    <changefreq>' . $u['changefreq'] . "</changefreq>\n";
        }
        if (! empty($u['priority'])) {
            $out .= '    <priority>' . $u['priority'] . "</priority>\n";
        }
        if (! empty($u['extra'])) {
            $out .= $u['extra'];
        }

        return $out . "  </url>\n";
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('site_meta', 'site_url')) {
            Schema::table('site_meta', function (Blueprint $table) {
                // SEO: sitemap, RSS, structured data ও canonical এ ব্যবহৃত সাইটের মূল ডোমেইন (https://example.com)
                $table->string('site_url')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('site_meta', 'site_url')) {
            Schema::table('site_meta', function (Blueprint $table) {
                $table->dropColumn('site_url');
            });
        }
    }
};

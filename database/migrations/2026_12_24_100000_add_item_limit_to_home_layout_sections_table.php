<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('home_layout_sections', function (Blueprint $table) {
            // hero এর ডান কলামের Mini সেকশনে সর্বোচ্চ কতটা খবর (3–8); null = 3
            $table->unsignedTinyInteger('item_limit')->nullable()->after('category_id');
        });
    }

    public function down(): void
    {
        Schema::table('home_layout_sections', function (Blueprint $table) {
            $table->dropColumn('item_limit');
        });
    }
};

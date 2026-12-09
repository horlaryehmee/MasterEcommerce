<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Website Content → Phone view: homepage parts the owner hides on phones
 * (keys from HomepageSetting::MOBILE_PARTS). Empty means everything shows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('homepage_settings', function (Blueprint $table) {
            $table->json('mobile_hidden')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('homepage_settings', function (Blueprint $table) {
            $table->dropColumn('mobile_hidden');
        });
    }
};

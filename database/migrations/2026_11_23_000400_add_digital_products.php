<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Digital products: e-books, courses, templates, presets, software…
 *
 * - products.type: "physical" (shipped) or "digital" (downloaded).
 * - product_files: the private files (or external links) a buyer receives.
 * - order_downloads: one download link per file per paid order line, with its
 *   own count, limit and expiry. Created when the order is paid.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('type', 20)->default('physical')->after('slug');
            // "PDF, EPUB": shown on cards without loading the files.
            $table->string('digital_formats', 120)->nullable()->after('type');
            // Per purchase; null = unlimited / never expires.
            $table->unsignedInteger('download_limit')->nullable()->after('digital_formats');
            $table->unsignedInteger('download_expiry_days')->nullable()->after('download_limit');
            $table->index(['status', 'type']);
        });

        Schema::create('product_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('kind', 10)->default('file'); // file | link
            $table->string('path')->nullable(); // private disk (file)
            $table->string('url', 2048)->nullable(); // external address (link)
            $table->string('original_name')->nullable();
            $table->string('mime', 120)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['product_id', 'sort_order']);
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->boolean('is_digital')->default(false)->after('product_slug');
        });

        Schema::create('order_downloads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_file_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 160);
            $table->string('token', 64)->unique();
            $table->unsignedInteger('download_count')->default(0);
            $table->unsignedInteger('download_limit')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('last_downloaded_at')->nullable();
            $table->timestamps();

            $table->unique(['order_item_id', 'product_file_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_downloads');
        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('is_digital'));
        Schema::dropIfExists('product_files');
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['status', 'type']);
            $table->dropColumn(['type', 'digital_formats', 'download_limit', 'download_expiry_days']);
        });
    }
};

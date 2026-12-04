<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tables supporting administrative soft deletes and restoration.
     *
     * @var list<string>
     */
    protected array $tables = [
        'users',
        'sliders',
        'categories',
        'batches',
        'products',
        'product_variants',
        'blogs',
        'gallery_items',
        'orders',
        'memberships',
        'coupons',
        'contact_inquiries',
        'bulk_order_inquiries',
        'water_collection_leads',
        'water_collection_packages',
        'reviews',
        'meta_tracking_events',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach ($this->tables as $tableName) {
            if (Schema::hasTable($tableName) && ! Schema::hasColumn($tableName, 'deleted_at')) {
                Schema::table($tableName, function (Blueprint $table): void {
                    $table->softDeletes();
                });
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach ($this->tables as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'deleted_at')) {
                Schema::table($tableName, function (Blueprint $table): void {
                    $table->dropSoftDeletes();
                });
            }
        }
    }
};

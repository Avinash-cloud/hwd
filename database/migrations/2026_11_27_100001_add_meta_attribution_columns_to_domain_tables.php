<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tables receiving Meta attribution and UTM tracking columns.
     *
     * @var array<int, string>
     */
    protected array $tables = [
        'users',
        'orders',
        'memberships',
        'water_collection_leads',
        'bulk_order_inquiries',
        'contact_inquiries',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach ($this->tables as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                if (! Schema::hasColumn($tableName, 'meta_fbp')) {
                    $table->string('meta_fbp')->nullable();
                }
                if (! Schema::hasColumn($tableName, 'meta_fbc')) {
                    $table->string('meta_fbc')->nullable();
                }
                if (! in_array($tableName, ['bulk_order_inquiries'], true)) {
                    if (! Schema::hasColumn($tableName, 'meta_client_ip')) {
                        $table->string('meta_client_ip', 64)->nullable();
                    }
                    if (! Schema::hasColumn($tableName, 'meta_user_agent')) {
                        $table->text('meta_user_agent')->nullable();
                    }
                }
                if (! Schema::hasColumn($tableName, 'utm_source')) {
                    $table->string('utm_source', 150)->nullable();
                }
                if (! Schema::hasColumn($tableName, 'utm_medium')) {
                    $table->string('utm_medium', 150)->nullable();
                }
                if (! Schema::hasColumn($tableName, 'utm_campaign')) {
                    $table->string('utm_campaign', 200)->nullable();
                }
                if (! Schema::hasColumn($tableName, 'utm_content')) {
                    $table->string('utm_content', 200)->nullable();
                }
                if (! Schema::hasColumn($tableName, 'utm_term')) {
                    $table->string('utm_term', 200)->nullable();
                }
                if (! Schema::hasColumn($tableName, 'landing_page')) {
                    $table->text('landing_page')->nullable();
                }

                if ($tableName === 'orders' && ! Schema::hasColumn($tableName, 'meta_purchase_event_id')) {
                    $table->string('meta_purchase_event_id')->nullable()->index();
                }

                if (in_array($tableName, ['memberships', 'water_collection_leads'], true) && ! Schema::hasColumn($tableName, 'meta_event_id')) {
                    $table->string('meta_event_id')->nullable()->index();
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $columns = [
            'meta_fbp',
            'meta_fbc',
            'meta_client_ip',
            'meta_user_agent',
            'utm_source',
            'utm_medium',
            'utm_campaign',
            'utm_content',
            'utm_term',
            'landing_page',
            'meta_purchase_event_id',
            'meta_event_id',
        ];

        foreach ($this->tables as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName, $columns): void {
                foreach ($columns as $column) {
                    if (Schema::hasColumn($tableName, $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasTable('sync_deletions')) {
            Schema::create('sync_deletions', function (Blueprint $table) {
                $table->id();
                $table->string('table_name', 100);
                $table->string('record_id', 64);
                $table->string('source_node', 20)->default('cloud'); // 'cloud' o 'local'
                $table->boolean('during_offline')->default(false);
                $table->timestamp('synced_to_cloud_at')->nullable();
                $table->unsignedBigInteger('deleted_by')->nullable();
                $table->timestamp('deleted_at')->useCurrent();

                $table->index(['table_name', 'record_id'], 'sync_deletions_table_record_idx');
                $table->index(['source_node', 'during_offline', 'synced_to_cloud_at'], 'sync_deletions_offline_queue_idx');
                $table->index('deleted_at', 'sync_deletions_deleted_at_idx');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sync_deletions');
    }
};


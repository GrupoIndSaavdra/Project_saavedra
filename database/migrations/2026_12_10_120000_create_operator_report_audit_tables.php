<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('production_date_contingencies')) {
            Schema::create('production_date_contingencies', function (Blueprint $table) {
                $table->id();
                $table->string('enabled_by_matricula', 50);
                $table->string('enabled_by_name', 150);
                $table->string('scope', 20)->default('global'); // global | operators
                $table->json('allowed_matriculas')->nullable();
                $table->date('min_allowed_date');
                $table->timestamp('expires_at');
                $table->timestamp('revoked_at')->nullable();
                $table->string('revoked_by_matricula', 50)->nullable();
                $table->text('reason');
                $table->timestamps();

                $table->index(['revoked_at', 'expires_at'], 'idx_pdc_active_window');
                $table->index('enabled_by_matricula', 'idx_pdc_enabled_by');
            });
        }

        if (! Schema::hasTable('meta_modification_logs')) {
            Schema::create('meta_modification_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('meta_id');
                $table->string('action_type', 30); // updated | deleted | backdated_created
                $table->string('ot', 50)->nullable();
                $table->string('proceso', 120)->nullable();
                $table->string('operator_matricula', 50);
                $table->string('modified_by_matricula', 50);
                $table->string('modified_by_name', 150);
                $table->unsignedBigInteger('contingency_id')->nullable();
                $table->string('reason_category', 60);
                $table->text('reason_detail');
                $table->json('old_values')->nullable();
                $table->json('new_values')->nullable();
                $table->string('source', 30)->default('supervisor_panel'); // supervisor_panel | operator_inline | operator_contingency
                $table->timestamps();

                $table->index('meta_id', 'idx_mml_meta_id');
                $table->index(['action_type', 'created_at'], 'idx_mml_action_date');
                $table->index('operator_matricula', 'idx_mml_operator');
                $table->index('ot', 'idx_mml_ot');
                $table->index('contingency_id', 'idx_mml_contingency');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('meta_modification_logs');
        Schema::dropIfExists('production_date_contingencies');
    }
};

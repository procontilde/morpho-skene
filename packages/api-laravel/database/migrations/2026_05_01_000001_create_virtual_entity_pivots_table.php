<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('virtual_entity_pivots', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->char('workspace_id', 36);
            $table->foreign('workspace_id')->references('id')->on('workspaces')->cascadeOnDelete();
            $table->string('entity_a_slug', 100);
            $table->string('record_a_id', 36);
            $table->string('entity_b_slug', 100);
            $table->string('record_b_id', 36);
            $table->json('pivot_data')->nullable();
            $table->timestamps();

            $table->unique(
                ['workspace_id', 'entity_a_slug', 'record_a_id', 'entity_b_slug', 'record_b_id'],
                'unique_pivot_pair'
            );
            $table->index(['workspace_id', 'entity_a_slug', 'record_a_id'], 'idx_pivot_a');
            $table->index(['workspace_id', 'entity_b_slug', 'record_b_id'], 'idx_pivot_b');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('virtual_entity_pivots');
    }
};

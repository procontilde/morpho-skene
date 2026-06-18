<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('virtual_data', function (Blueprint $table) {
            $table->index(['workspace_id', 'virtual_entity_id'], 'vd_workspace_entity_idx');
        });
    }

    public function down(): void
    {
        Schema::table('virtual_data', function (Blueprint $table) {
            $table->dropIndex('vd_workspace_entity_idx');
        });
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('virtual_data', function (Blueprint $table) {
            $table->foreignUuid('workspace_id')
                  ->nullable()
                  ->after('id')
                  ->constrained('workspaces')
                  ->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::table('virtual_data', function (Blueprint $table) {
            $table->dropForeign(['workspace_id']);
            $table->dropColumn('workspace_id');
        });
    }
};

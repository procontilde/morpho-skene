<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('virtual_data', function (Blueprint $table) {
            // User-facing record key. The UUID `id` stays the real primary key;
            // `clave` is what humans see (numeric "1001"+ by default, or a
            // syllabic code for authorised workspaces). Scoped per entity.
            $table->string('clave', 32)->nullable()->after('virtual_entity_id');
            $table->index(['virtual_entity_id', 'clave']);
        });

        // Backfill existing rows with sequential numeric keys (1001+) per entity,
        // ordered by creation, so no record is left without a visible key.
        $entityIds = DB::table('virtual_data')->distinct()->pluck('virtual_entity_id');
        foreach ($entityIds as $entityId) {
            $n = 1001;
            $rows = DB::table('virtual_data')
                ->where('virtual_entity_id', $entityId)
                ->orderBy('created_at')
                ->orderBy('id')
                ->pluck('id');
            foreach ($rows as $id) {
                DB::table('virtual_data')->where('id', $id)->update(['clave' => (string) $n]);
                $n++;
            }
        }
    }

    public function down(): void
    {
        Schema::table('virtual_data', function (Blueprint $table) {
            $table->dropIndex(['virtual_entity_id', 'clave']);
            $table->dropColumn('clave');
        });
    }
};

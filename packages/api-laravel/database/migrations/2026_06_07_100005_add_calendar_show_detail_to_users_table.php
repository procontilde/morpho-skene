<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // When false (default), the public ICS feed uses generic event titles
            // (entity name only) so no PHI travels in the unauthenticated URL.
            $table->boolean('calendar_show_detail')->default(false)->after('calendar_token');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('calendar_show_detail');
        });
    }
};

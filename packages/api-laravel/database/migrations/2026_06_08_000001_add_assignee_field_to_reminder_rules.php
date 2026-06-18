<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('reminder_rules', function (Blueprint $table) {
            // Field in virtual_data.content that identifies the assigned user
            // (matched against users.id or users.email). When set, reminders and
            // the calendar feed are scoped to that user (need-to-know / H6).
            // When null, the rule broadcasts to all workspace users (non-PHI).
            $table->string('assignee_field')->nullable()->after('title_field');
        });
    }

    public function down(): void
    {
        Schema::table('reminder_rules', function (Blueprint $table) {
            $table->dropColumn('assignee_field');
        });
    }
};

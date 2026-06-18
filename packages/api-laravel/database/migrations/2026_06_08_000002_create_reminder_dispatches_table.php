<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        // Dedup ledger for dispatched appointment reminders (M6). Replaces a
        // per-(user×record) `WHERE data LIKE …` scan over the JSON notifications
        // column with a single indexed lookup; the unique key also makes the
        // dispatch idempotent under concurrency.
        Schema::create('reminder_dispatches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->onDelete('cascade');
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            // "{rule_id}:{record_id}"
            $table->string('reminder_key');
            $table->timestamps();

            $table->unique(['user_id', 'reminder_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reminder_dispatches');
    }
};

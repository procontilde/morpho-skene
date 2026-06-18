<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        // One chat thread per lead (a virtual_data record). The thread is the
        // "activate or not" toggle: it exists (is_active) once an admin opens
        // chat on that lead, and only authorised users (chat_participants) may
        // read or post in it.
        Schema::create('chat_threads', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->onDelete('cascade');
            $table->foreignUuid('virtual_data_id')->constrained('virtual_data')->onDelete('cascade');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            // At most one thread per lead within a workspace.
            $table->unique(['workspace_id', 'virtual_data_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_threads');
    }
};

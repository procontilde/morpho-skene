<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Workspace-scoped password reset tokens (M3). Laravel's default
     * password_reset_tokens table is keyed by email alone, which collides in a
     * multitenant install where the same email may exist in several workspaces.
     */
    public function up(): void
    {
        Schema::create('password_resets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->onDelete('cascade');
            $table->string('email');
            // Hashed token — never store the plaintext sent to the user.
            $table->string('token');
            $table->timestamps();

            $table->index(['workspace_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('password_resets');
    }
};

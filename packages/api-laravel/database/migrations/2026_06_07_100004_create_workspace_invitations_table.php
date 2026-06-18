<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_invitations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->onDelete('cascade');

            $table->string('email');
            // Role the invited user receives on registration (user|admin)
            $table->string('role')->default('user');
            // Unguessable token the invitee presents at /register
            $table->string('token', 64)->unique();
            // users.id is an auto-increment bigint, not a uuid — must be foreignId
            // (foreignUuid here makes MySQL reject the FK as type-incompatible).
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();

            $table->timestamps();
            // One outstanding invite per email per workspace (re-invite via updateOrCreate)
            $table->unique(['workspace_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_invitations');
    }
};

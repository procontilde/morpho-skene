<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('reminder_rules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->onDelete('cascade');
            $table->foreignUuid('virtual_entity_id')->constrained('virtual_entities')->onDelete('cascade');

            // Field in virtual_data.content that holds the appointment date/datetime
            $table->string('date_field');
            // Optional field used as the human label in notification + calendar event
            $table->string('title_field')->nullable();
            // How long before the appointment to notify (minutes). 1440 = 24h
            $table->unsignedInteger('lead_minutes')->default(1440);
            $table->boolean('enabled')->default(true);

            $table->timestamps();
            $table->unique(['workspace_id', 'virtual_entity_id', 'date_field']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reminder_rules');
    }
};

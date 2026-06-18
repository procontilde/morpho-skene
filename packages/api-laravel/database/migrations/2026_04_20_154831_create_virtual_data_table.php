<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('virtual_data', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // Vinculamos el dato a la definición (ej: este dato es de la "tabla" Pacientes)
            $table->foreignUuid('virtual_entity_id')->constrained()->onDelete('cascade');

            // Los datos reales: { "dni": "12345678X", "nombre": "Antonio" }
            $table->json('content');

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('virtual_data');
    }
};

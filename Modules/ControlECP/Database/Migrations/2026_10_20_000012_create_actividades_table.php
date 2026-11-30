<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Crea la tabla de Actividades Pedagógicas de la Escuela Cultura de Paz.
     * Cada actividad pertenece a un Momento.
     */
    public function up(): void
    {
        Schema::create('actividades', function (Blueprint $table) {
            $table->id('id_actividades');
            $table->foreignId('id_momentos')
                  ->constrained('momentos', 'id_momentos')
                  ->onDelete('cascade');
            $table->string('numero', 10)->default('01')
                  ->comment('Número de orden dentro del momento (01, 02, ...)');
            $table->string('nombre', 200);
            $table->text('objetivo')->nullable();
            $table->enum('estado', ['Activo', 'Inactivo'])->default('Activo');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('actividades');
    }
};

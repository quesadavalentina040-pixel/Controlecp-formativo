<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Calificaciones (estrellas + comentario) por actividad y aprendiz (HU18).
     */
    public function up(): void
    {
        Schema::create('calificaciones', function (Blueprint $table) {
            $table->id('id_calificaciones');
            $table->foreignId('id_actividades')
                  ->constrained('actividades', 'id_actividades')
                  ->onDelete('cascade');
            $table->foreignId('id_courses')
                  ->constrained('courses')
                  ->onDelete('cascade');
            $table->foreignId('id_users')
                  ->constrained('users')
                  ->onDelete('cascade')
                  ->comment('Aprendiz que calificó');
            $table->unsignedTinyInteger('estrellas')
                  ->default(5)
                  ->comment('Calificación de 1 a 5 estrellas');
            $table->text('comentario')->nullable();
            $table->timestamps();

            $table->unique(['id_actividades', 'id_courses', 'id_users'],
                           'uq_calificacion_actividad_ficha_aprendiz');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calificaciones');
    }
};

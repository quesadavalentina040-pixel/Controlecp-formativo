<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Migración de creación y actualización del esquema de encuestas.
return new class extends Migration
{
    /**
     * Run the migrations.
     * Crea y actualiza las tablas del módulo Repositorio > Encuestas (HU-009).
     */
    // up(): Crea o actualiza el esquema definido por esta migración.
    public function up(): void
    {
        // 1. Tabla preguntas_encuesta
        if (!Schema::hasTable('preguntas_encuesta')) {
            // Define preguntas, tipo de respuesta y posición en la encuesta.
            // Define las columnas y restricciones de preguntas_encuesta.
            Schema::create('preguntas_encuesta', function (Blueprint $table) {
                $table->id('id_preguntas_encuesta');
                $table->unsignedBigInteger('id_encuestas_control');
                $table->text('texto');
                $table->enum('tipo', ['opcion_multiple', 'escala', 'texto']);
                $table->integer('orden')->default(0);
                $table->timestamps();
            });
        }

        // 2. Tabla opciones_pregunta
        if (!Schema::hasTable('opciones_pregunta')) {
            // Guarda las opciones de respuesta y su orden para cada pregunta.
            // Define las columnas y restricciones de opciones_pregunta.
            Schema::create('opciones_pregunta', function (Blueprint $table) {
                $table->id('id_opciones_pregunta');
                $table->foreignId('id_preguntas_encuesta')->nullable()->constrained('preguntas_encuesta', 'id_preguntas_encuesta')->onDelete('cascade');
                $table->string('texto');
                $table->integer('orden')->default(0);
                $table->timestamps();
            });
        }

        // 3. Tabla respuestas_encuesta
        if (!Schema::hasTable('respuestas_encuesta')) {
            // Registra respuestas y sus contextos; los índices apoyan búsquedas por actividad, programación y usuario.
            // Define las columnas y restricciones de respuestas_encuesta.
            Schema::create('respuestas_encuesta', function (Blueprint $table) {
                $table->id('id_respuestas_encuesta');
                $table->unsignedBigInteger('id_encuestas_control');
                $table->foreignId('id_preguntas_encuesta')->constrained('preguntas_encuesta', 'id_preguntas_encuesta')->onDelete('cascade');
                $table->unsignedBigInteger('id_actividades')->nullable();
                $table->unsignedBigInteger('id_programacion')->nullable();
                $table->unsignedBigInteger('id_users')->nullable();
                $table->text('respuesta');
                $table->timestamps();

                $table->index('id_actividades');
                $table->index('id_programacion');
                $table->index('id_users');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    // down(): Revierte los cambios de esquema aplicados por esta migración.
    public function down(): void
    {
        Schema::dropIfExists('respuestas_encuesta');
        Schema::dropIfExists('opciones_pregunta');
        Schema::dropIfExists('preguntas_encuesta');
    }
};

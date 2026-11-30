<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asistencias_control', function (Blueprint $table) {
            $table->id('id_asistencias_control');
            $table->foreignId('id_cronograma')->constrained('cronograma', 'id_cronograma')->cascadeOnDelete();
            $table->foreignId('id_users_registrado_por')->constrained('users')->restrictOnDelete();
            $table->enum('estado', ['Registrada', 'Anulada'])->default('Registrada');
            $table->text('motivo_anulacion')->nullable();
            $table->timestamp('registrada_en')->useCurrent();
            $table->timestamps();
            $table->unique('id_cronograma');
            $table->index(['estado', 'registrada_en']);
        });

        Schema::create('asistencia_detalles', function (Blueprint $table) {
            $table->id('id_asistencia_detalles');
            $table->foreignId('id_asistencias_control')->constrained('asistencias_control', 'id_asistencias_control')->cascadeOnDelete();
            $table->foreignId('id_apprentices')->constrained('apprentices')->cascadeOnDelete();
            $table->boolean('presente')->default(true);
            $table->text('observacion')->nullable();
            $table->timestamps();
            $table->unique(['id_asistencias_control', 'id_apprentices']);
        });

        Schema::create('asistencia_historial', function (Blueprint $table) {
            $table->id('id_asistencia_historial');
            $table->foreignId('id_asistencias_control')->constrained('asistencias_control', 'id_asistencias_control')->cascadeOnDelete();
            $table->foreignId('id_users')->constrained('users')->restrictOnDelete();
            $table->enum('accion', ['Registrada', 'Editada', 'Anulada']);
            $table->text('motivo')->nullable();
            $table->json('datos')->nullable();
            $table->timestamps();
            $table->index(['id_asistencias_control', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asistencia_historial');
        Schema::dropIfExists('asistencia_detalles');
        Schema::dropIfExists('asistencias_control');
    }
};

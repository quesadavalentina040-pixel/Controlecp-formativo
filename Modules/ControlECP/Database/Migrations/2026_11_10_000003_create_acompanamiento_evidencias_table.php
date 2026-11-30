<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('acompanamiento_evidencias', function (Blueprint $table) {
            $table->id('id_acompanamiento_evidencias');
            $table->foreignId('id_acompanamiento_sesiones')->constrained('acompanamiento_sesiones', 'id_acompanamiento_sesiones')->cascadeOnDelete();
            $table->foreignId('id_courses')->constrained('courses')->cascadeOnDelete();
            $table->foreignId('id_users')->constrained('users')->cascadeOnDelete();
            $table->enum('tipo', ['foto', 'video']);
            $table->string('archivo', 500)->nullable();
            $table->string('enlace', 500)->nullable();
            $table->text('descripcion')->nullable();
            $table->timestamp('fecha_registro')->useCurrent();
            $table->timestamps();
            $table->index(['id_users', 'fecha_registro'], 'ecp_acomp_evidencia_usuario_fecha_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('acompanamiento_evidencias');
    }
};

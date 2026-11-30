<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('acompanamientos', function (Blueprint $table) {
            $table->id('id_acompanamientos');
            $table->foreignId('id_users_instructor')->constrained('users')->cascadeOnDelete();
            $table->foreignId('id_users_aprendiz')->constrained('users')->cascadeOnDelete();
            $table->string('categoria', 100);
            $table->text('motivo');
            $table->date('fecha_inicio');
            $table->unsignedSmallInteger('intervalo_dias');
            $table->unsignedSmallInteger('sesiones_planeadas');
            $table->string('estado', 20)->default('Activo');
            $table->text('resumen_final')->nullable();
            $table->boolean('objetivo_cumplido')->nullable();
            $table->timestamp('cerrado_en')->nullable();
            $table->timestamps();
            $table->index(['id_users_instructor', 'estado', 'id_users_aprendiz'], 'ecp_acomp_instructor_estado_aprendiz_idx');
        });

        Schema::create('acompanamiento_sesiones', function (Blueprint $table) {
            $table->id('id_acompanamiento_sesiones');
            $table->foreignId('id_acompanamientos')->constrained('acompanamientos', 'id_acompanamientos')->cascadeOnDelete();
            $table->unsignedInteger('numero');
            $table->date('fecha');
            $table->time('hora_inicio');
            $table->time('hora_fin');
            $table->string('estado', 20)->default('Programada');
            $table->text('observaciones')->nullable();
            $table->text('avances')->nullable();
            $table->text('compromisos')->nullable();
            $table->text('motivo')->nullable();
            $table->timestamp('registrada_en')->nullable();
            $table->timestamp('aviso_un_dia_enviado_en')->nullable();
            $table->timestamp('aviso_sin_registro_enviado_en')->nullable();
            $table->timestamps();
            $table->unique(['id_acompanamientos', 'numero'], 'ecp_acomp_sesion_numero_unique');
            $table->index(['fecha', 'hora_inicio', 'hora_fin', 'estado'], 'ecp_acomp_sesion_agenda_idx');
        });

        Schema::create('acompanamiento_historial', function (Blueprint $table) {
            $table->id('id_acompanamiento_historial');
            $table->foreignId('id_acompanamientos')->constrained('acompanamientos', 'id_acompanamientos')->cascadeOnDelete();
            $table->foreignId('id_acompanamiento_sesiones')->nullable()->constrained('acompanamiento_sesiones', 'id_acompanamiento_sesiones')->nullOnDelete();
            $table->foreignId('id_users')->constrained('users')->restrictOnDelete();
            $table->string('accion', 40);
            $table->text('motivo')->nullable();
            $table->json('datos')->nullable();
            $table->timestamps();
            $table->index(['id_acompanamientos', 'created_at'], 'ecp_acomp_historial_fecha_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('acompanamiento_historial');
        Schema::dropIfExists('acompanamiento_sesiones');
        Schema::dropIfExists('acompanamientos');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Agrega campos de componentes (asistencia, encuesta, evidencia) y estado extendido
     * a la tabla actividades para soportar las HU1–HU14.
     */
    public function up(): void
    {
        Schema::table('actividades', function (Blueprint $table) {
            // Estado extendido: Activo / Inactivo / Finalizado
            $table->enum('estado', ['Activo', 'Inactivo', 'Finalizado'])
                  ->default('Activo')
                  ->change();

            // Componente Asistencia (HU6)
            $table->boolean('tiene_asistencia')->default(true)->after('estado')
                  ->comment('Indica si la actividad lleva registro de asistencia');

            // Componente Evidencia (HU9)
            $table->boolean('tiene_evidencia')->default(true)->after('tiene_asistencia')
                  ->comment('Indica si la actividad acepta registro de evidencias');
        });
    }

    public function down(): void
    {
        Schema::table('actividades', function (Blueprint $table) {
            $table->dropColumn(['tiene_asistencia', 'tiene_evidencia']);
            $table->enum('estado', ['Activo', 'Inactivo'])->default('Activo')->change();
        });
    }
};

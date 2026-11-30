<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabla principal de PQRS para Control ECP (normalizada y prefijada como pqrs).
     */
    public function up(): void
    {
        Schema::table('pqrs_control', function (Blueprint $table) {
            if (!Schema::hasColumn('pqrs_control', 'id_usuario_aprendiz')) {
                $table->unsignedBigInteger('id_usuario_aprendiz')->nullable();
            }
            if (!Schema::hasColumn('pqrs_control', 'id_tipo_pqrs')) {
                $table->unsignedBigInteger('id_tipo_pqrs')->nullable();
            }
            if (!Schema::hasColumn('pqrs_control', 'id_usuario_instructor_destino')) {
                $table->unsignedBigInteger('id_usuario_instructor_destino')->nullable();
            }
            if (!Schema::hasColumn('pqrs_control', 'descripcion')) {
                $table->text('descripcion')->nullable();
            }
            if (!Schema::hasColumn('pqrs_control', 'fecha_radicacion')) {
                $table->dateTime('fecha_radicacion')->nullable();
            }
        });

        if (Schema::hasColumn('pqrs_control', 'mensaje')) {
            DB::table('pqrs_control')
                ->whereNull('descripcion')
                ->update(['descripcion' => DB::raw('mensaje')]);
        }

        if (Schema::hasColumn('pqrs_control', 'created_at')) {
            DB::table('pqrs_control')
                ->whereNull('fecha_radicacion')
                ->update(['fecha_radicacion' => DB::raw('created_at')]);
        }

        foreach (['Petición', 'Queja', 'Reclamo', 'Sugerencia', 'Felicitación'] as $nombreTipo) {
            DB::table('tipos_pqrs')->updateOrInsert(
                ['nombre' => $nombreTipo],
                ['created_at' => now(), 'updated_at' => now()]
            );

            $idTipo = DB::table('tipos_pqrs')
                ->where('nombre', $nombreTipo)
                ->value('id_tipo_pqrs');

            if (Schema::hasColumn('pqrs_control', 'tipo')) {
                DB::table('pqrs_control')
                    ->where('tipo', $nombreTipo)
                    ->whereNull('id_tipo_pqrs')
                    ->update(['id_tipo_pqrs' => $idTipo]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('pqrs_control', function (Blueprint $table) {
            foreach ([
                'fecha_radicacion',
                'descripcion',
                'id_usuario_instructor_destino',
                'id_tipo_pqrs',
                'id_usuario_aprendiz',
            ] as $column) {
                if (Schema::hasColumn('pqrs_control', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};

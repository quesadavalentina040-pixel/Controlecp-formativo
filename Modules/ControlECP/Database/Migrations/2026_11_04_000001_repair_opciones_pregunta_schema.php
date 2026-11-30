<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('opciones_pregunta')
            || !Schema::hasTable('preguntas')
            || !Schema::hasTable('preguntas_encuesta')) {
            throw new RuntimeException('Las tablas de preguntas y opciones deben existir antes de reparar su esquema.');
        }

        if (!Schema::hasColumn('opciones_pregunta', 'id_pregunta')) {
            Schema::table('opciones_pregunta', function (Blueprint $table) {
                $table->unsignedBigInteger('id_pregunta')->nullable();
            });
        }

        if (!Schema::hasColumn('opciones_pregunta', 'id_preguntas_encuesta')) {
            Schema::table('opciones_pregunta', function (Blueprint $table) {
                $table->unsignedBigInteger('id_preguntas_encuesta')->nullable();
            });
        }

        if (Schema::hasColumn('opciones_pregunta', 'pregunta_id')) {
            $legacyForeignKey = DB::selectOne(
                'SELECT CONSTRAINT_NAME, REFERENCED_TABLE_NAME
                 FROM information_schema.KEY_COLUMN_USAGE
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = ?
                   AND COLUMN_NAME = ?
                   AND REFERENCED_TABLE_NAME IS NOT NULL',
                ['opciones_pregunta', 'pregunta_id']
            );

            $targetColumn = match ($legacyForeignKey?->REFERENCED_TABLE_NAME) {
                'preguntas_encuesta' => 'id_preguntas_encuesta',
                'preguntas' => 'id_pregunta',
                default => null,
            };

            if (!$targetColumn && DB::table('opciones_pregunta')->whereNotNull('pregunta_id')->exists()) {
                throw new RuntimeException('No se puede eliminar pregunta_id: hay referencias sin una tabla de destino conocida.');
            }

            if ($targetColumn) {
                DB::table('opciones_pregunta')
                    ->whereNull($targetColumn)
                    ->whereNotNull('pregunta_id')
                    ->update([$targetColumn => DB::raw('pregunta_id')]);

                if (DB::table('opciones_pregunta')->whereNotNull('pregunta_id')->whereNull($targetColumn)->exists()) {
                    throw new RuntimeException('No se puede eliminar pregunta_id: no todas sus referencias pudieron migrarse.');
                }
            }

            if ($legacyForeignKey) {
                Schema::table('opciones_pregunta', function (Blueprint $table) use ($legacyForeignKey) {
                    $table->dropForeign($legacyForeignKey->CONSTRAINT_NAME);
                });
            }

            Schema::table('opciones_pregunta', function (Blueprint $table) {
                $table->dropColumn('pregunta_id');
            });
        }

        $preguntaForeignKey = DB::selectOne(
            'SELECT CONSTRAINT_NAME
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = ?
               AND COLUMN_NAME = ?
               AND REFERENCED_TABLE_NAME = ?',
            ['opciones_pregunta', 'id_pregunta', 'preguntas']
        );

        if (!$preguntaForeignKey) {
            Schema::table('opciones_pregunta', function (Blueprint $table) {
                $table->foreign('id_pregunta', 'fk_opciones_pregunta_id_pregunta')
                    ->references('id_pregunta')
                    ->on('preguntas')
                    ->cascadeOnDelete();
            });
        }

        $encuestaForeignKey = DB::selectOne(
            'SELECT CONSTRAINT_NAME
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = ?
               AND COLUMN_NAME = ?
               AND REFERENCED_TABLE_NAME = ?',
            ['opciones_pregunta', 'id_preguntas_encuesta', 'preguntas_encuesta']
        );

        if (!$encuestaForeignKey) {
            Schema::table('opciones_pregunta', function (Blueprint $table) {
                $table->foreign('id_preguntas_encuesta', 'fk_opciones_pregunta_id_preguntas_encuesta')
                    ->references('id_preguntas_encuesta')
                    ->on('preguntas_encuesta')
                    ->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('opciones_pregunta')) {
            return;
        }

        $foreignKey = DB::selectOne(
            'SELECT CONSTRAINT_NAME
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = ?
               AND COLUMN_NAME = ?
               AND REFERENCED_TABLE_NAME = ?',
            ['opciones_pregunta', 'id_pregunta', 'preguntas']
        );

        if (Schema::hasColumn('opciones_pregunta', 'id_pregunta')
            && DB::table('opciones_pregunta')->whereNotNull('id_pregunta')->exists()) {
            throw new RuntimeException('No se puede revertir el esquema: existen opciones vinculadas a preguntas.');
        }

        if ($foreignKey) {
            Schema::table('opciones_pregunta', function (Blueprint $table) use ($foreignKey) {
                $table->dropForeign($foreignKey->CONSTRAINT_NAME);
            });
        }

        if (Schema::hasColumn('opciones_pregunta', 'id_pregunta')) {
            Schema::table('opciones_pregunta', function (Blueprint $table) {
                $table->dropColumn('id_pregunta');
            });
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('actividades')) {
            return;
        }

        $legacyColumns = ['id_encuestas_control', 'encuesta_id'];
        $existingColumns = array_values(array_filter(
            $legacyColumns,
            fn (string $column): bool => Schema::hasColumn('actividades', $column)
        ));

        if (!$existingColumns) {
            return;
        }

        if (!Schema::hasColumn('actividades', 'id_encuesta') || !Schema::hasTable('encuestas')) {
            throw new RuntimeException(
                'No se pueden retirar las columnas antiguas de encuesta de actividades sin id_encuesta y encuestas.'
            );
        }

        foreach ($existingColumns as $column) {
            $invalidReferences = DB::table('actividades as a')
                ->leftJoin('encuestas as e', 'e.id_encuesta', '=', "a.{$column}")
                ->whereNotNull("a.{$column}")
                ->where("a.{$column}", '>', 0)
                ->whereNull('e.id_encuesta')
                ->count();

            if ($invalidReferences > 0) {
                throw new RuntimeException(
                    "No se puede retirar actividades.{$column}: hay {$invalidReferences} valores sin encuesta relacionada."
                );
            }

            $conflicts = DB::table('actividades')
                ->whereNotNull($column)
                ->where($column, '>', 0)
                ->whereNotNull('id_encuesta')
                ->where('id_encuesta', '>', 0)
                ->whereColumn('id_encuesta', '!=', $column)
                ->count();

            if ($conflicts > 0) {
                throw new RuntimeException(
                    "No se puede retirar actividades.{$column}: hay {$conflicts} registros con encuestas distintas."
                );
            }

            DB::statement(
                "UPDATE actividades AS a
                 INNER JOIN encuestas AS e ON e.id_encuesta = a.{$column}
                 SET a.id_encuesta = a.{$column}
                 WHERE a.{$column} > 0 AND (a.id_encuesta IS NULL OR a.id_encuesta = 0)"
            );
        }

        Schema::table('actividades', function (Blueprint $table) use ($existingColumns): void {
            $table->dropColumn($existingColumns);
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('actividades')) {
            return;
        }

        $missingColumns = array_values(array_filter(
            ['id_encuestas_control', 'encuesta_id'],
            fn (string $column): bool => !Schema::hasColumn('actividades', $column)
        ));

        if ($missingColumns) {
            Schema::table('actividades', function (Blueprint $table) use ($missingColumns): void {
                foreach ($missingColumns as $column) {
                    $table->unsignedBigInteger($column)->nullable();
                }
            });
        }

        if (Schema::hasColumn('actividades', 'id_encuesta')) {
            foreach (['id_encuestas_control', 'encuesta_id'] as $column) {
                if (Schema::hasColumn('actividades', $column)) {
                    DB::statement(
                        "UPDATE actividades SET {$column} = id_encuesta WHERE id_encuesta IS NOT NULL"
                    );
                }
            }
        }
    }
};

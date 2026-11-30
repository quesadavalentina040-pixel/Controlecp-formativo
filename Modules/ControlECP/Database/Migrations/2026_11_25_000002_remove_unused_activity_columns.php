<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COLUMNS = ['descripcion', 'duracion', 'duracion_min', 'metodologia'];

    public function up(): void
    {
        if (!Schema::hasTable('actividades')) {
            return;
        }

        $columns = array_values(array_filter(
            self::COLUMNS,
            fn (string $column): bool => Schema::hasColumn('actividades', $column)
        ));

        if ($columns) {
            Schema::table('actividades', function (Blueprint $table) use ($columns): void {
                $table->dropColumn($columns);
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('actividades')) {
            return;
        }

        $missingColumns = array_values(array_filter(
            self::COLUMNS,
            fn (string $column): bool => !Schema::hasColumn('actividades', $column)
        ));

        if (!$missingColumns) {
            return;
        }

        Schema::table('actividades', function (Blueprint $table) use ($missingColumns): void {
            if (in_array('descripcion', $missingColumns, true)) {
                $table->text('descripcion')->nullable();
            }
            if (in_array('duracion', $missingColumns, true)) {
                $table->string('duracion', 30)->default('2 Horas');
            }
            if (in_array('duracion_min', $missingColumns, true)) {
                $table->unsignedSmallInteger('duracion_min')->default(120);
            }
            if (in_array('metodologia', $missingColumns, true)) {
                $table->text('metodologia')->nullable();
            }
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('encuestas', 'updated_at')) {
            Schema::table('encuestas', function (Blueprint $table): void {
                $table->timestamp('updated_at')->nullable();
            });
        }

        DB::table('encuestas')
            ->whereNull('updated_at')
            ->update(['updated_at' => DB::raw('fecha_creacion')]);

        foreach (['preguntas_encuesta', 'respuestas_encuesta'] as $tableName) {
            if (!Schema::hasTable($tableName)) {
                continue;
            }

            foreach (Schema::getForeignKeys($tableName) as $foreignKey) {
                if ($foreignKey['foreign_table'] === 'encuestas_control') {
                    Schema::table($tableName, function (Blueprint $table) use ($foreignKey): void {
                        $table->dropForeign($foreignKey['name']);
                    });
                }
            }
        }

        Schema::dropIfExists('encuestas_control');
    }

    public function down(): void
    {
        if (!Schema::hasTable('encuestas_control')) {
            Schema::create('encuestas_control', function (Blueprint $table): void {
                $table->id('id_encuestas_control');
                $table->string('nombre', 255);
                $table->text('descripcion')->nullable();
                $table->enum('estado', ['Borrador', 'Activa', 'Inactiva'])->default('Borrador');
                $table->softDeletes();
                $table->timestamps();
            });
        }

        foreach ([
            'preguntas_encuesta' => 'preguntas_encuesta_encuesta_id_foreign',
            'respuestas_encuesta' => 'respuestas_encuesta_encuesta_id_foreign',
        ] as $tableName => $foreignKeyName) {
            if (!Schema::hasTable($tableName) || !Schema::hasColumn($tableName, 'id_encuestas_control')) {
                continue;
            }

            $hasForeignKey = collect(Schema::getForeignKeys($tableName))
                ->contains(fn (array $foreignKey): bool => $foreignKey['foreign_table'] === 'encuestas_control');

            if (!$hasForeignKey) {
                Schema::table($tableName, function (Blueprint $table) use ($foreignKeyName): void {
                    $table->foreign('id_encuestas_control', $foreignKeyName)
                        ->references('id_encuestas_control')
                        ->on('encuestas_control')
                        ->cascadeOnDelete();
                });
            }
        }

        if (Schema::hasColumn('encuestas', 'updated_at')) {
            Schema::table('encuestas', function (Blueprint $table): void {
                $table->dropColumn('updated_at');
            });
        }
    }
};

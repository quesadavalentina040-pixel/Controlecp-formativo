<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('disponibilidades_cronograma', 'anio')
            && Schema::hasColumn('disponibilidades_cronograma', 'trimestre')) {
            Schema::table('disponibilidades_cronograma', function (Blueprint $table) {
                $table->index(
                    ['id_usuario', 'dia_semana', 'vigente', 'habilitada'],
                    'dispon_cronograma_consulta_idx'
                );
                $table->dropIndex('dispon_cronograma_busqueda_idx');
                $table->dropColumn(['anio', 'trimestre']);
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasColumn('disponibilidades_cronograma', 'anio')
            && !Schema::hasColumn('disponibilidades_cronograma', 'trimestre')) {
            Schema::table('disponibilidades_cronograma', function (Blueprint $table) {
                $table->unsignedSmallInteger('anio')->after('id_usuario');
                $table->unsignedTinyInteger('trimestre')->after('anio');
                $table->index(
                    ['id_usuario', 'anio', 'trimestre', 'dia_semana', 'vigente', 'habilitada'],
                    'dispon_cronograma_busqueda_idx'
                );
                $table->dropIndex('dispon_cronograma_consulta_idx');
            });
        }
    }
};

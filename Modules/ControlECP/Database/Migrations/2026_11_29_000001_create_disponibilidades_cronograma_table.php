<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('disponibilidades_cronograma', function (Blueprint $table) {
            $table->id('id_disponibilidad_cronograma');
            $table->unsignedBigInteger('id_usuario');
            $table->unsignedTinyInteger('dia_semana');
            $table->time('hora_inicio');
            $table->time('hora_fin');
            $table->boolean('habilitada')->default(true);
            $table->boolean('vigente')->default(true);
            $table->dateTime('fecha_registro');

            $table->foreign('id_usuario')->references('id')->on('users')->onDelete('cascade');
            $table->index(['id_usuario', 'dia_semana', 'vigente', 'habilitada'], 'dispon_cronograma_consulta_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('disponibilidades_cronograma');
    }
};

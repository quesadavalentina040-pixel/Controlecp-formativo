<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calificaciones_asesoria', function (Blueprint $table) {
            $table->id('id_calificaciones_asesoria');
            $table->foreignId('id_asesoria')
                ->unique()
                ->constrained('asesorias', 'id_asesoria')
                ->cascadeOnDelete();
            $table->foreignId('id_users')
                ->constrained('users')
                ->cascadeOnDelete();
            $table->unsignedTinyInteger('estrellas');
            $table->text('comentario')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calificaciones_asesoria');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('acompanamiento_categorias', function (Blueprint $table) {
            $table->id('id_acompanamiento_categorias');
            $table->foreignId('id_users_instructor')->constrained('users')->cascadeOnDelete();
            $table->string('nombre', 100);
            $table->timestamps();
            $table->unique(['id_users_instructor', 'nombre'], 'ecp_acomp_categoria_instructor_nombre_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('acompanamiento_categorias');
    }
};

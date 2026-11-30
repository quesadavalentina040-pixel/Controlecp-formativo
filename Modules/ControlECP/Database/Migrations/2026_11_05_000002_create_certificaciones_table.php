<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('certificaciones', function (Blueprint $table) {
            $table->id('id_certificaciones');
            $table->foreignId('id_courses')->constrained('courses')->cascadeOnDelete();
            $table->foreignId('id_momentos')->constrained('momentos', 'id_momentos')->cascadeOnDelete();
            $table->foreignId('id_users_responsable')->constrained('users')->restrictOnDelete();
            $table->timestamp('fecha_certificacion');
            $table->enum('estado', ['Certificada'])->default('Certificada');
            $table->timestamps();
            $table->unique(['id_courses', 'id_momentos']);
            $table->index(['estado', 'fecha_certificacion']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('certificaciones');
    }
};

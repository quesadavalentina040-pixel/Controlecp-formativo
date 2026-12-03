<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('acompanamiento_recursos', function (Blueprint $table) {
            $table->id('id_acompanamiento_recurso');
            $table->foreignId('id_acompanamientos')
                ->constrained('acompanamientos', 'id_acompanamientos')
                ->cascadeOnDelete();
            $table->foreignId('id_inventario')
                ->constrained('inventario', 'id_inventario')
                ->cascadeOnDelete();
            $table->unsignedInteger('cantidad')->default(1);
            $table->timestamps();
            $table->unique(['id_acompanamientos', 'id_inventario'], 'ecp_acomp_recurso_unique');
        });

        Schema::table('movimientos_inventario', function (Blueprint $table) {
            $table->foreignId('id_acompanamientos')
                ->nullable()
                ->constrained('acompanamientos', 'id_acompanamientos')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('movimientos_inventario', function (Blueprint $table) {
            $table->dropForeign(['id_acompanamientos']);
            $table->dropColumn('id_acompanamientos');
        });

        Schema::dropIfExists('acompanamiento_recursos');
    }
};

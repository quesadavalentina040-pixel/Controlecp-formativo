<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('inventario', 'detalle_baja')) {
            Schema::table('inventario', function (Blueprint $table) {
                $table->text('detalle_baja')->nullable()->after('motivo_baja');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('inventario', 'detalle_baja')) {
            Schema::table('inventario', function (Blueprint $table) {
                $table->dropColumn('detalle_baja');
            });
        }
    }
};

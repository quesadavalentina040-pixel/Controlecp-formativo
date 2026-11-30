<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('actividades') && Schema::hasColumn('actividades', 'deleted_at')) {
            Schema::table('actividades', function (Blueprint $table): void {
                $table->dropSoftDeletes();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('actividades') && !Schema::hasColumn('actividades', 'deleted_at')) {
            Schema::table('actividades', function (Blueprint $table): void {
                $table->softDeletes();
            });
        }
    }
};

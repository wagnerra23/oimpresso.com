<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** De qual empresa é cada trabalho da fila, para as empresas se revezarem (UC-SITU-04). 0 = sem empresa. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('jobs') || Schema::hasColumn('jobs', 'business_id')) {
            return;
        }
        Schema::table('jobs', function (Blueprint $t) {
            $t->unsignedInteger('business_id')->default(0);
            $t->index(['queue', 'business_id', 'id'], 'jobs_fila_empresa_index');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('jobs') && Schema::hasColumn('jobs', 'business_id')) {
            Schema::table('jobs', function (Blueprint $t) {
                $t->dropIndex('jobs_fila_empresa_index');
                $t->dropColumn('business_id');
            });
        }
    }
};

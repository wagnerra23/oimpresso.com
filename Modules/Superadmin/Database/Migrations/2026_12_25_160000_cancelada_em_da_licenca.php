<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * O dia em que a licença foi cancelada. Com ele, a empresa usa até o fim do período já pago. Nasce nulo em todas as
 * linhas de hoje: quem já estava cancelada continua como está.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('subscriptions') && ! Schema::hasColumn('subscriptions', 'cancelada_em')) {
            Schema::table('subscriptions', fn (Blueprint $t) => $t->date('cancelada_em')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('subscriptions') && Schema::hasColumn('subscriptions', 'cancelada_em')) {
            Schema::table('subscriptions', fn (Blueprint $t) => $t->dropColumn('cancelada_em'));
        }
    }
};

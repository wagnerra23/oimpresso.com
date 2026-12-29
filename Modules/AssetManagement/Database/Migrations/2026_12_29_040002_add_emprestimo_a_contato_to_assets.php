<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Empréstimo de bem a quem não é usuário do sistema (US-ASSET-013). `receiver` continua sendo o usuário; o
 * contato entra em `receiver_contact_id`. A manutenção ganha a quantidade: sem ela, não mexe no saldo livre,
 * como sempre foi, e por isso nada do que já existe muda.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('asset_transactions') && ! Schema::hasColumn('asset_transactions', 'receiver_contact_id')) {
            Schema::table('asset_transactions', function (Blueprint $t) {
                $t->unsignedInteger('receiver_contact_id')->nullable()->after('receiver')->comment('contato que levou emprestado, quando não é usuário');
                $t->foreign('receiver_contact_id', 'asset_tx_receiver_contact_fk')->references('id')->on('contacts');
            });
        }
        if (Schema::hasTable('asset_maintenances') && ! Schema::hasColumn('asset_maintenances', 'quantidade')) {
            Schema::table('asset_maintenances', function (Blueprint $t) {
                $t->decimal('quantidade', 22, 4)->nullable()->comment('unidades paradas no conserto; vazio não altera o saldo livre');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('asset_transactions', 'receiver_contact_id')) {
            Schema::table('asset_transactions', function (Blueprint $t) {
                $t->dropForeign('asset_tx_receiver_contact_fk');
                $t->dropColumn('receiver_contact_id');
            });
        }
        if (Schema::hasColumn('asset_maintenances', 'quantidade')) {
            Schema::table('asset_maintenances', fn (Blueprint $t) => $t->dropColumn('quantidade'));
        }
    }
};

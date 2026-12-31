<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * R-NFE-053 · lojas de CNPJs de raízes diferentes na mesma empresa, cada uma com o próprio certificado (pedido [W] 2026-12-31).
 *
 * - `nfe_certificados_lojas`: o certificado da loja emissora. Fica fora de `nfe_certificados` porque quem lê aquela tabela quer o da empresa.
 * - `nfe_locais_emissores.ambiente`: produção ou homologação da loja; nulo = o da empresa.
 * - `nfe_dfe_nsu_lojas`: até onde a loja já buscou as notas recebidas; a SEFAZ conta por CNPJ.
 *
 * Só acrescenta (ADR 0093 G8): nenhuma linha existente muda.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('nfe_certificados_lojas')) {
            Schema::create('nfe_certificados_lojas', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('location_id');
                $t->uuid('uuid')->unique();
                $t->string('cnpj_titular', 14);
                $t->date('valido_ate');
                $t->text('encrypted_password');
                $t->boolean('ativo')->default(true);
                $t->timestamps();
                $t->softDeletes();
                $t->index(['business_id', 'location_id', 'ativo'], 'nfe_certificados_lojas_biz_loc_idx');
                $t->foreign('business_id', 'nfe_certificados_lojas_business_fk')->references('id')->on('business')->cascadeOnDelete();
                $t->foreign('location_id', 'nfe_certificados_lojas_location_fk')->references('id')->on('business_locations')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('nfe_dfe_nsu_lojas')) {
            Schema::create('nfe_dfe_nsu_lojas', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('location_id');
                $t->unsignedBigInteger('last_nsu')->default(0)->comment('Cursor da SEFAZ para o CNPJ da loja. Não volta.');
                $t->timestamp('ultimo_check_em')->nullable();
                $t->timestamp('proxima_consulta_em')->nullable();
                $t->unsignedBigInteger('total_xmls_processados')->default(0);
                $t->unsignedSmallInteger('ultimo_lote_count')->default(0);
                $t->timestamps();
                $t->unique(['business_id', 'location_id'], 'nfe_dfe_nsu_lojas_biz_loc_unique');
                $t->foreign('business_id', 'nfe_dfe_nsu_lojas_business_fk')->references('id')->on('business')->cascadeOnDelete();
                $t->foreign('location_id', 'nfe_dfe_nsu_lojas_location_fk')->references('id')->on('business_locations')->cascadeOnDelete();
            });
        }

        if (Schema::hasTable('nfe_locais_emissores') && ! Schema::hasColumn('nfe_locais_emissores', 'ambiente')) {
            Schema::table('nfe_locais_emissores', function (Blueprint $t) {
                $t->unsignedTinyInteger('ambiente')->nullable()->after('crt')->comment('1 produção, 2 homologação; nulo = o da empresa');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('nfe_locais_emissores') && Schema::hasColumn('nfe_locais_emissores', 'ambiente')) {
            Schema::table('nfe_locais_emissores', fn (Blueprint $t) => $t->dropColumn('ambiente'));
        }
        Schema::dropIfExists('nfe_dfe_nsu_lojas');
        Schema::dropIfExists('nfe_certificados_lojas');
    }
};

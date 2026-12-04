<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paciente comum da plataforma de saúde, no NucleoPaciente (ADR 0466, lote N2 · ADR 0485 D6).
 *
 * Pessoa é o `contact`; paciente é o perfil clínico único dela na empresa. Um contato tem no máximo
 * um paciente por empresa (`np_pacientes_biz_contato_uq`). "Excluir" é `blocked_at`
 * (Lei 13.787/2018): sem DELETE.
 *
 * Esta migration só cria a tabela. A cópia dos pacientes que já existem em `fisio_patients`, com o
 * MESMO id (ADR 0466 item 3), é do Fisio, que é dono da origem e escreve aqui pelo Model do núcleo:
 * `Modules/Fisio/Database/Migrations/2026_12_04_000002_copia_pacientes_para_o_nucleo.php`. Assim o
 * núcleo continua sem ler tabela de outro módulo (SCOPE, not_contains).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('np_pacientes')) {
            Schema::create('np_pacientes', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('contact_id')->comment('a pessoa (contacts); um paciente por contato na empresa');
                $t->string('situacao', 20)->default('ativo');
                $t->unsignedInteger('responsavel_user_id')->nullable()->comment('profissional responsável, usuário da mesma empresa');
                $t->timestamp('blocked_at')->nullable()->comment('"excluir" = bloquear (Lei 13.787/2018); nunca DELETE');
                $t->timestamps();
                $t->unique(['business_id', 'contact_id'], 'np_pacientes_biz_contato_uq');
                $t->index(['business_id', 'situacao'], 'np_pacientes_biz_situacao_idx');
                $t->foreign('business_id', 'np_pacientes_business_fk')->references('id')->on('business');
                $t->foreign('contact_id', 'np_pacientes_contact_fk')->references('id')->on('contacts');
            });
        }
    }

    public function down(): void
    {
        // A cópia não apagou nada da origem; descer só tira a tabela nova.
        Schema::dropIfExists('np_pacientes');
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rastreio da cópia de contatos entre empresas (`contatos:copiar-entre-empresas`).
 *
 * Cada linha diz: o contato `origem_contact_id` da empresa `origem_business_id` virou (ou foi
 * ligado a) o contato `contact_id` da empresa `business_id` (destino). O unique impede que rodar
 * o comando de novo crie um segundo contato no destino.
 *
 * `modo`: criado (o comando criou o contato no destino) · ligado (o CPF/CNPJ já existia lá).
 * Tier 0 (ADR 0093): `business_id` é a empresa DESTINO, indexado e com FK. A tabela core
 * `contacts` não ganha coluna nenhuma por causa da cópia.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('contato_copias_entre_empresas')) {
            return;
        }

        Schema::create('contato_copias_entre_empresas', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedInteger('business_id')->index();
            $table->unsignedInteger('contact_id')->index();
            $table->unsignedInteger('origem_business_id');
            $table->unsignedInteger('origem_contact_id');
            $table->string('modo', 10);
            $table->timestamps();

            $table->unique(
                ['origem_business_id', 'origem_contact_id', 'business_id'],
                'contato_copias_origem_destino_unq'
            );
            $table->foreign('business_id', 'contato_copias_business_fk')
                ->references('id')->on('business')->onDelete('cascade');
            $table->foreign('contact_id', 'contato_copias_contact_fk')
                ->references('id')->on('contacts')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contato_copias_entre_empresas');
    }
};

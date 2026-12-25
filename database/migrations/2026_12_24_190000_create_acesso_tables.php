<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Segurança de acesso por empresa. Sem linha em `acesso_regras`, nada muda para a empresa.
 *
 * - `acesso_regras`: o que o administrador ligou (segundo fator, horário, rede, senha, validade).
 * - `acesso_contas`: segundo fator, prazo e substituição de cada pessoa. O segredo vai cifrado.
 * - `acesso_aparelhos`: onde a pessoa está conectada; encerrar aqui derruba a sessão.
 * - `acesso_entradas`: histórico de entradas e recusas, guardado pelo prazo de `config/acesso.php`.
 *
 * Tier 0 (ADR 0093): `business_id` em toda linha. Em `acesso_entradas` ele é nulo quando o usuário
 * digitado não existe.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('acesso_regras')) {
            Schema::create('acesso_regras', function (Blueprint $t) {
                $t->unsignedInteger('business_id')->primary();
                $t->json('regras');
                $t->timestamps();
                $t->foreign('business_id')->references('id')->on('business')->onDelete('cascade');
            });
        }
        if (! Schema::hasTable('acesso_contas')) {
            Schema::create('acesso_contas', function (Blueprint $t) {
                $t->unsignedInteger('user_id')->primary();
                $t->unsignedInteger('business_id')->index();
                $t->text('fator_segredo')->nullable();
                $t->timestamp('fator_ligado_em')->nullable();
                $t->unsignedBigInteger('fator_ultimo_passo')->nullable();
                $t->json('codigos_reserva')->nullable();
                $t->date('valido_ate')->nullable();
                $t->json('senhas_antigas')->nullable();
                $t->timestamp('senha_trocada_em')->nullable();
                $t->unsignedInteger('substitui_user_id')->nullable();
                $t->date('substitui_ate')->nullable();
                $t->timestamps();
                $t->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
                $t->foreign('business_id')->references('id')->on('business')->onDelete('cascade');
            });
        }
        if (! Schema::hasTable('acesso_aparelhos')) {
            Schema::create('acesso_aparelhos', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('user_id');
                $t->char('sessao', 64)->unique();
                $t->char('aparelho', 64)->nullable();
                $t->string('nome', 120)->nullable();
                $t->string('ip', 45)->nullable();
                $t->timestamp('entrou_em')->useCurrent();
                $t->timestamp('visto_em')->useCurrent();
                $t->timestamp('encerrado_em')->nullable();
                $t->unsignedInteger('encerrado_por')->nullable();
                $t->index(['business_id', 'user_id', 'encerrado_em'], 'acesso_aparelhos_biz_user_idx');
                $t->foreign('business_id')->references('id')->on('business')->onDelete('cascade');
                $t->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            });
        }
        if (! Schema::hasTable('acesso_entradas')) {
            Schema::create('acesso_entradas', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id')->nullable();
                $t->unsignedInteger('user_id')->nullable();
                $t->string('usuario', 100)->nullable();
                $t->string('resultado', 30);
                $t->string('canal', 10)->default('web');
                $t->string('ip', 45)->nullable();
                $t->string('aparelho', 120)->nullable();
                $t->timestamp('created_at')->useCurrent()->index();
                $t->index(['business_id', 'created_at'], 'acesso_entradas_biz_quando_idx');
                $t->foreign('business_id')->references('id')->on('business')->onDelete('cascade');
            });
        }
    }

    public function down(): void
    {
        foreach (['acesso_entradas', 'acesso_aparelhos', 'acesso_contas', 'acesso_regras'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};

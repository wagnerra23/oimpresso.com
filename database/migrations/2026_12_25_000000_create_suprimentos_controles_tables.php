<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Controles de compra, estoque e fabricação (US-ESTOQUE-012). Só tabelas novas: nada do que existe muda, e nenhuma é
 * usada enquanto a empresa não liga a regra. Toda linha tem a empresa (ADR 0093); os números de outras tabelas são
 * conferidos no código, porque a tabela de lá pode ser de um módulo desligado.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach ($this->tabelas() as $nome => $colunas) {
            if (Schema::hasTable($nome)) {
                continue;
            }
            Schema::create($nome, function (Blueprint $t) use ($colunas): void {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $colunas($t);
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        foreach (array_reverse(array_keys($this->tabelas())) as $nome) {
            Schema::dropIfExists($nome);
        }
    }

    /** @return array<string, callable(Blueprint): void> */
    private function tabelas(): array
    {
        $n = fn (Blueprint $t, string $c) => $t->unsignedInteger($c)->nullable();
        $q = fn (Blueprint $t, string $c) => $t->decimal($c, 22, 4)->default(0);

        return [
            // Compras
            'compras_requisicao_aprovacoes' => function (Blueprint $t): void {
                $t->unsignedInteger('transaction_id');
                $t->string('status', 12);
                $t->string('motivo')->nullable();
                $t->unique(['business_id', 'transaction_id'], 'req_aprov_unica');
            },
            'compras_contratos' => function (Blueprint $t): void {
                $t->unsignedInteger('contact_id');
                $t->string('numero', 60)->nullable();
                $t->date('inicio');
                $t->date('fim');
                $t->timestamp('encerrado_em')->nullable();
                $t->index(['business_id', 'contact_id']);
            },
            'compras_contrato_itens' => function (Blueprint $t) use ($q): void {
                $t->unsignedBigInteger('contrato_id');
                $t->unsignedInteger('variation_id');
                $q($t, 'quantidade');
                $q($t, 'preco');
                $t->unique(['contrato_id', 'variation_id'], 'contrato_item_unico');
            },
            'compras_centro_regras' => function (Blueprint $t) use ($n): void {
                $t->unsignedBigInteger('centro_custo_id');
                $n($t, 'category_id');
                $n($t, 'location_id');
                $t->index(['business_id', 'category_id']);
            },
            'compras_orcamentos' => function (Blueprint $t) use ($q): void {
                $t->unsignedBigInteger('centro_custo_id');
                $t->char('mes', 7);
                $q($t, 'valor');
                $t->boolean('bloqueia')->default(true);
                $t->unique(['business_id', 'centro_custo_id', 'mes'], 'orcamento_unico');
            },
            'compras_alcadas' => function (Blueprint $t) use ($n, $q): void {
                $t->unsignedBigInteger('centro_custo_id')->nullable();
                $n($t, 'location_id');
                $q($t, 'comprador_ate');
                $q($t, 'gerente_ate');
                $t->index('business_id');
            },
            'compras_alcada_substitutos' => function (Blueprint $t): void {
                $t->unsignedInteger('titular_id');
                $t->unsignedInteger('substituto_id');
                $t->date('de');
                $t->date('ate');
                $t->index(['business_id', 'substituto_id']);
            },
            'compras_despesas' => function (Blueprint $t) use ($q): void {
                $t->unsignedInteger('transaction_id');
                $t->string('descricao');
                $q($t, 'valor');
                $t->string('base', 12);
                $t->json('partes');
                $t->timestamp('desfeita_em')->nullable();
                $t->index(['business_id', 'transaction_id']);
            },
            'compras_entregas' => function (Blueprint $t) use ($n, $q): void {
                $t->unsignedInteger('location_id');
                $t->unsignedInteger('contact_id');
                $n($t, 'transaction_id');
                $t->string('doca', 40);
                $t->dateTime('inicio');
                $t->dateTime('fim');
                $t->string('status', 12)->default('agendada');
                $q($t, 'peso_nota');
                $q($t, 'peso_bruto');
                $q($t, 'peso_tara');
                $t->index(['business_id', 'location_id', 'inicio']);
            },
            'compras_trilha' => function (Blueprint $t): void {
                $t->unsignedInteger('transaction_id');
                $t->string('documento', 40);
                $t->string('acao', 20);
                $t->json('dados')->nullable();
                $t->char('anterior', 64);
                $t->char('selo', 64);
                $t->index(['business_id', 'transaction_id']);
            },
            'compras_cotacao_links' => function (Blueprint $t): void {
                $t->unsignedBigInteger('cotacao_id');
                $t->unsignedInteger('contact_id');
                $t->char('chave', 64)->unique();
                $t->dateTime('vale_ate');
                $t->timestamp('respondido_em')->nullable();
                $t->unique(['cotacao_id', 'contact_id'], 'cotacao_link_unico');
            },
            // Depósito
            'estoque_enderecos' => function (Blueprint $t) use ($n, $q): void {
                $t->unsignedInteger('location_id');
                $t->string('codigo', 40);
                $t->string('situacao', 12)->default('disponivel');
                $n($t, 'category_id');
                $q($t, 'capacidade');
                $t->unique(['business_id', 'location_id', 'codigo'], 'endereco_unico');
            },
            'estoque_por_endereco' => function (Blueprint $t) use ($q): void {
                $t->unsignedBigInteger('endereco_id');
                $t->unsignedInteger('variation_id');
                $q($t, 'quantidade');
                $t->unique(['endereco_id', 'variation_id'], 'endereco_produto_unico');
                $t->index(['business_id', 'variation_id']);
            },
            'estoque_de_terceiros' => function (Blueprint $t) use ($q): void {
                $t->unsignedInteger('contact_id');
                $t->unsignedInteger('location_id');
                $t->unsignedInteger('variation_id')->nullable();
                $t->string('descricao')->nullable();
                $t->date('entrou_em');
                $t->date('devolver_ate')->nullable();
                $q($t, 'quantidade');
                $q($t, 'usada');
                $q($t, 'devolvida');
                $t->index(['business_id', 'contact_id']);
            },
            'estoque_series' => function (Blueprint $t) use ($n): void {
                $t->unsignedInteger('variation_id');
                $t->string('numero', 120);
                $n($t, 'purchase_line_id');
                $n($t, 'sell_line_id');
                $n($t, 'location_id');
                $t->date('garantia_ate')->nullable();
                $t->unique(['business_id', 'variation_id', 'numero'], 'serie_unica');
                $t->index(['business_id', 'numero']);
            },
            'estoque_separacoes' => function (Blueprint $t): void {
                $t->unsignedInteger('location_id');
                $t->string('status', 12)->default('separando');
                $t->timestamp('terminada_em')->nullable();
                $t->index(['business_id', 'status']);
            },
            'estoque_separacao_itens' => function (Blueprint $t) use ($q): void {
                $t->unsignedBigInteger('separacao_id');
                $t->unsignedInteger('transaction_id');
                $t->unsignedInteger('sell_line_id');
                $t->unsignedInteger('variation_id');
                $q($t, 'quantidade');
                $q($t, 'conferida');
                $t->index(['separacao_id', 'variation_id']);
                $t->unique(['business_id', 'sell_line_id'], 'separacao_linha_unica');
            },
            'estoque_pedidos_filial' => function (Blueprint $t) use ($n, $q): void {
                $t->unsignedInteger('para_local');
                $t->unsignedInteger('de_local');
                $t->unsignedInteger('variation_id');
                $q($t, 'quantidade');
                $q($t, 'atendida');
                $t->string('status', 12)->default('aberto');
                $n($t, 'transfer_id');
                $n($t, 'purchase_id');
                $t->string('motivo')->nullable();
                $t->index(['business_id', 'status']);
                $t->index(['business_id', 'purchase_id']);
            },
            'estoque_transferencia_faltas' => function (Blueprint $t) use ($n, $q): void {
                $t->unsignedInteger('transfer_id');
                $t->unsignedInteger('variation_id');
                $q($t, 'enviada');
                $q($t, 'recebida');
                $t->string('destino', 12);
                $n($t, 'movimento_id');
                $t->index(['business_id', 'transfer_id']);
            },
            // Planejamento
            'estoque_limites' => function (Blueprint $t) use ($q): void {
                $t->unsignedInteger('location_id');
                $t->unsignedInteger('variation_id');
                $q($t, 'minimo');
                $q($t, 'ponto');
                $q($t, 'maximo');
                $t->unique(['business_id', 'location_id', 'variation_id'], 'limite_unico');
            },
            'mfg_plano_semanas' => function (Blueprint $t) use ($q): void {
                $t->unsignedInteger('variation_id');
                $t->date('semana');
                $q($t, 'quantidade');
                $t->unique(['business_id', 'variation_id', 'semana'], 'plano_semana_unico');
            },
            // Custos
            'estoque_custo_padrao' => function (Blueprint $t) use ($q): void {
                $t->unsignedInteger('variation_id');
                $q($t, 'custo');
                $t->date('desde');
                $t->unique(['business_id', 'variation_id', 'desde'], 'custo_padrao_unico');
            },
            'estoque_saldo_contabil' => function (Blueprint $t) use ($q): void {
                $t->char('mes', 7);
                $q($t, 'valor');
                $t->string('explicacao')->nullable();
                $t->unique(['business_id', 'mes'], 'saldo_contabil_unico');
            },
            // Fabricação
            'mfg_remessas' => function (Blueprint $t) use ($n, $q): void {
                $t->unsignedInteger('transaction_id');
                $t->unsignedInteger('contact_id');
                $t->string('servico');
                $t->date('enviada_em');
                $t->date('volta_ate')->nullable();
                $q($t, 'quantidade');
                $q($t, 'voltou');
                $q($t, 'perdida');
                $q($t, 'valor');
                $t->boolean('no_custo')->default(false);
                $n($t, 'variation_id');
                $t->index(['business_id', 'transaction_id']);
            },
            'mfg_sobras' => function (Blueprint $t) use ($q): void {
                $t->unsignedInteger('transaction_id');
                $t->unsignedInteger('variation_id');
                $q($t, 'quantidade');
                $q($t, 'valor_unitario');
                $t->unsignedInteger('entrada_id');
                $t->index(['business_id', 'transaction_id']);
            },
            'mfg_fichas_inspecao' => function (Blueprint $t): void {
                $t->unsignedInteger('variation_id');
                $t->json('perguntas');
                $t->unique(['business_id', 'variation_id'], 'ficha_unica');
            },
            'mfg_inspecoes' => function (Blueprint $t): void {
                $t->unsignedInteger('transaction_id');
                $t->boolean('aprovada');
                $t->json('respostas');
                $t->string('observacao')->nullable();
                $t->index(['business_id', 'transaction_id']);
            },
            'mfg_desmontagens' => function (Blueprint $t) use ($q): void {
                $t->unsignedInteger('variation_id');
                $t->unsignedInteger('location_id');
                $q($t, 'quantidade');
                $t->unsignedInteger('saida_id');
                $t->unsignedInteger('entrada_id');
                $t->index('business_id');
            },
        ];
    }
};

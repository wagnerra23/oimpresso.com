<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Casos da oficina por porte (pedido [W] 2026-12-24): tabelas das funções novas, todas atrás de chave por
 * empresa (RecursosDaOficina). `service_orders` e `oficina_service_order_items` não mudam: o que é novo mora
 * nas fichas 1:1, então a oficina que não ligar nada segue igual. Aditiva e idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->criar('oficina_os_fichas', function (Blueprint $t) {
            $t->unsignedBigInteger('service_order_id')->unique('of_os_ficha_os_uq');
            $t->unsignedInteger('location_id')->nullable();
            $t->unsignedInteger('consultor_id')->nullable();
            $t->string('objetos_deixados', 500)->nullable();
            $t->decimal('horimetro', 12, 1)->nullable();
            $t->string('pedido_cliente', 60)->nullable();
            $t->string('deixado_por', 120)->nullable();
            $t->string('retirado_por', 120)->nullable();
            $t->string('retirada_autorizada_por', 120)->nullable();
            $t->decimal('desconto_valor', 22, 2)->nullable();
            $t->string('desconto_motivo', 255)->nullable();
            $t->unsignedInteger('desconto_por')->nullable();
            $t->unsignedInteger('seguradora_id')->nullable();
            $t->decimal('franquia', 22, 2)->nullable();
            $t->decimal('taxa_cartao_pct', 5, 2)->nullable();
            $t->unsignedInteger('qualidade_por')->nullable();
            $t->dateTime('qualidade_em')->nullable();
            $t->dateTime('pronto_avisado_em')->nullable();
            $t->string('socorro_local', 255)->nullable();
            $t->decimal('socorro_km', 8, 1)->nullable();
            $t->dateTime('socorro_saida')->nullable();
            $t->dateTime('socorro_chegada')->nullable();
            $t->index(['business_id', 'location_id'], 'of_os_ficha_loc_idx');
        });

        $this->criar('oficina_os_item_fichas', function (Blueprint $t) {
            $t->unsignedBigInteger('service_order_id');
            $t->unsignedBigInteger('item_id')->unique('of_item_ficha_item_uq');
            $t->string('origem', 20)->nullable();      // estoque | encomenda | cliente
            $t->string('condicao', 20)->nullable();    // original | paralela | recondicionada | usada
            $t->boolean('seguranca')->default(false);
            $t->string('decisao', 12)->nullable();     // aprovado
            $t->unsignedInteger('fornecedor_id')->nullable();
            $t->unsignedInteger('compra_id')->nullable();
            $t->decimal('custo_previsto', 22, 4)->nullable();
            $t->decimal('custo', 22, 4)->nullable();
            $t->date('previsto_para')->nullable();
            $t->dateTime('recebido_em')->nullable();
            $t->unsignedInteger('mecanico_id')->nullable();
            $t->unsignedInteger('minutos_previstos')->nullable();
            $t->unsignedSmallInteger('garantia_dias')->nullable();
            $t->unsignedInteger('garantia_km')->nullable();
            $t->decimal('casco_valor', 22, 2)->nullable();
            $t->dateTime('casco_devolvido_em')->nullable();
            $t->string('peca_velha', 20)->nullable();  // entregue | dispensada | casco | descarte
            $t->unsignedInteger('retirada_por')->nullable();
            $t->dateTime('retirada_em')->nullable();
            $t->string('posicao', 40)->nullable();
            $t->string('numero_serie', 60)->nullable();
            $t->decimal('reservado_qtd', 22, 4)->default(0);
            $t->unsignedInteger('reservado_local')->nullable();
            $t->unsignedInteger('cobrado_em')->nullable(); // transactions.id da cobrança por etapa
            $t->dateTime('defeito_em')->nullable();
            $t->decimal('defeito_recuperado', 22, 2)->nullable();
            $t->index(['business_id', 'service_order_id'], 'of_item_ficha_os_idx');
            $t->index(['business_id', 'previsto_para', 'recebido_em'], 'of_item_ficha_prev_idx');
        });

        // Só acrescenta: o que aconteceu com a OS e o veículo (aprovação no balcão, teste de rua, dano, reabertura...).
        $this->criar('oficina_os_eventos', function (Blueprint $t) {
            $t->unsignedBigInteger('service_order_id')->nullable();
            $t->unsignedBigInteger('vehicle_id')->nullable();
            $t->string('tipo', 30);
            $t->json('dados')->nullable();
            $t->unsignedInteger('user_id')->nullable();
            $t->index(['business_id', 'service_order_id', 'tipo'], 'of_evento_os_idx');
            $t->index(['business_id', 'vehicle_id', 'tipo'], 'of_evento_veic_idx');
        });

        $this->criar('oficina_os_tempos', function (Blueprint $t) {
            $t->unsignedBigInteger('service_order_id');
            $t->unsignedBigInteger('item_id');
            $t->unsignedInteger('user_id');
            $t->dateTime('inicio');
            $t->dateTime('fim')->nullable();
            $t->string('motivo_pausa', 60)->nullable();
            $t->boolean('concluido')->default(false);
            $t->index(['business_id', 'user_id', 'fim'], 'of_tempo_user_idx');
            $t->index(['business_id', 'service_order_id'], 'of_tempo_os_idx');
        });

        $this->criar('oficina_servicos', function (Blueprint $t) {
            $t->string('nome', 150);
            $t->unsignedInteger('minutos')->nullable();
            $t->unsignedSmallInteger('garantia_dias')->nullable();
            $t->unsignedInteger('garantia_km')->nullable();
            $t->boolean('ativo')->default(true);
        });

        $this->criar('oficina_servico_itens', function (Blueprint $t) {
            $t->unsignedBigInteger('servico_id')->index('of_serv_item_serv_idx');
            $t->string('tipo', 20);
            $t->string('descricao', 255);
            $t->decimal('quantidade', 12, 3)->default(1);
            $t->decimal('valor_unitario', 12, 2)->default(0);
            $t->unsignedInteger('product_id')->nullable();
        });

        $this->criar('oficina_servicos_recusados', function (Blueprint $t) {
            $t->unsignedBigInteger('vehicle_id');
            $t->unsignedBigInteger('service_order_id');
            $t->string('tipo', 20);
            $t->string('descricao', 255);
            $t->decimal('quantidade', 12, 3);
            $t->decimal('valor_unitario', 12, 2);
            $t->decimal('valor_total', 12, 2);
            $t->unsignedInteger('product_id')->nullable();
            $t->boolean('seguranca')->default(false);
            $t->string('ciencia_de', 120)->nullable();
            $t->unsignedBigInteger('relancado_na_os')->nullable();
            $t->index(['business_id', 'vehicle_id', 'relancado_na_os'], 'of_recusado_veic_idx');
        });

        $this->criar('oficina_contratos_frota', function (Blueprint $t) {
            $t->unsignedInteger('contact_id');
            $t->unsignedInteger('gestor_id')->nullable(); // contato que aprova
            $t->decimal('limite_aprovacao', 22, 2)->nullable();
            $t->decimal('desconto_peca_pct', 5, 2)->default(0);
            $t->decimal('desconto_mao_obra_pct', 5, 2)->default(0);
            $t->unsignedSmallInteger('prazo_dias')->nullable();
            $t->unsignedSmallInteger('prazo_parado_horas')->nullable();
            $t->boolean('exige_pedido')->default(false);
            $t->boolean('ativo')->default(true);
            $t->unique(['business_id', 'contact_id'], 'of_contrato_uq');
        });

        $this->criar('oficina_planos_manutencao', function (Blueprint $t) {
            $t->unsignedBigInteger('vehicle_id');
            $t->string('descricao', 150);
            $t->unsignedInteger('a_cada_km')->nullable();
            $t->unsignedSmallInteger('a_cada_dias')->nullable();
            $t->unsignedInteger('a_cada_horas')->nullable();
            $t->unsignedInteger('ultimo_km')->nullable();
            $t->date('ultima_data')->nullable();
            $t->decimal('ultimas_horas', 12, 1)->nullable();
            $t->boolean('ativo')->default(true);
            $t->index(['business_id', 'vehicle_id'], 'of_plano_veic_idx');
        });

        $this->criar('oficina_comissoes', function (Blueprint $t) {
            $t->unsignedBigInteger('service_order_id');
            $t->unsignedBigInteger('item_id');
            $t->unsignedInteger('user_id');
            $t->unsignedInteger('transaction_id');
            $t->decimal('base', 22, 2);
            $t->decimal('percentual', 5, 2);
            $t->decimal('valor', 22, 2);
            $t->dateTime('estornada_em')->nullable();
            $t->string('estorno_motivo', 120)->nullable();
            $t->unique(['item_id', 'transaction_id', 'user_id'], 'of_comissao_uq');
            $t->index(['business_id', 'user_id', 'created_at'], 'of_comissao_user_idx');
        });

        $this->criar('oficina_escalas', function (Blueprint $t) {
            $t->unsignedInteger('user_id');
            $t->unsignedTinyInteger('dia_semana'); // 0 domingo .. 6 sábado
            $t->time('inicio');
            $t->time('fim');
            $t->unique(['business_id', 'user_id', 'dia_semana'], 'of_escala_uq');
        });

        if (Schema::hasTable('oficina_agendamentos') && ! Schema::hasColumn('oficina_agendamentos', 'box_label')) {
            Schema::table('oficina_agendamentos', function (Blueprint $t) {
                $t->string('box_label', 50)->nullable();
                $t->unsignedInteger('mecanico_id')->nullable();
                $t->unsignedSmallInteger('duracao_min')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['oficina_escalas', 'oficina_comissoes', 'oficina_planos_manutencao', 'oficina_contratos_frota', 'oficina_servicos_recusados',
            'oficina_servico_itens', 'oficina_servicos', 'oficina_os_tempos', 'oficina_os_eventos', 'oficina_os_item_fichas', 'oficina_os_fichas'] as $tabela) {
            Schema::dropIfExists($tabela);
        }
        if (Schema::hasColumn('oficina_agendamentos', 'box_label')) {
            Schema::table('oficina_agendamentos', fn (Blueprint $t) => $t->dropColumn(['box_label', 'mecanico_id', 'duracao_min']));
        }
    }

    private function criar(string $tabela, \Closure $colunas): void
    {
        if (Schema::hasTable($tabela)) {
            return;
        }
        Schema::create($tabela, function (Blueprint $t) use ($colunas, $tabela) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');
            $colunas($t);
            $t->timestamps();
            $t->index('business_id', $tabela.'_biz_idx');
            $t->foreign('business_id', $tabela.'_biz_fk')->references('id')->on('business')->onDelete('cascade');
        });
    }
};

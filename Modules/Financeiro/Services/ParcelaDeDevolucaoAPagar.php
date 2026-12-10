<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Financeiro\Models\Concerns\BusinessScopeImpl;
use Modules\Financeiro\Models\Titulo;

/**
 * Parcela de devolução a pagar ao cliente (Devolução V3.2, onda 3 — "parcela a pagar, com forma e
 * vencimento").
 *
 * É a porta do Financeiro para a devolução de venda lançar o que a loja deve ao cliente como conta
 * a pagar: um título `tipo = pagar` com forma e vencimento, contra o cliente, ligado à ocorrência
 * por `origem_chave = devolucao_venda:{id}` (idempotente: a mesma ocorrência não gera dois). O
 * pagamento é feito no Financeiro, como qualquer conta a pagar.
 *
 * Cancelar a devolução cancela o título — só se nada foi pago dele.
 *
 * Tier 0: `business_id` explícito; o contato é conferido contra a empresa.
 */
class ParcelaDeDevolucaoAPagar
{
    /** Formas da tela → `fin_titulos.forma_pagamento`. "Compensar no próximo acerto" é compensação. */
    public const FORMAS = [
        'dinheiro' => 'dinheiro',
        'pix' => 'pix',
        'transferencia' => 'transferencia',
        'acerto' => 'compensacao',
    ];

    public function __construct(private LancamentoDeTitulo $lancamento)
    {
    }

    public static function chave(int $ocorrenciaId): string
    {
        return 'devolucao_venda:'.$ocorrenciaId;
    }

    /**
     * @param  array{ocorrencia_id:int, numero:string, contato_id:?int, cliente:string, valor:string, vencimento:string, forma:string, criado_por:int}  $pedido
     */
    public function lancar(int $businessId, array $pedido): Titulo
    {
        if (! array_key_exists($pedido['forma'], self::FORMAS)) {
            throw new InvalidArgumentException('Forma de pagamento da parcela inválida.');
        }
        if ((float) $pedido['valor'] <= 0) {
            throw new InvalidArgumentException('O valor da parcela tem de ser maior que zero.');
        }
        $contato = $pedido['contato_id'];
        if ($contato !== null && ! DB::table('contacts')->where('business_id', $businessId)->where('id', $contato)->exists()) {
            throw new InvalidArgumentException('Cliente da devolução não é desta empresa.');
        }

        $existente = $this->daOcorrencia($businessId, $pedido['ocorrencia_id']);
        if ($existente !== null) {
            return $existente;
        }

        return $this->lancamento->criar([
            'business_id' => $businessId,
            'tipo' => 'pagar',
            'cliente_id' => $contato,
            'cliente_descricao' => $pedido['cliente'],
            'valor_total' => $pedido['valor'],
            'vencimento' => $pedido['vencimento'],
            'forma_pagamento' => self::FORMAS[$pedido['forma']],
            // 2026-12-09: a devolução de venda é dedução da receita (Lei 6.404, art. 187), não despesa —
            // o título cai em "(−) Deduções" no DRE. Sem a conta no plano da empresa, segue a regra de
            // antes (o Titulo põe a conta "a classificar").
            'plano_conta_id' => $this->contaDeDeducao($businessId),
            'origem' => 'manual',
            'origem_chave' => self::chave($pedido['ocorrencia_id']),
            'observacoes' => "Devolução {$pedido['numero']}: valor a pagar ao cliente",
            'metadata' => [
                'descricao' => "Devolução {$pedido['numero']} — pagar ao cliente",
                'devolucao_ocorrencia_id' => $pedido['ocorrencia_id'],
                'forma_da_devolucao' => $pedido['forma'],
            ],
            'created_by' => $pedido['criado_por'],
            'updated_by' => $pedido['criado_por'],
        ]);
    }

    /**
     * Conta "(−) Devoluções e Cancelamentos" da empresa: a que o de-para manda para Deduções
     * (`dre_linha = deducoes`) ou, sem de-para, a analítica do grupo `3.1.02.` (PlanoContasBrSeeder).
     */
    public function contaDeDeducao(int $businessId): ?int
    {
        $base = fn () => DB::table('fin_planos_conta')
            ->where('business_id', $businessId)
            ->whereNull('deleted_at')
            ->where('ativo', true)
            ->where('aceita_lancamento', true);

        $id = $base()->where('dre_linha', 'deducoes')->orderBy('codigo')->value('id')
            ?? $base()->whereNull('dre_linha')->where('tipo', 'receita')->where('codigo', 'like', '3.1.02.%')->orderBy('codigo')->value('id');

        return $id === null ? null : (int) $id;
    }

    public function daOcorrencia(int $businessId, int $ocorrenciaId): ?Titulo
    {
        // SUPERADMIN: chamado também sem sessão — título pela chave e business_id explícitos
        return Titulo::query()
            ->withoutGlobalScope(BusinessScopeImpl::class)
            ->where('business_id', $businessId)
            ->where('origem_chave', self::chave($ocorrenciaId))
            ->first();
    }

    /** Devolução cancelada: cancela o título. Recusa se algo dele já foi pago. */
    public function cancelar(int $businessId, int $ocorrenciaId, string $motivo): void
    {
        $titulo = $this->daOcorrencia($businessId, $ocorrenciaId);
        if ($titulo === null || $titulo->status === 'cancelado') {
            return;
        }
        // 2026-12-09: agrupada com a parcela da venda, só sai depois de o Financeiro desfazer o grupo.
        $grupo = app(AgrupamentoDeTitulos::class)->doTitulo($businessId, (int) $titulo->id);
        if ($grupo !== null) {
            throw new \DomainException("A parcela {$titulo->numero} está agrupada em {$grupo['numero']}: desfaça o agrupamento no Financeiro antes.");
        }
        $pago = (float) DB::table('fin_titulo_baixas')->where('business_id', $businessId)->where('titulo_id', $titulo->id)->sum('valor_baixa');
        if ($pago > 0.005) {
            throw new \DomainException("A parcela {$titulo->numero} já foi paga ao cliente.");
        }
        $meta = (array) ($titulo->metadata ?? []);
        $meta['motivo_cancelamento'] = $motivo;
        $titulo->fill(['status' => 'cancelado', 'metadata' => $meta])->save();
    }
}

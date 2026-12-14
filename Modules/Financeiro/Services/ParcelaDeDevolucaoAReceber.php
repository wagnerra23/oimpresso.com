<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Financeiro\Models\Concerns\BusinessScopeImpl;
use Modules\Financeiro\Models\Titulo;

/**
 * Parcela a receber do fornecedor na devolução de compra (Devolução V3.2, onda 7 — "Compras:
 * expedição e conta a pagar"). Espelho da ParcelaDeDevolucaoAPagar da venda.
 *
 * Decisão do Luiz (2026-12-11), "vai depender do acordado com o fornecedor":
 *  - **abater** — a compra ainda tem parcela a pagar: nasce uma parcela A RECEBER do fornecedor
 *    (forma "compensação", vencimento hoje) e o Financeiro a AGRUPA com a parcela a pagar da compra
 *    (AgrupamentoDeTitulos: −1.000,00 + 200,00 = −800,00 a pagar). A parcela da compra não muda de
 *    valor, então mês e caixa fechados ficam como estão.
 *  - **receber** — a compra já foi paga e o fornecedor devolve o dinheiro: conta a receber com forma
 *    e vencimento; a baixa é feita no Financeiro quando o dinheiro cair, como qualquer recebimento.
 *
 * Uma só verdade: o extrato do fornecedor já desconta a devolução (`purchase_return`); esta parcela
 * faz o Financeiro mostrar o mesmo valor. Devoluções antigas não ganham parcela (só daqui para frente).
 *
 * Ligada à ocorrência por `origem_chave = devolucao_compra:{id}` (idempotente: a mesma ocorrência
 * não gera duas). Plano de contas: nenhum (cai em "a classificar" até o contador dizer a conta de
 * devolução de compras; o seed do plano não tem uma).
 *
 * Tier 0: `business_id` explícito; o fornecedor é conferido contra a empresa.
 */
class ParcelaDeDevolucaoAReceber
{
    /** Formas da tela → `fin_titulos.forma_pagamento`. "acerto" é a parcela que será agrupada. */
    public const FORMAS = [
        'pix' => 'pix',
        'transferencia' => 'transferencia',
        'dinheiro' => 'dinheiro',
        'boleto' => 'boleto',
        'acerto' => 'compensacao',
    ];

    public function __construct(private LancamentoDeTitulo $lancamento)
    {
    }

    public static function chave(int $ocorrenciaId): string
    {
        return 'devolucao_compra:'.$ocorrenciaId;
    }

    /**
     * @param  array{ocorrencia_id:int, numero:string, contato_id:int, fornecedor:string, valor:string, vencimento:string, forma:string, criado_por:int, agrupar:bool}  $pedido
     */
    public function lancar(int $businessId, array $pedido): Titulo
    {
        if (! array_key_exists($pedido['forma'], self::FORMAS)) {
            throw new InvalidArgumentException('Forma de recebimento da parcela inválida.');
        }
        if ((float) $pedido['valor'] <= 0) {
            throw new InvalidArgumentException('O valor da parcela tem de ser maior que zero.');
        }
        if (! DB::table('contacts')->where('business_id', $businessId)->where('id', $pedido['contato_id'])->exists()) {
            throw new InvalidArgumentException('Fornecedor da devolução não é desta empresa.');
        }

        $existente = $this->daOcorrencia($businessId, $pedido['ocorrencia_id']);
        if ($existente !== null && $existente->status !== 'cancelado') {
            return $existente;
        }

        $texto = $pedido['agrupar']
            ? "Devolução {$pedido['numero']}: abater na parcela a pagar da compra (agrupar no Financeiro)"
            : "Devolução {$pedido['numero']}: valor a receber do fornecedor";

        if ($existente !== null) {
            // A NF-e de devolução foi cancelada (a parcela também) e outra foi autorizada: a chave da
            // origem é única, então a mesma parcela reabre, com o valor e o vencimento de agora.
            $existente->fill([
                'status' => 'aberto',
                'valor_total' => $pedido['valor'],
                'valor_aberto' => $pedido['valor'],
                'vencimento' => $pedido['vencimento'],
                'forma_pagamento' => self::FORMAS[$pedido['forma']],
                'observacoes' => $texto,
                'metadata' => array_diff_key((array) ($existente->metadata ?? []), ['motivo_cancelamento' => 1]),
                'updated_by' => $pedido['criado_por'],
            ])->save();

            return $existente;
        }

        return $this->lancamento->criar([
            'business_id' => $businessId,
            'tipo' => 'receber',
            'cliente_id' => $pedido['contato_id'],
            'cliente_descricao' => $pedido['fornecedor'],
            'valor_total' => $pedido['valor'],
            'vencimento' => $pedido['vencimento'],
            'forma_pagamento' => self::FORMAS[$pedido['forma']],
            'origem' => 'manual',
            'origem_chave' => self::chave($pedido['ocorrencia_id']),
            'observacoes' => $texto,
            'metadata' => [
                'descricao' => "Devolução {$pedido['numero']} — receber do fornecedor",
                'devolucao_ocorrencia_id' => $pedido['ocorrencia_id'],
                'devolucao_area' => 'compra',
                'forma_da_devolucao' => $pedido['forma'],
            ],
            'created_by' => $pedido['criado_por'],
            'updated_by' => $pedido['criado_por'],
        ]);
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

    /** Por que a parcela não pode ser cancelada: agrupada ou já recebida. Null: pode (ou não há parcela). */
    public function bloqueioParaCancelar(int $businessId, int $ocorrenciaId): ?string
    {
        $titulo = $this->daOcorrencia($businessId, $ocorrenciaId);
        if ($titulo === null || $titulo->status === 'cancelado') {
            return null;
        }
        $grupo = app(AgrupamentoDeTitulos::class)->doTitulo($businessId, (int) $titulo->id);
        if ($grupo !== null) {
            return "A parcela {$titulo->numero} está agrupada em {$grupo['numero']}: desfaça o agrupamento no Financeiro antes.";
        }
        $recebido = (float) DB::table('fin_titulo_baixas')->where('business_id', $businessId)->where('titulo_id', $titulo->id)->sum('valor_baixa');

        return $recebido > 0.005 ? "A parcela {$titulo->numero} já recebeu baixa no Financeiro: estorne a baixa antes." : null;
    }

    /** Devolução cancelada: cancela o título. Recusa se ele está agrupado ou se algo dele já foi recebido. */
    public function cancelar(int $businessId, int $ocorrenciaId, string $motivo): void
    {
        $titulo = $this->daOcorrencia($businessId, $ocorrenciaId);
        if ($titulo === null || $titulo->status === 'cancelado') {
            return;
        }
        $bloqueio = $this->bloqueioParaCancelar($businessId, $ocorrenciaId);
        if ($bloqueio !== null) {
            throw new \DomainException($bloqueio);
        }
        $meta = (array) ($titulo->metadata ?? []);
        $meta['motivo_cancelamento'] = $motivo;
        $titulo->fill(['status' => 'cancelado', 'metadata' => $meta])->save();
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Suprimentos;

use App\Services\Suprimentos\Assuntos\ContratosDeFornecimento;
use App\Services\Suprimentos\Assuntos\OrcamentoDeCompra;
use App\Services\Suprimentos\Assuntos\RequisicoesParaAprovar;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * O que todo pedido de compra passa ao ser gravado, venha da tela, da cotação ou do contrato: requisição aprovada,
 * orçamento, contrato e alçada. Chamar dentro da transação que gravou o pedido: a recusa (DomainException) desfaz tudo.
 */
final class ControleDoPedido
{
    public function __construct(
        private readonly RegrasDeSuprimentos $regras,
        private readonly OrcamentoDeCompra $orcamento,
        private readonly ContratosDeFornecimento $contratos,
    ) {}

    /** O que o aprovador viu: fornecedor, filial, itens, preços e total. Mudou qualquer um, a aprovação já dada não serve. */
    public static function retrato(int $pedidoId): string
    {
        $p = DB::table('transactions')->where('id', $pedidoId)->first(['contact_id', 'location_id', 'final_total']);

        return implode('|', [$p?->contact_id, $p?->location_id, $p?->final_total, ...TrilhaDeCompras::itens($pedidoId)]);
    }

    /**
     * @param  bool  $mudou  na edição que não mexeu no que foi aprovado (`retrato`), a aprovação já dada continua valendo
     * @return string|null a situação da alçada: `pendente`, `aprovado` ou nulo quando não precisou
     */
    public function conferir(int $empresa, int $pedidoId, int $usuario, bool $mudou = true): ?string
    {
        $ligadas = $this->regras->todas($empresa);
        $pedido = DB::table('transactions')->where('business_id', $empresa)->where('type', 'purchase_order')->where('id', $pedidoId)
            ->first(['id', 'contact_id', 'location_id', 'transaction_date', 'purchase_requisition_ids']);
        if ($pedido === null) {
            return null;
        }
        if ($ligadas['requisicao_com_aprovacao'] ?? null) {
            $ids = array_map('intval', (array) json_decode((string) $pedido->purchase_requisition_ids, true));
            $faltam = $ids === [] ? [] : RequisicoesParaAprovar::semAprovacao($empresa, $ids);
            if ($faltam !== []) {
                throw new DomainException('A requisição '.implode(', ', $faltam).' ainda não foi aprovada.');
            }
        }
        if ($ligadas['contrato_de_fornecimento'] ?? null) {
            $this->contratos->conferirPedido($empresa, $pedido);
        }
        if ($ligadas['orcamento_de_compra'] ?? null) {
            $this->orcamento->conferirPedido($empresa, $pedido);
        }

        return $mudou && class_exists(\Modules\Compras\Services\AlcadaDoPedido::class)
            ? app(\Modules\Compras\Services\AlcadaDoPedido::class)->registrar($empresa, $pedidoId, $usuario) : null;
    }
}

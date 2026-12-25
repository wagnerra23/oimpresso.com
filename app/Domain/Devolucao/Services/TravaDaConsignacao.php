<?php

declare(strict_types=1);

namespace App\Domain\Devolucao\Services;

use App\Domain\Devolucao\Models\ConsignacaoRemessa;
use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O que a consignação (onda 8) segura nas telas antigas. A remessa é um ajuste de estoque, o acerto é
 * uma venda e, se a volta foi para outro depósito, uma transferência. Excluir ou alterar um desses
 * documentos pela tela dele mexe no estoque e no dinheiro sem a remessa saber: a mercadoria fica em
 * dois lugares, ou a regra do caixa fechado é contornada. O caminho é cancelar em Vendas › Consignações.
 *
 * Só LÊ e recusa (devolve a mensagem; null = livre). Vale também com a chave VENDAS_CONSIGNACAO
 * desligada: o que foi criado com ela ligada continua amarrado. Tier 0: `business_id` em toda consulta.
 */
final class TravaDaConsignacao
{
    /** A venda nasceu de um acerto que continua valendo? */
    public function daVenda(int $businessId, int $vendaId): ?string
    {
        [$numero, $p] = $this->acerto($businessId, 'acumulador_transaction_id', $vendaId);

        return $numero === null ? null
            : "Esta venda é do acerto de {$p['nome']} {$numero}. Para desfazer ou corrigir, cancele o acerto em {$p['tela']}.";
    }

    /** A transferência levou ao depósito o que voltou num acerto que continua valendo? */
    public function daTransferencia(int $businessId, int $transferenciaId): ?string
    {
        [$numero, $p] = $this->acerto($businessId, 'consignacao_transferencia_id', $transferenciaId);

        return $numero === null ? null
            : "Esta transferência é do acerto de {$p['nome']} {$numero}. Para desfazer, cancele o acerto em {$p['tela']}.";
    }

    /**
     * O ajuste é a saída de uma remessa não cancelada? A encerrada também segura: cancelar um acerto
     * dela devolve a mercadoria às linhas deste ajuste.
     */
    public function doAjuste(int $businessId, int $ajusteId): ?string
    {
        if (! Schema::hasTable('consignacao_remessas')) {
            return null;
        }
        $remessa = DB::table('consignacao_remessas')
            ->where('business_id', $businessId)
            ->where('stock_adjustment_id', $ajusteId)
            ->where('estado', '<>', ConsignacaoRemessa::ESTADO_CANCELADA)
            ->first();
        if ($remessa === null) {
            return null;
        }
        $p = ConsignacaoRemessa::palavras($remessa->tipo ?? null);

        return "Este ajuste é {$p['ajuste']} {$remessa->numero}. Para devolver a mercadoria à loja, cancele a {$p['documento']} em {$p['tela']}.";
    }

    /** @return array{0: ?string, 1: array<string, string>} número do acerto e as palavras do tipo (consignação ou condicional) */
    private function acerto(int $businessId, string $coluna, int $id): array
    {
        if (! Schema::hasColumn('devolucao_ocorrencias', 'consignacao_transferencia_id')) {
            return [null, ConsignacaoRemessa::palavras(null)];
        }
        $acerto = DB::table('devolucao_ocorrencias as o')
            ->leftJoin('consignacao_remessas as r', fn ($j) => $j->on('r.id', '=', 'o.consignacao_remessa_id')->on('r.business_id', '=', 'o.business_id'))
            ->where('o.business_id', $businessId)
            ->where('o.area', DevolucaoOcorrencia::AREA_CONSIGNACAO)
            ->where('o.'.$coluna, $id)
            ->where('o.estado', '<>', DevolucaoOcorrencia::ESTADO_CANCELADA)
            ->first(array_merge(['o.numero'], Schema::hasColumn('consignacao_remessas', 'tipo') ? ['r.tipo'] : []));

        return [$acerto === null ? null : (string) $acerto->numero, ConsignacaoRemessa::palavras($acerto->tipo ?? null)];
    }
}

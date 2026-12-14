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
        $numero = $this->acerto($businessId, 'acumulador_transaction_id', $vendaId);

        return $numero === null ? null
            : "Esta venda é do acerto de consignação {$numero}. Para desfazer ou corrigir, cancele o acerto em Vendas › Consignações.";
    }

    /** A transferência levou ao depósito o que voltou num acerto que continua valendo? */
    public function daTransferencia(int $businessId, int $transferenciaId): ?string
    {
        $numero = $this->acerto($businessId, 'consignacao_transferencia_id', $transferenciaId);

        return $numero === null ? null
            : "Esta transferência é do acerto de consignação {$numero}. Para desfazer, cancele o acerto em Vendas › Consignações.";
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
        $numero = DB::table('consignacao_remessas')
            ->where('business_id', $businessId)
            ->where('stock_adjustment_id', $ajusteId)
            ->where('estado', '<>', ConsignacaoRemessa::ESTADO_CANCELADA)
            ->value('numero');

        return $numero === null ? null
            : "Este ajuste é da remessa em consignação {$numero}. Para devolver a mercadoria à loja, cancele a remessa em Vendas › Consignações.";
    }

    private function acerto(int $businessId, string $coluna, int $id): ?string
    {
        if (! Schema::hasColumn('devolucao_ocorrencias', 'consignacao_transferencia_id')) {
            return null;
        }
        $numero = DB::table('devolucao_ocorrencias')
            ->where('business_id', $businessId)
            ->where('area', DevolucaoOcorrencia::AREA_CONSIGNACAO)
            ->where($coluna, $id)
            ->where('estado', '<>', DevolucaoOcorrencia::ESTADO_CANCELADA)
            ->value('numero');

        return $numero === null ? null : (string) $numero;
    }
}

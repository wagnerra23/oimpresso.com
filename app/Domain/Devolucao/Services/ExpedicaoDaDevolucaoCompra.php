<?php

declare(strict_types=1);

namespace App\Domain\Devolucao\Services;

use App\Domain\Devolucao\Exceptions\DevolucaoCompraRecusada;
use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\Domain\Devolucao\Models\DevolucaoOcorrenciaItem;
use App\Scopes\ScopeByBusiness;
use App\Transaction;
use App\Utils\ProductUtil;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Quando e de onde a mercadoria sai na devolução ao fornecedor (Devolução V3.2, onda 7 · decisão 1).
 *
 * Decisão do Luiz (2026-12-11): "O momento de saída de um material desses é via nota fiscal. Emitiu a
 * nota, baixou do estoque." E a mercadoria pode estar em outro local (ex.: o local "garantia", onde
 * entrou a peça quebrada do cliente), então cada item escolhe o local de onde sai.
 *
 *  - compra COM NF-e do fornecedor (e a NF-e de devolução de compra ligada): concluir separa a
 *    mercadoria (o saldo da compra já conta) e a ocorrência fica "a expedir"; o estoque sai quando a
 *    NF-e de devolução é AUTORIZADA (estado "expedida") e volta se ela for cancelada;
 *  - compra SEM nota (decisão da onda 6: "faz os lançamentos para que possa sair o produto do
 *    estoque"): o estoque sai ao concluir, e a ocorrência já nasce "expedida".
 *
 * Sem a chave (`compras.devolucao_expedicao`), tudo como na onda 5: sai ao concluir, do local da compra.
 *
 * Quem chama `sincronizar()`: a emissão pela gaveta e pelo "emitir ao concluir", o cancelamento da
 * NF-e pela gaveta, o evento NFeAutorizada (consulta do recibo em outra tela) e a abertura da gaveta
 * (rede de segurança para a nota autorizada ou cancelada por outro caminho). Idempotente: só mexe no
 * estoque quando o estado da nota e o da ocorrência discordam.
 *
 * Tier 0 (ADR 0093): `business_id` explícito; o local de saída é conferido contra a empresa.
 */
final class ExpedicaoDaDevolucaoCompra
{
    public function __construct(private readonly ProductUtil $productUtil)
    {
    }

    /** A chave da onda 7 está ligada para esta empresa? Lista vazia = todas. */
    public static function ligadaPara(int $businessId): bool
    {
        if (! config('compras.devolucao_expedicao')) {
            return false;
        }
        $empresas = (array) config('compras.devolucao_expedicao_business_ids', []);

        return $empresas === [] || in_array($businessId, $empresas, true);
    }

    /**
     * Como a mercadoria desta compra vai sair: null (chave desligada: como antes), `conclusao` (sem
     * nota, ou sem a NF-e de devolução de compra ligada) ou `nota` (sai com a NF-e autorizada).
     */
    public function modo(int $businessId, Transaction $compra): ?string
    {
        if (! self::ligadaPara($businessId)) {
            return null;
        }
        $nfe = class_exists(\Modules\NfeBrasil\Services\DevolucaoCompraService::class)
            && \Modules\NfeBrasil\Services\DevolucaoCompraService::ligadaPara($businessId);
        if ($nfe && app(\Modules\NfeBrasil\Services\DevolucaoCompraService::class)->chaveDaCompra($businessId, (int) $compra->id) !== null) {
            return DevolucaoOcorrencia::EXPEDICAO_NOTA;
        }

        return DevolucaoOcorrencia::EXPEDICAO_CONCLUSAO;
    }

    /**
     * Confere os locais de saída pedidos (purchase_line_id → location_id): cada um tem de ser um
     * local desta empresa. Linha sem local fica com o local da compra.
     *
     * @param  array<int|string, mixed>  $locais
     * @return array<int, int> purchase_line_id → location_id
     */
    public function conferirLocais(int $businessId, array $locais): array
    {
        $pedidos = [];
        foreach ($locais as $linha => $local) {
            if ((int) $linha > 0 && (int) $local > 0) {
                $pedidos[(int) $linha] = (int) $local;
            }
        }
        if ($pedidos === []) {
            return [];
        }
        $daEmpresa = DB::table('business_locations')
            ->where('business_id', $businessId)
            ->whereIn('id', array_values(array_unique($pedidos)))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
        foreach ($pedidos as $local) {
            if (! in_array($local, $daEmpresa, true)) {
                throw new DevolucaoCompraRecusada('O local de saída escolhido não é desta empresa.');
            }
        }

        return $pedidos;
    }

    /**
     * Tira (sinal −1, a mercadoria sai) ou devolve (+1) ao estoque os itens da ocorrência, cada um no
     * local de saída dele (sem local: o da compra), com a função de estoque de sempre.
     */
    public function moverEstoque(int $businessId, DevolucaoOcorrencia $ocorrencia, Transaction $compra, int $sinal): void
    {
        $itens = DevolucaoOcorrenciaItem::withoutGlobalScope(ScopeByBusiness::class)
            ->where('devolucao_ocorrencia_itens.business_id', $businessId)
            ->where('devolucao_ocorrencia_itens.ocorrencia_id', $ocorrencia->id)
            ->join('purchase_lines as pl', 'pl.id', '=', 'devolucao_ocorrencia_itens.purchase_line_id')
            ->where('pl.transaction_id', $compra->id)
            ->orderBy('devolucao_ocorrencia_itens.id')
            ->get(['devolucao_ocorrencia_itens.quantidade', 'devolucao_ocorrencia_itens.destino_location_id', 'pl.product_id', 'pl.variation_id']);

        foreach ($itens as $item) {
            $quantidade = round((float) $item->quantidade, 4);
            if ($quantidade <= 0) {
                continue;
            }
            $local = $item->destino_location_id !== null ? (int) $item->destino_location_id : (int) $compra->location_id;
            // decreaseProductQuantity tira (novo − antigo): saída = (q, 0); volta = (0, q).
            $this->productUtil->decreaseProductQuantity(
                $item->product_id,
                $item->variation_id,
                $local,
                $sinal < 0 ? $quantidade : 0,
                $sinal < 0 ? 0 : $quantidade
            );
        }
    }

    /**
     * Acerta o estoque de uma ocorrência que sai com a nota pelo estado da NF-e de devolução:
     * autorizada e ainda não saiu → sai (estado "expedida"); saiu e a nota não vale mais (cancelada)
     * → volta (estado "concluida", a expedir de novo). Devolve 'saiu', 'voltou' ou null.
     */
    public function sincronizar(int $businessId, int $ocorrenciaId): ?string
    {
        return DB::transaction(function () use ($businessId, $ocorrenciaId) {
            $o = DevolucaoOcorrencia::withoutGlobalScope(ScopeByBusiness::class)
                ->where('business_id', $businessId)
                ->where('area', DevolucaoOcorrencia::AREA_COMPRA)
                ->lockForUpdate()
                ->find($ocorrenciaId);
            if ($o === null || $o->expedicao !== DevolucaoOcorrencia::EXPEDICAO_NOTA || ! $o->contaNoAcumulado()) {
                return null;
            }
            $autorizada = $this->notaAutorizada($businessId, $ocorrenciaId);
            $compra = Transaction::where('business_id', $businessId)->where('type', 'purchase')->find($o->origem_transaction_id);
            if ($compra === null) {
                return null;
            }

            if ($autorizada && $o->expedida_em === null) {
                $this->moverEstoque($businessId, $o, $compra, -1);
                $o->fill(['estado' => DevolucaoOcorrencia::ESTADO_EXPEDIDA, 'expedida_em' => now()])->save();
                Log::info('DevolucaoCompra.expedida', ['business_id' => $businessId, 'ocorrencia_id' => $ocorrenciaId]);

                return 'saiu';
            }
            if (! $autorizada && $o->expedida_em !== null) {
                $this->moverEstoque($businessId, $o, $compra, 1);
                $o->fill(['estado' => DevolucaoOcorrencia::ESTADO_CONCLUIDA, 'expedida_em' => null])->save();
                Log::info('DevolucaoCompra.expedicao_desfeita', ['business_id' => $businessId, 'ocorrencia_id' => $ocorrenciaId]);

                return 'voltou';
            }

            return null;
        });
    }

    /** A NF-e de devolução da ocorrência está autorizada (e não cancelada)? */
    public function notaAutorizada(int $businessId, int $ocorrenciaId): bool
    {
        if (! class_exists(\Modules\NfeBrasil\Services\DevolucaoCompraService::class)) {
            return false;
        }
        $nota = app(\Modules\NfeBrasil\Services\DevolucaoCompraService::class)->nfeDaOcorrencia($businessId, $ocorrenciaId);

        return $nota !== null && $nota->status === 'autorizada';
    }

    /**
     * Para a gaveta: como a mercadoria sai e se já saiu, e de quais locais.
     *
     * @return array{modo:string, saiu:bool, expedida_em:?string, texto:string, locais:list<string>}|null
     */
    public function resumo(int $businessId, DevolucaoOcorrencia $o, int $localDaCompra): ?array
    {
        if (! $o->contaNoAcumulado() && $o->estado !== DevolucaoOcorrencia::ESTADO_CANCELADA) {
            return null;
        }
        $modo = $o->expedicao ?? 'conclusao_antiga';
        $locais = DB::table('devolucao_ocorrencia_itens as i')
            ->join('business_locations as l', function ($j) use ($localDaCompra) {
                $j->on('l.id', '=', DB::raw('COALESCE(i.destino_location_id, '.(int) $localDaCompra.')'))->on('l.business_id', '=', 'i.business_id');
            })
            ->where('i.business_id', $businessId)
            ->where('i.ocorrencia_id', $o->id)
            ->distinct()
            ->orderBy('l.name')
            ->pluck('l.name')
            ->map(fn ($n) => (string) $n)
            ->all();
        $saiu = $o->estoqueSaiu();
        $texto = match (true) {
            $o->estado === DevolucaoOcorrencia::ESTADO_CANCELADA => 'Devolução cancelada: a mercadoria que tinha saído voltou ao estoque.',
            $modo === DevolucaoOcorrencia::EXPEDICAO_NOTA && ! $saiu => 'A expedir: o estoque sai quando a NF-e de devolução for autorizada.',
            $modo === DevolucaoOcorrencia::EXPEDICAO_NOTA => 'Expedida com a NF-e de devolução: o estoque saiu na autorização.',
            $modo === DevolucaoOcorrencia::EXPEDICAO_CONCLUSAO => 'Compra sem nota: o estoque saiu ao concluir.',
            default => 'O estoque saiu ao concluir, do local da compra.',
        };

        return [
            'modo' => $modo,
            'saiu' => $saiu,
            'expedida_em' => $o->expedida_em?->format('d/m/Y H:i'),
            'texto' => $texto,
            'locais' => $locais,
        ];
    }
}

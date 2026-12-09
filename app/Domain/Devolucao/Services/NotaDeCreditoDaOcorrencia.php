<?php

declare(strict_types=1);

namespace App\Domain\Devolucao\Services;

use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\Domain\Devolucao\Models\DevolucaoOcorrenciaItem;
use App\Exceptions\SellReturnExceedsSold;
use App\Scopes\ScopeByBusiness;
use Illuminate\Support\Facades\Schema;

/**
 * O "Abater" do lado fiscal (Devolução V3.2, onda 4; decisões do Luiz em 2026-12-08).
 *
 * Quem decide o caminho do abatimento é a nota da venda:
 *  - `nota`: a venda tem UMA NF-e modelo 55 autorizada e a Nota de Crédito (finNFe 5, tpNFCredito
 *    04 · redução de valores) está ligada para a empresa → a nota sai depois da NF-e de devolução;
 *  - `financeiro`: venda sem NF-e 55 autorizada (sem nota, só NFC-e, nota cancelada) → o
 *    abatimento só tira valor no financeiro, sem documento fiscal ("mesmo sem nota os
 *    procedimentos internos continuam");
 *  - `bloqueado`: a venda tem NF-e 55 autorizada, mas a Nota de Crédito ainda não foi liberada
 *    (chave `fiscal.nota_credito` desligada até o contador e o Wagner validarem), ou a nota da venda
 *    é ambígua (mais de uma, separada, a caminho). O "Abater" não aparece / é recusado.
 *
 * Sem ICMS (decisão 2): a nota leva o valor e o IBS/CBS proporcionais, como a NT 2025.002 permite
 * para o tipo 04. A montagem fica no NfeBrasil (`DevolucaoService::dadosDaNotaDeCredito`).
 *
 * Tier 0: tudo pelo `$businessId` recebido.
 */
final class NotaDeCreditoDaOcorrencia
{
    public const MODO_NOTA = 'nota';

    public const MODO_FINANCEIRO = 'financeiro';

    public const MODO_BLOQUEADO = 'bloqueado';

    /**
     * @return array{modo:string, motivo:?string, nota:?string}
     */
    public function situacao(int $businessId, int $vendaId): array
    {
        if (! $this->temFiscal()) {
            return ['modo' => self::MODO_FINANCEIRO, 'motivo' => 'Venda sem nota: o abatimento fica só no financeiro, sem documento fiscal.', 'nota' => null];
        }

        return app(\Modules\NfeBrasil\Services\DevolucaoService::class)->situacaoParaCredito($businessId, $vendaId);
    }

    /** Recusa o abatimento quando o modo é `bloqueado`. */
    public function exigirAbatimento(int $businessId, int $vendaId): void
    {
        $s = $this->situacao($businessId, $vendaId);
        if ($s['modo'] === self::MODO_BLOQUEADO) {
            throw new SellReturnExceedsSold((string) $s['motivo']);
        }
    }

    /** A ocorrência tem item "abater" e a venda pede a Nota de Crédito? */
    public function precisaDeNota(int $businessId, DevolucaoOcorrencia $ocorrencia): bool
    {
        return $this->temAbater($businessId, (int) $ocorrencia->id)
            && $this->situacao($businessId, (int) $ocorrencia->origem_transaction_id)['modo'] === self::MODO_NOTA;
    }

    /**
     * A Nota de Crédito que vale para a ocorrência (autorizada ou a caminho), se houver. Lê o
     * banco a cada chamada: depois de `emitir` a resposta muda.
     *
     * @phpstan-impure
     *
     * @return array{id:int, numero:string, serie:string, status:string, chave:?string}|null
     */
    public function valendo(int $businessId, int $ocorrenciaId): ?array
    {
        if (! $this->temFiscal()) {
            return null;
        }
        $nota = app(\Modules\NfeBrasil\Services\DevolucaoService::class)->notaDeCreditoDaOcorrencia($businessId, $ocorrenciaId);

        return $nota === null ? null : [
            'id' => (int) $nota->id,
            'numero' => (string) $nota->numero,
            'serie' => (string) $nota->serie,
            'status' => (string) $nota->status,
            'chave' => $nota->chave_44 === null ? null : (string) $nota->chave_44,
        ];
    }

    /** A última tentativa recusada (rejeição, erro de envio), para a gaveta mostrar o motivo. */
    public function ultimaRecusa(int $businessId, int $ocorrenciaId): ?string
    {
        if (! $this->temFiscal()) {
            return null;
        }
        $nota = app(\Modules\NfeBrasil\Services\DevolucaoService::class)->ultimaRecusaDaNotaDeCredito($businessId, $ocorrenciaId);
        if ($nota === null) {
            return null;
        }
        $motivo = trim((string) ($nota->motivo ?? ''));

        return $motivo !== '' ? $motivo : "Tentativa {$nota->numero}: {$nota->status}.";
    }

    /** Cancelar a ocorrência com Nota de Crédito valendo é recusado (como a NF-e de devolução). */
    public function travarCancelamento(int $businessId, DevolucaoOcorrencia $ocorrencia): void
    {
        $nota = $this->valendo($businessId, (int) $ocorrencia->id);
        if ($nota !== null) {
            throw new SellReturnExceedsSold(
                "A ocorrência {$ocorrencia->numero} tem a Nota de Crédito {$nota['numero']} ({$nota['status']}): cancele a nota no Fiscal antes."
            );
        }
    }

    /**
     * Emite a Nota de Crédito da ocorrência. Nunca lança: devolve o resultado para a tela.
     *
     * @return array{ok:bool, mensagem:string, numero?:string, status?:string}
     */
    public function emitir(int $businessId, int $ocorrenciaId): array
    {
        if (! $this->temFiscal()) {
            return ['ok' => false, 'mensagem' => 'O módulo fiscal não está disponível.'];
        }
        try {
            $nota = app(\Modules\NfeBrasil\Services\DevolucaoService::class)->emitirNotaDeCreditoDaOcorrencia($businessId, $ocorrenciaId);
        } catch (\RuntimeException $e) {
            return ['ok' => false, 'mensagem' => $e->getMessage()];
        }

        return [
            'ok' => in_array((string) $nota->status, ['autorizada', 'pendente', 'enviando', 'contingencia'], true),
            'mensagem' => "Nota de Crédito {$nota->numero}: {$nota->status}.",
            'numero' => (string) $nota->numero,
            'status' => (string) $nota->status,
        ];
    }

    private function temAbater(int $businessId, int $ocorrenciaId): bool
    {
        return DevolucaoOcorrenciaItem::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->where('ocorrencia_id', $ocorrenciaId)
            ->where('resolucao', DevolucaoOcorrenciaItem::RESOLUCAO_ABATER)
            ->exists();
    }

    private function temFiscal(): bool
    {
        return class_exists(\Modules\NfeBrasil\Services\DevolucaoService::class) && Schema::hasTable('nfe_emissoes');
    }
}

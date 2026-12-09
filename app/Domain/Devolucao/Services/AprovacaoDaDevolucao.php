<?php

declare(strict_types=1);

namespace App\Domain\Devolucao\Services;

use App\Business;
use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\Exceptions\SellReturnExceedsSold;

/**
 * Aprovação por valor da devolução — alçada (Devolução V3.2 onda 5, 2026-12-09, decisão do Luiz).
 *
 * A empresa define um limite (`business.common_settings.devolucao_alcada_valor`; vazio = sem
 * alçada, como antes). Devolução com total ACIMA do limite só é confirmada ou concluída por quem
 * pode aprovar (o administrador da empresa ou quem tem a permissão `sell_return.aprovar`), ou depois
 * de aprovada. Os demais salvam o rascunho e pedem a aprovação; quem aprova aprova pela gaveta.
 *
 * A aprovação vale até o total aprovado: o rascunho editado para mais pede outra. Aprovar não mexe
 * em estoque nem em valor (só grava quem, quando e até quanto). Tier 0: empresa explícita.
 */
final class AprovacaoDaDevolucao
{
    public const PERMISSAO = 'sell_return.aprovar';

    public const VALOR_MAXIMO = 99999999.99;

    /** O limite da empresa; null = sem alçada. */
    public function limite(int $businessId): ?float
    {
        // value() lê a coluna crua (o cast "array" do model não roda): JSON em texto.
        $bruto = Business::query()->whereKey($businessId)->value('common_settings');
        $config = is_array($bruto) ? $bruto : (array) json_decode((string) $bruto, true);
        $valor = $config['devolucao_alcada_valor'] ?? null;

        return is_numeric($valor) && (float) $valor > 0 ? round((float) $valor, 2) : null;
    }

    /** Grava o limite; null tira a alçada. */
    public function salvarLimite(int $businessId, ?float $valor): void
    {
        if ($valor !== null && ($valor <= 0 || $valor > self::VALOR_MAXIMO)) {
            throw new SellReturnExceedsSold('O limite da aprovação tem de ser maior que zero (ou ficar vazio, sem aprovação).');
        }
        $business = Business::query()->findOrFail($businessId);
        $config = (array) ($business->common_settings ?? []);
        if ($valor === null) {
            unset($config['devolucao_alcada_valor']);
        } else {
            $config['devolucao_alcada_valor'] = round($valor, 2);
        }
        $business->common_settings = $config;
        $business->save();
    }

    /** O usuário logado aprova devoluções desta empresa? */
    public static function podeAprovar(int $businessId): bool
    {
        $user = auth()->user();
        if ($user === null || (int) $user->business_id !== $businessId) {
            return false;
        }

        return $user->hasRole('Admin#'.$businessId) || $user->can(self::PERMISSAO);
    }

    /** Este total passa do limite da empresa? */
    public function exige(int $businessId, float $total): bool
    {
        $limite = $this->limite($businessId);

        return $limite !== null && round($total, 2) > $limite;
    }

    /** A ocorrência está aprovada para o total que tem agora? */
    public function aprovadaParaOTotal(DevolucaoOcorrencia $o): bool
    {
        return $o->getAttribute('aprovada_em') !== null
            && $o->getAttribute('aprovada_total') !== null
            && round((float) $o->total, 2) <= round((float) $o->getAttribute('aprovada_total'), 2) + 0.005;
    }

    /**
     * Antes de confirmar ou concluir: acima do limite, sem aprovação válida e sem poder aprovar,
     * recusa (nada é gravado; a tela oferece "Pedir aprovação").
     */
    public function conferir(int $businessId, DevolucaoOcorrencia $o): void
    {
        $total = (float) $o->total;
        if (! $this->exige($businessId, $total) || $this->aprovadaParaOTotal($o) || self::podeAprovar($businessId)) {
            return;
        }
        $limite = number_format((float) $this->limite($businessId), 2, ',', '.');
        $valor = number_format($total, 2, ',', '.');

        throw new SellReturnExceedsSold("Esta devolução de {$valor} passa do limite de {$limite} da empresa: precisa de aprovação. Salve o rascunho com \"Pedir aprovação\"; quem aprova aprova pela lista de devoluções.");
    }

    /** Marca o pedido de aprovação no rascunho (o que aparece para quem aprova). */
    public function pedir(int $businessId, DevolucaoOcorrencia $o, int $userId): DevolucaoOcorrencia
    {
        $this->exigirRascunhoDaEmpresa($businessId, $o);
        $o->setAttribute('aprovacao_pedida_em', now());
        $o->setAttribute('aprovacao_pedida_por', $userId > 0 ? $userId : null);
        $o->save();

        return $o;
    }

    /** Aprova o rascunho até o total de agora. Só quem pode aprovar. */
    public function aprovar(int $businessId, DevolucaoOcorrencia $o, int $userId): DevolucaoOcorrencia
    {
        $this->exigirRascunhoDaEmpresa($businessId, $o);
        if (! self::podeAprovar($businessId)) {
            throw new SellReturnExceedsSold('Só o administrador ou quem tem a permissão de aprovar devoluções aprova.');
        }
        $o->setAttribute('aprovada_em', now());
        $o->setAttribute('aprovada_por', $userId > 0 ? $userId : null);
        $o->setAttribute('aprovada_total', round((float) $o->total, 4));
        $o->save();

        return $o;
    }

    /**
     * Situação para a tela (registro e gaveta).
     *
     * @return array{limite: ?float, exige: bool, pode_aprovar: bool, pedida_em: ?string, aprovada_em: ?string, aprovada_total: ?float, aprovada: bool}
     */
    public function situacao(int $businessId, ?DevolucaoOcorrencia $o = null): array
    {
        $limite = $this->limite($businessId);
        $aprovadaTotal = $o?->getAttribute('aprovada_total');

        return [
            'limite' => $limite,
            'exige' => $o !== null && $this->exige($businessId, (float) $o->total),
            'pode_aprovar' => self::podeAprovar($businessId),
            'pedida_em' => $o?->getAttribute('aprovacao_pedida_em') === null ? null : (string) $o->getAttribute('aprovacao_pedida_em'),
            'aprovada_em' => $o?->getAttribute('aprovada_em') === null ? null : (string) $o->getAttribute('aprovada_em'),
            'aprovada_total' => $aprovadaTotal === null ? null : round((float) $aprovadaTotal, 2),
            'aprovada' => $o !== null && $this->aprovadaParaOTotal($o),
        ];
    }

    private function exigirRascunhoDaEmpresa(int $businessId, DevolucaoOcorrencia $o): void
    {
        if ((int) $o->business_id !== $businessId) {
            throw new SellReturnExceedsSold('Devolução não encontrada nesta empresa.');
        }
        if ($o->estado !== DevolucaoOcorrencia::ESTADO_RASCUNHO) {
            throw new SellReturnExceedsSold("A ocorrência {$o->numero} não está em rascunho: a aprovação é antes de confirmar.");
        }
    }
}

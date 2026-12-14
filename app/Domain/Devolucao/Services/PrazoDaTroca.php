<?php

declare(strict_types=1);

namespace App\Domain\Devolucao\Services;

use App\Business;
use App\Domain\Devolucao\Models\DevolucaoOcorrenciaItem;
use App\Exceptions\SellReturnExceedsSold;
use App\Transaction;
use Carbon\Carbon;

/**
 * Prazo da troca no balcão (Devolução V3.2 onda 4, 2026-12-09 — comparação por setor, vestuário e
 * comércio; pendência do briefing do Vestuário "regra de prazo da troca no balcão").
 *
 * A empresa define em quantos dias, contados da data da venda, aceita a TROCA por desistência
 * (`business.common_settings.devolucao_troca_dias`; vazio = sem prazo, como antes). Só o motivo
 * "desistencia" respeita o prazo: é a política da loja. Defeito, divergência e os demais são direito
 * do cliente (garantia legal) e nunca são barrados por aqui.
 *
 * Fora do prazo, a alçada é do administrador da empresa (FLUXOS-POR-TIPO-E-PORTE §4.2: "troca fora
 * do prazo pede dono ou gerente"): ele conclui; os demais recebem o aviso e o bloqueio.
 *
 * Só configuração e conferência: não mexe em estoque nem em valor. Tier 0: empresa explícita.
 */
final class PrazoDaTroca
{
    public const DIAS_MAXIMO = 365;

    /** Motivos que respeitam o prazo da troca. */
    public const MOTIVOS_COM_PRAZO = ['desistencia'];

    public function dias(int $businessId): ?int
    {
        // value() lê a coluna crua (o cast "array" do model não roda): JSON em texto.
        $bruto = Business::query()->whereKey($businessId)->value('common_settings');
        $config = is_array($bruto) ? $bruto : (array) json_decode((string) $bruto, true);
        $dias = $config['devolucao_troca_dias'] ?? null;

        return is_numeric($dias) && (int) $dias >= 1 && (int) $dias <= self::DIAS_MAXIMO ? (int) $dias : null;
    }

    /** Grava o prazo; nulo tira o prazo. */
    public function salvar(int $businessId, ?int $dias): void
    {
        if ($dias !== null && ($dias < 1 || $dias > self::DIAS_MAXIMO)) {
            throw new SellReturnExceedsSold('O prazo da troca vai de 1 a '.self::DIAS_MAXIMO.' dias (ou fica vazio, sem prazo).');
        }
        $business = Business::query()->findOrFail($businessId);
        $config = (array) ($business->common_settings ?? []);
        if ($dias === null) {
            unset($config['devolucao_troca_dias']);
        } else {
            $config['devolucao_troca_dias'] = $dias;
        }
        $business->common_settings = $config;
        $business->save();
    }

    /**
     * Como está a venda em relação ao prazo (para a tela e para o servidor).
     *
     * @return array{dias: ?int, dias_da_venda: int, vencido: bool, pode_fora_do_prazo: bool}
     */
    public function situacao(int $businessId, Transaction $venda, ?Carbon $hoje = null): array
    {
        $dias = $this->dias($businessId);
        $hoje ??= Carbon::today();
        $diasDaVenda = (int) Carbon::parse((string) $venda->getAttribute('transaction_date'))->startOfDay()->diffInDays($hoje->copy()->startOfDay(), false);

        return [
            'dias' => $dias,
            'dias_da_venda' => max(0, $diasDaVenda),
            'vencido' => $dias !== null && $diasDaVenda > $dias,
            'pode_fora_do_prazo' => self::podeForaDoPrazo($businessId),
        ];
    }

    /**
     * Recusa a ocorrência quando algum item por desistência está fora do prazo e o usuário não tem a
     * alçada. Chamado pelo servidor ao concluir (a tela só avisa).
     *
     * @param  list<array{motivo?: ?string, resolucao?: string}>  $itens
     */
    public function conferir(int $businessId, Transaction $venda, array $itens): void
    {
        $situacao = $this->situacao($businessId, $venda);
        if (! $situacao['vencido'] || $situacao['pode_fora_do_prazo']) {
            return;
        }
        foreach ($itens as $item) {
            if (in_array($item['motivo'] ?? null, self::MOTIVOS_COM_PRAZO, true)
                && ($item['resolucao'] ?? DevolucaoOcorrenciaItem::RESOLUCAO_DEVOLVER) !== DevolucaoOcorrenciaItem::RESOLUCAO_NAO_ENTRA) {
                throw new SellReturnExceedsSold(
                    "A troca por desistência vale até {$situacao['dias']} dias da venda, e esta venda tem {$situacao['dias_da_venda']}. "
                    .'Fora do prazo, só o administrador da empresa conclui.'
                );
            }
        }
    }

    /** Alçada para trocar fora do prazo: o administrador da empresa. */
    public static function podeForaDoPrazo(int $businessId): bool
    {
        $user = auth()->user();
        if ($user === null) {
            return false;
        }

        return $user->hasRole('Admin#'.$businessId);
    }
}

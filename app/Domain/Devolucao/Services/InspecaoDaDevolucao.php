<?php

declare(strict_types=1);

namespace App\Domain\Devolucao\Services;

use App\Business;
use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\Domain\Devolucao\Models\DevolucaoOcorrenciaItem;
use App\Exceptions\SellReturnExceedsSold;
use App\Transaction;
use App\Scopes\ScopeByBusiness;

/**
 * Inspeção no recebimento da devolução (Devolução V3.2 onda 5, 2026-12-09, decisão do Luiz).
 *
 * Quem recebe a mercadoria dá o laudo de cada item que volta: Conforme (está como o cliente disse),
 * Avariado (chegou danificado: vai para Perdas, qualquer que fosse o depósito do motivo) ou Sem
 * defeito constatado (o cliente alegou defeito e não se achou: a gaveta avisa). E uma observação.
 *
 * A empresa pode tornar a inspeção obrigatória (`business.common_settings.devolucao_inspecao_obrigatoria`):
 * então nenhum item "Devolver" é recebido sem laudo. Desligada (padrão), o laudo é opcional, como antes.
 *
 * Só itens "Devolver" (refazer e abater não voltam ao estoque). O laudo é gravado ANTES do recebimento,
 * na mesma transação: Avariado muda o destino para Perdas antes de o estoque andar. Tier 0: empresa
 * explícita em toda leitura e escrita.
 */
final class InspecaoDaDevolucao
{
    public const CONFORME = 'conforme';

    public const AVARIADO = 'avariado';

    public const SEM_DEFEITO = 'sem_defeito';

    public const CONDICOES = [
        self::CONFORME => 'Conforme',
        self::AVARIADO => 'Avariado',
        self::SEM_DEFEITO => 'Sem defeito constatado',
    ];

    public function obrigatoria(int $businessId): bool
    {
        // value() lê a coluna crua (o cast "array" do model não roda): JSON em texto.
        $bruto = Business::query()->whereKey($businessId)->value('common_settings');
        $config = is_array($bruto) ? $bruto : (array) json_decode((string) $bruto, true);

        return (bool) ($config['devolucao_inspecao_obrigatoria'] ?? false);
    }

    public function salvarObrigatoria(int $businessId, bool $obrigatoria): void
    {
        $business = Business::query()->findOrFail($businessId);
        $config = (array) ($business->common_settings ?? []);
        if ($obrigatoria) {
            $config['devolucao_inspecao_obrigatoria'] = true;
        } else {
            unset($config['devolucao_inspecao_obrigatoria']);
        }
        $business->common_settings = $config;
        $business->save();
    }

    /**
     * Grava os laudos dos itens "Devolver" da ocorrência aguardando o recebimento.
     *
     * @param  array<int, array{condicao: string, obs?: string|null}>  $laudos  por id do item
     */
    public function registrar(int $businessId, DevolucaoOcorrencia $o, array $laudos, int $userId): void
    {
        if ((int) $o->business_id !== $businessId) {
            throw new SellReturnExceedsSold('Devolução não encontrada nesta empresa.');
        }
        if ($laudos === []) {
            return;
        }
        $itens = $this->itensDevolver($businessId, (int) $o->id)->keyBy('id');
        // A perda é baixada no local da venda (DestinoDaDevolucao): o item avariado aponta para lá.
        $localDaVenda = (int) Transaction::query()->where('business_id', $businessId)->whereKey((int) $o->origem_transaction_id)->value('location_id');
        foreach ($laudos as $itemId => $laudo) {
            $item = $itens->get((int) $itemId);
            if ($item === null) {
                throw new SellReturnExceedsSold('A inspeção aponta para um item que não volta nesta devolução.');
            }
            $this->gravar($item, $laudo, $userId, $localDaVenda);
        }
    }

    /**
     * Balcão (concluir com a mercadoria na mão): o laudo vem por linha da venda e vale para as
     * partes "Devolver" daquela linha.
     *
     * @param  array<int, array{condicao: string, obs?: string|null}>  $porLinha  por sell_line_id
     */
    public function registrarPorLinha(int $businessId, DevolucaoOcorrencia $o, array $porLinha, int $userId): void
    {
        if ($porLinha === []) {
            return;
        }
        $itens = $this->itensDevolver($businessId, (int) $o->id);
        $laudos = [];
        foreach ($itens as $item) {
            $laudo = $porLinha[(int) $item->transaction_sell_line_id] ?? null;
            if ($laudo !== null) {
                $laudos[(int) $item->id] = $laudo;
            }
        }
        $linhasQueVoltam = $itens->map(fn (DevolucaoOcorrenciaItem $i) => (int) $i->transaction_sell_line_id)->all();
        foreach (array_keys($porLinha) as $linha) {
            if (! in_array((int) $linha, $linhasQueVoltam, true)) {
                throw new SellReturnExceedsSold('A inspeção aponta para um item que não volta nesta devolução.');
            }
        }
        $this->registrar($businessId, $o, $laudos, $userId);
    }

    /** Com a inspeção obrigatória, todo item "Devolver" precisa do laudo antes de receber. */
    public function conferirCompleta(int $businessId, DevolucaoOcorrencia $o): void
    {
        if (! $this->obrigatoria($businessId)) {
            return;
        }
        $faltam = $this->itensDevolver($businessId, (int) $o->id)->filter(fn (DevolucaoOcorrenciaItem $i) => $i->getAttribute('inspecao_condicao') === null)->count();
        if ($faltam > 0) {
            throw new SellReturnExceedsSold($faltam === 1
                ? 'A inspeção é obrigatória nesta empresa: falta o laudo de 1 item.'
                : "A inspeção é obrigatória nesta empresa: falta o laudo de {$faltam} itens.");
        }
    }

    /** @param  array{condicao: string, obs?: string|null}  $laudo */
    private function gravar(DevolucaoOcorrenciaItem $item, array $laudo, int $userId, int $localDaVenda): void
    {
        $condicao = (string) $laudo['condicao'];
        if (! array_key_exists($condicao, self::CONDICOES)) {
            throw new SellReturnExceedsSold('Condição da inspeção inválida: Conforme, Avariado ou Sem defeito constatado.');
        }
        $obs = trim((string) ($laudo['obs'] ?? ''));
        $item->setAttribute('inspecao_condicao', $condicao);
        $item->setAttribute('inspecao_obs', $obs === '' ? null : mb_substr($obs, 0, 255));
        $item->setAttribute('inspecionado_em', now());
        $item->setAttribute('inspecionado_por', $userId > 0 ? $userId : null);
        // Avariado não volta para venda: vai para Perdas (entra no local da venda e sai no ajuste de perda).
        if ($condicao === self::AVARIADO) {
            $item->destino_tipo = DevolucaoOcorrenciaItem::DESTINO_PERDA;
            if ($localDaVenda > 0) {
                $item->destino_location_id = $localDaVenda;
            }
        }
        $item->save();
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, DevolucaoOcorrenciaItem> */
    private function itensDevolver(int $businessId, int $ocorrenciaId)
    {
        return DevolucaoOcorrenciaItem::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->where('ocorrencia_id', $ocorrenciaId)
            ->where(fn ($q) => $q->whereNull('resolucao')->orWhere('resolucao', DevolucaoOcorrenciaItem::RESOLUCAO_DEVOLVER))
            ->orderBy('id')
            ->get();
    }
}

<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\Entrega;
use Modules\ComunicacaoVisual\Entities\EntregaItem;
use Modules\ComunicacaoVisual\Entities\Os;

/**
 * Entrega em partes (US-COMVIS-028): o que saiu, quem recebeu e o que falta, peça por peça.
 *
 *   falta da peça = quantidade da OS − Σ entregue + Σ que voltou por avaria ou extravio
 *
 * Não entrega mais do que falta nem devolve mais do que saiu. Com uma entrega registrada, a OS só pode ser
 * concluída quando não falta nada. Não mexe em estoque, preço nem venda. Tier 0 (ADR 0093): filtra `$businessId`.
 */
final class EntregasDaOs
{
    /** @param array<int, int> $itens os_item_id => quantidade */
    public function registrar(int $businessId, int $osId, string $tipo, array $itens, ?string $recebidoPor, int $volumes, ?string $observacoes, ?int $userId, array $envio = []): Entrega
    {
        $itens = array_filter(array_map('intval', $itens), fn (int $q) => $q !== 0);
        $recebidoPor = trim((string) $recebidoPor);
        $observacoes = trim((string) $observacoes);
        if (! in_array($tipo, ['entrega', 'avaria'], true) || $itens === [] || min($itens) < 0) {
            throw new \DomainException('Diga quantas peças de cada item.');
        }
        if ($tipo === 'entrega' && $recebidoPor === '') {
            throw new \DomainException('Informe quem recebeu.');
        }
        if ($tipo === 'avaria' && $observacoes === '') {
            throw new \DomainException('Conte o que aconteceu com a peça.');
        }
        if ($volumes < 1 || $volumes > 999) {
            throw new \DomainException('Os volumes vão de 1 a 999.');
        }

        return DB::transaction(function () use ($businessId, $osId, $tipo, $itens, $recebidoPor, $volumes, $observacoes, $userId, $envio) {
            $os = Os::query()->where('comvis_os.business_id', $businessId)->whereKey($osId)->lockForUpdate()->first()
                ?? throw (new ModelNotFoundException)->setModel(Os::class, [$osId]);
            if (in_array($os->status_etapa, ['arte', 'concluida', 'cancelada'], true)) {
                throw new \DomainException($os->status_etapa === 'arte' ? 'A OS ainda está na arte: não há peça para entregar.' : "A ".NumeroDaOs::com($os->numero)." está encerrada.");
            }
            $saldo = $this->saldo($businessId, $osId);
            foreach ($itens as $id => $qtd) {
                $peca = $saldo[$id] ?? throw new \DomainException('Há uma peça que não é desta OS.');
                $limite = $tipo === 'entrega' ? $peca['falta'] : $peca['entregue'];
                if ($qtd > $limite) {
                    throw new \DomainException($tipo === 'entrega'
                        ? "De \"{$peca['descricao']}\" falta entregar {$limite}, não {$qtd}."
                        : "De \"{$peca['descricao']}\" só saíram {$limite}.");
                }
            }
            $entrega = Entrega::create(['business_id' => $businessId, 'os_id' => $osId, 'tipo' => $tipo,
                'recebido_por' => $recebidoPor !== '' ? mb_substr($recebidoPor, 0, 120) : null, 'volumes' => $volumes,
                'observacoes' => $observacoes !== '' ? mb_substr($observacoes, 0, 500) : null, 'user_id' => $userId]
                + ($tipo === 'entrega' ? array_intersect_key($envio, ['transportadora' => 1, 'rastreio' => 1]) : []));
            foreach ($itens as $id => $qtd) {
                EntregaItem::create(['business_id' => $businessId, 'entrega_id' => $entrega->id, 'os_item_id' => $id, 'quantidade' => $qtd]);
            }

            return $entrega;
        });
    }

    /** @return array<int, array{id: int, descricao: string, quantidade: int, entregue: int, falta: int}> por id do item */
    public function saldo(int $businessId, int $osId): array
    {
        $mov = DB::table('comvis_entrega_itens as ei')->join('comvis_entregas as e', fn ($j) => $j->on('e.id', '=', 'ei.entrega_id')->on('e.business_id', '=', 'ei.business_id'))
            ->where('ei.business_id', $businessId)->where('e.os_id', $osId)
            ->groupBy('ei.os_item_id')->selectRaw("ei.os_item_id, SUM(CASE WHEN e.tipo = 'entrega' THEN ei.quantidade ELSE -ei.quantidade END) as n")
            ->pluck('n', 'ei.os_item_id');

        return DB::table('comvis_os_itens')->where('business_id', $businessId)->where('os_id', $osId)->orderBy('ordem')->orderBy('id')
            ->get(['id', 'descricao', 'quantidade'])->mapWithKeys(fn ($i) => [(int) $i->id => [
                'id' => (int) $i->id, 'descricao' => (string) $i->descricao, 'quantidade' => (int) $i->quantidade,
                'entregue' => $e = (int) ($mov[$i->id] ?? 0), 'falta' => (int) $i->quantidade - $e,
            ]])->all();
    }

    /** Peças que faltam numa OS que já teve entrega registrada (vazio = pode concluir). @return list<string> */
    public function faltaParaConcluir(int $businessId, int $osId): array
    {
        if (! DB::table('comvis_entregas')->where('business_id', $businessId)->where('os_id', $osId)->exists()) {
            return [];
        }

        return array_values(array_map(fn (array $p) => "{$p['falta']} de \"{$p['descricao']}\"", array_filter($this->saldo($businessId, $osId), fn (array $p) => $p['falta'] > 0)));
    }
}

<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services\Recursos;

use Modules\OficinaAuto\Entities\ServiceOrder;

/** Blocos a mais na folha da OS, só das funções que a empresa ligou. */
final class ExtrasDaImpressao
{
    public function __construct(private readonly RecursosDaOficina $recursos, private readonly FichaDaOs $ficha) {}

    /** @return array<string,list<string>> título do bloco => linhas */
    public function da(ServiceOrder $os): array
    {
        $on = array_flip($this->recursos->ligados((int) $os->business_id));
        if ($on === []) {
            return [];
        }
        $f = $this->ficha->os($os);
        $itens = $this->ficha->itens($os);
        $blocos = [];
        if (isset($on['entrega'])) {
            $blocos['Entrada e retirada'] = array_values(array_filter([
                $f->objetos_deixados ? "Objetos deixados no veículo: {$f->objetos_deixados}" : null,
                $f->deixado_por ? "Deixado por: {$f->deixado_por}" : null, $f->retirado_por ? "Retirado por: {$f->retirado_por}" : null]));
        }
        if (isset($on['pecas'])) {
            $blocos['Peças'] = $itens->filter(fn ($p) => $p->ficha->condicao !== null || $p->ficha->peca_velha !== null || $p->ficha->origem === 'cliente')
                ->map(fn ($p) => $p->item->descricao.': '.implode(', ', array_filter([$p->ficha->origem === 'cliente' ? 'trazida pelo cliente' : null, $p->ficha->condicao,
                    $p->ficha->peca_velha !== null ? 'peça antiga: '.$p->ficha->peca_velha : null])))->values()->all();
        }
        if (isset($on['garantia'])) {
            $km = $itens->pluck('ficha.garantia_km', 'item.id');
            $blocos['Garantia'] = array_map(fn ($g) => "{$g['descricao']}: {$g['dias']} dias".($km[$g['item']] ? ' ou '.number_format((int) $km[$g['item']], 0, ',', '.').' km' : '')
                .($g['ate'] ? ", até {$g['ate']}" : ' a partir da entrega'), app(GarantiaDaOs::class)->daOs($os));
        }

        return array_filter($blocos);
    }
}

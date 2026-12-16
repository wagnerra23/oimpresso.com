<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services\Jana;

use App\Contracts\Jana\EncontraAoLado;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Http\Middleware\ComunicacaoVisualLiberado;

/**
 * Acha o orçamento da gráfica pelo que a pessoa pediu na conversa da Jana (UC-JUNICA-31): o número
 * ("ORC-2026-00012", "orçamento 12", "12") ou o nome do cliente ("o orçamento do João"). Os portões
 * são os do {@see OrcamentoAoLado}; a ficha confere de novo ao abrir.
 */
final class OrcamentoEncontradoAoLado implements EncontraAoLado
{
    public function tipo(): string
    {
        return 'orcamento_grafica';
    }

    public function comoPedir(): string
    {
        return 'orcamento_grafica (orçamento da gráfica, pelo número, como "orçamento 12", ou pelo nome do cliente)';
    }

    public function encontrar(Authorizable $usuario, int $businessId, string $pedido, int $limite): array
    {
        $pode = $usuario->can('superadmin') || $usuario->can('comvis.orcamento.view') || $usuario->can('comvis.orcamento.create');
        $pedido = trim($pedido);
        if ($businessId <= 0 || $limite <= 0 || $pedido === '' || ! $pode || ! ComunicacaoVisualLiberado::pacoteAtivo($businessId)) {
            return [];
        }
        $base = fn () => DB::table('comvis_orcamentos as o')
            ->where('o.business_id', $businessId)
            ->whereNull('o.deleted_at')
            ->orderByDesc('o.id')
            ->limit($limite);
        $ids = fn ($q) => $q->pluck('o.id')->map(fn ($id) => (int) $id)->all();

        $exato = $ids($base()->where('o.numero', mb_strtoupper($pedido)));
        if ($exato !== []) {
            return $exato;
        }
        // Só o número ("12", "orçamento 12", "orc 12"): pode haver um por ano, e aí a Jana pergunta qual.
        if (preg_match('/^(?:(?:o\s+)?(?:or[çc]amento|orc)[\s-]*)?(\d{1,5})$/iu', $pedido, $m) === 1) {
            return $ids($base()->where('o.numero', 'like', 'ORC-%-'.str_pad($m[1], 5, '0', STR_PAD_LEFT)));
        }
        // O nome do cliente do orçamento.
        $nome = preg_replace('/^(?:o\s+)?(?:or[çc]amento|orc)\s+(?:d[oa]s?\s+)?/iu', '', $pedido) ?? $pedido;
        if (mb_strlen($nome) < 2) {
            return [];
        }
        $termo = '%'.addcslashes($nome, '%_\\').'%';

        return $ids($base()
            ->join('contacts as c', fn ($j) => $j->on('c.id', '=', 'o.contato_id')->where('c.business_id', $businessId))
            ->where(fn ($q) => $q->where('c.name', 'like', $termo)->orWhere('c.supplier_business_name', 'like', $termo)));
    }
}

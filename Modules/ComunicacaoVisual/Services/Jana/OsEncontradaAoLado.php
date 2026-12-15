<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services\Jana;

use App\Contracts\Jana\EncontraAoLado;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Http\Middleware\ComunicacaoVisualLiberado;

/**
 * Acha a OS da gráfica pelo que a pessoa pediu na conversa da Jana (UC-JUNICA-31): o número
 * ("OS-2026-00012", "OS 12", "12") ou o nome do cliente ("a OS do João"). Os portões são os do
 * {@see OsAoLado}; a ficha confere de novo ao abrir.
 */
final class OsEncontradaAoLado implements EncontraAoLado
{
    public function tipo(): string
    {
        return 'os_grafica';
    }

    public function comoPedir(): string
    {
        return 'os_grafica (OS da gráfica, pelo número, como "OS 12", ou pelo nome do cliente)';
    }

    public function encontrar(Authorizable $usuario, int $businessId, string $pedido, int $limite): array
    {
        $pode = $usuario->can('superadmin') || $usuario->can('comvis.os.view') || $usuario->can('comvis.os.update_status');
        $pedido = trim($pedido);
        if ($businessId <= 0 || $limite <= 0 || $pedido === '' || ! $pode || ! ComunicacaoVisualLiberado::pacoteAtivo($businessId)) {
            return [];
        }
        $base = fn () => DB::table('comvis_os as os')
            ->where('os.business_id', $businessId)
            ->whereNull('os.deleted_at')
            ->orderByDesc('os.id')
            ->limit($limite);

        $exata = $base()->where('os.numero', mb_strtoupper($pedido))->pluck('os.id');
        if ($exata->isNotEmpty()) {
            return $exata->map(fn ($id) => (int) $id)->all();
        }
        // Só o número ("12", "OS 12"): pode haver uma por ano, e aí a Jana pergunta qual.
        if (preg_match('/^(?:os[\s-]*)?(\d{1,5})$/i', $pedido, $m) === 1) {
            return $base()->where('os.numero', 'like', 'OS-%-'.str_pad($m[1], 5, '0', STR_PAD_LEFT))
                ->pluck('os.id')->map(fn ($id) => (int) $id)->all();
        }
        // O nome do cliente, pelo orçamento de origem (a OS não guarda o cliente).
        $nome = preg_replace('/^(?:a\s+)?os\s+(?:d[oa]s?\s+)?/iu', '', $pedido) ?? $pedido;
        if (mb_strlen($nome) < 2) {
            return [];
        }
        $termo = '%'.addcslashes($nome, '%_\\').'%';

        return $base()
            ->join('comvis_orcamentos as orc', fn ($j) => $j->on('orc.id', '=', 'os.orcamento_id')->where('orc.business_id', $businessId))
            ->join('contacts as c', fn ($j) => $j->on('c.id', '=', 'orc.contato_id')->where('c.business_id', $businessId))
            ->where(fn ($q) => $q->where('c.name', 'like', $termo)->orWhere('c.supplier_business_name', 'like', $termo))
            ->pluck('os.id')->map(fn ($id) => (int) $id)->all();
    }
}

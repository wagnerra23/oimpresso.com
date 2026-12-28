<?php

declare(strict_types=1);

namespace Modules\Juridico\Services\Escritorio;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Modules\Juridico\Entities\Prazo;
use Modules\Juridico\Services\JuridicoAcesso;

/**
 * Prazos, audiências e perícias do escritório no calendário da empresa (US-JURIDICO-030). O calendário é de todos:
 * vai só o tipo e o link do caso, sem nome de cliente, e só o que a pessoa pode abrir.
 */
final class AgendaDoEscritorio
{
    public const TIPO = 'juridico_escritorio';

    public const COR = '#0F766E';

    public function __construct(private readonly JuridicoAcesso $acesso) {}

    /** @param  array<string, mixed>  $d  @return list<array<string, mixed>> */
    public function eventos(array $d, ?Authenticatable $u): array
    {
        $biz = (int) ($d['business_id'] ?? 0);
        $de = substr((string) ($d['start_date'] ?? ''), 0, 10);
        $ate = substr((string) ($d['end_date'] ?? ''), 0, 10);
        if ($biz <= 0 || $u === null || (int) data_get($u, 'business_id') !== $biz || ! in_array(self::TIPO, (array) ($d['events'] ?? []), true) || ! $this->acesso->escritorioAtivo($biz) || ! $this->acesso->liberado($u, $biz)
            || preg_match('/^\d{4}-\d{2}-\d{2}$/', $de) !== 1 || preg_match('/^\d{4}-\d{2}-\d{2}$/', $ate) !== 1) {
            return [];
        }
        $casos = fn () => $this->acesso->casosDoEscritorio()->where('situacao', '!=', 'encerrado')->select('jr_casos.id');
        $ev = fn (string $t, string $quando, bool $dia, ?int $caso) => ['title' => $t, 'start' => $quando, 'allDay' => $dia, 'url' => $caso !== null ? '/juridico/escritorio/casos/'.$caso.'/gestao?parte=prazos' : '/juridico/escritorio/prazos', 'backgroundColor' => self::COR, 'borderColor' => self::COR, 'event_type' => self::TIPO];

        return Prazo::query()->where('business_id', $biz)->whereNull('cumprido_em')->whereBetween('vence_em', [$de, $ate])->whereIn('caso_id', $casos())->orderBy('vence_em')->get()->map(fn ($p) => $ev('Prazo', $p->vence_em->toDateString(), true, (int) $p->caso_id))
            ->concat(DB::table('jr_compromissos')->where('business_id', $biz)->whereNull('cancelado_em')->whereBetween('inicio', [$de.' 00:00:00', $ate.' 23:59:59'])->where(fn ($q) => $q->whereNull('caso_id')->orWhereIn('caso_id', $casos()))->orderBy('inicio')->get()
                ->map(fn ($k) => $ev((string) config('juridico.compromissos.'.$k->tipo), str_replace(' ', 'T', (string) $k->inicio), false, $k->caso_id !== null ? (int) $k->caso_id : null)))->values()->all();
    }
}

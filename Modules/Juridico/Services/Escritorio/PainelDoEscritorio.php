<?php

declare(strict_types=1);

namespace Modules\Juridico\Services\Escritorio;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Services\JuridicoAcesso;

/** Números do escritório, sempre só com os casos que a pessoa pode ver. */
final class PainelDoEscritorio
{
    public function __construct(private readonly JuridicoAcesso $acesso) {}

    /** @return Builder<Caso> */
    public function abertos(): Builder
    {
        return $this->acesso->casosDoEscritorio()->where('jr_casos.situacao', '!=', 'encerrado');
    }

    /** @return array{abertos: int, hoje: int, vencidos: int, semana: int, tratar: int, sem_conferir: int, parados: int} */
    public function resumo(int $businessId, int $diasParado): array
    {
        $p = fn () => DB::table('jr_prazos')->where('business_id', $businessId)->whereIn('caso_id', $this->abertos()->select('jr_casos.id'))->whereNull('cumprido_em')->whereNull('cancelado_em');

        return ['abertos' => $this->abertos()->count(), 'hoje' => $p()->where('vence_em', today()->toDateString())->count(), 'vencidos' => $p()->where('vence_em', '<', today()->toDateString())->count(),
            'semana' => $p()->whereBetween('vence_em', [today()->toDateString(), today()->addDays(7)->toDateString()])->count(), 'sem_conferir' => $p()->whereNull('conferido_em')->count(),
            'tratar' => DB::table('jr_publicacoes')->where('business_id', $businessId)->where('situacao', 'tratar')->count(), 'parados' => $this->parados($diasParado)->count()];
    }

    /**
     * Sem andamento, sem mudar de etapa e sem compromisso à frente há tantos dias.
     *
     * @return Builder<Caso>
     */
    public function parados(int $dias): Builder
    {
        $d = now()->subDays($dias);

        return $this->abertos()->whereRaw('COALESCE(jr_casos.etapa_em, jr_casos.created_at) < ?', [$d])->whereNotExists(fn ($q) => $q->selectRaw('1')->from('jr_andamentos as a')->whereColumn('a.caso_id', 'jr_casos.id')->where('a.quando', '>=', $d))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('jr_compromissos as k')->whereColumn('k.caso_id', 'jr_casos.id')->whereNull('k.cancelado_em')->whereNull('k.feito_em')->where('k.inicio', '>=', now()));
    }

    /** @return list<array{id: string, area: string, casos: int, valor: float}> */
    public function carteira(): array
    {
        $a = (array) config('juridico.areas');

        return $this->abertos()->toBase()->groupBy('area')->orderByRaw('COUNT(*) DESC')->get(['area', DB::raw('COUNT(*) as n'), DB::raw('COALESCE(SUM(valor_causa), 0) as v')])->map(fn ($x) => ['id' => (string) ($x->area ?? 'sem'), 'area' => $a[$x->area] ?? 'Previdenciário', 'casos' => (int) $x->n, 'valor' => (float) $x->v])->all();
    }

    /** Provisão: perda provável entra inteira, a possível só se divulga e a remota não entra (CPC 25). @return array{por_risco: list<array<string, mixed>>, provisao: float, divulgar: float} */
    public function risco(): array
    {
        $l = $this->abertos()->toBase()->whereNotNull('risco')->groupBy('risco')->get(['risco', DB::raw('COUNT(*) as n'), DB::raw('COALESCE(SUM(valor_risco), 0) as v')])->keyBy('risco');
        $rot = ['provavel' => 'Provável', 'possivel' => 'Possível', 'remoto' => 'Remoto'];

        return ['por_risco' => array_map(fn ($k, $r) => ['id' => $k, 'risco' => $r, 'casos' => (int) ($l[$k]->n ?? 0), 'valor' => (float) ($l[$k]->v ?? 0)], array_keys($rot), $rot), 'provisao' => round((float) ($l['provavel']->v ?? 0), 2), 'divulgar' => round((float) ($l['possivel']->v ?? 0), 2)];
    }

    /** Relatório do período para um cliente com carteira. Texto pronto, sem anotação interna. */
    public function relatorioDoCliente(int $businessId, int $contactId, Carbon $de, Carbon $ate): string
    {
        $casos = $this->acesso->casosDoEscritorio()->where('jr_casos.contact_id', $contactId)->where(fn ($q) => $q->where('situacao', '!=', 'encerrado')->orWhereBetween('jr_casos.updated_at', [$de, $ate->copy()->endOfDay()]))->orderBy('jr_casos.id')->get();
        $e = (array) config('juridico.etapas');
        $r = (array) config('juridico.resultados_caso');
        $nome = (string) DB::table('contacts')->where('business_id', $businessId)->where('id', $contactId)->value('name');
        $num = DB::table('jr_processos')->whereIn('caso_id', $casos->pluck('id'))->where('tipo', 'principal')->pluck('numero', 'caso_id');
        $and = DB::table('jr_andamentos')->whereIn('caso_id', $casos->pluck('id'))->whereNotNull('para_cliente')->whereBetween('quando', [$de, $ate->copy()->endOfDay()])->orderBy('quando')->get()->groupBy('caso_id');
        $t = [$nome, 'Relatório de '.$de->format('d/m/Y').' a '.$ate->format('d/m/Y'), $casos->where('situacao', '!=', 'encerrado')->count().' em andamento, '.$casos->where('situacao', 'encerrado')->count().' encerrados no período.', ''];
        foreach ($casos as $c) {
            $t[] = ($c->titulo ?: 'Caso '.$c->id).(isset($num[$c->id]) ? ' · '.NumeroCnj::formatar($num[$c->id]) : '').' · '.($c->situacao === 'encerrado' ? 'Encerrado: '.($r[$c->resultado] ?? 'sem decisão') : ($e[$c->etapa]['rotulo'] ?? 'Em andamento'));
            foreach ($and->get($c->id, collect()) as $a) {
                $t[] = '  '.Carbon::parse($a->quando)->format('d/m/Y').': '.$a->para_cliente;
            }
        }

        return implode("\n", $t);
    }
}

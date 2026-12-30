<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Atendimento;

use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Os números de um período, contados por atendimento e não por conversa: quem volta três vezes são
 * três atendimentos (US-WA-335). Tempo de resolver desconta a espera pelo cliente.
 */
final class NumerosDoAtendimento
{
    /** @param array{fila?: ?string, canal?: ?int, contato?: ?int, atendente?: ?int} $filtro */
    public function resumo(int $biz, CarbonInterface $de, CarbonInterface $ate, array $filtro = []): array
    {
        $abertos = $this->base($biz, $filtro)->whereBetween('aberto_em', [$de, $ate]);
        $resolvidos = $this->base($biz, $filtro)->whereBetween('resolvido_em', [$de, $ate]);
        // Há registro antigo com resposta de antes da abertura: não é tempo de resposta e fica fora da conta.
        $resposta = (clone $abertos)->whereColumn('primeira_resposta_em', '>=', 'aberto_em')->selectRaw('TIMESTAMPDIFF(SECOND, aberto_em, primeira_resposta_em) as s')->pluck('s');
        $resolver = (clone $resolvidos)->selectRaw('TIMESTAMPDIFF(SECOND, aberto_em, resolvido_em) - segundos_esperando_cliente as s')->pluck('s');
        $prazo = (clone $abertos)->whereNotNull('cumpriu_prazo')->selectRaw('COUNT(*) as n, SUM(cumpriu_prazo) as sim')->first();
        $notas = DB::table('whatsapp_csat_responses as r')->where('r.business_id', $biz)->whereNotNull('r.score')->whereBetween('r.responded_at', [$de, $ate])
            ->when($filtro !== [], fn ($q) => $q->whereIn('r.conversation_id', $this->base($biz, $filtro)->select('conversation_id')))->selectRaw('COUNT(*) as n, AVG(score) as m')->first();

        return [
            'abertos' => $abertos->count(), 'resolvidos' => $resolvidos->count(), 'sem_resposta' => (clone $abertos)->whereNull('primeira_resposta_em')->count(),
            'primeira_resposta_s' => self::mediana($resposta), 'resolver_s' => self::mediana($resolver),
            'prazo_medidos' => (int) $prazo->n, 'prazo_cumprido_pct' => (int) $prazo->n === 0 ? null : round((int) $prazo->sim / (int) $prazo->n * 100, 1),
            'notas' => (int) $notas->n, 'nota_media' => $notas->m === null ? null : round((float) $notas->m, 2),
        ];
    }

    /** O mesmo período, logo antes. */
    public function comparado(int $biz, CarbonInterface $de, CarbonInterface $ate, array $filtro = []): array
    {
        $dias = (int) $de->copy()->startOfDay()->diffInDays($ate->copy()->startOfDay(), true) + 1;

        return ['agora' => $this->resumo($biz, $de, $ate, $filtro), 'antes' => $this->resumo($biz, $de->copy()->subDays($dias), $ate->copy()->subDays($dias), $filtro)];
    }

    /** @return list<array<string, mixed>> */
    public function por(int $biz, string $por, CarbonInterface $de, CarbonInterface $ate, int $limite = 50): array
    {
        abort_unless(in_array($por, ['fila', 'assunto', 'responsavel_id', 'contact_id'], true), 422);
        $linhas = $this->base($biz, [])->whereBetween('aberto_em', [$de, $ate])->groupBy($por)
            ->selectRaw("{$por} as chave, COUNT(*) as abertos, SUM(resolvido_em IS NOT NULL) as resolvidos, AVG(CASE WHEN primeira_resposta_em >= aberto_em THEN TIMESTAMPDIFF(SECOND, aberto_em, primeira_resposta_em) END) as resposta_s, SUM(cumpriu_prazo IS NOT NULL) as medidos, SUM(cumpriu_prazo) as cumpridos")
            ->orderByDesc('abertos')->limit($limite)->get();
        $nomes = $this->nomes($biz, $por, $linhas->pluck('chave')->filter());

        return $linhas->map(fn (object $l) => [
            'chave' => $l->chave, 'nome' => $nomes[$l->chave] ?? ($l->chave ?: 'Sem definir'), 'abertos' => (int) $l->abertos, 'resolvidos' => (int) $l->resolvidos,
            'resposta_s' => $l->resposta_s === null ? null : (int) $l->resposta_s,
            'prazo_cumprido_pct' => (int) $l->medidos === 0 ? null : round((int) $l->cumpridos / (int) $l->medidos * 100, 1),
        ])->all();
    }

    /** Quem está esperando agora, quem está em atendimento e quem está presente. */
    public function aoVivo(int $biz): array
    {
        $filas = app(Filas::class)->daEmpresa($biz);
        $abertos = $this->base($biz, [])->whereNull('resolvido_em')->groupBy('fila')
            ->selectRaw('fila, SUM(responsavel_id IS NULL) as esperando, SUM(responsavel_id IS NOT NULL) as em_atendimento, SUM(estourou_em IS NOT NULL) as estourados, MIN(CASE WHEN responsavel_id IS NULL THEN aberto_em END) as mais_antigo')->get()->keyBy('fila');
        $gente = DB::table('whatsapp_presencas as p')->join('users as u', 'u.id', '=', 'p.user_id')->where('p.business_id', $biz)->where('u.business_id', $biz)->whereNull('u.deleted_at')
            ->orderBy('u.first_name')->get(['p.user_id', 'p.ausente', 'p.motivo', 'p.visto_em', 'u.first_name', 'u.last_name']);
        $carga = DB::table('whatsapp_atendimentos')->where('business_id', $biz)->whereNull('resolvido_em')->whereNotNull('responsavel_id')->groupBy('responsavel_id')
            ->selectRaw('responsavel_id, COUNT(*) as n')->pluck('n', 'responsavel_id');

        return [
            'filas' => collect($filas)->keys()->merge($abertos->keys())->unique()->map(fn ($slug) => [
                'fila' => $slug, 'nome' => $filas[$slug]->label ?? $slug, 'esperando' => (int) ($abertos[$slug]->esperando ?? 0), 'em_atendimento' => (int) ($abertos[$slug]->em_atendimento ?? 0),
                'estourados' => (int) ($abertos[$slug]->estourados ?? 0), 'mais_antigo' => $abertos[$slug]->mais_antigo ?? null,
            ])->values()->all(),
            'equipe' => $gente->map(fn (object $g) => [
                'id' => (int) $g->user_id, 'nome' => trim($g->first_name.' '.$g->last_name), 'motivo' => $g->motivo, 'abertas' => (int) ($carga[$g->user_id] ?? 0),
                'situacao' => $g->ausente ? 'ausente' : ($g->visto_em !== null && $g->visto_em >= now()->subMinutes(2)->toDateTimeString() ? 'presente' : 'fora'),
            ])->all(),
        ];
    }

    /** Cliente que pode sair: muita procura, nota baixa ou sumiço de quem falava sempre. @return list<array<string, mixed>> */
    public function emRisco(int $biz, int $diasDeSilencio): array
    {
        $mes = now()->subDays(30);
        $muitos = $this->base($biz, [])->whereNotNull('contact_id')->where('aberto_em', '>=', $mes)->groupBy('contact_id')->havingRaw('COUNT(*) >= 5')->selectRaw('contact_id, COUNT(*) as n')->pluck('n', 'contact_id');
        $notas = DB::table('whatsapp_csat_responses as r')->join('conversations as c', 'c.id', '=', 'r.conversation_id')->where('r.business_id', $biz)->where('c.business_id', $biz)->whereNotNull('c.contact_id')
            ->where('r.responded_at', '>=', now()->subDays(90))->where('r.score', '<=', 2)->groupBy('c.contact_id')->selectRaw('c.contact_id, MIN(r.score) as n')->pluck('n', 'contact_id');
        $sumidos = $this->base($biz, [])->whereNotNull('contact_id')->groupBy('contact_id')->havingRaw('COUNT(*) >= 3 AND MAX(aberto_em) < ?', [now()->subDays($diasDeSilencio)])
            ->selectRaw('contact_id, MAX(aberto_em) as n')->pluck('n', 'contact_id');
        $ids = $muitos->keys()->merge($notas->keys())->merge($sumidos->keys())->unique();
        $nomes = $this->nomes($biz, 'contact_id', $ids);

        return $ids->map(fn ($id) => ['contact_id' => (int) $id, 'nome' => $nomes[$id] ?? 'Cliente #'.$id, 'motivos' => array_values(array_filter([
            isset($muitos[$id]) ? $muitos[$id].' atendimentos em 30 dias' : null,
            isset($notas[$id]) ? 'nota '.$notas[$id].' na pesquisa' : null,
            isset($sumidos[$id]) ? 'sem contato desde '.\Illuminate\Support\Carbon::parse($sumidos[$id])->format('d/m/Y') : null,
        ]))])->sortByDesc(fn (array $c) => count($c['motivos']))->values()->all();
    }

    /** @return Collection<array-key, mixed> */
    private function nomes(int $biz, string $por, Collection $ids): Collection
    {
        return match ($por) {
            'fila' => collect(app(Filas::class)->daEmpresa($biz))->map(fn (object $f) => $f->label),
            'responsavel_id' => DB::table('users')->where('business_id', $biz)->whereIn('id', $ids)->selectRaw("id, TRIM(CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, ''))) as nome")->pluck('nome', 'id'),
            'contact_id' => DB::table('contacts')->where('business_id', $biz)->whereIn('id', $ids)->selectRaw("id, COALESCE(NULLIF(name, ''), supplier_business_name) as nome")->pluck('nome', 'id'),
            default => collect(),
        };
    }

    private function base(int $biz, array $filtro): Builder
    {
        return DB::table('whatsapp_atendimentos')->where('business_id', $biz)
            ->when($filtro['fila'] ?? null, fn ($q, $v) => $q->where('fila', $v))->when($filtro['canal'] ?? null, fn ($q, $v) => $q->where('channel_id', $v))
            ->when($filtro['contato'] ?? null, fn ($q, $v) => $q->where('contact_id', $v))->when($filtro['atendente'] ?? null, fn ($q, $v) => $q->where('responsavel_id', $v));
    }

    /** Mediana: uma conversa esquecida no fim de semana não estraga o número do mês. */
    private static function mediana(Collection $segundos): ?int
    {
        return $segundos->isEmpty() ? null : (int) round((float) $segundos->map(fn ($s) => max(0, (int) $s))->median());
    }
}

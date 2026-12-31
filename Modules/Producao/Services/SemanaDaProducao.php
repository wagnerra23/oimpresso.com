<?php

declare(strict_types=1);

namespace Modules\Producao\Services;

use App\Contracts\Rh\LicencasDaEquipe;
use App\Scopes\NotasDaLoja;
use App\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Producao\Entities\Ordem;
use Modules\Producao\Entities\PessoaDaProducao;

/**
 * Lê a semana da produção (US-PCP-036): o retrato que a `DistribuicaoDaSemana` calcula e a tabela da aba Pessoas.
 * Só leitura. Nada é copiado: etapa vem de `pcp_programacoes`, instalação e visita da agenda da Comunicação Visual,
 * ausência do RH (contrato `LicencasDaEquipe`, sem o motivo), dia útil do `CalendarioDeProducao`.
 *
 * Etapa sem `programada_em` é previsão do roteiro: não ocupa ninguém e é o que falta distribuir.
 *
 * Tier 0 (ADR 0093): toda consulta leva o `$businessId` recebido. Usuário preso a uma loja só distribui as OS dela, mas o
 * horário ocupado conta o trabalho de todas as lojas, senão a pessoa ficaria com dois trabalhos na mesma hora.
 */
final class SemanaDaProducao
{
    public const DIAS_UTEIS = 5;

    public function __construct(
        private readonly CalendarioDeProducao $calendario,
        private readonly QuadroDaProducao $quadro,
        private readonly ArteDasOrdens $arte,
        private readonly SinalDaOrdem $sinal,
        private readonly FaltaDeMaterialDaOs $material,
        private readonly LicencasDaEquipe $licencas,
    ) {}

    /** @return array<string, mixed> o retrato descrito em `DistribuicaoDaSemana` */
    public function retrato(int $businessId, CarbonInterface $agora): array
    {
        $regras = $this->calendario->regras($businessId, null, $agora);
        $dias = $this->proximosDias($regras, $agora);
        $rel = DistribuicaoDaSemana::minuto($agora->format('Y-m-d H:i'));

        $abertas = $this->etapas($businessId)->whereIn('status', ['pendente', 'iniciada'])->get();
        $osIds = $abertas->pluck('os_id')->unique()->values()->all();
        $minhas = DB::table('pcp_programacoes')->tap(fn ($q) => NotasDaLoja::limitarDaProducao($q, $businessId))->where('business_id', $businessId)
            ->whereIn('status', ['pendente', 'iniciada'])->pluck('id')->flip();
        $feitas = $osIds === [] ? collect() : $this->etapas($businessId)->where('status', 'concluida')->whereIn('os_id', $osIds)->get();
        $chave = fn ($e) => $e->os_tipo.':'.$e->os_id;

        $postos = DB::table('pcp_postos')->where('business_id', $businessId)->get(['id', 'nome', 'setor', 'tipo_custo', 'veiculo', 'ativo'])->keyBy('id');
        $operadores = DB::table('pcp_posto_operadores')->where('business_id', $businessId)->get(['posto_id', 'user_id'])->groupBy('posto_id')
            ->map(fn ($l) => $l->pluck('user_id')->map(fn ($id) => (int) $id)->values()->all());
        $inicios = DB::table('pcp_apontamentos')->where('business_id', $businessId)->where('tipo', 'inicio')
            ->whereIn('programacao_id', $abertas->where('status', 'iniciada')->pluck('id')->all())->groupBy('programacao_id')
            ->selectRaw('programacao_id, MIN(momento) as momento')->pluck('momento', 'programacao_id');

        $pessoas = $this->pessoas($businessId, $operadores->flatten()->merge($abertas->pluck('user_id'))->filter()->unique()->values()->all(), $regras);

        // ── Horários ocupados ──
        $gente = $this->campo($businessId, $dias);
        $maquinas = $postos->where('tipo_custo', 'maquina')->map(fn () => [])->all();
        $fim = [];
        foreach ($abertas as $e) {
            $dura = $this->dura($e);
            if ($e->status === 'pendente' && $e->programada_em === null) {
                continue;
            }
            $ini = DistribuicaoDaSemana::minuto((string) ($e->status === 'iniciada' ? $inicios[$e->id] ?? $e->inicio_previsto : $e->inicio_previsto));
            // Em andamento que estourou termina "agora"; marcada que não começou na hora só pode começar agora.
            $ini = $e->status === 'pendente' ? max($ini, $rel) : $ini;
            $faixa = [$ini, max($ini + $dura, $rel)];
            $fim[$e->id] = $faixa[1];
            if ($e->user_id !== null) {
                $gente[(int) $e->user_id][] = $faixa;
            }
            if ($e->posto_id !== null && isset($maquinas[$e->posto_id])) {
                $maquinas[$e->posto_id][] = $faixa;
            }
        }
        $paradas = [];
        foreach (DB::table('pcp_paradas_maquina')->where('business_id', $businessId)->where('fim', '>', $agora)->get(['posto_id', 'inicio', 'fim']) as $p) {
            $paradas[(int) $p->posto_id][] = [DistribuicaoDaSemana::minuto((string) $p->inicio), DistribuicaoDaSemana::minuto((string) $p->fim)];
        }

        // ── OS com etapa sem dia ──
        $comSolta = $abertas->filter(fn ($e) => $e->status === 'pendente' && $e->programada_em === null && $minhas->has($e->id))->map($chave)->unique()->values();
        $rotulos = $this->quadro->rotulos($businessId, $comSolta->map(fn (string $k) => explode(':', $k))->map(fn ($p) => [$p[0], (int) $p[1]])->all());
        $travas = $this->travas($businessId, $comSolta, $agora);
        $todas = $abertas->merge($feitas)->groupBy($chave);
        $ordens = [];
        foreach ($comSolta as $k) {
            if (! isset($rotulos[$k])) {
                continue; // OS apagada no módulo dono, como no Quadro
            }
            $ordens[$k] = ['numero' => $rotulos[$k]['numero'], 'cliente' => $rotulos[$k]['cliente'], 'prazo' => $rotulos[$k]['prazo'],
                'parada' => $travas[$k]['parada'] ?? null, 'chega' => $travas[$k]['chega'] ?? null,
                'etapas' => $todas[$k]->map(function ($e) use ($postos, $operadores, $fim) {
                    $posto = $e->posto_id !== null ? $postos[$e->posto_id] ?? null : null;

                    return ['id' => (int) $e->id, 'nome' => (string) ($e->nome ?? 'Etapa'), 'bloco' => (int) $e->bloco, 'trilha' => (int) $e->trilha,
                        'ordem' => (int) $e->ordem, 'dura' => $this->dura($e), 'fim' => $e->status === 'concluida' ? 0 : ($fim[$e->id] ?? null),
                        'solta' => $e->status === 'pendente' && $e->programada_em === null, 'fora_daqui' => $this->foraDaqui($posto),
                        'posto_id' => $posto !== null ? (int) $posto->id : null, 'posto' => $posto?->nome, 'setor' => $posto?->setor,
                        'user_id' => $e->user_id !== null ? (int) $e->user_id : null, 'operadores' => $posto !== null ? $operadores[$posto->id] ?? [] : []];
                })->values()->all()];
        }

        return ['agora' => $rel, 'dias' => $dias, 'pessoas' => $pessoas, 'ausentes' => $this->ausentes($businessId, array_keys($pessoas), $dias),
            'gente' => $gente, 'maquinas' => $maquinas, 'paradas' => $paradas, 'ordens' => $ordens];
    }

    /** Quantas etapas ainda não têm dia (o botão só aparece quando há alguma). */
    public function semDia(int $businessId): int
    {
        return DB::table('pcp_programacoes as e')->leftJoin('pcp_postos as p', fn ($j) => $j->on('p.id', '=', 'e.posto_id')->on('p.business_id', '=', 'e.business_id'))
            ->where('e.business_id', $businessId)->whereIn('e.id', DB::table('pcp_programacoes')->tap(fn ($q) => NotasDaLoja::limitarDaProducao($q, $businessId))
                ->where('business_id', $businessId)->where('status', 'pendente')->whereNull('programada_em')->select('id'))
            ->get(['p.id', 'p.setor', 'p.veiculo', 'p.ativo'])->filter(fn ($p) => $this->foraDaqui($p->id === null ? null : $p) === null)->count();
    }

    /**
     * A semana de cada pessoa, de segunda a domingo. `$so` = só esta pessoa (quem não coordena vê a própria semana).
     *
     * @return array{dias: list<array{dia:string, util:bool}>, pessoas: list<array<string, mixed>>}
     */
    public function tabela(int $businessId, CarbonInterface $segunda, ?int $so): array
    {
        $regras = $this->calendario->regras($businessId, null, $segunda);
        $dias = array_map(fn (int $i) => Carbon::instance($segunda)->copy()->addDays($i)->toDateString(), range(0, 6));
        $etapas = $this->etapas($businessId)->where('status', '!=', 'cancelada')->whereNotNull('user_id')
            ->where(fn ($q) => $q->whereNotNull('programada_em')->orWhere('status', '!=', 'pendente'))
            ->when($so !== null, fn ($q) => $q->where('user_id', $so))
            ->where('inicio_previsto', '>=', $dias[0].' 00:00:00')->where('inicio_previsto', '<=', $dias[6].' 23:59:59')->orderBy('inicio_previsto')->get();
        $rotulos = $this->quadro->rotulos($businessId, $etapas->map(fn ($e) => [$e->os_tipo, (int) $e->os_id])->unique(fn ($r) => $r[0].':'.$r[1])->values()->all());

        $minhas = DB::table('pcp_programacoes')->tap(fn ($q) => NotasDaLoja::limitarDaProducao($q, $businessId))->where('business_id', $businessId)
            ->whereIn('id', $etapas->pluck('id')->all())->pluck('id')->flip();

        $itens = [];
        foreach ($etapas as $e) {
            $r = $rotulos[$e->os_tipo.':'.$e->os_id] ?? null;
            if ($r === null) {
                continue;
            }
            if (! $minhas->has($e->id)) { // de outra loja: ocupa a hora, sem dizer de quem é
                $itens[(int) $e->user_id][] = ['chave' => 'e'.$e->id, 'tipo' => 'etapa', 'inicio' => substr((string) $e->inicio_previsto, 0, 16),
                    'fim' => substr((string) $e->fim_previsto, 0, 16), 'titulo' => 'Trabalho em outra loja', 'numero' => null, 'cliente' => null, 'os_id' => null, 'feito' => $e->status === 'concluida'];

                continue;
            }
            $itens[(int) $e->user_id][] = ['chave' => 'e'.$e->id, 'tipo' => 'etapa', 'inicio' => substr((string) $e->inicio_previsto, 0, 16),
                'fim' => substr((string) $e->fim_previsto, 0, 16), 'titulo' => (string) ($e->nome ?? 'Etapa'), 'numero' => $r['numero'], 'cliente' => $r['cliente'],
                'os_id' => $e->os_tipo === Ordem::OS_TIPO ? (int) $e->os_id : null, 'feito' => $e->status === 'concluida'];
        }
        foreach ($this->campo($businessId, $dias) as $pessoa => $faixas) {
            foreach ($faixas as $n => [$a, $b]) {
                $itens[$pessoa][] = ['chave' => 'c'.$pessoa.'-'.$n, 'tipo' => 'campo', 'inicio' => DistribuicaoDaSemana::texto($a), 'fim' => DistribuicaoDaSemana::texto($b),
                    'titulo' => 'Instalação ou visita', 'numero' => null, 'cliente' => null, 'os_id' => null, 'feito' => false];
            }
        }

        $ids = $so !== null ? [$so] : array_column($this->quadro->pessoas($businessId, [])['pessoas'], 'id');
        $pessoas = $this->pessoas($businessId, $ids, $regras);
        $ausentes = $this->ausentes($businessId, array_keys($pessoas), $dias);
        $postos = DB::table('pcp_posto_operadores as o')->join('pcp_postos as p', fn ($j) => $j->on('p.id', '=', 'o.posto_id')->on('p.business_id', '=', 'o.business_id'))
            ->where('o.business_id', $businessId)->where('p.ativo', true)->orderBy('p.nome')->get(['o.user_id', 'p.nome'])->groupBy('user_id');
        $hm = fn (int $m) => sprintf('%02d:%02d', intdiv($m, 60), $m % 60);

        $linhas = [];
        foreach ($pessoas as $id => $p) {
            $dela = collect($itens[$id] ?? [])->sortBy('inicio')->values();
            $linhas[] = ['id' => $id, 'nome' => $p['nome'], 'setor' => $p['setor'], 'propria' => $p['propria'], 'inicio' => $hm($p['abre']), 'fim' => $hm($p['fecha']),
                'postos' => ($postos[$id] ?? collect())->pluck('nome')->values()->all(), 'ausente' => array_keys($ausentes[$id] ?? []),
                'ocupado' => $this->ocupado($dela), 'itens' => $dela->all()];
        }

        return ['dias' => array_map(fn (string $d) => ['dia' => $d, 'util' => $this->util($regras, Carbon::parse($d))], $dias), 'pessoas' => $linhas];
    }

    // ── peças ──

    private function etapas(int $businessId): \Illuminate\Database\Query\Builder
    {
        return DB::table('pcp_programacoes')->where('business_id', $businessId)->select(['id', 'os_tipo', 'os_id', 'posto_id', 'bloco', 'trilha', 'ordem', 'nome',
            'user_id', 'status', 'inicio_previsto', 'fim_previsto', 'programada_em']);
    }

    private function dura(\stdClass $e): int
    {
        return max(1, DistribuicaoDaSemana::minuto((string) $e->fim_previsto) - DistribuicaoDaSemana::minuto((string) $e->inicio_previsto));
    }

    /** Instalação segue na agenda dela; posto desativado não recebe trabalho novo. */
    private function foraDaqui(?\stdClass $posto): ?string
    {
        return match (true) {
            $posto === null => null,
            (bool) $posto->veiculo, in_array(mb_strtolower(trim((string) $posto->setor)), ['instalação', 'instalacao'], true) => 'A instalação é marcada na agenda de instalação',
            ! $posto->ativo => 'O posto está desativado',
            default => null,
        };
    }

    /** @param array{folgas:list<int>, feriados:array<string,true>} $regras */
    private function util(array $regras, CarbonInterface $d): bool
    {
        return ! in_array($d->dayOfWeek, $regras['folgas'], true) && ! isset($regras['feriados'][$d->toDateString()]);
    }

    /**
     * @param  array{folgas:list<int>, feriados:array<string,true>}  $regras
     * @return non-empty-list<string>
     */
    private function proximosDias(array $regras, CarbonInterface $agora): array
    {
        $dias = [];
        $d = Carbon::instance($agora)->copy()->startOfDay();
        for ($i = 0; $i < 90 && count($dias) < self::DIAS_UTEIS; $i++, $d->addDay()) {
            if ($this->util($regras, $d)) {
                $dias[] = $d->toDateString();
            }
        }

        return $dias ?: [$agora->toDateString()];
    }

    /**
     * Só quem é da empresa e tem acesso à Produção (a mesma regra do alocador). Sem horário próprio vale o turno da empresa.
     *
     * @param  list<int>  $ids
     * @param  array{abre:int, fecha:int}  $regras
     * @return array<int, array{nome:string, setor:?string, abre:int, fecha:int, propria:bool}>
     */
    private function pessoas(int $businessId, array $ids, array $regras): array
    {
        if ($ids === []) {
            return [];
        }
        $cadastro = PessoaDaProducao::query()->where('business_id', $businessId)->whereIn('user_id', $ids)->get()->keyBy('user_id');
        $min = fn (?string $h) => $h === null ? null : (int) substr($h, 0, 2) * 60 + (int) substr($h, 3, 2);
        $saida = [];
        foreach (User::query()->where('business_id', $businessId)->whereIn('id', $ids)->orderBy('first_name')->orderBy('id')->get() as $u) {
            if (! $u->can('producao.access')) {
                continue;
            }
            $c = $cadastro->get($u->id);
            $propria = $c !== null && $c->inicio !== null && $c->fim !== null;
            $saida[(int) $u->id] = ['nome' => trim($u->first_name.' '.$u->last_name), 'setor' => $c?->setor, 'propria' => $propria,
                'abre' => $propria ? (int) $min($c->inicio) : $regras['abre'], 'fecha' => $propria ? (int) $min($c->fim) : $regras['fecha']];
        }

        return $saida;
    }

    /**
     * Instalações e visitas marcadas: ocupam a pessoa, e a distribuição não mexe nelas.
     *
     * @param  non-empty-list<string>  $dias
     * @return array<int, list<array{0:int, 1:int}>>
     */
    private function campo(int $businessId, array $dias): array
    {
        [$de, $ate] = [$dias[0].' 00:00:00', end($dias).' 23:59:59'];
        $gente = [];
        $m = fn ($v) => DistribuicaoDaSemana::minuto((string) $v);
        foreach (DB::table('cv_instalacoes')->where('business_id', $businessId)->whereNull('deleted_at')->whereIn('status', ['agendada', 'em_execucao'])
            ->whereNotNull('data_fim')->where('data_agendada', '<=', $ate)->where('data_fim', '>', $de)->get(['equipe_user_ids_json', 'data_agendada', 'data_fim']) as $i) {
            foreach (array_unique(array_map('intval', json_decode((string) $i->equipe_user_ids_json, true) ?: [])) as $id) {
                $gente[$id][] = [$m($i->data_agendada), $m($i->data_fim)];
            }
        }
        foreach (DB::table('comvis_visitas')->where('business_id', $businessId)->where('status', 'agendada')->whereNotNull('tecnico_id')
            ->where('inicio', '<=', $ate)->where('fim', '>', $de)->get(['tecnico_id', 'inicio', 'fim']) as $v) {
            $gente[(int) $v->tecnico_id][] = [$m($v->inicio), $m($v->fim)];
        }

        return $gente;
    }

    /**
     * @param  list<int>  $ids
     * @param  non-empty-list<string>  $dias
     * @return array<int, array<string, true>>
     */
    private function ausentes(int $businessId, array $ids, array $dias): array
    {
        $fora = [];
        foreach ($ids as $id) {
            if (! $this->licencas->conflita($businessId, $id, $dias[0], end($dias))) {
                continue;
            }
            foreach ($dias as $d) {
                if ($this->licencas->conflita($businessId, $id, $d, $d)) {
                    $fora[$id][$d] = true;
                }
            }
        }

        return $fora;
    }

    /**
     * O que deixa a OS de fora (arte, sinal, material sem compra) ou a empurra (material a caminho). Só a OS por item tem
     * arte, sinal e material. O sinal entra sem valor: a prévia é vista por quem não vê dinheiro.
     *
     * @param  Collection<int, string>  $chaves
     * @return array<string, array{parada:?string, chega:?string}>
     */
    private function travas(int $businessId, Collection $chaves, CarbonInterface $agora): array
    {
        $ids = $chaves->filter(fn (string $k) => str_starts_with($k, Ordem::OS_TIPO.':'))->map(fn (string $k) => (int) substr($k, strlen(Ordem::OS_TIPO) + 1))->values()->all();
        if ($ids === []) {
            return [];
        }
        $arte = $this->arte->travadas($businessId, $ids);
        $ligada = $this->material->ligada($businessId);
        $consumiu = $ligada ? DB::table('pcp_consumos')->where('business_id', $businessId)->whereIn('ordem_id', $ids)->pluck('ordem_id')->flip() : collect();
        $saida = [];
        foreach (Ordem::query()->where('business_id', $businessId)->whereIn('id', $ids)->get() as $o) {
            $parada = $chega = null;
            if (isset($arte[$o->id])) {
                $parada = $arte[$o->id]['estado'] === ArteDasOrdens::AJUSTE ? 'O cliente pediu ajuste na arte' : 'Arte esperando o cliente aprovar';
            } elseif (($pct = $this->sinal->minimo($businessId, (int) $o->transaction_id)) !== null && ! $this->sinal->situacao($businessId, (int) $o->transaction_id, $pct)['ok']) {
                $parada = 'Falta o sinal da venda';
            } elseif ($ligada && ! $consumiu->has($o->id)) { // com material já apontado, o que faltava já saiu do estoque
                [$parada, $chega] = $this->material($businessId, $o, $agora);
            }
            $saida[Ordem::OS_TIPO.':'.$o->id] = ['parada' => $parada, 'chega' => $chega];
        }

        return $saida;
    }

    /** @return array{0:?string, 1:?string} [motivo de ficar fora, último dia de chegada] */
    private function material(int $businessId, Ordem $ordem, CarbonInterface $agora): array
    {
        $chega = null;
        foreach ($this->material->daOrdem($businessId, $ordem) as $f) {
            if ($f['compras'] === []) {
                return ["Falta {$f['nome']} e não há compra a caminho", null];
            }
            if ((float) $f['a_caminho'] < (float) $f['falta']) {
                return ["Falta {$f['nome']}: a compra a caminho não cobre tudo", null];
            }
            $datas = DB::table('transactions')->where('business_id', $businessId)->whereIn('id', array_column($f['compras'], 'id'))->pluck('delivery_date');
            if ($datas->contains(null)) {
                return ["{$f['nome']} está a caminho, mas a compra não tem data de chegada", null];
            }
            $ultima = substr((string) $datas->max(), 0, 10);
            if ($ultima < $agora->toDateString()) {
                return ["{$f['nome']} está com a chegada atrasada", null];
            }
            $chega = max((string) $chega, $ultima);
        }

        return [null, $chega];
    }

    /**
     * Minutos ocupados por dia. Dois trabalhos ao mesmo tempo contam uma vez.
     *
     * @param  Collection<int, array<string, mixed>>  $itens  em ordem de início
     * @return array<string, int>
     */
    private function ocupado(Collection $itens): array
    {
        $soma = $ate = [];
        foreach ($itens as $i) {
            $dia = substr((string) $i['inicio'], 0, 10);
            $a = max(DistribuicaoDaSemana::minuto((string) $i['inicio']), $ate[$dia] ?? 0);
            $b = min(DistribuicaoDaSemana::minuto((string) $i['fim']), DistribuicaoDaSemana::minuto($dia.' 23:59'));
            if ($b > $a) {
                $soma[$dia] = ($soma[$dia] ?? 0) + $b - $a;
                $ate[$dia] = $b;
            }
        }

        return $soma;
    }
}

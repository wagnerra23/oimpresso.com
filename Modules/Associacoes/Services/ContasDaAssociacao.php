<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use App\User;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Associacoes\Entities\Associacao;

/**
 * As contas para mostrar aos associados: o que entrou, o que saiu e o saldo, lidos das baixas do
 * Financeiro (estorno sai da conta). Também a previsão, a inadimplência, o parecer do conselho
 * fiscal e a página de transparência.
 */
final class ContasDaAssociacao
{
    public function __construct(private readonly MensalidadesDaAssociada $mensalidades) {}

    /** @return array{entradas: float, saidas: float, saldo: float, saldo_anterior: float, saldo_final: float, por_tipo: list<array{tipo: string, origem: string, valor: float}>} */
    public function balancete(int $businessId, Carbon $de, Carbon $ate): array
    {
        $base = fn () => DB::table('fin_titulo_baixas as b')->join('fin_titulos as t', 't.id', '=', 'b.titulo_id')->where('b.business_id', $businessId)->where('t.business_id', $businessId)->whereNull('b.estorno_de_id')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('fin_titulo_baixas as x')->whereColumn('x.estorno_de_id', 'b.id'));
        $linhas = $base()->whereBetween('b.data_baixa', [$de->toDateString(), $ate->toDateString()])
            ->groupBy('t.tipo', DB::raw("SUBSTRING_INDEX(COALESCE(t.origem_chave, 'manual'), ':', 1)"))->get(['t.tipo', DB::raw("SUBSTRING_INDEX(COALESCE(t.origem_chave, 'manual'), ':', 1) as origem"), DB::raw('SUM(b.valor_baixa) as v')]);
        $soma = fn ($c, string $tipo) => (int) $c->where('tipo', $tipo)->sum(fn ($l) => (int) round(((float) $l->v) * 100));
        $antes = $base()->where('b.data_baixa', '<', $de->toDateString())->groupBy('t.tipo')->get(['t.tipo', DB::raw('SUM(b.valor_baixa) as v')]);
        $ant = $soma($antes, 'receber') - $soma($antes, 'pagar');
        $e = $soma($linhas, 'receber');
        $s = $soma($linhas, 'pagar');

        return ['entradas' => (float) ($e / 100), 'saidas' => (float) ($s / 100), 'saldo' => (float) (($e - $s) / 100), 'saldo_anterior' => (float) ($ant / 100), 'saldo_final' => (float) (($ant + $e - $s) / 100),
            'por_tipo' => $linhas->map(fn ($l) => ['tipo' => $l->tipo === 'receber' ? 'entrada' : 'saída', 'origem' => self::ORIGENS[$l->origem] ?? 'Outros lançamentos', 'valor' => (float) $l->v])
                ->groupBy(fn ($l) => $l['tipo'].'|'.$l['origem'])->map(fn ($g) => ['valor' => round($g->sum('valor'), 2)] + $g->first())->sortBy('tipo')->values()->all()];
    }

    private const ORIGENS = ['recurring' => 'Mensalidades', 'assoc_acordo' => 'Acordos de mensalidade', 'assoc_doacao' => 'Doações', 'assoc_contribuicao' => 'Contribuição das filiadas', 'captacao_aporte' => 'Projetos e parcerias'];

    /** Texto curto para o grupo dos associados. Só totais: nenhum nome de quem deve. */
    public function textoParaAssociados(string $associacao, Carbon $de, Carbon $ate, array $b): string
    {
        $r = fn (float $v) => number_format($v, 2, ',', '.');
        $l = [$associacao.': contas de '.$de->format('d/m').' a '.$ate->format('d/m/Y'), '', 'Saldo que veio de antes: '.$r($b['saldo_anterior'])];
        foreach (['entrada' => 'Entrou', 'saída' => 'Saiu'] as $t => $rot) {
            $l[] = $rot.': '.$r($t === 'entrada' ? $b['entradas'] : $b['saidas']);
            foreach ($b['por_tipo'] as $x) {
                $x['tipo'] === $t && $l[] = '  '.$x['origem'].': '.$r($x['valor']);
            }
        }
        $l[] = 'Saldo no fim: '.$r($b['saldo_final']);

        return implode("\n", $l);
    }

    /**
     * Mensalidade do mês: o que se espera, o que entrou e a taxa de inadimplência (vencido e não pago
     * sobre o que venceu até hoje).
     *
     * @return array{previsto: float, recebido: float, em_aberto: float, inadimplencia: ?float, proximos: list<array{mes: string, previsto: float}>}
     */
    public function previsao(int $businessId, ?Carbon $mes = null): array
    {
        $mes = ($mes ?? now())->copy()->startOfMonth();
        $contatos = DB::table('assoc_associadas')->where('business_id', $businessId)->distinct()->pluck('contact_id')->map(fn ($c) => (int) $c)->all();
        $t = $this->mensalidades->titulosDeMensalidade($businessId, $contatos)->filter(fn ($x) => substr((string) $x->vencimento, 0, 7) === $mes->format('Y-m') && $x->status !== 'cancelado');
        $c = fn ($v) => (int) round(((float) $v) * 100);
        $prev = $t->sum(fn ($x) => $c($x->valor_total));
        $aberto = $t->sum(fn ($x) => $c($x->valor_aberto));
        $venc = $t->filter(fn ($x) => substr((string) $x->vencimento, 0, 10) < today()->toDateString());
        $vencTotal = $venc->sum(fn ($x) => $c($x->valor_total));
        // Próximos meses: o que as assinaturas ativas cobram hoje.
        $mensal = (int) round(((float) DB::table('rb_subscriptions as s')->join('rb_plans as p', 'p.id', '=', 's.plan_id')->where('s.business_id', $businessId)->where('p.business_id', $businessId)
            ->where('p.slug', 'like', MensalidadesDaAssociada::PREFIXO_PLANO.'%')->whereIn('s.status', ['active', 'past_due', 'trialing'])->whereNull('s.deleted_at')->sum('p.valor')) * 100);

        return ['previsto' => $prev / 100, 'recebido' => ($prev - $aberto) / 100, 'em_aberto' => $aberto / 100, 'inadimplencia' => $vencTotal > 0 ? round($venc->sum(fn ($x) => $c($x->valor_aberto)) * 100 / $vencTotal, 1) : null,
            'proximos' => array_map(fn ($i) => ['mes' => $mes->copy()->addMonths($i)->format('Y-m'), 'previsto' => $mensal / 100], [1, 2, 3])];
    }

    /** @return list<array{contact_id: int, nome: string, meses: int, valor: float, mensagem: string}> a mensagem é para a diretoria enviar */
    public function atrasados(int $businessId, string $associacao): array
    {
        $nomes = DB::table('assoc_associadas as a')->join('contacts as c', 'c.id', '=', 'a.contact_id')->where('a.business_id', $businessId)->where('a.situacao', 'ativa')->pluck('c.name', 'a.contact_id');
        $out = [];
        foreach ($this->mensalidades->titulosDeMensalidade($businessId, $nomes->keys()->map(fn ($k) => (int) $k)->all())
            ->filter(fn ($t) => in_array($t->status, ['aberto', 'parcial'], true) && substr((string) $t->vencimento, 0, 10) < today()->toDateString())->groupBy('cliente_id') as $id => $g) {
            $v = $g->sum(fn ($t) => (int) round(((float) $t->valor_aberto) * 100)) / 100;
            $nome = (string) $nomes[$id];
            $out[] = ['contact_id' => (int) $id, 'nome' => $nome, 'meses' => $g->count(), 'valor' => $v,
                'mensagem' => 'Olá, '.Str::before($nome, ' ').'! Aqui é da '.$associacao.'. '.($g->count() === 1 ? 'Ficou 1 mensalidade em aberto' : 'Ficaram '.$g->count().' mensalidades em aberto').', no total de '.number_format($v, 2, ',', '.').'. Se já pagou, me avise. Se precisar, dá para fazer em parcelas.'];
        }
        usort($out, fn ($a, $b) => $b['meses'] <=> $a['meses'] ?: strcmp($a['nome'], $b['nome']));

        return $out;
    }

    /** O conselho fiscal examina o período. Os números ficam guardados como estavam na hora. */
    public function abrirParecer(Associacao $a, User $autor, Carbon $de, Carbon $ate, string $conclusao, ?string $texto, int $minimo = 3): int
    {
        if ($ate->lt($de) || $ate->isFuture() || ! in_array($conclusao, ['aprovar', 'ressalvas', 'reprovar'], true)) {
            throw new DomainException('Escolha um período já encerrado e a conclusão.');
        }
        if ($conclusao !== 'aprovar' && mb_strlen(trim((string) $texto)) < 10) {
            throw new DomainException('Escreva quais são as ressalvas ou por que as contas não foram aprovadas.');
        }

        return (int) DB::table('assoc_pareceres')->insertGetId(['business_id' => (int) $a->business_id, 'associacao_id' => (int) $a->id, 'de' => $de->toDateString(), 'ate' => $ate->toDateString(),
            'contas' => json_encode($this->balancete((int) $a->business_id, $de, $ate), JSON_UNESCAPED_UNICODE), 'conclusao' => $conclusao, 'texto' => $texto, 'assinaturas_minimas' => max(1, min(10, $minimo)), 'assinaturas' => '[]',
            'created_by' => (int) $autor->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Cada conselheiro concorda com a própria conta. Se as contas do período mudaram depois, o parecer não fecha. */
    public function concordar(int $businessId, int $id, User $quem): bool
    {
        return DB::transaction(function () use ($businessId, $id, $quem) {
            $p = DB::table('assoc_pareceres')->where('business_id', $businessId)->where('id', $id)->lockForUpdate()->first() ?? throw new DomainException('Parecer não encontrado.');
            if ($p->concluido_em !== null) {
                throw new DomainException('Este parecer já foi concluído.');
            }
            $agora = $this->balancete($businessId, Carbon::parse($p->de), Carbon::parse($p->ate));
            $era = json_decode((string) $p->contas, true);
            if ([(float) $agora['entradas'], (float) $agora['saidas']] !== [(float) $era['entradas'], (float) $era['saidas']]) {
                throw new DomainException('As contas do período mudaram depois que o parecer foi aberto. Abra outro.');
            }
            $as = json_decode((string) $p->assinaturas, true);
            if (in_array((int) $quem->id, array_column($as, 'user_id'), true)) {
                throw new DomainException('Você já concordou com este parecer.');
            }
            $as[] = ['user_id' => (int) $quem->id, 'nome' => trim($quem->first_name.' '.$quem->last_name), 'quando' => now()->toDateTimeString()];
            $fim = count($as) >= (int) $p->assinaturas_minimas;
            DB::table('assoc_pareceres')->where('id', $id)->update(['assinaturas' => json_encode($as, JSON_UNESCAPED_UNICODE), 'concluido_em' => $fim ? now() : null, 'updated_at' => now()]);
            Trilha::registrar($businessId, (int) $p->associacao_id, 'parecer', $id, $fim ? 'concluido' : 'concordou', null, ['conclusao' => $p->conclusao], (int) $quem->id);

            return $fim;
        });
    }

    public function publicarTransparencia(Associacao $a, bool $publica): ?string
    {
        $codigo = $publica ? ($a->transparencia_codigo ?? Str::lower(Str::random(12))) : null;
        $a->forceFill(['transparencia_codigo' => $codigo])->save();

        return $codigo;
    }

    /**
     * O que a organização que tem parceria com o poder público divulga (Lei 13.019/2014, art. 11):
     * data, termo e órgão; nome e CNPJ da organização; objeto; valor total e liberado; situação da
     * prestação de contas; equipe paga pela parceria entra pela planilha da associação.
     *
     * @return array<string, mixed>|null
     */
    public function paginaDeTransparencia(string $codigo): ?array
    {
        // SUPERADMIN: página pública; a empresa é a da associação que publicou.
        $a = Associacao::withoutGlobalScopes()->where('transparencia_codigo', $codigo)->where('situacao', '!=', 'desligada')->first();
        if ($a === null) {
            return null;
        }
        $biz = (int) $a->business_id;
        // SUPERADMIN: página pública sem sessão; a empresa é a da associação que publicou.
        $parcerias = class_exists(\Modules\Captacao\Entities\Projeto::class) && DB::getSchemaBuilder()->hasTable('captacao_projetos') ? \Modules\Captacao\Entities\Projeto::withoutGlobalScopes()->from('captacao_projetos as p')->leftJoin('captacao_fontes as f', 'f.id', '=', 'p.fonte_id')->where('p.business_id', $biz)->whereNotNull('p.numero_termo')->toBase()
            ->orderByDesc('p.execucao_inicio')->get(['p.id', 'p.titulo', 'p.objetivo', 'p.instrumento', 'p.numero_termo', 'f.orgao', 'f.nome as fonte', 'p.valor_aprovado', 'p.execucao_inicio', 'p.execucao_fim', 'p.prestacao_contas_ate', 'p.prestacao_entregue_em', 'p.situacao'])
            ->map(fn ($p) => ['titulo' => $p->titulo, 'objeto' => $p->objetivo, 'instrumento' => trim($p->instrumento.' '.$p->numero_termo), 'orgao' => $p->orgao ?? $p->fonte, 'valor' => (float) $p->valor_aprovado,
                'liberado' => (float) \Modules\Captacao\Entities\Aporte::withoutGlobalScopes()->where('business_id', $biz)->where('projeto_id', $p->id)->whereNull('removido_em')->where('natureza', 'financeiro')->sum('valor') /* SUPERADMIN: mesma empresa da página. */, 'inicio' => $p->execucao_inicio, 'fim' => $p->execucao_fim,
                'prestacao' => $p->prestacao_entregue_em !== null ? 'entregue em '.Carbon::parse($p->prestacao_entregue_em)->format('d/m/Y') : ($p->prestacao_contas_ate !== null ? 'prazo até '.Carbon::parse($p->prestacao_contas_ate)->format('d/m/Y') : 'em execução')])->all() : [];
        $pareceres = DB::table('assoc_pareceres')->where('business_id', $biz)->where('associacao_id', $a->id)->whereNotNull('concluido_em')->orderByDesc('ate')->limit(5)->get()
            ->map(fn ($p) => ['periodo' => Carbon::parse($p->de)->format('d/m/Y').' a '.Carbon::parse($p->ate)->format('d/m/Y'), 'conclusao' => ['aprovar' => 'aprovadas', 'ressalvas' => 'aprovadas com ressalvas', 'reprovar' => 'não aprovadas'][$p->conclusao], 'contas' => json_decode((string) $p->contas, true)])->all();

        return ['nome' => $a->nome, 'cnpj' => $a->cnpj, 'cidade' => $a->cidade, 'diretoria' => array_map(fn ($d) => ['cargo' => (string) data_get($d, 'cargo', ''), 'nome' => (string) data_get($d, 'nome', '')], (array) $a->diretoria), 'mandato_ate' => $a->mandato_ate, 'parcerias' => $parcerias, 'pareceres' => $pareceres];
    }
}

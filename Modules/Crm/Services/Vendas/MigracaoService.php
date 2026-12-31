<?php

declare(strict_types=1);

namespace Modules\Crm\Services\Vendas;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Fila de migração do programa instalado para o sistema (US-CRM-112). Só da empresa operadora.
 *
 * Aqui se decide e se confere; quem carrega os dados são as cargas do programa instalado, que não são
 * chamadas daqui. A licença do programa antigo nunca é tocada: enquanto a virada não está confirmada, o
 * cliente pode voltar. Confirmar exige 30 dias e nenhuma pendência na conferência.
 */
final class MigracaoService
{
    public const SITUACOES = ['fila' => 'Na fila', 'preparando' => 'Preparando', 'simulada' => 'Simulada', 'marcada' => 'Virada marcada', 'virada' => 'Virou', 'confirmada' => 'Confirmada', 'voltou' => 'Voltou', 'desistiu' => 'Desistiu'];

    private const PASSOS = ['fila' => ['preparando', 'desistiu'], 'preparando' => ['simulada', 'fila', 'desistiu'], 'simulada' => ['marcada', 'preparando', 'desistiu'], 'marcada' => ['virada', 'simulada', 'desistiu'],
        'virada' => ['confirmada', 'voltou'], 'voltou' => ['preparando', 'desistiu'], 'desistiu' => ['fila'], 'confirmada' => []];

    public const DIAS_PARA_CONFIRMAR = 30;

    public function __construct(private readonly AjustesDeVendas $ajustes) {}

    /** Põe na fila quem usa o programa instalado e ainda não está nela. Não muda quem já está. */
    public function preencher(int $operadora): int
    {
        EmpresaOperadora::exigir($operadora);
        $novas = DB::table('business as b')->where('b.id', '!=', $operadora)->where('b.is_active', 1)
            ->where(fn ($q) => $q->where('b.is_officeimpresso', 1)->orWhereExists(fn ($s) => $s->selectRaw('1')->from('licenca_computador as l')->whereColumn('l.business_id', 'b.id')))
            ->whereNotExists(fn ($s) => $s->selectRaw('1')->from('crm_migracoes as m')->whereColumn('m.empresa_id', 'b.id')->where('m.business_id', $operadora))->pluck('b.id');
        foreach ($novas as $empresa) {
            DB::table('crm_migracoes')->insertOrIgnore(['business_id' => $operadora, 'empresa_id' => $empresa, 'situacao' => 'fila', 'prioridade' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $novas->count();
    }

    /**
     * A fila com o que ajuda a escolher o próximo: máquinas, último uso e versão. Ordem: onda, prioridade e uso recente.
     *
     * @return list<array<string, mixed>>
     */
    public function fila(int $operadora): array
    {
        EmpresaOperadora::exigir($operadora);
        $nomes = DB::table('users')->where('business_id', $operadora)->pluck('first_name', 'id');
        $uso = DB::table('licenca_computador')->groupBy('business_id')->selectRaw('business_id, COUNT(*) as maquinas, MAX(dt_ultimo_acesso) as ultimo, MAX(versao_exe) as versao');

        return DB::table('crm_migracoes as m')->join('business as b', 'b.id', '=', 'm.empresa_id')->leftJoinSub($uso, 'l', 'l.business_id', '=', 'm.empresa_id')->leftJoin('users as u', 'u.id', '=', 'm.responsavel_id')
            ->where('m.business_id', $operadora)->orderByRaw("FIELD(m.situacao, 'virada', 'marcada', 'simulada', 'preparando', 'voltou', 'fila', 'confirmada', 'desistiu')")->orderByRaw('m.onda IS NULL, m.onda')->orderByDesc('m.prioridade')->orderByDesc('l.ultimo')
            ->limit(1000)->get(['m.*', 'b.name', 'l.maquinas', 'l.ultimo', 'l.versao', 'u.first_name'])
            ->map(fn ($m) => ['id' => (int) $m->id, 'empresa_id' => (int) $m->empresa_id, 'empresa' => (string) $m->name, 'situacao' => (string) $m->situacao, 'proximos' => self::PASSOS[$m->situacao], 'onda' => $m->onda !== null ? (int) $m->onda : null, 'prioridade' => (int) $m->prioridade,
                'maquinas' => (int) $m->maquinas, 'ultimo_uso' => $m->ultimo ? Carbon::parse($m->ultimo)->format('d/m/Y') : null, 'versao' => $m->versao, 'virada_em' => $m->virada_em, 'juntos_ate' => $m->juntos_ate, 'responsavel' => $m->first_name, 'responsavel_id' => $m->responsavel_id !== null ? (string) $m->responsavel_id : null,
                'conferencia' => json_decode((string) $m->conferencia, true), 'historico' => array_map(fn ($h) => array_diff_key($h, ['user_id' => 1]) + ['quem' => $nomes[$h['user_id'] ?? 0] ?? null], array_reverse(json_decode((string) $m->historico, true) ?: []))])->all();
    }

    /** @return array{por_situacao: array<string, int>, total: int, faltam: int, parada: bool, motivo: string|null, por_semana: int} */
    public function painel(int $operadora): array
    {
        EmpresaOperadora::exigir($operadora);
        $n = DB::table('crm_migracoes')->where('business_id', $operadora)->groupBy('situacao')->selectRaw('situacao, COUNT(*) as n')->pluck('n', 'situacao')->map(fn ($x) => (int) $x)->all();
        $por = array_map(fn ($s) => $n[$s] ?? 0, array_combine(array_keys(self::SITUACOES), array_keys(self::SITUACOES)));
        $a = $this->ajustes->ler($operadora, 'migracao');

        return ['por_situacao' => $por, 'total' => array_sum($por), 'faltam' => array_sum($por) - $por['confirmada'] - $por['desistiu'], 'parada' => (bool) $a['parada'], 'motivo' => $a['motivo'], 'por_semana' => (int) $a['por_semana']];
    }

    /** @param array{onda?: ?int, prioridade?: ?int, responsavel_id?: ?int} $d */
    public function organizar(int $operadora, int $id, array $d): void
    {
        $this->linha($operadora, $id);
        $campos = array_intersect_key($d, array_flip(['onda', 'prioridade', 'responsavel_id']));
        if (! empty($campos['responsavel_id']) && ! DB::table('users')->where('business_id', $operadora)->where('id', $campos['responsavel_id'])->exists()) {
            throw new \DomainException('Escolha um responsável desta empresa.');
        }
        DB::table('crm_migracoes')->where('id', $id)->update($campos + ['updated_at' => now()]);
    }

    /** @param array{virada_em?: ?string, juntos_ate?: ?string, motivo?: ?string, totais?: ?array<string, array{antigo?: int|float|string}>} $x  o lado novo dos totais é sempre contado aqui, nunca digitado */
    public function mudar(int $operadora, int $id, string $para, array $x, int $userId): void
    {
        DB::transaction(function () use ($operadora, $id, $para, $x, $userId) {
            // Uma mudança por vez na fila: sem isto, duas viradas no mesmo instante travam uma à outra no banco.
            DB::table('business')->where('id', $operadora)->lockForUpdate()->value('id');
            $m = $this->linha($operadora, $id, true);
            if (! in_array($para, self::PASSOS[$m->situacao] ?? [], true)) {
                throw new \DomainException('Da situação “'.self::SITUACOES[$m->situacao].'” não dá para ir para “'.(self::SITUACOES[$para] ?? $para).'”.');
            }
            $campos = ['situacao' => $para];
            $nota = trim((string) ($x['motivo'] ?? ''));
            switch ($para) {
                case 'simulada':
                    $antigos = (array) ($x['totais'] ?? []);
                    $totais = $faltam = $diferentes = [];
                    foreach ($this->totaisDaqui((int) $m->empresa_id) as $nome => $aqui) {
                        $antigo = $antigos[$nome]['antigo'] ?? null;
                        if (! is_numeric($antigo)) {
                            $faltam[] = $nome;

                            continue;
                        }
                        $totais[$nome] = ['antigo' => (float) $antigo, 'novo' => $aqui];
                        if (abs((float) $antigo - $aqui) >= 0.01) {
                            $diferentes[] = $nome;
                        }
                    }
                    if ($faltam !== [] || $diferentes !== []) {
                        throw new \DomainException($faltam !== [] ? 'Informe do programa antigo: '.implode(', ', $faltam).'.' : 'Os totais não batem: '.implode(', ', $diferentes).'.');
                    }
                    $campos['conferencia'] = json_encode(['totais' => $totais, 'em' => now()->toIso8601String()], JSON_UNESCAPED_UNICODE);
                    break;
                case 'marcada':
                    $dia = ! empty($x['virada_em']) ? Carbon::parse($x['virada_em'])->startOfDay() : null;
                    if ($dia === null || $dia->lte(today())) {
                        throw new \DomainException('Marque um dia a partir de amanhã para a virada.');
                    }
                    $juntos = ! empty($x['juntos_ate']) ? Carbon::parse($x['juntos_ate'])->startOfDay() : null;
                    if ($juntos !== null && ($juntos->lt($dia) || $juntos->gt($dia->copy()->addDays(60)))) {
                        throw new \DomainException('Os dois rodam juntos por no máximo 60 dias depois da virada.');
                    }
                    $this->cabeNaSemana($operadora, $id, $dia);
                    $campos += ['virada_em' => $dia->toDateString(), 'juntos_ate' => $juntos?->toDateString()];
                    break;
                case 'virada':
                    if ($this->ajustes->ler($operadora, 'migracao')['parada']) {
                        throw new \DomainException('As viradas estão paradas. Resolva o erro da última antes de seguir.');
                    }
                    if (Carbon::parse($m->virada_em)->isFuture()) {
                        throw new \DomainException('A virada está marcada para '.Carbon::parse($m->virada_em)->format('d/m/Y').'.');
                    }
                    break;
                case 'confirmada':
                    $faltam = self::DIAS_PARA_CONFIRMAR - (int) Carbon::parse($m->virada_em)->diffInDays(today(), true);
                    if ($faltam > 0) {
                        throw new \DomainException("Espere {$faltam} dia(s). Até lá o cliente ainda pode voltar.");
                    }
                    if ($m->juntos_ate !== null && Carbon::parse($m->juntos_ate)->gte(today())) {
                        throw new \DomainException('Os dois ainda rodam juntos até '.Carbon::parse($m->juntos_ate)->format('d/m/Y').'.');
                    }
                    $p = $this->conferir($operadora, $id)['pendencias'];
                    if ($p !== []) {
                        throw new \DomainException('Antes de confirmar: '.implode('; ', $p).'.');
                    }
                    break;
                case 'voltou':
                    if (mb_strlen($nota) < 3) {
                        throw new \DomainException('Diga o que deu errado.');
                    }
                    if (! $this->programaAntigoLigado((int) $m->empresa_id)) {
                        throw new \DomainException('O programa antigo deste cliente está bloqueado. Libere a licença antes de voltar.');
                    }
                    $refazer = SaudeDoCliente::lancadasAqui((int) $m->empresa_id)->where('created_at', '>=', $m->virada_em)->count();
                    $nota .= " ({$refazer} lançamento(s) feito(s) no sistema novo desde a virada precisam entrar no antigo)";
                    // Uma volta para as próximas viradas até alguém liberar.
                    $this->ajustes->gravar($operadora, 'migracao', ['parada' => true, 'motivo' => mb_substr($nota, 0, 300)], $userId);
                    $campos['virada_em'] = null;
                    $campos['juntos_ate'] = null;
                    break;
                case 'desistiu':
                    if (mb_strlen($nota) < 3) {
                        throw new \DomainException('Diga por que o cliente desistiu.');
                    }
                    break;
            }
            $h = json_decode((string) $m->historico, true) ?: [];
            $h[] = ['de' => $m->situacao, 'para' => $para, 'nota' => $nota ?: null, 'user_id' => $userId, 'em' => now()->toIso8601String()];
            DB::table('crm_migracoes')->where('id', $id)->update($campos + ['historico' => json_encode($h, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
        });
    }

    /**
     * Confere o corte: antes do dia da virada só vale o que veio do antigo; a partir dele, só o que foi feito aqui.
     * Enquanto os dois rodam juntos, venda do antigo ainda é aceita até o fim do prazo combinado; o que entrou nos dois sempre aparece.
     *
     * @return array{pendencias: list<string>, feitas_antes: int, vindas_depois: int, vindas_juntos: int, em_dobro: list<array{data: string, aqui: int, antigo: string}>}
     */
    public function conferir(int $operadora, int $id): array
    {
        $m = $this->linha($operadora, $id);
        if ($m->virada_em === null) {
            throw new \DomainException('Marque o dia da virada antes de conferir.');
        }
        $empresa = (int) $m->empresa_id;
        $corte = Carbon::parse($m->virada_em)->startOfDay();
        $vindas = fn () => DB::table('transactions')->where('business_id', $empresa)->where('type', 'sell')->where('ref_no', 'regexp', '^[0-9]+$');
        $aqui = fn () => SaudeDoCliente::lancadasAqui($empresa)->where('type', 'sell')->where('status', 'final');
        $antes = $aqui()->where('transaction_date', '<', $corte)->count();
        $fimDoAntigo = $m->juntos_ate !== null ? Carbon::parse($m->juntos_ate)->startOfDay()->addDay() : $corte;
        $depois = $vindas()->where('transaction_date', '>=', $fimDoAntigo)->count();
        $juntos = $vindas()->where('transaction_date', '>=', $corte)->where('transaction_date', '<', $fimDoAntigo)->count();
        $dobro = DB::table('transactions as n')->join('transactions as a', fn ($j) => $j->on('a.business_id', '=', 'n.business_id')->on('a.contact_id', '=', 'n.contact_id')->on('a.final_total', '=', 'n.final_total')->on(DB::raw('DATE(a.transaction_date)'), '=', DB::raw('DATE(n.transaction_date)')))
            ->where('n.business_id', $empresa)->where('n.type', 'sell')->where('n.status', 'final')->where('a.type', 'sell')->where('a.ref_no', 'regexp', '^[0-9]+$')->where(fn ($q) => $q->whereNull('n.ref_no')->orWhere('n.ref_no', 'not regexp', '^[0-9]+$'))
            ->orderBy('n.id')->limit(100)->get(['n.id', 'n.transaction_date', 'a.ref_no'])->map(fn ($l) => ['data' => Carbon::parse($l->transaction_date)->format('d/m/Y'), 'aqui' => (int) $l->id, 'antigo' => (string) $l->ref_no])->all();
        $p = array_values(array_filter([$antes > 0 ? "{$antes} venda(s) feita(s) aqui com data de antes da virada" : null, $depois > 0 ? "{$depois} venda(s) do programa antigo com data de depois ".($m->juntos_ate !== null ? 'do prazo em que os dois rodavam juntos' : 'da virada') : null, $dobro !== [] ? count($dobro).' venda(s) nos dois' : null]));

        return ['pendencias' => $p, 'feitas_antes' => $antes, 'vindas_depois' => $depois, 'vindas_juntos' => $juntos, 'em_dobro' => $dobro];
    }

    /**
     * O que a carga deixou na empresa do cliente, contado no banco. É o lado "novo" da conferência.
     *
     * @return array<string, float>
     */
    public function totais(int $operadora, int $id): array
    {
        return $this->totaisDaqui((int) $this->linha($operadora, $id)->empresa_id);
    }

    /** @return array<string, float> */
    private function totaisDaqui(int $empresa): array
    {
        // SUPERADMIN: a operadora confere a empresa do cliente que está migrando; só números, nenhum dado dele sai daqui.
        $contatos = fn (array $tipos): float => (float) DB::table('contacts')->where('business_id', $empresa)->whereNull('deleted_at')->where('is_default', 0)->whereIn('type', $tipos)->count();
        $vendas = DB::table('transactions')->where('business_id', $empresa)->where('type', 'sell')->where('status', 'final')->where('ref_no', 'regexp', '^[0-9]+$')->selectRaw('COUNT(*) as n, COALESCE(SUM(final_total), 0) as v')->first();
        $aberto = fn (string $tipo): float => round((float) DB::table('fin_titulos')->where('business_id', $empresa)->whereNull('deleted_at')->where('tipo', $tipo)->whereIn('status', ['aberto', 'parcial'])->sum('valor_aberto'), 2);

        return ['Clientes' => $contatos(['customer', 'both']), 'Fornecedores' => $contatos(['supplier', 'both']), 'Produtos' => (float) DB::table('products')->where('business_id', $empresa)->where('type', '!=', 'modifier')->count(),
            'Peças em estoque' => round((float) DB::table('variation_location_details as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $empresa)->sum('v.qty_available'), 2),
            'Vendas' => (float) ($vendas->n ?? 0), 'Valor das vendas' => round((float) ($vendas->v ?? 0), 2), 'A receber em aberto' => $aberto('receber'), 'A pagar em aberto' => $aberto('pagar')];
    }

    /** Depois de resolver o erro da última virada, alguém libera as próximas. */
    public function liberar(int $operadora, int $userId): void
    {
        EmpresaOperadora::exigir($operadora);
        $this->ajustes->gravar($operadora, 'migracao', ['parada' => false, 'motivo' => null], $userId);
    }

    private function cabeNaSemana(int $operadora, int $id, Carbon $dia): void
    {
        $a = $this->ajustes->ler($operadora, 'migracao');
        if ($a['parada']) {
            throw new \DomainException('As viradas estão paradas. Resolva o erro da última antes de marcar outra.');
        }
        DB::table('crm_migracoes')->where('business_id', $operadora)->lockForUpdate()->pluck('id');
        $n = DB::table('crm_migracoes')->where('business_id', $operadora)->where('id', '!=', $id)->whereIn('situacao', ['marcada', 'virada', 'confirmada'])->whereBetween('virada_em', [$dia->copy()->startOfWeek()->toDateString(), $dia->copy()->endOfWeek()->toDateString()])->count();
        if ($n >= (int) $a['por_semana']) {
            throw new \DomainException("Esta semana já tem {$n} virada(s), o limite. Escolha outra.");
        }
    }

    private function programaAntigoLigado(int $empresaId): bool
    {
        $b = DB::table('business')->where('id', $empresaId)->first(['officeimpresso_bloqueado']);
        $l = DB::table('licenca_computador')->where('business_id', $empresaId);

        return ! (bool) ($b->officeimpresso_bloqueado ?? false) && ((clone $l)->count() === 0 || $l->where(fn ($q) => $q->whereNull('bloqueado')->orWhere('bloqueado', '!=', 1))->exists());
    }

    private function linha(int $operadora, int $id, bool $travar = false): object
    {
        EmpresaOperadora::exigir($operadora);
        $m = DB::table('crm_migracoes')->where('business_id', $operadora)->where('id', $id)->when($travar, fn ($q) => $q->lockForUpdate())->first();
        abort_if($m === null, 404);

        return $m;
    }
}

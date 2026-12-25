<?php

declare(strict_types=1);

namespace Modules\Captacao\Services;

use App\User;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Captacao\Entities\PlanoItem;
use Modules\Captacao\Entities\Projeto;

/** Remanejar valor entre itens, ratear despesa comum, frequência por meta, resultado e indicadores. */
final class ExecucaoDoProjeto
{
    public function __construct(private readonly PrestacaoDeContas $contas, private readonly DespesasDoProjeto $despesas) {}

    public function pedirRemanejamento(Projeto $p, int $autorId, int $de, int $para, float $valor, string $motivo): int
    {
        return DB::transaction(function () use ($p, $autorId, $de, $para, $valor, $motivo) {
            $this->conferirRemanejamento($p, $de, $para, $valor);
            if (mb_strlen(trim($motivo)) < 5) {
                throw new DomainException('Escreva o motivo do remanejamento.');
            }

            return (int) DB::table('captacao_remanejamentos')->insertGetId(['business_id' => (int) $p->business_id, 'projeto_id' => (int) $p->id, 'de_item_id' => $de, 'para_item_id' => $para, 'valor' => round($valor, 2), 'motivo' => trim($motivo),
                'created_by' => $autorId, 'created_at' => now(), 'updated_at' => now()]);
        });
    }

    /** Só a aprovação muda o plano. O total do projeto continua o mesmo, centavo por centavo. */
    public function decidirRemanejamento(int $businessId, int $id, User $quem, bool $aprova, ?string $orgao = null): void
    {
        DB::transaction(function () use ($businessId, $id, $quem, $aprova, $orgao) {
            $r = DB::table('captacao_remanejamentos')->where('business_id', $businessId)->where('id', $id)->lockForUpdate()->first() ?? throw new DomainException('Pedido não encontrado.');
            if ($r->situacao !== 'pedido') {
                throw new DomainException('Este pedido já foi decidido.');
            }
            if ($aprova && (int) $r->created_by === (int) $quem->id) {
                throw new DomainException('Quem pediu não aprova. Outra pessoa da diretoria precisa decidir.');
            }
            if ($aprova) {
                $p = Projeto::query()->where('business_id', $businessId)->lockForUpdate()->findOrFail((int) $r->projeto_id);
                $this->conferirRemanejamento($p, (int) $r->de_item_id, (int) $r->para_item_id, (float) $r->valor);
                PlanoItem::query()->whereKey((int) $r->de_item_id)->decrement('valor_previsto', (float) $r->valor);
                PlanoItem::query()->whereKey((int) $r->para_item_id)->increment('valor_previsto', (float) $r->valor);
            }
            DB::table('captacao_remanejamentos')->where('id', $id)->update(['situacao' => $aprova ? 'aprovado' : 'recusado', 'aprovado_por_orgao' => $orgao, 'decidido_por' => (int) $quem->id, 'decidido_em' => now(), 'updated_at' => now()]);
        });
    }

    private function conferirRemanejamento(Projeto $p, int $de, int $para, float $valor): void
    {
        if ($p->prestacao_entregue_em !== null) {
            throw new DomainException('A prestação de contas já foi entregue.');
        }
        $itens = collect($this->contas->financeiro($p)['itens'])->keyBy('id');
        if ($de === $para || ! $itens->has($de) || ! $itens->has($para) || $valor <= 0) {
            throw new DomainException('Escolha dois itens diferentes deste projeto e um valor.');
        }
        if (round($valor, 2) > round($itens[$de]['saldo'], 2)) {
            throw new DomainException('O item de origem só tem '.number_format(max(0, $itens[$de]['saldo']), 2, ',', '.').' sem gastar.');
        }
    }

    /** Aviso ao lançar: quanto a despesa passa do que o item previa. Não barra: quem decide é a diretoria. */
    public function avisoDeEstouro(Projeto $p, int $itemId): ?string
    {
        $i = collect($this->contas->financeiro($p)['itens'])->firstWhere('id', $itemId);

        return $i !== null && $i['saldo'] < 0 ? "O item {$i['numero']} passou do previsto em ".number_format(-$i['saldo'], 2, ',', '.').'. Remaneje valor de outro item antes de prestar contas.' : null;
    }

    /**
     * Uma nota só, paga por vários projetos. As partes somam o total da nota; o centavo que sobra fica
     * na maior parte. Cada projeto recebe a despesa com a mesma nota anexada.
     *
     * @param  list<array{projeto_id: int, plano_item_id: int, percentual: float}>  $partes
     * @param  array{descricao: string, numero_nota: string, fornecedor: string, total: float, pago_em: string, fornecedor_cnpj?: ?string}  $nota
     */
    public function ratear(int $businessId, int $autorId, array $nota, array $partes, UploadedFile $arquivo): int
    {
        if (count($partes) < 2 || count(array_unique(array_column($partes, 'projeto_id'))) !== count($partes)) {
            throw new DomainException('O rateio é entre dois ou mais projetos, sem repetir.');
        }
        if (abs(array_sum(array_column($partes, 'percentual')) - 100) > 0.001) {
            throw new DomainException('As partes precisam somar 100 por cento.');
        }
        $total = (int) round($nota['total'] * 100);
        $valores = array_map(fn ($p) => (int) floor($total * round($p['percentual'] * 100) / 10000), $partes);
        $maior = array_search(max($valores), $valores, true);
        $valores[$maior] += $total - array_sum($valores);

        return DB::transaction(function () use ($businessId, $autorId, $nota, $partes, $valores, $arquivo) {
            $id = (int) DB::table('captacao_rateios')->insertGetId(['business_id' => $businessId, 'descricao' => $nota['descricao'], 'numero_nota' => $nota['numero_nota'], 'fornecedor' => $nota['fornecedor'], 'total' => $nota['total'], 'pago_em' => $nota['pago_em'],
                'partes' => json_encode(array_map(fn ($p, $v) => $p + ['valor' => $v / 100], $partes, $valores)), 'created_by' => $autorId, 'created_at' => now(), 'updated_at' => now()]);
            foreach ($partes as $i => $parte) {
                $p = Projeto::query()->where('business_id', $businessId)->findOrFail((int) $parte['projeto_id']);
                if (! PlanoItem::query()->where('business_id', $businessId)->where('projeto_id', $p->id)->whereNull('removido_em')->whereKey((int) $parte['plano_item_id'])->exists()) {
                    throw new DomainException('Escolha um item do plano de "'.$p->titulo.'".');
                }
                $dia = Carbon::parse($nota['pago_em']);
                if (($p->execucao_inicio !== null && $dia->lt($p->execucao_inicio)) || ($p->execucao_fim !== null && $dia->gt($p->execucao_fim))) {
                    throw new DomainException('A nota está fora do período de execução de "'.$p->titulo.'".');
                }
                $c = $this->despesas->lancar($p, ['plano_item_id' => (int) $parte['plano_item_id'], 'valor' => $valores[$i] / 100, 'descricao' => $nota['descricao'].' (rateio '.$id.': '.number_format($parte['percentual'], 2, ',', '').'%)'] + $nota, $arquivo);
                $c->forceFill(['rateio_id' => $id])->save();
            }

            return $id;
        });
    }

    /** @param  array<int, bool>  $presencas  contato → veio */
    public function frequencia(Projeto $p, int $autorId, int $itemId, Carbon $dia, string $oficina, array $presencas): int
    {
        $biz = (int) $p->business_id;
        if (! PlanoItem::query()->where('business_id', $biz)->where('projeto_id', $p->id)->whereNull('removido_em')->whereKey($itemId)->exists() || trim($oficina) === '' || $dia->isFuture()) {
            throw new DomainException('Escolha a meta do plano, a oficina e um dia até hoje.');
        }
        $ids = DB::table('contacts')->where('business_id', $biz)->whereIn('id', array_keys($presencas))->pluck('id');
        foreach ($ids as $c) {
            DB::table('captacao_frequencias')->updateOrInsert(['projeto_id' => $p->id, 'dia' => $dia->toDateString(), 'oficina' => mb_substr(trim($oficina), 0, 120), 'contact_id' => (int) $c],
                ['business_id' => $biz, 'plano_item_id' => $itemId, 'presente' => $presencas[$c], 'created_by' => $autorId, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $ids->count();
    }

    /** @return list<array{item_id: int, meta: string, encontros: int, pessoas: int, presencas: int, frequencia: ?float}> */
    public function frequenciaPorMeta(Projeto $p): array
    {
        return DB::table('captacao_frequencias as f')->join('captacao_plano_itens as i', 'i.id', '=', 'f.plano_item_id')->where('f.business_id', (int) $p->business_id)->where('f.projeto_id', $p->id)->groupBy('i.id', 'i.numero', 'i.descricao', 'i.meta')->orderBy('i.numero')
            ->get(['i.id', 'i.numero', 'i.descricao', 'i.meta', DB::raw("COUNT(DISTINCT CONCAT(f.dia, f.oficina)) as e"), DB::raw('COUNT(DISTINCT f.contact_id) as p'), DB::raw('SUM(f.presente) as v'), DB::raw('COUNT(*) as t')])
            ->map(fn ($x) => ['item_id' => (int) $x->id, 'meta' => $x->numero.'. '.($x->meta ?: $x->descricao), 'encontros' => (int) $x->e, 'pessoas' => (int) $x->p, 'presencas' => (int) $x->v, 'frequencia' => $x->t > 0 ? round($x->v * 100 / $x->t, 1) : null])->all();
    }

    /** Recebido, gasto, saldo e, no fim da execução, quanto devolver ao financiador. @return list<array<string, mixed>> */
    public function resultados(int $businessId): array
    {
        return Projeto::query()->where('business_id', $businessId)->whereIn('situacao', ['execucao', 'prestacao_contas', 'encerrado'])->orderBy('titulo')->get()->map(function (Projeto $p) {
            $f = $this->contas->financeiro($p);
            $acabou = $p->execucao_fim !== null && $p->execucao_fim->isPast();

            return ['id' => (int) $p->id, 'titulo' => $p->titulo, 'previsto' => $f['previsto'], 'recebido' => $f['recebido'], 'gasto' => $f['executado'], 'saldo' => $f['saldo'], 'devolver' => $acabou ? max(0.0, $f['saldo']) : null,
                'conta_id' => $p->conta_id !== null ? (int) $p->conta_id : null, 'fora_da_conta' => count($this->foraDaConta($p))];
        })->all();
    }

    /** Conta bancária só do projeto (Lei 13.019/2014, art. 51): não pode ser a de outro projeto nem a que recebe as mensalidades. */
    public function definirConta(Projeto $p, ?int $contaId): void
    {
        $biz = (int) $p->business_id;
        if ($contaId !== null) {
            if (! DB::table('fin_contas_bancarias')->where('business_id', $biz)->where('id', $contaId)->exists()) {
                throw new DomainException('Escolha uma conta bancária desta associação.');
            }
            if ($outro = Projeto::query()->where('business_id', $biz)->where('id', '!=', $p->id)->where('conta_id', $contaId)->value('titulo')) {
                throw new DomainException('Esta conta já é do projeto "'.$outro.'".');
            }
            if (class_exists(\Modules\Associacoes\Entities\Associacao::class) && DB::getSchemaBuilder()->hasColumn('assoc_associacoes', 'mensalidade_conta_id') && \Modules\Associacoes\Entities\Associacao::query()->where('business_id', $biz)->where('mensalidade_conta_id', $contaId)->exists()) {
                throw new DomainException('Esta conta recebe as mensalidades. O dinheiro do projeto precisa de uma conta separada.');
            }
        }
        $p->forceFill(['conta_id' => $contaId])->save();
    }

    /** Resultado da análise da prestação (Lei 13.019/2014, art. 72). */
    public const RESULTADOS = ['regular' => 'aprovada', 'ressalvas' => 'aprovada com ressalvas', 'irregular' => 'rejeitada'];

    /**
     * O que a lei manda divulgar e o projeto ainda não guardava (Lei 13.019/2014, art. 11).
     *
     * @param  array{assinado_em?: ?string, prestacao_analise_ate?: ?string, prestacao_resultado?: ?string, prestacao_analisada_em?: ?string, equipe_total?: mixed, equipe?: ?string}  $d
     */
    public function definirDadosPublicos(Projeto $p, array $d): void
    {
        if (($d['prestacao_resultado'] ?? null) !== null && $p->prestacao_entregue_em === null) {
            throw new DomainException('Registre primeiro a entrega da prestação de contas.');
        }
        $funcoes = [];
        foreach (preg_split('/\R/u', trim((string) ($d['equipe'] ?? ''))) ?: [] as $l) {
            if (trim($l) === '') {
                continue;
            }
            if (preg_match('/^(.{2,80}?)\s*;\s*(\d{1,3}(?:\.\d{3})*|\d+)(?:,(\d{1,2}))?$/u', trim($l), $m) !== 1) {
                throw new DomainException('Escreva cada função assim: Coordenação; 2500,00. Não entendi: '.mb_substr(trim($l), 0, 60));
            }
            $funcoes[] = ['funcao' => $m[1], 'valor' => (float) (str_replace('.', '', $m[2]).'.'.($m[3] ?? '0'))];
        }
        $total = isset($d['equipe_total']) ? round((float) $d['equipe_total'], 2) : null;
        if ($funcoes !== [] && ! ($total > 0)) {
            throw new DomainException('Informe também o total pago à equipe.');
        }
        if ($total > 0 && $funcoes === []) {
            throw new DomainException('Informe as funções da equipe e quanto cada uma recebe.');
        }
        $p->forceFill(['assinado_em' => $d['assinado_em'] ?? null, 'prestacao_analise_ate' => $d['prestacao_analise_ate'] ?? null, 'prestacao_resultado' => $d['prestacao_resultado'] ?? null, 'prestacao_analisada_em' => $d['prestacao_analisada_em'] ?? null,
            'equipe_publica' => $total === null ? null : json_encode(['total' => $total, 'funcoes' => $funcoes], JSON_UNESCAPED_UNICODE)])->save();
    }

    /** Aportes do projeto recebidos em outra conta. @return list<array{valor: float, dia: string}> */
    public function foraDaConta(Projeto $p): array
    {
        if ($p->conta_id === null) {
            return [];
        }

        return DB::table('fin_titulo_baixas as b')->join('fin_titulos as t', 't.id', '=', 'b.titulo_id')->join('captacao_aportes as a', fn ($j) => $j->on('a.business_id', '=', 't.business_id')->whereRaw("t.origem_chave LIKE CONCAT('captacao_aporte:', a.id, '%')"))
            ->where('t.business_id', (int) $p->business_id)->where('a.projeto_id', $p->id)->whereNull('b.estorno_de_id')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('fin_titulo_baixas as x')->whereColumn('x.estorno_de_id', 'b.id'))
            ->where('b.conta_bancaria_id', '!=', (int) $p->conta_id)->get(['b.valor_baixa', 'b.data_baixa'])->map(fn ($b) => ['valor' => (float) $b->valor_baixa, 'dia' => substr((string) $b->data_baixa, 0, 10)])->all();
    }

    /** Números por financiador no período. @return list<array{id: int, fonte: string, projetos: int, recebido: float, pessoas: int, atividades: int}> */
    public function impactoPorFinanciador(int $businessId, Carbon $de, Carbon $ate): array
    {
        $r = [$de->toDateString(), $ate->toDateString()];

        return DB::table('captacao_fontes as f')->join('captacao_projetos as p', fn ($j) => $j->on('p.fonte_id', '=', 'f.id')->on('p.business_id', '=', 'f.business_id'))->where('f.business_id', $businessId)->groupBy('f.id', 'f.nome')->orderBy('f.nome')->get(['f.id', 'f.nome', DB::raw('GROUP_CONCAT(DISTINCT p.id) as ps')])
            ->map(function ($f) use ($businessId, $r) {
                $ps = array_map('intval', explode(',', (string) $f->ps));

                return ['id' => (int) $f->id, 'fonte' => $f->nome, 'projetos' => count($ps),
                    'recebido' => round((float) DB::table('captacao_aportes')->where('business_id', $businessId)->whereIn('projeto_id', $ps)->whereNull('removido_em')->where('natureza', 'financeiro')->whereBetween('recebido_em', $r)->sum('valor'), 2),
                    'pessoas' => DB::table('captacao_frequencias')->where('business_id', $businessId)->whereIn('projeto_id', $ps)->where('presente', true)->whereBetween('dia', $r)->distinct()->count('contact_id'),
                    'atividades' => class_exists(\Modules\Associacoes\Entities\Atividade::class) && DB::getSchemaBuilder()->hasTable('assoc_atividades') ? \Modules\Associacoes\Entities\Atividade::query()->where('business_id', $businessId)->whereIn('captacao_projeto_id', $ps)->whereBetween('data', $r)->count() : 0];
            })->all();
    }

    /** Editais publicados no catálogo que ainda dão tempo, para avisar no Início. @return list<array{id: int, titulo: string, orgao: ?string, ate: string, dias: int, link: ?string}> */
    public function editaisAbertos(int $dias = 60): array
    {
        return DB::table('captacao_editais_catalogo')->where('situacao', 'publicado')->whereBetween('inscricao_ate', [today()->toDateString(), today()->addDays($dias)->toDateString()])->orderBy('inscricao_ate')->limit(50)->get()
            ->map(fn ($e) => ['id' => (int) $e->id, 'titulo' => $e->titulo, 'orgao' => $e->orgao, 'ate' => substr((string) $e->inscricao_ate, 0, 10), 'dias' => (int) today()->diffInDays(Carbon::parse($e->inscricao_ate)), 'link' => $e->link])->all();
    }
}

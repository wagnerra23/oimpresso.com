<?php

declare(strict_types=1);

namespace Modules\Captacao\Http\Controllers;

use App\Services\Funcoes\FuncoesDaEmpresa;
use App\Support\Telas\ComTelaDeGestao;
use App\Support\Telas\TelaDeGestao as T;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Response;
use Modules\Captacao\Entities\PlanoItem;
use Modules\Captacao\Entities\Projeto;
use Modules\Captacao\Services\CaptacaoAcesso;
use Modules\Captacao\Services\DespesasDoProjeto;
use Modules\Captacao\Services\ExecucaoDoProjeto;
use Modules\Captacao\Services\PrestacaoDeContas;
use Modules\Captacao\Services\RascunhoDoProjeto;

/** Gestão da captação: resultado por projeto, editais abertos, impacto por financiador, rateio, remanejamento e frequência. */
class GestaoCaptacaoController extends Controller
{
    use ComTelaDeGestao;

    private const U = '/captacao/gestao';

    public function __construct(private readonly ExecucaoDoProjeto $s) {}

    protected function area(): string
    {
        return 'captacao';
    }

    public function painel(Request $r): Response
    {
        $biz = $this->empresa($r);
        [$de, $ate] = [$this->data($r->query('de'), now()->startOfYear()), $this->data($r->query('ate'), today())];
        $ed = $this->edita($r);
        $res = $this->s->resultados($biz);
        $contas = $this->contas($biz);
        $t = $this->tela($r, 'Gestão da captação', $this->abas($r), self::U)
            ->tabela('projetos', 'Resultado por projeto', ['titulo' => 'Projeto', 'previsto' => ['Previsto', 'moeda'], 'recebido' => ['Recebido', 'moeda'], 'gasto' => ['Gasto', 'moeda'], 'saldo' => ['Saldo', 'moeda'], 'devolver' => ['A devolver', 'moeda'], 'conta' => 'Conta'], array_map(fn ($x) => ['titulo' => ['texto' => $x['titulo'], 'href' => self::U.'/projetos/'.$x['id']],
                'conta' => $x['conta_id'] === null ? '—' : ($contas[$x['conta_id']] ?? 'conta removida').($x['fora_da_conta'] > 0 ? ' · '.$x['fora_da_conta'].' aportes entraram em outra conta' : '')] + $x, $res), 'Nenhum projeto em execução.', ['ajuda' => 'A devolver aparece quando a execução termina e sobra dinheiro.'])
            ->tabela('editais', 'Editais abertos', ['titulo' => 'Edital', 'orgao' => 'Quem lançou', 'ate' => ['Inscrição até', 'data'], 'aviso' => ['Prazo', 'selo']], array_map(fn ($e) => ['aviso' => T::selo($e['dias'] === 0 ? 'Termina hoje' : 'Faltam '.$e['dias'].' dias', $e['dias'] <= 10 ? 'danger' : ($e['dias'] <= 20 ? 'warning' : 'info'))] + $e, $this->s->editaisAbertos()), 'Nenhum edital aberto nos próximos 60 dias.')
            ->filtros([T::campo('de', 'De', 'data'), T::campo('ate', 'Até', 'data')], ['de' => $de->toDateString(), 'ate' => $ate->toDateString()])
            ->tabela('impacto', 'Impacto por financiador', ['fonte' => 'Financiador', 'projetos' => ['Projetos', 'numero'], 'recebido' => ['Recebido', 'moeda'], 'pessoas' => ['Pessoas atendidas', 'numero'], 'atividades' => ['Atividades', 'numero']], $this->s->impactoPorFinanciador($biz, $de, $ate), 'Nenhum projeto ligado a um financiador.', ['ajuda' => 'Cada pessoa conta uma vez, mesmo indo a várias oficinas.']);
        if ($this->ligada($r, 'rateio')) {
            $t->tabela('rateios', 'Despesas rateadas', ['descricao' => 'Despesa', 'numero_nota' => 'Nota', 'fornecedor' => 'Fornecedor', 'total' => ['Total', 'moeda'], 'partes' => 'Partes'], DB::table('captacao_rateios')->where('business_id', $biz)->orderByDesc('id')->limit(50)->get()
                ->map(fn ($x) => ['total' => (float) $x->total, 'partes' => implode(' · ', array_map(fn ($p) => 'projeto '.$p['projeto_id'].': '.number_format($p['valor'], 2, ',', '.'), json_decode((string) $x->partes, true)))] + (array) $x)->all(), 'Nenhum rateio.', ['novo' => $ed ? T::fazer('rateio', 'Ratear despesa', self::U.'/rateios', [
                    T::campo('descricao', 'Despesa', 'texto', true), T::campo('numero_nota', 'Número da nota', 'texto', true), T::campo('fornecedor', 'Fornecedor', 'texto', true), T::campo('total', 'Total da nota', 'moeda', true), T::campo('pago_em', 'Pago em', 'data', true),
                    T::campo('item_1', 'Primeiro projeto e item', 'opcao', true, T::opcoes($i = $this->itens($biz))), T::campo('pct_1', 'Parte do primeiro, em %', 'percentual', true), T::campo('item_2', 'Segundo projeto e item', 'opcao', true, T::opcoes($i)), T::campo('pct_2', 'Parte do segundo, em %', 'percentual', true),
                    T::campo('item_3', 'Terceiro projeto e item', 'opcao', false, T::opcoes(['' => 'Não há'] + $i)), T::campo('pct_3', 'Parte do terceiro, em %', 'percentual'), T::campo('arquivo', 'Nota ou comprovante', 'arquivo', true, ['aceita' => '.pdf,.jpg,.jpeg,.png'])]) : null]);
        }

        return $t->resposta();
    }

    public function projeto(Request $r, int $id, PrestacaoDeContas $contas): Response
    {
        $p = $this->doId($r, $id);
        $biz = $this->empresa($r);
        $ed = $this->edita($r);
        $f = $contas->financeiro($p);
        $itens = collect($f['itens'])->mapWithKeys(fn ($i) => [$i['id'] => $i['numero'].'. '.$i['descricao']])->all();
        $t = $this->tela($r, $p->titulo, $this->abas($r), self::U)->voltar('Gestão da captação', self::U)
            ->numeros([['rotulo' => 'Previsto', 'valor' => $f['previsto'], 'formato' => 'moeda'], ['rotulo' => 'Recebido', 'valor' => $f['recebido'], 'formato' => 'moeda'], ['rotulo' => 'Gasto', 'valor' => $f['executado'], 'formato' => 'moeda'], ['rotulo' => 'Saldo', 'valor' => $f['saldo'], 'formato' => 'moeda', 'tom' => $f['saldo'] < 0 ? 'danger' : 'neutral']])
            ->tabela('itens', 'Plano de trabalho', ['nome' => 'Item', 'previsto' => ['Previsto', 'moeda'], 'gasto' => ['Gasto', 'moeda'], 'saldo' => ['Saldo', 'moeda'], 'aviso' => ['Aviso', 'selo']], array_map(fn ($i) => ['id' => $i['id'], 'nome' => $itens[$i['id']], 'previsto' => $i['valor_previsto'] ?? $i['previsto'] ?? null, 'gasto' => $i['executado'] ?? $i['gasto'] ?? null, 'saldo' => $i['saldo'], 'aviso' => $i['saldo'] < 0 ? T::selo('Passou do previsto', 'danger') : null], $f['itens']), 'O plano ainda não tem itens.');
        if ($this->ligada($r, 'conta_propria') && $ed) {
            $t->formulario('Conta do projeto', T::fazer('conta', 'Gravar', self::U."/projetos/{$id}/conta", [T::campo('conta_id', 'Conta bancária', 'opcao', false, ['padrao' => (string) $p->conta_id] + T::opcoes(['' => 'Nenhuma'] + $this->contas($biz)))]), 'Parceria com o poder público pede conta separada (Lei 13.019/2014, art. 51).');
        }
        if ($this->ligada($r, 'remanejar')) {
            $t->tabela('remanejamentos', 'Remanejamentos', ['de' => 'Sai de', 'para' => 'Vai para', 'valor' => ['Valor', 'moeda'], 'motivo' => 'Motivo', 'orgao' => 'Autorização do órgão', 'situacao' => ['Situação', 'selo']], DB::table('captacao_remanejamentos')->where('business_id', $biz)->where('projeto_id', $id)->orderByDesc('id')->get()
                ->map(fn ($x) => ['id' => $x->id, 'de' => $itens[$x->de_item_id] ?? '—', 'para' => $itens[$x->para_item_id] ?? '—', 'valor' => (float) $x->valor, 'motivo' => $x->motivo, 'orgao' => $x->aprovado_por_orgao ?? '—', 'situacao' => ['pedido' => T::selo('Falta aprovar', 'warning'), 'aprovado' => T::selo('Aprovado', 'success'), 'recusado' => T::selo('Recusado')][$x->situacao],
                    '_acoes' => $ed && $x->situacao === 'pedido' && (int) $x->created_by !== (int) $this->pessoa($r)->id ? ['aprovar', 'recusar'] : []])->all(), 'Nenhum remanejamento.', ['ajuda' => 'Quem pede não aprova. Veja no termo se o órgão precisa autorizar antes.', 'novo' => $ed ? T::fazer('remanejar', 'Pedir remanejamento', self::U."/projetos/{$id}/remanejar", [T::campo('de', 'Sai de', 'opcao', true, T::opcoes($itens)), T::campo('para', 'Vai para', 'opcao', true, T::opcoes($itens)), T::campo('valor', 'Valor', 'moeda', true), T::campo('motivo', 'Motivo', 'texto', true)]) : null,
                    'acoes' => [T::fazer('aprovar', 'Aprovar', self::U.'/remanejamentos/{id}/aprovar', [T::campo('orgao', 'Autorização do órgão', 'texto', false, ['ajuda' => 'Número do ofício ou do e-mail e a data, se o termo pede.'])]), T::fazer('recusar', 'Recusar', self::U.'/remanejamentos/{id}/recusar', [], ['perigo' => true])]]);
        }
        if ($this->ligada($r, 'frequencia')) {
            $t->tabela('frequencia', 'Frequência por meta', ['meta' => 'Meta', 'encontros' => ['Encontros', 'numero'], 'pessoas' => ['Pessoas', 'numero'], 'presencas' => ['Presenças', 'numero'], 'frequencia' => ['Frequência', 'percentual']], array_map(fn ($x) => ['id' => $x['item_id']] + $x, $this->s->frequenciaPorMeta($p)), 'Nenhuma lista lançada.', ['novo' => $ed ? T::fazer('frequencia', 'Lançar presença', self::U."/projetos/{$id}/frequencia", [
                T::campo('plano_item_id', 'Meta', 'opcao', true, T::opcoes($itens)), T::campo('oficina', 'Oficina', 'texto', true), T::campo('dia', 'Dia', 'data', true, ['padrao' => today()->toDateString()]), T::campo('vieram', 'Quem veio', 'varios', false, T::opcoes($gente = $this->gente($biz, $id))), T::campo('faltaram', 'Quem faltou', 'varios', false, T::opcoes($gente))]) : null]);
            $ed && $t->formulario('Colocar pessoa na oficina', T::fazer('pessoa', 'Lançar', self::U."/projetos/{$id}/frequencia", [T::campo('contact_id', 'Pessoa', 'busca', true, ['busca' => self::U.'/contatos.json']), T::campo('plano_item_id', 'Meta', 'opcao', true, T::opcoes($itens)), T::campo('oficina', 'Oficina', 'texto', true), T::campo('dia', 'Dia em que veio', 'data', true, ['padrao' => today()->toDateString()])]), 'Depois do primeiro dia, a pessoa aparece na lista de presença.');
        }
        if ($this->ligada($r, 'ia_projeto') && $ed) {
            $t->formulario('Rascunho por inteligência artificial', T::fazer('ia', 'Escrever rascunho', self::U."/projetos/{$id}/rascunho", [T::campo('parte', 'Parte', 'opcao', true, T::opcoes(RascunhoDoProjeto::PARTES)), T::campo('dados', 'O que a associação faz e para quem', 'texto_longo', true, ['ajuda' => 'Não escreva nome, documento nem dado de saúde de ninguém.'])]), 'Sai um texto para revisar e copiar. Onde faltar informação, ele deixa marcado para completar.');
        }

        return $t->resposta();
    }

    public function funcoes(Request $r, FuncoesDaEmpresa $f): Response
    {
        abort_unless($this->edita($r), 403);

        return T::funcoes($f, $this->empresa($r), 'captacao', self::U.'/funcoes', true)->abas($this->abas($r), self::U.'/funcoes')->resposta();
    }

    public function funcao(Request $r, string $funcao): RedirectResponse
    {
        abort_unless($this->edita($r), 403);

        return $this->definirFuncao($r, $funcao);
    }

    public function contatosJson(Request $r): \Illuminate\Http\JsonResponse
    {
        abort_unless($this->edita($r), 403);

        return $this->contatos($this->empresa($r), (string) $r->query('q', ''));
    }

    public function gravar(Request $r, int $id, string $acao): RedirectResponse
    {
        abort_unless($this->edita($r), 403);
        $this->exigirLigada($r, ['conta' => 'conta_propria', 'remanejar' => 'remanejar', 'frequencia' => 'frequencia', 'rascunho' => 'ia_projeto'][$acao] ?? abort(404));
        $p = $this->doId($r, $id);
        $u = $this->pessoa($r);

        return $this->fazer(fn () => match ($acao) {
            'conta' => $this->com('Conta do projeto gravada.', fn () => $this->s->definirConta($p, $this->numero($r->input('conta_id')))),
            'remanejar' => $this->com('Pedido feito. Outra pessoa da diretoria aprova.', function () use ($r, $p, $u) {
                $d = $r->validate(['de' => ['required', 'integer'], 'para' => ['required', 'integer'], 'valor' => ['required', 'numeric', 'min:0.01'], 'motivo' => ['required', 'string', 'max:500']]);
                $this->s->pedirRemanejamento($p, (int) $u->id, (int) $d['de'], (int) $d['para'], (float) $d['valor'], $d['motivo']);
            }),
            'frequencia' => $this->frequencia($r, $p, (int) $u->id),
            'rascunho' => (function () use ($r, $p, $u) {
                $parte = $this->escrito($r, 'parte');

                return $this->pronto($r, 'Rascunho para revisar: '.(RascunhoDoProjeto::PARTES[$parte] ?? ''), app(RascunhoDoProjeto::class)->escrever($p, $u, $parte, $this->escrito($r, 'dados')));
            })(),
        });
    }

    public function decidir(Request $r, int $id, string $decisao): RedirectResponse
    {
        abort_unless($this->edita($r), 403);
        $this->exigirLigada($r, 'remanejar');
        $this->pertence('captacao_remanejamentos', $this->empresa($r), $id);

        return $this->fazer(function () use ($r, $id, $decisao) {
            $this->s->decidirRemanejamento($this->empresa($r), $id, $this->pessoa($r), $decisao === 'aprovar', $this->escrito($r, 'orgao') ?: null);

            return $decisao === 'aprovar' ? 'Remanejamento aprovado. O plano mudou e o total ficou igual.' : 'Remanejamento recusado.';
        });
    }

    public function rateio(Request $r): RedirectResponse
    {
        abort_unless($this->edita($r), 403);
        $this->exigirLigada($r, 'rateio');
        $d = $r->validate(['descricao' => ['required', 'string', 'max:150'], 'numero_nota' => ['required', 'string', 'max:60'], 'fornecedor' => ['required', 'string', 'max:191'], 'total' => ['required', 'numeric', 'min:0.01'], 'pago_em' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'arquivo' => ['required', 'file', 'max:'.DespesasDoProjeto::MAX_KB, 'mimetypes:'.implode(',', array_keys(DespesasDoProjeto::MIMES))], 'item_1' => ['required', 'integer'], 'pct_1' => ['required', 'numeric', 'min:0.01'], 'item_2' => ['required', 'integer'], 'pct_2' => ['required', 'numeric', 'min:0.01'], 'item_3' => ['nullable', 'integer'], 'pct_3' => ['nullable', 'numeric', 'min:0.01']],
            ['arquivo.*' => 'Anexe a nota ou o comprovante em PDF, JPG ou PNG, até 10 MB.']);

        return $this->fazer(function () use ($r, $d) {
            $biz = $this->empresa($r);
            $partes = [];
            foreach ([1, 2, 3] as $n) {
                if (! empty($d["item_{$n}"])) {
                    $i = PlanoItem::query()->where('business_id', $biz)->whereNull('removido_em')->find((int) $d["item_{$n}"]) ?? throw new DomainException('Escolha itens desta associação.');
                    $partes[] = ['projeto_id' => (int) $i->projeto_id, 'plano_item_id' => (int) $i->id, 'percentual' => (float) ($d["pct_{$n}"] ?? 0)];
                }
            }
            $this->s->ratear($biz, (int) $this->pessoa($r)->id, ['descricao' => $d['descricao'], 'numero_nota' => $d['numero_nota'], 'fornecedor' => $d['fornecedor'], 'total' => (float) $d['total'], 'pago_em' => $d['pago_em']], $partes, $r->file('arquivo'));

            return 'Despesa rateada em '.count($partes).' projetos, somando o total da nota.';
        });
    }

    private function frequencia(Request $r, Projeto $p, int $autor): string
    {
        $d = $r->validate(['plano_item_id' => ['required', 'integer'], 'oficina' => ['required', 'string', 'max:120'], 'dia' => ['required', 'date_format:Y-m-d'], 'vieram' => ['nullable', 'array', 'max:500'], 'vieram.*' => ['integer'], 'faltaram' => ['nullable', 'array', 'max:500'], 'faltaram.*' => ['integer'], 'contact_id' => ['nullable', 'integer']]);
        $lista = array_fill_keys(array_map('intval', $d['faltaram'] ?? []), false);
        foreach (array_merge($d['vieram'] ?? [], isset($d['contact_id']) ? [$d['contact_id']] : []) as $c) {
            $lista[(int) $c] = true;
        }
        if ($lista === []) {
            throw new DomainException('Marque quem veio.');
        }

        $n = $this->s->frequencia($p, $autor, (int) $d['plano_item_id'], Carbon::parse($d['dia']), $d['oficina'], $lista);

        return $n === 1 ? '1 presença gravada.' : $n.' presenças gravadas.';
    }

    /** @return array<int, string> quem já esteve numa oficina deste projeto */
    private function gente(int $biz, int $projeto): array
    {
        return DB::table('captacao_frequencias as f')->join('contacts as c', 'c.id', '=', 'f.contact_id')->where('f.business_id', $biz)->where('f.projeto_id', $projeto)->orderBy('c.name')->distinct()->pluck('c.name', 'c.id')->all();
    }

    /** @return array<int, string> */
    private function itens(int $biz): array
    {
        return DB::table('captacao_plano_itens as i')->join('captacao_projetos as p', 'p.id', '=', 'i.projeto_id')->where('i.business_id', $biz)->whereNull('i.removido_em')->whereNull('p.prestacao_entregue_em')->whereIn('p.situacao', ['execucao', 'prestacao_contas'])->orderBy('p.titulo')->orderBy('i.numero')->limit(500)->get(['i.id', 'i.numero', 'i.descricao', 'p.titulo'])
            ->mapWithKeys(fn ($x) => [(int) $x->id => $x->titulo.': '.$x->numero.'. '.$x->descricao])->all();
    }

    /** @return array<int, string> */
    private function contas(int $biz): array
    {
        return DB::table('fin_contas_bancarias as f')->join('accounts as a', 'a.id', '=', 'f.account_id')->where('f.business_id', $biz)->whereNull('a.deleted_at')->orderBy('a.name')->pluck('a.name', 'f.id')->all();
    }

    private function doId(Request $r, int $id): Projeto
    {
        return Projeto::query()->where('business_id', $this->empresa($r))->findOrFail($id);
    }

    private function edita(Request $r): bool
    {
        return $this->pessoa($r)->can(CaptacaoAcesso::PERMISSAO_EDITAR);
    }

    /** @return list<array{0: string, 1: string}> */
    private function abas(Request $r): array
    {
        return array_merge([['Resultados', self::U]], $this->edita($r) ? [['Funções', self::U.'/funcoes']] : []);
    }
}

<?php

declare(strict_types=1);

namespace Modules\Juridico\Http\Controllers;

use App\Support\Telas\ComTelaDeGestao;
use App\Support\Telas\TelaDeGestao as T;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Juridico\Entities\Advogado;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\Prazo;
use Modules\Juridico\Services\Escritorio\AndamentoDoCaso;
use Modules\Juridico\Services\Escritorio\EquipeDoEscritorio;
use Modules\Juridico\Services\Escritorio\HonorariosDoCaso;
use Modules\Juridico\Services\Escritorio\LinksDoEscritorio;
use Modules\Juridico\Services\Escritorio\PainelDoEscritorio;
use Modules\Juridico\Services\Escritorio\PecasDoEscritorio;
use Modules\Juridico\Services\Escritorio\PrazosDoEscritorio;
use Modules\Juridico\Services\Escritorio\ProcessosDoCaso;
use Modules\Juridico\Services\Escritorio\PublicacoesDoDiario;
use Modules\Juridico\Services\JuridicoAcesso;
use Modules\Juridico\Services\RegistroDeAcesso;

/**
 * Gravações da gestão do escritório (US-JURIDICO-030). O caso sempre passa pelo alcance da pessoa; dinheiro,
 * equipe e funções são do gestor; função desligada responde 404. Nenhuma ação envia mensagem a cliente.
 */
class EscritorioAcoesController extends Controller
{
    use ComTelaDeGestao;

    public function __construct(private readonly JuridicoAcesso $acesso, private readonly EquipeDoEscritorio $equipe) {}

    protected function area(): string
    {
        return 'juridico';
    }

    // Escritório -------------------------------------------------------

    public function relatorio(Request $r, PainelDoEscritorio $s): RedirectResponse
    {
        $this->gestor($r);
        $d = $r->validate(['contact_id' => ['required', 'integer', $this->cliente($r)], 'de' => ['bail', 'required', 'string', 'date_format:Y-m-d'], 'ate' => ['bail', 'required', 'string', 'date_format:Y-m-d', $this->depoisDe($r, 'de')]]);

        return $this->fazer(fn () => $this->pronto($r, 'Relatório', $s->relatorioDoCliente($this->empresa($r), (int) $d['contact_id'], Carbon::parse($d['de']), Carbon::parse($d['ate']))));
    }

    public function abrirCaso(Request $r, ProcessosDoCaso $s, PublicacoesDoDiario $pub): RedirectResponse
    {
        $d = $r->validate(['contact_id' => ['required', 'integer', $this->cliente($r)], 'titulo' => ['required', 'string', 'max:191'], 'area' => ['required', 'string'], 'numero' => ['nullable', 'string', 'max:40'], 'vara' => ['nullable', 'string', 'max:120'],
            'contraria' => ['nullable', 'string', 'max:191'], 'documento_contraria' => ['nullable', 'string', 'max:20'], 'valor_causa' => ['nullable', 'numeric', 'min:0'], 'ciente' => ['nullable', 'boolean'], 'unidade_id' => ['nullable', 'integer']]);
        $this->equipe->recusarEstagiario($this->pessoa($r));
        $c = T::tentar(function () use ($r, $s, $d, $pub) {
            $c = $s->abrir($this->empresa($r), $this->pessoa($r), $this->advogado($r), ['contact_id' => (int) $d['contact_id'], 'valor_causa' => isset($d['valor_causa']) ? (float) $d['valor_causa'] : null,
                'unidade_id' => $this->equipe->unidadeDoNovo($this->empresa($r), $this->pessoa($r), isset($d['unidade_id']) ? (int) $d['unidade_id'] : null)] + $d, $r->boolean('ciente'));
            foreach (DB::table('jr_processos')->where('caso_id', $c->id)->pluck('numero') as $n) {
                $pub->ligar($this->empresa($r), $n, (int) $c->id);
            }

            return $c;
        });

        return redirect(EscritorioPainelController::urlDaGestao((int) $c->id))->with('status', ['success' => 1, 'msg' => 'Caso aberto.']);
    }

    public function conflito(Request $r, ProcessosDoCaso $s): RedirectResponse
    {
        $d = $r->validate(['cliente' => ['required', 'string', 'min:3', 'max:191'], 'documento' => ['nullable', 'string', 'max:20'], 'contraria' => ['nullable', 'string', 'max:191'], 'documento_contraria' => ['nullable', 'string', 'max:20']]);

        return $this->fazer(function () use ($r, $s, $d) {
            $l = $s->conflitos($this->empresa($r), $d['cliente'], $d['documento'] ?? null, (string) ($d['contraria'] ?? ''), $d['documento_contraria'] ?? null);

            return $l === [] ? 'Nada encontrado com estes nomes e documentos.'
                : $this->atencao($r, 'Possível conflito de interesse', 'Possível conflito: '.ProcessosDoCaso::emFrase($l).'.');
        });
    }

    // Publicações ------------------------------------------------------

    public function buscarDiario(Request $r, PublicacoesDoDiario $s): RedirectResponse
    {
        $this->exigirLigada($r, 'diario');

        return $this->fazer(function () use ($r, $s) {
            $x = $s->buscar($this->empresa($r));

            return $x['falhas'] !== [] ? 'O Diário não respondeu para '.implode('; ', $x['falhas']).'. O que faltou será buscado de novo.' : ($x['novas'] === 1 ? '1 publicação nova.' : $x['novas'].' publicações novas.');
        });
    }

    public function tratar(Request $r, int $id, string $acao, PublicacoesDoDiario $s): RedirectResponse
    {
        $caso = DB::table('jr_publicacoes')->where('business_id', $this->empresa($r))->where('id', $id)->first(['caso_id']) ?? abort(404);
        $caso->caso_id !== null && $this->acesso->casoDoEscritorioOuFalha((int) $caso->caso_id);

        return $this->fazer(fn () => $s->tratar($this->empresa($r), $id, $this->naoEstagiario($r, $caso->caso_id !== null ? (int) $caso->caso_id : null), ['acao' => $acao] + $this->tratamento($r)));
    }

    public function tratarLote(Request $r, PublicacoesDoDiario $s): RedirectResponse
    {
        $d = $r->validate(['q' => ['nullable', 'string', 'max:80'], 'acao' => ['required', Rule::in(['prazo', 'ciencia', 'descartar'])]]);
        $biz = $this->empresa($r);
        $q = trim((string) ($d['q'] ?? ''));

        return $this->fazer(function () use ($r, $s, $d, $biz, $q) {
            $quem = $this->naoEstagiario($r);
            $ids = DB::table('jr_publicacoes')->where('business_id', $biz)->where('situacao', 'tratar')->where(fn ($w) => $w->whereNull('caso_id')->orWhereIn('caso_id', $this->acesso->casosDoEscritorio()->select('jr_casos.id')))
                ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('texto', 'like', '%'.addcslashes($q, '%_\\').'%')->orWhere('numero', 'like', preg_replace('/\D/', '', $q).'_%')))->orderBy('id')->limit(1000)->pluck('id')->all();
            $x = $s->tratarEmLote($biz, $ids, $quem, $d + $this->tratamento($r));

            return $x['feitas'].' tratadas.'.($x['ficaram'] === [] ? '' : ' Ficaram na lista: '.implode('; ', array_map(fn ($m, $n) => $n.' '.rtrim(mb_strtolower($m), '.'), array_keys($x['ficaram']), $x['ficaram'])).'.');
        });
    }

    // Prazos e compromissos ---------------------------------------------

    public function prazo(Request $r, int $id, string $acao, PrazosDoEscritorio $s): RedirectResponse
    {
        $p = Prazo::query()->where('business_id', $this->empresa($r))->findOrFail($id);
        $c = $this->acesso->casoDoEscritorioOuFalha((int) $p->caso_id);
        $r->validate(['protocolo' => ['nullable', 'string', 'max:80'], 'arquivo' => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png'], 'motivo' => ['nullable', 'string', 'max:255'], 'user_id' => [$acao === 'passar' ? 'required' : 'nullable', 'integer']], ['arquivo.*' => 'O comprovante é PDF, JPG ou PNG de até 10 MB.']);

        return $this->fazer(fn () => match ($acao) {
            'conferir' => $this->com('Data conferida.', fn () => $s->conferir($c, $p, $this->pessoa($r))),
            'cumprir' => $this->com('Prazo cumprido.', fn () => $s->cumprir($c, $p, $this->pessoa($r), trim($this->escrito($r, 'protocolo')) ?: null, $r->file('arquivo'))),
            'cancelar' => $this->com('Prazo cancelado. O motivo ficou registrado.', fn () => $s->cancelar($c, $p, $this->pessoa($r), (string) $r->input('motivo'))),
            'passar' => $this->com('Prazo passado.', function () use ($r, $p, $c) {
                $this->naoEstagiario($r, (int) $c->id);
                $this->equipe->daCasa($this->empresa($r), $r->integer('user_id'));
                $this->equipe->recusarBarrado($c, $r->integer('user_id'));
                $p->forceFill(['responsavel_id' => $this->equipe->hoje($this->empresa($r), $r->integer('user_id'), null, (int) $c->contact_id)])->save();
            }),
            default => abort(404),
        });
    }

    public function compromisso(Request $r, AndamentoDoCaso $s): RedirectResponse
    {
        $d = $r->validate(['tipo' => ['required', 'string'], 'titulo' => ['required', 'string', 'max:191'], 'inicio' => ['required', 'date'], 'local' => ['nullable', 'string', 'max:191'], 'link' => ['nullable', 'string', 'max:255'], 'levar' => ['nullable', 'string', 'max:255'], 'responsavel_id' => ['nullable', 'integer'], 'caso_id' => ['nullable', 'integer']]);
        $c = isset($d['caso_id']) ? $this->acesso->casoDoEscritorioOuFalha((int) $d['caso_id']) : null;

        return $this->fazer(fn () => $this->com('Compromisso marcado.', fn () => $s->compromisso($this->empresa($r), $c, ['inicio' => Carbon::parse($d['inicio']), 'responsavel_id' => isset($d['responsavel_id']) ? (int) $d['responsavel_id'] : null] + $d, (int) $this->pessoa($r)->id)));
    }

    public function compromissoAcao(Request $r, int $id, string $acao, AndamentoDoCaso $s): RedirectResponse
    {
        $k = DB::table('jr_compromissos')->where('business_id', $this->empresa($r))->where('id', $id)->first() ?? abort(404);
        $k->caso_id !== null && $this->acesso->casoDoEscritorioOuFalha((int) $k->caso_id);

        return $this->fazer(function () use ($r, $id, $acao, $s) {
            if ($acao === 'lembrete') {
                return $this->pronto($r, 'Lembrete ao cliente', $s->lembrete($this->empresa($r), $id));
            }
            if (DB::table('jr_compromissos')->where('id', $id)->whereNull('feito_em')->whereNull('cancelado_em')->update([$acao === 'feito' ? 'feito_em' : 'cancelado_em' => now(), 'updated_at' => now()]) !== 1) {
                throw new DomainException('Este compromisso já foi encerrado.');
            }

            return $acao === 'feito' ? 'Marcado como feito.' : 'Desmarcado.';
        });
    }

    // Equipe e cadastros -------------------------------------------------

    public function ausencia(Request $r): RedirectResponse
    {
        $this->gestor($r);
        $d = $r->validate(['user_id' => ['required', 'integer'], 'substituto_id' => ['required', 'integer'], 'de' => ['required', 'date_format:Y-m-d'], 'ate' => ['required', 'date_format:Y-m-d']]);

        return $this->fazer(fn () => $this->com('Ausência registrada. Os avisos vão para quem substitui.', fn () => $this->equipe->ausencia($this->empresa($r), (int) $d['user_id'], (int) $d['substituto_id'], Carbon::parse($d['de']), Carbon::parse($d['ate']))));
    }

    public function voltou(Request $r, int $id): RedirectResponse
    {
        $this->gestor($r);
        $this->pertence('jr_ausencias', $this->empresa($r), $id);

        return $this->fazer(fn () => $this->com('Ausência encerrada.', fn () => DB::table('jr_ausencias')->where('id', $id)->update(['ate' => today()->subDay()->toDateString(), 'updated_at' => now()])));
    }

    public function barreira(Request $r): RedirectResponse
    {
        $this->gestor($r);
        $d = $r->validate(['contact_id' => ['required', 'integer', $this->cliente($r)], 'pessoas' => ['required', 'array', 'min:1'], 'pessoas.*' => ['integer'], 'motivo' => ['required', 'string', 'max:255']]);

        return $this->fazer(fn () => $this->com('Barreira criada.', fn () => $this->equipe->barreira($this->empresa($r), array_map('intval', $d['pessoas']), (int) $d['contact_id'], $d['motivo'], (int) $this->pessoa($r)->id)));
    }

    public function encerrarBarreira(Request $r, int $id): RedirectResponse
    {
        $this->gestor($r);
        $b = DB::table('jr_barreiras')->where('business_id', $this->empresa($r))->where('id', $id)->first() ?? abort(404);

        return $this->fazer(function () use ($r, $b) {
            if ((int) $b->user_id === (int) $this->pessoa($r)->id) {
                throw new DomainException('Quem está na barreira não tira a própria barreira.');
            }
            DB::table('jr_barreiras')->where('id', $b->id)->whereNull('encerrada_em')->update(['encerrada_em' => now(), 'updated_at' => now()]);

            return 'Barreira encerrada.';
        });
    }

    public function saida(Request $r): RedirectResponse
    {
        $this->gestor($r);
        $d = $r->validate(['sai' => ['required', 'integer'], 'entra' => ['required', 'integer']]);

        return $this->fazer(function () use ($r, $d) {
            $x = $this->equipe->saida($this->empresa($r), (int) $d['sai'], (int) $d['entra'], $this->pessoa($r));

            return $x['casos'].' casos, '.$x['prazos'].' prazos e '.$x['compromissos'].' compromissos passados. O acesso de quem saiu foi cortado.';
        });
    }

    public function unidade(Request $r): RedirectResponse
    {
        $this->gestor($r);
        $this->exigirLigada($r, 'unidades');
        $d = $r->validate(['nome' => ['required', 'string', 'max:80', Rule::unique('jr_unidades', 'nome')->where('business_id', $this->empresa($r))]], ['nome.unique' => 'Já existe uma unidade com este nome.']);

        return $this->fazer(fn () => $this->com('Unidade criada.', fn () => $this->inserir('jr_unidades', $this->empresa($r), ['nome' => $d['nome']])));
    }

    public function pessoasDaUnidade(Request $r, int $id): RedirectResponse
    {
        $this->gestor($r);
        $this->exigirLigada($r, 'unidades');
        $this->pertence('jr_unidades', $this->empresa($r), $id);
        $d = $r->validate(['pessoas' => ['nullable', 'array'], 'pessoas.*' => ['integer', 'distinct']]);

        return $this->fazer(function () use ($r, $id, $d) {
            foreach ($d['pessoas'] ?? [] as $p) {
                $this->equipe->daCasa($this->empresa($r), (int) $p);
            }
            DB::transaction(function () use ($r, $id, $d) {
                DB::table('jr_unidade_pessoas')->where('unidade_id', $id)->delete();
                foreach ($d['pessoas'] ?? [] as $p) {
                    $this->inserir('jr_unidade_pessoas', $this->empresa($r), ['unidade_id' => $id, 'user_id' => (int) $p]);
                }
            });

            return 'Pessoas da unidade gravadas.';
        });
    }

    public function feriado(Request $r): RedirectResponse
    {
        $this->gestor($r);
        $d = $r->validate(['dia' => ['bail', 'required', 'string', 'date_format:Y-m-d'], 'ate' => ['bail', 'nullable', 'string', 'date_format:Y-m-d', $this->depoisDe($r, 'dia')], 'nome' => ['required', 'string', 'max:120'], 'tribunal' => ['nullable', 'string', 'max:12']]);

        return $this->fazer(function () use ($r, $d) {
            $de = Carbon::parse($d['dia']);
            $ate = Carbon::parse($d['ate'] ?? $d['dia']);
            if ($de->diffInDays($ate) > 60) {
                throw new DomainException('Até 60 dias de cada vez.');
            }
            $n = 0;
            for ($x = $de->copy(); $x->lte($ate); $x->addDay()) {
                $n += DB::table('jr_feriados')->insertOrIgnore(['business_id' => $this->empresa($r), 'dia' => $x->toDateString(), 'tribunal' => mb_strtoupper(trim((string) ($d['tribunal'] ?? ''))), 'nome' => $d['nome'], 'created_at' => now(), 'updated_at' => now()]);
            }

            return $n === 1 ? '1 dia gravado.' : $n.' dias gravados.';
        });
    }

    public function tirar(Request $r, string $tabela, int $id): RedirectResponse
    {
        $this->gestor($r);

        return $this->fazer(fn () => $this->com('Tirado. O que já foi lançado não muda.', fn () => DB::table(['feriados' => 'jr_feriados', 'passos' => 'jr_passos'][$tabela])->where('business_id', $this->empresa($r))->where('id', $id)->delete() ?: abort(404)));
    }

    public function passo(Request $r): RedirectResponse
    {
        $this->gestor($r);
        $this->exigirLigada($r, 'proximo_passo');
        $d = $r->validate(['etapa' => ['required', Rule::in(array_keys((array) config('juridico.etapas')))], 'area' => ['nullable', Rule::in(array_keys((array) config('juridico.areas')))], 'titulo' => ['required', 'string', 'max:160'], 'dias' => ['required', 'integer', 'min:0', 'max:120']]);

        return $this->fazer(fn () => $this->com('Passo gravado.', fn () => $this->inserir('jr_passos', $this->empresa($r), ['etapa' => $d['etapa'], 'area' => $d['area'] ?? '', 'titulo' => $d['titulo'], 'dias' => $d['dias']])));
    }

    public function importar(Request $r, ProcessosDoCaso $s): RedirectResponse
    {
        $this->gestor($r);
        $r->validate(['arquivo' => ['required', 'file', 'max:5120', 'mimes:csv,txt']], ['arquivo.*' => 'Envie um CSV de até 5 MB.']);

        return $this->fazer(function () use ($r, $s) {
            $g = $r->boolean('confirmar');
            $x = $s->importar($this->empresa($r), $this->pessoa($r), $this->advogado($r), (string) $r->file('arquivo')->get(), $g);
            if ($x['erros'] !== []) {
                $this->pronto($r, 'Linhas que não entram', implode("\n", array_slice($x['erros'], 0, 200)));
            }

            return ($g ? 'Importados: ' : 'Prévia, nada foi gravado: ').$x['novos'].' casos novos, '.$x['clientes'].' clientes novos, '.$x['repetidos'].' já existiam, '.count($x['erros']).' com erro.';
        });
    }

    public function mes(Request $r, HonorariosDoCaso $s): RedirectResponse
    {
        $this->dinheiro($r);
        $d = $r->validate(['mes' => ['required', 'date_format:Y-m-d']]);

        return $this->fazer(function () use ($r, $s, $d) {
            $x = $s->gerarMes($this->empresa($r), Carbon::parse($d['mes']), $this->pessoa($r));

            return $x['criadas'] === 0 ? 'Nada novo: os contratos do mês já estavam lançados.' : $x['criadas'].($x['criadas'] === 1 ? ' honorário lançado' : ' honorários lançados').', total de '.number_format($x['total'], 2, ',', '.').'.';
        });
    }

    public function linkDoCadastro(Request $r, LinksDoEscritorio $s): RedirectResponse
    {
        $this->exigirLigada($r, 'pre_cadastro');

        return $this->fazer(fn () => $this->pronto($r, 'Link do pré-cadastro', "Conte o seu caso e envie os documentos por aqui:\n".$s->gerar($this->empresa($r), 'cadastro', null, 15, (int) $this->pessoa($r)->id)));
    }

    public function decidirCadastro(Request $r, int $id, string $acao, LinksDoEscritorio $s, ProcessosDoCaso $p): RedirectResponse
    {
        $this->exigirLigada($r, 'pre_cadastro');

        return $this->fazer(function () use ($r, $id, $acao, $s, $p) {
            $this->naoEstagiario($r);
            if ($acao === 'recusar') {
                $s->recusarCadastro($this->empresa($r), $id);

                return 'Recusado. Os dados e os arquivos foram apagados.';
            }
            $c = DB::table('contacts')->where('id', $s->aceitarCadastro($this->empresa($r), $id, (int) $this->pessoa($r)->id))->first(['name', 'cpf_cnpj', 'tax_number']);
            $l = $p->conflitos($this->empresa($r), (string) $c?->name, $c?->cpf_cnpj ?: $c?->tax_number);

            return $l === [] ? 'Cliente cadastrado. Abra o caso no Painel.' : $this->atencao($r, 'Possível conflito de interesse', 'Cliente cadastrado, mas confira antes de abrir o caso: '.ProcessosDoCaso::emFrase($l).'.');
        });
    }

    public function funcao(Request $r, string $funcao): RedirectResponse
    {
        $this->gestor($r);

        return $this->definirFuncao($r, $funcao);
    }

    // Caso ---------------------------------------------------------------

    public function mover(Request $r, int $id, AndamentoDoCaso $s): RedirectResponse
    {
        $c = $this->caso($id);
        $d = $r->validate(['etapa' => ['required', 'string']]);

        return $this->fazer(function () use ($r, $c, $s, $d) {
            $n = $s->mover($c, $d['etapa'], $this->pessoa($r));

            return 'Etapa mudada.'.($n > 0 ? ' '.$n.($n === 1 ? ' tarefa criada.' : ' tarefas criadas.') : '');
        });
    }

    public function processo(Request $r, int $id, ProcessosDoCaso $s, PublicacoesDoDiario $pub): RedirectResponse
    {
        $c = $this->caso($id);
        $d = $r->validate(['numero' => ['required', 'string', 'max:40'], 'tipo' => ['required', 'string'], 'vara' => ['nullable', 'string', 'max:120'], 'classe' => ['nullable', 'string', 'max:120']]);

        return $this->fazer(function () use ($r, $c, $s, $pub, $d) {
            $x = $s->processo($c, $d['numero'], $d['tipo'], $d['vara'] ?? null, $d['classe'] ?? null);
            $n = $pub->ligar($this->empresa($r), (string) DB::table('jr_processos')->where('id', $x)->value('numero'), (int) $c->id);

            return 'Processo gravado.'.($n > 0 ? ' '.$n.' publicações entraram no caso.' : '');
        });
    }

    public function parte(Request $r, int $id, ProcessosDoCaso $s): RedirectResponse
    {
        $c = $this->caso($id);
        $d = $r->validate(['nome' => ['required', 'string', 'max:191'], 'lado' => ['required', 'string'], 'documento' => ['nullable', 'string', 'max:20']]);

        return $this->fazer(function () use ($r, $c, $s, $d) {
            $s->parte($c, $d['lado'], $d['nome'], $d['documento'] ?? null);
            // Quem entra depois também é conferido: o conflito pode aparecer no meio do caso.
            $l = $d['lado'] === 'contraria' ? $s->conflitos($this->empresa($r), '', null, $d['nome'], $d['documento'] ?? null, (int) $c->id) : ($d['lado'] === 'cliente' ? $s->conflitos($this->empresa($r), $d['nome'], $d['documento'] ?? null, '', null, (int) $c->id) : []);

            return $l === [] ? 'Parte gravada.' : $this->atencao($r, 'Possível conflito de interesse', 'Parte gravada, mas confira: '.ProcessosDoCaso::emFrase($l).'.');
        });
    }

    public function andamento(Request $r, int $id, AndamentoDoCaso $s): RedirectResponse
    {
        $c = $this->caso($id);
        $d = $r->validate(['quando' => ['required', 'date', 'before_or_equal:tomorrow'], 'texto' => ['required', 'string', 'max:5000'], 'para_cliente' => ['nullable', 'string', 'max:2000']]);

        return $this->fazer(fn () => $this->com('Andamento lançado.', fn () => $s->lancar($c, Carbon::parse($d['quando']), $d['texto'], 'manual', $d['para_cliente'] ?? null, null, (int) $this->pessoa($r)->id)));
    }

    public function explicar(Request $r, int $id, int $x, AndamentoDoCaso $s): RedirectResponse
    {
        $c = $this->caso($id);
        // `simples`, e não `texto`: o formulário traz o que está na linha, e o andamento cru não pode ir para o cliente.
        $d = $r->validate(['simples' => ['required', 'string', 'max:2000']]);

        return $this->fazer(fn () => $this->pronto($r, 'Mensagem ao cliente', $s->explicar($c, $x, $d['simples'], $this->pessoa($r))));
    }

    public function tribunal(Request $r, int $id, int $x, AndamentoDoCaso $s): RedirectResponse
    {
        $this->exigirLigada($r, 'tribunal');
        $c = $this->caso($id);
        $p = DB::table('jr_processos')->where('caso_id', $c->id)->where('id', $x)->first() ?? abort(404);

        return $this->fazer(function () use ($c, $p, $s) {
            $n = $s->buscarNoTribunal($c, $p);

            return $n === 0 ? 'Nenhum andamento novo.' : ($n === 1 ? '1 andamento novo.' : $n.' andamentos novos.');
        });
    }

    public function criarPrazo(Request $r, int $id, PrazosDoEscritorio $s): RedirectResponse
    {
        $c = $this->caso($id);
        $d = $r->validate(['tipo' => ['required', 'string'], 'descricao' => ['required', 'string', 'max:160'], 'inicio' => ['required', 'date_format:Y-m-d'], 'dias' => ['required', 'integer', 'min:1', 'max:1800'], 'responsavel_id' => ['nullable', 'integer'], 'em_dobro' => ['nullable', 'boolean']]);

        return $this->fazer(fn () => 'Prazo criado: vence em '.$s->criar($c, ['dias' => (int) $d['dias'] * ($r->boolean('em_dobro') ? 2 : 1), 'descricao' => $r->boolean('em_dobro') ? mb_substr($d['descricao'], 0, 145).' (em dobro)' : $d['descricao'], 'responsavel_id' => isset($d['responsavel_id']) ? (int) $d['responsavel_id'] : null] + $d, $this->pessoa($r))->vence_em->format('d/m/Y').'.', true);
    }

    public function portal(Request $r, int $id, LinksDoEscritorio $s): RedirectResponse
    {
        $this->exigirLigada($r, 'portal_cliente');
        $c = $this->caso($id);
        $d = $r->validate(['acao' => ['required', Rule::in(['gerar', 'fechar'])]]);

        return $this->fazer(function () use ($r, $c, $s, $d) {
            $this->naoEstagiario($r, (int) $c->id);
            if ($d['acao'] === 'fechar') {
                return $s->revogar($this->empresa($r), 'cliente', (int) $c->id) > 0 ? 'Link fechado.' : 'Não havia link aberto.';
            }

            return $this->pronto($r, 'Link do cliente', "Acompanhe o seu caso por aqui, sem senha. Não repasse este link:\n".$s->gerar($this->empresa($r), 'cliente', (int) $c->id, 180, (int) $this->pessoa($r)->id));
        });
    }

    public function equipeDoCaso(Request $r, int $id): RedirectResponse
    {
        $c = $this->caso($id);
        $this->mandaNoCaso($r, $c);
        $d = $r->validate(['user_id' => ['required', 'integer'], 'papel' => ['required', 'string'], 'percentual' => ['nullable', 'numeric', 'min:0', 'max:100']]);

        return $this->fazer(fn () => $this->com('Equipe gravada.', fn () => $this->equipe->definir($c, (int) $d['user_id'], $d['papel'], isset($d['percentual']) ? (float) $d['percentual'] : null, $this->pessoa($r))));
    }

    public function dados(Request $r, int $id): RedirectResponse
    {
        $c = $this->caso($id);
        $this->mandaNoCaso($r, $c);
        $d = $r->validate(['titulo' => ['nullable', 'string', 'max:191'], 'area' => ['nullable', Rule::in(array_keys((array) config('juridico.areas')))], 'valor_causa' => ['nullable', 'numeric', 'min:0', 'max:9999999999'], 'risco' => ['nullable', Rule::in(['provavel', 'possivel', 'remoto'])], 'valor_risco' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'unidade_id' => ['nullable', 'integer', Rule::exists('jr_unidades', 'id')->where('business_id', $this->empresa($r))]]);

        return $this->fazer(fn () => $this->com('Dados gravados.', fn () => $c->forceFill($d)->save()));
    }

    public function sigilo(Request $r, int $id): RedirectResponse
    {
        $c = $this->caso($id);
        $this->mandaNoCaso($r, $c);

        return $this->fazer(fn () => $this->com($c->sigiloso ? 'O caso deixou de ser sigiloso.' : 'Caso sigiloso: só a equipe dele vê.', fn () => $this->equipe->sigilo($c, ! $c->sigiloso, $this->pessoa($r))));
    }

    /** Honorário, hora, despesa e dinheiro do cliente. */
    public function financeiro(Request $r, int $id, string $acao, HonorariosDoCaso $s, ?int $x = null): RedirectResponse
    {
        $this->exigirLigada($r, in_array($acao, ['custodia', 'custodia-estornar', 'prestacao'], true) ? 'dinheiro_do_cliente' : 'honorarios');
        $c = $this->caso($id);
        // Hora e despesa quem trabalha no caso lança; contrato, cobrança e dinheiro do cliente são do gestor ou do responsável.
        in_array($acao, ['hora', 'despesa', 'hora-tirar', 'despesa-tirar'], true) || $this->mandaNoCaso($r, $c);
        $u = $this->pessoa($r);
        $dia = ['required', 'date_format:Y-m-d'];
        $valor = ['required', 'numeric', 'min:0.01', 'max:99999999'];
        $d = $r->validate(match ($acao) {
            'contrato' => ['tipo' => ['required', 'string'], 'valor' => ['nullable', 'numeric', 'min:0', 'max:99999999'], 'parcelas' => ['nullable', 'integer'], 'dia' => ['nullable', 'integer'], 'percentual' => ['nullable', 'numeric'], 'teto' => ['nullable', 'numeric', 'min:0'], 'inicio' => $dia],
            'contrato-encerrar' => ['fim' => $dia], 'exito' => ['recebido' => $valor, 'sucumbencia' => ['nullable', 'numeric', 'min:0'], 'dia' => $dia], 'hora' => ['dia' => $dia, 'minutos' => ['required', 'integer', 'min:1', 'max:1440'], 'o_que' => ['required', 'string', 'max:191']],
            'fechar-horas' => ['ate' => $dia, 'vence' => $dia], 'despesa' => ['descricao' => ['required', 'string', 'max:191'], 'valor' => $valor, 'dia' => $dia], 'cobrar-despesas' => ['vence' => $dia],
            'custodia' => ['tipo' => ['required', 'string'], 'valor' => $valor, 'dia' => $dia, 'descricao' => ['required', 'string', 'max:191'], 'cobranca_id' => ['nullable', 'integer']],
            'cobranca-receber' => ['valor' => $valor, 'meio' => ['required', 'in:'.implode(',', array_keys(EscritorioPainelController::MEIOS))]],
            'hora-tirar', 'despesa-tirar', 'custodia-estornar' => ['motivo' => ['required', 'string', 'min:5', 'max:191']], default => [],
        });
        $f = fn ($v) => number_format((float) $v, 2, ',', '.');

        return $this->fazer(function () use ($r, $c, $acao, $s, $x, $u, $d, $f) {
            switch ($acao) {
                case 'contrato': $s->contratar($c, ['inicio' => Carbon::parse($d['inicio'])] + array_map(fn ($v) => is_numeric($v) ? $v + 0 : $v, $d), $u);

                    return 'Contrato gravado.';
                case 'contrato-encerrar':
                    if (DB::table('jr_contratos')->where('caso_id', $c->id)->where('id', $x)->whereNull('fim')->where('inicio', '<=', $d['fim'])->update(['fim' => $d['fim'], 'updated_at' => now()]) !== 1) {
                        throw new DomainException('Este contrato já foi encerrado ou o último dia vem antes do começo.');
                    }

                    return 'Contrato encerrado. As contas já lançadas continuam.';
                case 'exito': return 'Êxito lançado: '.$f($s->exito($c, (float) $d['recebido'], (float) ($d['sucumbencia'] ?? 0), Carbon::parse($d['dia']), $u)).' a receber.';
                case 'hora': $s->hora($c, (int) $u->id, Carbon::parse($d['dia']), (int) $d['minutos'], $d['o_que'], $r->boolean('cobravel'));

                    return 'Horas lançadas.';
                case 'fechar-horas': $y = $s->fecharHoras($c, Carbon::parse($d['ate']), Carbon::parse($d['vence']), $u);

                    return 'Conta de '.$f($y['valor']).', por '.intdiv($y['minutos'], 60).'h'.str_pad((string) ($y['minutos'] % 60), 2, '0', STR_PAD_LEFT).', lançada no Financeiro.';
                case 'despesa': $s->despesa($c, $d['descricao'], (float) $d['valor'], Carbon::parse($d['dia']), $r->boolean('reembolsavel'), (int) $u->id);

                    return 'Despesa lançada.';
                case 'hora-tirar':
                case 'despesa-tirar': $s->tirar($c, $acao === 'hora-tirar' ? 'jr_horas' : 'jr_despesas', (int) $x, $d['motivo'], $u);

                    return 'Tirado da conta. Continua na lista, com o motivo.';
                case 'cobranca-receber':
                    abort_unless($r->user()?->can('financeiro.contas_receber.baixar') === true, 403);
                    $falta = $s->receber($c, (int) $x, (float) $d['valor'], $d['meio'], $u, $r->filled('_chave') ? 'caso:'.substr(sha1($r->string('_chave')->toString()), 0, 24) : null);

                    return $falta > 0 ? 'Recebido em parte. Falta '.$f($falta).'.' : 'Recebido.';
                case 'custodia-estornar': return 'Estornado. Guardado do cliente: '.$f($s->estornarCustodia($c, (int) $x, $d['motivo'], $u)).'.';
                case 'cobrar-despesas': return 'Conta de '.$f($s->cobrarDespesas($c, Carbon::parse($d['vence']), $u)).' lançada no Financeiro.';
                case 'custodia': return 'Lançado. Guardado do cliente: '.$f($s->custodia($c, $d['tipo'], (float) $d['valor'], Carbon::parse($d['dia']), $d['descricao'], $u, isset($d['cobranca_id']) ? (int) $d['cobranca_id'] : null)).'.';
                default: return $this->pronto($r, 'Prestação de contas', $s->prestacao($c));
            }
        }, in_array($acao, ['hora', 'despesa', 'custodia'], true));
    }

    public function peca(Request $r, int $id, string $acao, PecasDoEscritorio $s, ?int $x = null): RedirectResponse
    {
        $acao === 'ia' && $this->exigirLigada($r, 'ia_peca');
        $c = $this->caso($id);
        $x === null || DB::table('jr_pecas')->where('caso_id', $c->id)->where('id', $x)->exists() || abort(404);
        $u = $this->pessoa($r);
        $d = $r->validate(match ($acao) {
            'nova' => ['titulo' => ['required', 'string', 'max:160'], 'texto' => ['required', 'string', 'max:200000']], 'versao' => ['texto' => ['required', 'string', 'max:200000']], 'ver' => ['versao' => ['nullable', 'integer', 'min:1']],
            'ia' => ['pedido' => ['required', 'string', 'min:10', 'max:4000'], 'colado' => ['nullable', 'string', 'max:20000']], 'devolver' => ['obs' => ['required', 'string', 'max:2000']], 'protocolar' => ['protocolo' => ['required', 'string', 'max:80']], default => [],
        });

        return $this->fazer(fn () => match ($acao) {
            'nova' => $this->com('Peça criada.', fn () => $s->criar($c, $d['titulo'], $d['texto'], $u)),
            'versao' => 'Versão '.$s->versao($c, $x, $d['texto'], $u).' gravada.',
            'ver' => $this->pronto($r, 'Texto da peça', $s->texto($c, $x, isset($d['versao']) ? (int) $d['versao'] : null)),
            'ia' => 'Rascunho pronto, versão '.$s->rascunhar($c, $x, $d['pedido'], (string) ($d['colado'] ?? ''), $u).'. Leia e aceite antes de usar.',
            'pedir' => $this->com('Aprovação pedida.', fn () => $s->pedirAprovacao($c, $x, $u)),
            'aprovar' => $this->com('Texto aceito.', fn () => $s->decidir($c, $x, true, null, $u)),
            'devolver' => $this->com('Devolvida.', fn () => $s->decidir($c, $x, false, $d['obs'], $u)),
            'protocolar' => $this->com('Protocolo gravado.', fn () => $s->protocolar($c, $x, $d['protocolo'], $u)),
            default => abort(404),
        });
    }

    public function diligencia(Request $r, int $id, LinksDoEscritorio $s): RedirectResponse
    {
        $this->exigirLigada($r, 'correspondente');
        $c = $this->caso($id);
        $d = $r->validate(['correspondente' => ['required', 'string', 'max:160'], 'pedido' => ['required', 'string', 'max:3000'], 'ate' => ['required', 'date_format:Y-m-d'], 'valor' => ['nullable', 'numeric', 'min:0']]);

        return $this->fazer(function () use ($r, $c, $s, $d) {
            $x = $s->diligencia($c, $d['correspondente'], $d['pedido'], Carbon::parse($d['ate']), isset($d['valor']) ? (float) $d['valor'] : null, $this->naoEstagiario($r, (int) $c->id));

            return $this->pronto($r, 'Link da diligência', 'Diligência até '.Carbon::parse($d['ate'])->format('d/m/Y').". O pedido e a entrega ficam neste link:\n".$x['link']);
        });
    }

    public function aceitarDiligencia(Request $r, int $id, int $x, LinksDoEscritorio $s): RedirectResponse
    {
        $this->exigirLigada($r, 'correspondente');
        $c = $this->caso($id);

        return $this->fazer(fn () => 'Contas aceitas: '.number_format($s->aceitarDiligencia($c, $x, $this->naoEstagiario($r, (int) $c->id), $r->boolean('reembolsavel')), 2, ',', '.').' no custo do caso.');
    }

    // ------------------------------------------------------------------

    /** "Depois de" só quando a outra data veio escrita: lista no lugar dela é recusada, sem erro 500. */
    private function depoisDe(Request $r, string $campo): string
    {
        return is_string($r->input($campo)) ? 'after_or_equal:'.$campo : 'string';
    }

    private function caso(int $id): Caso
    {
        $c = $this->acesso->casoDoEscritorioOuFalha($id);
        abort_if($c->situacao === 'encerrado' && ! in_array(request()->route()?->parameter('acao'), ['ver', 'prestacao', 'cobrar-despesas'], true), 409, 'Caso encerrado.');

        return $c;
    }

    private function gestor(Request $r): void
    {
        abort_unless($this->equipe->gestor($this->pessoa($r)), 403);
    }

    private function dinheiro(Request $r): void
    {
        $this->gestor($r);
        $this->exigirLigada($r, 'honorarios');
    }

    /** O gestor, ou quem responde pelo caso. */
    private function mandaNoCaso(Request $r, Caso $c): void
    {
        $u = $this->pessoa($r);
        abort_unless(! $this->equipe->estagiario($u, (int) $c->id) && ($this->equipe->gestor($u) || $this->equipe->responsavel($c) === (int) $u->id), 403);
    }

    private function naoEstagiario(Request $r, ?int $casoId = null): \App\User
    {
        $this->equipe->recusarEstagiario($this->pessoa($r), $casoId);

        return $this->pessoa($r);
    }

    private function advogado(Request $r): Advogado
    {
        return $this->acesso->advogadoDo($this->pessoa($r)) ?? throw new DomainException('Cadastre antes o seu registro na OAB, em Jurídico, na aba Casos.');
    }

    private function cliente(Request $r): \Illuminate\Validation\Rules\Exists
    {
        return Rule::exists('contacts', 'id')->where('business_id', $this->empresa($r))->whereIn('type', ['customer', 'both'])->whereNull('deleted_at');
    }

    /** @return array<string, mixed> */
    private function tratamento(Request $r): array
    {
        $d = $r->validate(['tipo' => ['nullable', 'string'], 'dias' => ['nullable', 'integer', 'min:1', 'max:3650'], 'descricao' => ['nullable', 'string', 'max:160'], 'motivo' => ['nullable', 'string', 'max:255']]);

        return array_filter($d, fn ($v) => $v !== null);
    }
}

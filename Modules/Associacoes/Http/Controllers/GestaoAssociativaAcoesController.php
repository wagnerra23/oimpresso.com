<?php

declare(strict_types=1);

namespace Modules\Associacoes\Http\Controllers;

use App\Support\Telas\ComTelaDeGestao;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Associacoes\Entities\Assembleia;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Services\AcordosDeAtraso;
use Modules\Associacoes\Services\AssembleiasDaAssociacao;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\CategoriasEValores;
use Modules\Associacoes\Services\ContasDaAssociacao;
use Modules\Associacoes\Services\ContribuicaoDasFiliadas;
use Modules\Associacoes\Services\DoacoesDaAssociacao;
use Modules\Associacoes\Services\EventosDaAssociacao;
use Modules\Associacoes\Services\MensalidadesDaAssociada;
use Modules\Associacoes\Services\PerfisDaAssociacao;
use Modules\Associacoes\Services\Trilha;
use Modules\Associacoes\Services\VidaDoAssociado;
use Modules\Associacoes\Services\VoluntariosDaAssociacao;
use Modules\Associacoes\Services\VotacaoDaAssociacao;

/**
 * Gravações da gestão da associação. A regra mora no serviço; aqui ficam a permissão, a função ligada,
 * o alcance da pessoa e a forma dos dados. Nenhuma mensagem é enviada: o texto sai pronto para copiar.
 */
class GestaoAssociativaAcoesController extends Controller
{
    use ComTelaDeGestao;

    public function __construct(private readonly AssociacoesAcesso $acesso) {}

    protected function area(): string
    {
        return 'associacoes';
    }

    public function funcao(Request $r, string $funcao): RedirectResponse
    {
        $this->exigir($r, null, true);

        return $this->definirFuncao($r, $funcao);
    }

    public function perfis(Request $r, PerfisDaAssociacao $p): RedirectResponse
    {
        $this->exigir($r, 'perfis', true);

        return $this->fazer(fn () => $p->criarPapeis($this->empresa($r)).' perfis criados. Escolha o de cada pessoa em Usuários.');
    }

    public function mandato(Request $r): RedirectResponse
    {
        $this->exigir($r, 'mandato');
        $d = $r->validate(['ate' => ['required', 'date_format:Y-m-d']], ['ate.*' => 'Informe a data que está na ata.']);

        return $this->fazer(function () use ($r, $d) {
            $a = $this->ficha($r);
            Trilha::registrar($this->empresa($r), (int) $a->id, 'associacao', (int) $a->id, 'mandato', ['mandato_ate' => $a->mandato_ate], ['mandato_ate' => $d['ate']]);
            $a->forceFill(['mandato_ate' => $d['ate']])->saveQuietly();

            return 'Data do mandato gravada.';
        });
    }

    /** Liga um cargo da diretoria ao usuário da pessoa. O nome vai junto para não gravar na linha errada. */
    public function cargo(Request $r, int $id): RedirectResponse
    {
        $this->exigir($r, null, true);
        $d = $r->validate(['nome' => ['required', 'string', 'max:191'], 'user_id' => ['nullable', 'integer']]);

        return $this->fazer(function () use ($r, $d, $id) {
            $a = $this->ficha($r);
            $dir = array_values((array) $a->diretoria);
            if (! isset($dir[$id - 1]) || mb_strtolower(trim((string) data_get($dir[$id - 1], 'nome'))) !== mb_strtolower(trim($d['nome']))) {
                throw new DomainException('Escreva o nome como está na lista. Se a diretoria mudou, atualize a tela.');
            }
            $us = app(PerfisDaAssociacao::class)->usuariosQueEntram($this->empresa($r));
            if (($d['user_id'] ?? null) !== null && ! isset($us[(int) $d['user_id']])) {
                throw new DomainException('Escolha um usuário desta empresa que ainda entra no sistema.');
            }
            $antes = $dir[$id - 1]['user_id'] ?? null;
            $dir[$id - 1] = array_filter(['user_id' => isset($d['user_id']) ? (int) $d['user_id'] : null] + $dir[$id - 1], fn ($v) => $v !== null);
            $a->forceFill(['diretoria' => $dir])->saveQuietly();
            Trilha::registrar($this->empresa($r), (int) $a->id, 'associacao', (int) $a->id, 'cargo_ligado', ['user_id' => $antes], ['cargo' => (string) data_get($dir[$id - 1], 'cargo'), 'user_id' => $dir[$id - 1]['user_id'] ?? null]);

            return 'Cargo ligado ao usuário.';
        });
    }

    public function associado(Request $r, int $id, string $acao): RedirectResponse
    {
        $this->exigir($r, ['categoria' => 'categorias', 'acordo' => 'acordos', 'exclusao' => 'exclusao', 'aprovar' => null][$acao] ?? null);
        $a = $this->associada($r, $id);
        $biz = $this->empresa($r);
        $autor = (int) $this->pessoa($r)->id;

        return $this->fazer(fn () => match ($acao) {
            'aprovar' => $this->aprovar($a, true),
            'recusar' => $this->aprovar($a, false, $this->escrito($r, 'motivo')),
            'categoria' => $this->com('Categoria e desconto gravados. Valem para a próxima mensalidade.', function () use ($r, $a) {
                $d = $r->validate(['categoria_id' => ['nullable', 'integer'], 'desconto' => ['nullable', 'numeric'], 'ate' => ['nullable', 'date_format:Y-m-d'], 'motivo' => ['nullable', 'string', 'max:160']]);
                app(CategoriasEValores::class)->definir($a, isset($d['categoria_id']) ? (int) $d['categoria_id'] : null, isset($d['desconto']) ? (float) $d['desconto'] : null, $d['ate'] ?? null, $d['motivo'] ?? null);
            }),
            'interesses' => $this->com('Interesses gravados.', fn () => $a->forceFill(['interesses' => json_encode(array_values(array_unique(array_filter(array_map(fn ($x) => mb_substr(mb_strtolower(trim($x)), 0, 40), explode(',', $this->escrito($r, 'interesses')))))), JSON_UNESCAPED_UNICODE)])->save()),
            'dependente' => $this->com('Dependente gravado.', function () use ($r, $a, $biz) {
                $d = $r->validate(['nome' => ['required', 'string', 'min:3', 'max:120'], 'parentesco' => ['required', 'string', 'max:40'], 'nascimento' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today']]);
                if (DB::table('assoc_dependentes')->where('associada_id', $a->id)->whereNull('encerrado_em')->where('nome', $d['nome'])->exists()) {
                    throw new DomainException('Este dependente já está no cadastro.');
                }
                Trilha::registrar($biz, (int) $a->associacao_id, 'associado', (int) $a->id, 'dependente_novo', null, ['dependente' => $this->inserir('assoc_dependentes', $biz, $d + ['associada_id' => $a->id])]);
            }),
            'acordo' => (function () use ($r, $a, $autor) {
                $d = $r->validate(['parcelas' => ['required', 'integer', 'between:1,24'], 'primeira' => ['required', 'date_format:Y-m-d']]);
                $x = app(AcordosDeAtraso::class)->fazer($a, $autor, (int) $d['parcelas'], Carbon::parse($d['primeira']));

                return 'Acordo feito: '.number_format($x['total'], 2, ',', '.').' em '.count($x['parcelas']).($x['parcelas'] === array_unique($x['parcelas']) && count($x['parcelas']) > 1 ? ' parcelas.' : ' de '.number_format($x['parcelas'][0], 2, ',', '.').'.');
            })(),
            'exclusao' => $this->com('Processo aberto. Comunique a pessoa e registre a defesa.', fn () => app(VidaDoAssociado::class)->abrirExclusao($a, $autor, $this->escrito($r, 'motivo'), (int) $this->ajuste($r, 'exclusao', 'dias_defesa'))),
            'transferir' => (function () use ($r, $a) {
                $c = app(VidaDoAssociado::class)->transferir($a, $this->ficha($r, (int) $r->integer('associacao_id')));

                return 'Transferida. A cobrança antiga parou'.($c['em_aberto'] > 0 ? '; '.$c['em_aberto'].' em aberto continuam para receber' : '').'. Gere a mensalidade na nova associação.';
            })(),
            'parar_mensalidade' => (function () use ($a) {
                if ($a->situacao !== 'desligada') {
                    throw new DomainException('Quem está ativo usa "Suspender", em Mensalidades.');
                }
                $x = app(\Modules\Associacoes\Services\MensalidadesDaAssociada::class)->encerrar($a);

                return $x['assinaturas'] === 0 ? 'A mensalidade já estava parada.' : 'Mensalidade parada.'.($x['em_aberto'] > 0 ? ' '.$x['em_aberto'].' em aberto continuam no Financeiro.' : '');
            })(),
            'voltar' => $this->com('Reativada, com o histórico. Gere a mensalidade para voltar a cobrar.', fn () => app(VidaDoAssociado::class)->voltar($a, $this->data($r->input('em'), today()))),
            default => abort(404),
        });
    }

    public function dependente(Request $r, int $id): RedirectResponse
    {
        $this->exigir($r);
        $biz = $this->empresa($r);
        $d = DB::table('assoc_dependentes')->where('business_id', $biz)->where('id', $id)->first();
        abort_if($d === null, 404);
        $a = $this->associada($r, (int) $d->associada_id);

        return $this->fazer(fn () => $this->com('Dependente encerrado.', function () use ($id, $biz, $a) {
            DB::table('assoc_dependentes')->where('id', $id)->whereNull('encerrado_em')->update(['encerrado_em' => now(), 'updated_at' => now()]);
            Trilha::registrar($biz, (int) $a->associacao_id, 'associado', (int) $a->id, 'dependente_encerrado', null, ['dependente' => $id]);
        }));
    }

    public function exclusao(Request $r, int $id, string $etapa, VidaDoAssociado $v): RedirectResponse
    {
        $this->exigir($r, 'exclusao');
        $biz = $this->empresa($r);
        $p = DB::table('assoc_exclusoes')->where('business_id', $biz)->where('id', $id)->first();
        abort_if($p === null, 404);
        $this->associada($r, (int) $p->associada_id);
        $t = $this->escrito($r, 'texto');

        return $this->fazer(fn () => match ($etapa) {
            'defesa' => $this->com('Defesa registrada.', fn () => $v->registrarDefesa($biz, $id, $t)),
            'decidir' => $this->com('Decisão registrada.', fn () => $v->decidir($biz, $id, $this->escrito($r, 'decisao'), $t, (int) $this->ajuste($r, 'exclusao', 'dias_recurso'))),
            'recurso' => $this->com('Recurso registrado. Quem decide é a assembleia.', fn () => $v->registrarRecurso($biz, $id, $t)),
            'concluir' => $v->concluir($biz, $id, $this->escrito($r, 'recurso') ?: null),
            default => abort(404),
        });
    }

    public function categoria(Request $r, CategoriasEValores $s, ?int $id = null): RedirectResponse
    {
        $this->exigir($r, 'categorias');
        $d = $r->validate(['nome' => ['required', 'string', 'max:80'], 'valor' => ['nullable', 'numeric', 'min:0', 'max:100000']]);

        return $this->fazer(fn () => $this->com('Categoria gravada. O valor vale para as próximas mensalidades.', function () use ($r, $s, $d, $id) {
            $s->salvar($this->ficha($r), ['isenta' => $r->boolean('isenta'), 'vota' => $r->boolean('vota')] + $d, $id);
        }));
    }

    public function mensagens(Request $r, ContasDaAssociacao $c): RedirectResponse
    {
        $this->exigir($r, null, true);

        return $this->fazer(function () use ($r, $c) {
            $l = $c->atrasados($this->empresa($r), $this->ficha($r)->nome);

            return $l === [] ? 'Ninguém em atraso.' : $this->pronto($r, 'Mensagens para quem está em atraso', implode("\n\n", array_map(fn ($x) => $x['nome'].":\n".$x['mensagem'], $l)));
        });
    }

    public function desfazerAcordo(Request $r, int $id, AcordosDeAtraso $s): RedirectResponse
    {
        $this->exigir($r, 'acordos', true);

        return $this->fazer(fn () => 'Acordo desfeito. Voltaram '.number_format($s->desfazer($this->empresa($r), $id, (int) $this->pessoa($r)->id), 2, ',', '.').' para as mensalidades antigas.');
    }

    public function parecer(Request $r, ContasDaAssociacao $c, ?int $id = null): RedirectResponse
    {
        $this->exigir($r, 'conselho', true);
        if ($id !== null) {
            return $this->fazer(fn () => $c->concordar($this->empresa($r), $id, $this->pessoa($r)) ? 'Registrado. O parecer está concluído.' : 'Registrado. Faltam outros conselheiros.');
        }
        $d = $r->validate(['de' => ['required', 'date_format:Y-m-d'], 'ate' => ['required', 'date_format:Y-m-d'], 'conclusao' => ['required', 'string'], 'texto' => ['nullable', 'string', 'max:5000']]);

        return $this->fazer(fn () => $this->com('Parecer aberto. Cada conselheiro concorda com a própria conta.', fn () => $c->abrirParecer($this->ficha($r), $this->pessoa($r), Carbon::parse($d['de']), Carbon::parse($d['ate']), $d['conclusao'], $d['texto'] ?? null, (int) $this->ajuste($r, 'conselho', 'minimo'))));
    }

    public function contribuicao(Request $r, ContribuicaoDasFiliadas $s): RedirectResponse
    {
        $this->exigir($r, 'contribuicao', true);

        return $this->fazer(function () use ($r, $s) {
            $x = $s->gerar($this->empresa($r), (int) $this->pessoa($r)->id, $this->data($r->input('mes'), today()));
            $x['puladas'] !== [] && $this->pronto($r, 'Ficaram de fora', implode("\n", $x['puladas']));

            return $x['criadas'].' contribuições lançadas, no total de '.number_format($x['total'], 2, ',', '.').'.';
        });
    }

    public function transparencia(Request $r, ContasDaAssociacao $c): RedirectResponse
    {
        $a = $this->ficha($r);
        // Tirar do ar funciona mesmo com a função desligada; publicar, só com ela ligada.
        $this->exigir($r, $a->transparencia_codigo === null ? 'transparencia' : null, true);

        return $this->fazer(function () use ($a, $c) {

            return $c->publicarTransparencia($a, $a->transparencia_codigo === null) !== null ? 'Página publicada.' : 'Página fechada.';
        });
    }

    /** O que falta da parceria para a página de transparência (Lei 13.019/2014, art. 11). */
    public function parceria(Request $r, int $id): RedirectResponse
    {
        $this->exigir($r, 'transparencia', true);
        abort_unless(class_exists(\Modules\Captacao\Entities\Projeto::class), 404);
        $p = \Modules\Captacao\Entities\Projeto::query()->where('business_id', $this->empresa($r))->whereNotNull('numero_termo')->findOrFail($id);
        $d = $r->validate(['assinado_em' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'], 'prestacao_analise_ate' => ['nullable', 'date_format:Y-m-d'], 'prestacao_resultado' => ['nullable', \Illuminate\Validation\Rule::in(array_keys(\Modules\Captacao\Services\ExecucaoDoProjeto::RESULTADOS))],
            'prestacao_analisada_em' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'], 'equipe_total' => ['nullable', 'numeric', 'min:0', 'max:999999999999'], 'equipe' => ['nullable', 'string', 'max:4000']]);

        return $this->fazer(fn () => $this->com('Parceria completada.', fn () => app(\Modules\Captacao\Services\ExecucaoDoProjeto::class)->definirDadosPublicos($p, $d)));
    }

    public function instalar(Request $r, int $id, AssembleiasDaAssociacao $s): RedirectResponse
    {
        $this->exigir($r, 'convocacao');
        $a = $this->acesso->restringir(Assembleia::query(), $this->pessoa($r))->where('business_id', $this->empresa($r))->findOrFail($id);

        return $this->fazer(function () use ($a, $s) {
            $x = $s->instalar($a);

            return "Assembleia aberta na {$x['convocacao']}ª convocação, com {$x['presentes']} de {$x['ativas']} presentes.";
        });
    }

    public function votacao(Request $r, VotacaoDaAssociacao $s, ?int $id = null, string $acao = 'abrir'): RedirectResponse
    {
        $this->exigir($r, 'votacao');
        $biz = $this->empresa($r);
        if ($id !== null) {
            $v = DB::table('assoc_votacoes')->where('business_id', $biz)->where('id', $id)->first();
            abort_if($v === null, 404);
            $this->ficha($r, (int) $v->associacao_id);

            return $this->fazer(fn () => match ($acao) {
                'links' => ($l = $s->links($biz, $id)) === [] ? 'Todos já votaram.' : $this->pronto($r, 'Links de voto: um por pessoa, não publique a lista', implode("\n", array_map(fn ($x) => $x['nome'].': '.$x['link'], $l))),
                'apurar' => (function () use ($s, $biz, $id, $r) {
                    $x = $s->apurar($biz, $id, (int) $this->pessoa($r)->id);

                    return "Apurada: {$x['total']} votos de {$x['aptos']}.".($x['empate'] ? ' Deu empate.' : '');
                })(),
                'recibos' => $this->pronto($r, 'Recibos: cada pessoa procura o dela', implode("\n", array_map(fn ($x) => $x['recibo'].' · '.$x['opcao'], $s->recibos($biz, $id)))),
                default => abort(404),
            });
        }
        $d = $r->validate(['titulo' => ['required', 'string', 'min:3', 'max:191'], 'tipo' => ['required', 'in:item,eleicao'], 'opcoes' => ['required', 'string', 'max:5000'], 'abre_em' => ['required', 'date'], 'fecha_em' => ['required', 'date'], 'assembleia_id' => ['nullable', 'integer']]);

        return $this->fazer(fn () => $this->com('Votação aberta. Gere os links e envie um para cada pessoa.', fn () => $s->abrir($this->ficha($r, $this->numero($r->input('associacao_id'))), (int) $this->pessoa($r)->id, [
            'titulo' => $d['titulo'], 'tipo' => $d['tipo'], 'secreta' => $r->boolean('secreta'), 'abre_em' => Carbon::parse($d['abre_em']), 'fecha_em' => Carbon::parse($d['fecha_em']), 'assembleia_id' => $this->numero($d['assembleia_id'] ?? null),
            'opcoes' => array_map(function (string $l) {
                [$n, $i] = array_pad(explode(':', $l, 2), 2, '');

                return ['nome' => trim($n), 'integrantes' => trim($i)];
            }, array_values(array_filter(array_map('trim', preg_split('/\R/', $d['opcoes']) ?: [])))),
        ])));
    }

    public function evento(Request $r, EventosDaAssociacao $s, ?int $id = null): RedirectResponse
    {
        $this->exigir($r, 'eventos');
        if ($id !== null) {
            $e = DB::table('assoc_eventos')->where('business_id', $this->empresa($r))->where('id', $id)->first();
            abort_if($e === null, 404);
            $this->ficha($r, (int) $e->associacao_id);

            return $this->fazer(fn () => $this->com('Evento cancelado. O sistema não avisa os inscritos: fale com eles.', fn () => DB::table('assoc_eventos')->where('id', $id)->whereNull('cancelado_em')->update(['cancelado_em' => now(), 'updated_at' => now()])));
        }
        $d = $r->validate(['titulo' => ['required', 'string', 'min:3', 'max:160'], 'inicio' => ['required', 'date'], 'local' => ['nullable', 'string', 'max:191'], 'vagas' => ['nullable', 'integer', 'min:1', 'max:100000']]);

        return $this->fazer(fn () => $this->com('Evento criado. O link de inscrição está na lista.', fn () => $s->criar($this->ficha($r, $this->numero($r->input('associacao_id'))), (int) $this->pessoa($r)->id,
            ['titulo' => $d['titulo'], 'inicio' => Carbon::parse($d['inicio']), 'local' => $d['local'] ?? null, 'vagas' => isset($d['vagas']) ? (int) $d['vagas'] : null, 'so_associados' => $r->boolean('so_associados')])));
    }

    public function inscricao(Request $r, int $id, string $acao, EventosDaAssociacao $s): RedirectResponse
    {
        $this->exigir($r, 'eventos');
        $biz = $this->empresa($r);
        $e = DB::table('assoc_evento_inscricoes as i')->join('assoc_eventos as e', 'e.id', '=', 'i.evento_id')->where('i.business_id', $biz)->where('i.id', $id)->value('e.associacao_id');
        abort_if($e === null, 404);
        $this->ficha($r, (int) $e);

        return $this->fazer(function () use ($acao, $s, $biz, $id) {
            if ($acao === 'presenca') {
                $s->presenca($biz, $id);

                return 'Presença marcada.';
            }
            $n = $s->cancelarInscricao($biz, $id);

            return 'Inscrição cancelada.'.($n !== null ? ' '.$n.' saiu da espera e entrou: avise a pessoa.' : '');
        });
    }

    public function doador(Request $r, DoacoesDaAssociacao $s, ?int $id = null, string $acao = 'novo'): RedirectResponse
    {
        $this->exigir($r, 'doacoes', true);
        $biz = $this->empresa($r);
        if ($id !== null) {
            $this->pertence('assoc_doadores', $biz, $id);

            return $this->fazer(fn () => $acao === 'parar' ? $this->com('Marcado que parou de doar.', fn () => $s->parar($biz, $id)) : $this->pronto($r, 'Recibo do ano', $s->recibo($biz, $id, null, (int) $r->integer('ano'))['texto']));
        }
        $d = $r->validate(['contact_id' => ['required', 'integer'], 'valor' => ['required', 'numeric', 'min:0.01', 'max:10000000'], 'dia' => ['nullable', 'integer', 'between:1,28']], ['contact_id.*' => 'Escolha o doador na busca.']);

        return $this->fazer(fn () => $this->com('Doação cadastrada. Quando chegar, use "Chegou".', fn () => $s->cadastrar($this->ficha($r, $this->numero($r->input('associacao_id'))), (int) $this->pessoa($r)->id, ['contact_id' => (int) $d['contact_id'], 'valor' => (float) $d['valor'], 'mensal' => $r->boolean('mensal'), 'dia' => isset($d['dia']) ? (int) $d['dia'] : null])));
    }

    public function doacao(Request $r, int $id, DoacoesDaAssociacao $s): RedirectResponse
    {
        $this->exigir($r, 'doacoes', true);
        $d = $r->validate(['valor' => ['nullable', 'numeric', 'min:0.01'], 'meio' => ['required', 'in:'.implode(',', array_keys(GestaoAssociativaController::MEIOS))]]);

        return $this->fazer(function () use ($r, $id, $s, $d) {
            $biz = $this->empresa($r);
            $n = $s->receber($biz, $id, (int) $this->pessoa($r)->id, $d['meio'], isset($d['valor']) ? (float) $d['valor'] : null);
            $this->pronto($r, 'Recibo '.$n, $s->recibo($biz, (int) DB::table('assoc_doacoes')->where('id', $id)->value('doador_id'), $id)['texto']);

            return 'Doação recebida. O recibo está pronto para copiar.';
        });
    }

    public function voluntario(Request $r, VoluntariosDaAssociacao $s, ?int $id = null, string $acao = 'novo'): RedirectResponse
    {
        $this->exigir($r, 'voluntarios');
        $biz = $this->empresa($r);
        $autor = (int) $this->pessoa($r)->id;
        if ($id === null) {
            return $this->fazer(fn () => $this->pronto($r, 'Link do termo', $s->cadastrar($this->ficha($r, $this->numero($r->input('associacao_id'))), $autor, $this->escrito($r, 'nome'), $this->escrito($r, 'atividade'))['link']));
        }
        $v = DB::table('assoc_voluntarios')->where('business_id', $biz)->where('id', $id)->value('associacao_id');
        abort_if($v === null, 404);
        $this->ficha($r, (int) $v);
        if ($acao === 'horas') {
            $d = $r->validate(['dia' => ['required', 'date_format:Y-m-d'], 'horas' => ['required', 'numeric'], 'o_que' => ['required', 'string', 'max:191']]);

            return $this->fazer(fn () => $this->com('Horas lançadas.', fn () => $s->lancarHoras($biz, $id, $autor, Carbon::parse($d['dia']), (float) $d['horas'], $d['o_que'])));
        }
        $d = $r->validate(['de' => ['required', 'date_format:Y-m-d'], 'ate' => ['required', 'date_format:Y-m-d', 'after_or_equal:de']]);

        return $this->fazer(fn () => $this->pronto($r, 'Certificado', $s->certificar($biz, $id, $autor, Carbon::parse($d['de']), Carbon::parse($d['ate']))['texto']));
    }

    // ------------------------------------------------------------------

    private function aprovar(Associada $a, bool $sim, string $motivo = ''): string
    {
        return DB::transaction(function () use ($a, $sim, $motivo) {
            $x = Associada::query()->whereKey($a->id)->lockForUpdate()->firstOrFail();
            if ($x->situacao !== 'aguardando') {
                throw new DomainException('Este cadastro já foi decidido.');
            }
            if (! $sim && trim($motivo) === '') {
                throw new DomainException('Escreva o motivo.');
            }
            $x->forceFill($sim ? ['situacao' => 'ativa', 'entrou_em' => today()->toDateString()] : ['situacao' => 'desligada', 'desligada_em' => today()->toDateString()])->save();
            Trilha::registrar((int) $x->business_id, (int) $x->associacao_id, 'associado', (int) $x->id, $sim ? 'aprovado' : 'recusado', null, $sim ? null : ['motivo' => mb_substr(trim($motivo), 0, 300)]);
            if (! $sim) {
                return 'Cadastro recusado. Avise a pessoa.';
            }
            $g = app(MensalidadesDaAssociada::class)->gerarSeAutomatica($x);

            return 'Aprovado.'.($g !== null && $g['titulos'] > 0 ? ' A primeira mensalidade foi gerada.' : '');
        });
    }

    private function exigir(Request $r, ?string $funcao = null, bool $empresaToda = false): void
    {
        abort_unless($this->pessoa($r)->can(AssociacoesAcesso::PERMISSAO_EDITAR), 403);
        abort_if($empresaToda && $this->acesso->associacoesVisiveis($this->pessoa($r)) !== null, 403);
        $funcao !== null && $this->exigirLigada($r, $funcao);
    }

    private function ficha(Request $r, ?int $id = null): Associacao
    {
        $q = $this->acesso->restringir(Associacao::query(), $this->pessoa($r), 'id')->where('business_id', $this->empresa($r))->where('situacao', '!=', 'desligada')->orderBy('id');

        return $id !== null ? $q->findOrFail($id) : $q->firstOrFail();
    }

    private function associada(Request $r, int $id): Associada
    {
        return $this->acesso->restringir(Associada::query(), $this->pessoa($r))->where('assoc_associadas.business_id', $this->empresa($r))->findOrFail($id);
    }
}

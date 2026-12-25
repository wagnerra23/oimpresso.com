<?php

declare(strict_types=1);

namespace App\Http\Controllers\Gestao;

use App\Services\Gestao\Equipe;
use App\Services\Gestao\PainelDoDono;
use App\Services\Gestao\Pessoas;
use App\Services\Gestao\PlanoDeFerias;
use App\Services\Gestao\VagasEClima;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pessoas da empresa. Quem tem `user.view` vê todas; o responsável do setor vê a equipe; as outras
 * veem só a si. A regra fica em `Equipe` e em `Pessoas`, e vale para tela, arquivo e cópia de dados.
 */
class PessoasController extends GestaoController
{
    public function __construct(
        private readonly Pessoas $pessoas, private readonly Equipe $equipe, private readonly PlanoDeFerias $ferias, private readonly VagasEClima $vagas,
    ) {
    }

    public function index(Request $request, PainelDoDono $painel): Response
    {
        $u = $request->user();
        $biz = $this->biz();
        $rh = $u->can('user.view');
        $gestor = $rh || $this->equipe->setoresDe($biz, (int) $u->id) !== [];
        $quem = $request->integer('pessoa') ?: (int) $u->id;
        abort_unless($this->equipe->podeVer($u, $quem), 403);
        $ano = $request->integer('ano') ?: (int) now()->year;
        $registros = $this->pessoas->registros($u, $quem);

        return Inertia::render('Gestao/Pessoas', [
            'aba' => $request->query('aba', $gestor ? 'equipe' : 'minha'), 'pessoa' => $quem, 'ano' => $ano,
            'pode' => ['rh' => $rh, 'gestor' => $gestor, 'editar' => $u->can('user.update'), 'apagar' => $u->can('user.delete'), 'salario' => $u->can('essentials.view_all_payroll'), 'eu' => (int) $u->id],
            'lista' => $this->pessoas->lista($u)->values(),
            'registros' => $registros->map(fn ($r) => ['id' => $r->id, 'tipo' => $r->tipo, 'titulo' => $r->titulo, 'data' => $r->data, 'vence_em' => $r->vence_em, 'situacao' => $r->situacao, 'tem_arquivo' => (bool) $r->arquivo, 'dados' => (object) $r->dados])->values(),
            'periodos' => $this->ferias->periodos($biz, $quem),
            'pedidos' => $this->pedidos($request),
            'da_equipe' => $gestor ? $this->pedidosDaEquipe($request) : [],
            'vencendo' => $gestor ? $this->pessoas->vencendo($u) : [],
            'ferias' => $this->ferias->doAno($biz, $ano, $this->equipe->visiveis($u)),
            'ferias_vencendo' => $gestor ? $painel->feriasVencendo($u, CarbonImmutable::now()) : [],
            'organograma' => $this->equipe->organograma($biz),
            'setores' => $rh ? $this->equipe->setores($biz) : [],
            'cargos' => $rh ? $this->categorias('hrm_designation') : [],
            'rotatividade' => $rh ? $this->pessoas->rotatividade($biz, $ano) : null,
            'motivos_saida' => Pessoas::MOTIVOS_SAIDA,
            'vagas' => $rh ? $this->vagas->vagas($biz) : [],
            'pesquisas' => $this->vagas->pesquisas($u, $rh),
            'leituras' => $rh ? DB::table('gestao_acessos_sensiveis as a')->join('users as q', 'q.id', '=', 'a.quem_id')->leftJoin('users as d', 'd.id', '=', 'a.de_quem_id')->where('a.business_id', $biz)
                ->orderByDesc('a.id')->limit(50)->get(['a.o_que', 'a.created_at as quando', 'q.first_name as quem', 'd.first_name as de_quem']) : [],
        ]);
    }

    public function registrar(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'pessoa' => ['required', 'integer'], 'tipo' => ['required', 'in:documento,leitura,treinamento,avaliacao'], 'titulo' => ['required', 'string', 'max:191'],
            'data' => ['nullable', 'date'], 'vence_em' => ['nullable', 'date'], 'arquivo' => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp,docx'],
            'criterios' => ['nullable', 'array', 'max:20'], 'criterios.*.nome' => ['required', 'string', 'max:100'], 'criterios.*.nota' => ['required', 'numeric', 'between:0,10'], 'comentario' => ['nullable', 'string', 'max:2000'],
        ]);

        return $this->tentar(function () use ($request, $d) {
            if ($d['tipo'] === 'avaliacao' && empty($d['criterios'])) {
                throw new DomainException('Informe ao menos um critério com nota.');
            }
            $dados = array_filter(['criterios' => $d['criterios'] ?? null, 'media' => empty($d['criterios']) ? null : round(array_sum(array_column($d['criterios'], 'nota')) / count($d['criterios']), 1), 'comentario' => $d['comentario'] ?? null], fn ($v) => $v !== null);
            // Primeiro a regra, depois o arquivo: recusa não deixa arquivo sobrando.
            DB::transaction(function () use ($request, $d, $dados) {
                $id = $this->pessoas->registrar($request->user(), (int) $d['pessoa'], $d['tipo'], $d['titulo'], $dados, ['data' => $d['data'] ?? now()->toDateString(), 'vence_em' => $d['vence_em'] ?? null]);
                $this->guardarArquivo($request, $id);
            });

            return 'Registro salvo.';
        });
    }

    public function pedir(Request $request): RedirectResponse
    {
        $d = $request->validate(['tipo' => ['required', 'in:reembolso,adiantamento'], 'titulo' => ['required', 'string', 'max:191'], 'valor' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'data' => ['required', 'date'], 'arquivo' => ['nullable', 'required_if:tipo,reembolso', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp']]);

        return $this->tentar(function () use ($request, $d) {
            DB::transaction(function () use ($request, $d) {
                $id = $this->pessoas->pedir($request->user(), $d['tipo'], $d['titulo'], (float) $d['valor'], CarbonImmutable::parse($d['data']), $request->hasFile('arquivo') ? 'pendente' : null);
                $this->guardarArquivo($request, $id);
            });

            return 'Pedido enviado.';
        });
    }

    public function decidir(Request $request, int $id): RedirectResponse
    {
        $d = $request->validate(['aprova' => ['required', 'boolean'], 'motivo' => ['nullable', 'string', 'max:500']]);

        return $this->tentar(fn () => match ($this->pessoas->decidir($request->user(), $id, (bool) $d['aprova'], $d['motivo'] ?? null)) {
            'aceito' => 'Aprovado. A conta a pagar foi gerada.', 'aberto' => 'Aprovado. O pedido subiu para o próximo responsável.', default => 'Recusado.',
        });
    }

    /** O responsável do setor decide licença ou ajuste de ponto da equipe sem precisar das telas do RH. */
    public function decidirDaEquipe(Request $request, string $tipo, string $id): RedirectResponse
    {
        $d = $request->validate(['aprova' => ['required', 'boolean'], 'motivo' => ['nullable', 'required_if:aprova,false,0', 'string', 'max:500']]);
        abort_unless(collect($this->pedidosDaEquipe($request))->contains(fn ($p) => $p['tipo'] === $tipo && (string) $p['id'] === $id), 404);

        if ($tipo === 'licenca') {
            // A mesma regra da tela de licenças: saldo, período, setor e aviso à pessoa.
            $request->merge(['leave_id' => $id, 'status' => $d['aprova'] ? 'approved' : 'cancelled', 'status_note' => $d['motivo'] ?? null]);
            $r = app(\Modules\Essentials\Http\Controllers\EssentialsLeaveController::class)->changeStatus($request);
            $r = $r instanceof \Illuminate\Http\JsonResponse ? $r->getData(true) : $r;

            return $r['success'] ? back()->with('success', 'Pedido decidido.') : back()->withErrors(['gestao' => $r['msg']]);
        }
        $i = \Modules\Ponto\Entities\Intercorrencia::where('business_id', $this->biz())->findOrFail($id);
        $servico = app(\Modules\Ponto\Services\IntercorrenciaService::class);
        $d['aprova'] ? $servico->aprovar($i, (int) $request->user()->id, $d['motivo'] ?? null) : $servico->rejeitar($i, (int) $request->user()->id, (string) $d['motivo']);

        return back()->with('success', 'Pedido decidido.');
    }

    /** Licenças e ajustes de ponto pendentes das pessoas que o usuário comanda. */
    private function pedidosDaEquipe(Request $request): array
    {
        $u = $request->user();
        $setores = $this->equipe->setoresDe($this->biz(), (int) $u->id);
        $equipe = DB::table('users')->where('business_id', $this->biz())->whereIn('essentials_department_id', $setores ?: [0])->where('id', '!=', $u->id)->pluck('first_name', 'id');
        if ($equipe->isEmpty()) {
            return [];
        }
        $licencas = DB::table('essentials_leaves as l')->leftJoin('essentials_leave_types as t', 't.id', '=', 'l.essentials_leave_type_id')->where('l.business_id', $this->biz())->where('l.status', 'pending')->whereIn('l.user_id', $equipe->keys())
            ->orderBy('l.start_date')->get(['l.id', 'l.user_id', 't.leave_type', 'l.start_date', 'l.end_date', 'l.reason'])
            ->map(fn ($l) => ['id' => (string) $l->id, 'tipo' => 'licenca', 'pessoa' => $equipe[$l->user_id], 'o_que' => (string) $l->leave_type, 'de' => substr((string) $l->start_date, 0, 10), 'ate' => substr((string) $l->end_date, 0, 10), 'motivo' => $l->reason]);
        $ajustes = DB::table('ponto_intercorrencias as i')->join('ponto_colaborador_config as c', 'c.id', '=', 'i.colaborador_config_id')->where('i.business_id', $this->biz())->where('c.business_id', $this->biz())->where('i.estado', 'PENDENTE')->whereNull('i.deleted_at')->whereIn('c.user_id', $equipe->keys())
            ->orderBy('i.data')->get(['i.id', 'c.user_id', 'i.tipo', 'i.data', 'i.intervalo_inicio', 'i.intervalo_fim', 'i.justificativa'])
            ->map(fn ($i) => ['id' => (string) $i->id, 'tipo' => 'ponto', 'pessoa' => $equipe[$i->user_id], 'o_que' => 'Ajuste de ponto' . ($i->intervalo_inicio ? ' das ' . substr((string) $i->intervalo_inicio, 0, 5) . ' às ' . substr((string) $i->intervalo_fim, 0, 5) : ''), 'de' => substr((string) $i->data, 0, 10), 'ate' => substr((string) $i->data, 0, 10), 'motivo' => $i->justificativa]);

        return $licencas->concat($ajustes)->values()->all();
    }

    public function concluir(Request $request, int $id): RedirectResponse
    {
        return $this->tentar(function () use ($request, $id) {
            $this->pessoas->concluir($request->user(), $id);

            return 'Feito.';
        });
    }

    public function lista(Request $request): RedirectResponse
    {
        $d = $request->validate(['pessoa' => ['required', 'integer'], 'tipo' => ['required', 'in:entrada,saida'], 'data' => ['required', 'date'], 'motivo' => ['nullable', 'string'], 'tarefas' => ['nullable', 'array', 'max:40'], 'tarefas.*' => ['string', 'max:191']]);

        return $this->tentar(fn () => $this->pessoas->abrirLista($request->user(), (int) $d['pessoa'], $d['tipo'], CarbonImmutable::parse($d['data']), $d['motivo'] ?? null, $d['tarefas'] ?? null) . ' tarefas criadas.');
    }

    public function cargo(Request $request): RedirectResponse
    {
        $d = $request->validate(['pessoa' => ['required', 'integer'], 'a_partir_de' => ['required', 'date'], 'cargo_id' => ['nullable', 'integer', 'required_without:salario'], 'salario' => ['nullable', 'numeric', 'gt:0', 'max:9999999'], 'motivo' => ['required', 'string', 'max:191']]);

        return $this->tentar(function () use ($request, $d) {
            $this->pessoas->mudarCargo($request->user(), (int) $d['pessoa'], CarbonImmutable::parse($d['a_partir_de']), isset($d['cargo_id']) ? (int) $d['cargo_id'] : null, isset($d['salario']) ? (float) $d['salario'] : null, $d['motivo']);

            return 'Mudança registrada.';
        });
    }

    public function setor(Request $request, int $id): RedirectResponse
    {
        abort_unless($request->user()->can('user.update'), 403);
        $this->semListas($request, 'substituto_de', 'substituto_ate');
        $d = $request->validate(['responsavel_id' => ['required', 'integer'], 'substituto_id' => ['nullable', 'integer', 'different:responsavel_id'], 'substituto_de' => ['nullable', 'date'], 'substituto_ate' => ['nullable', 'date', 'after_or_equal:substituto_de'], 'setor_pai_id' => ['nullable', 'integer']]);

        return $this->tentar(function () use ($id, $d) {
            $this->equipe->definirSetor($this->biz(), $id, $d);

            return 'Setor atualizado.';
        });
    }

    public function vender(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('essentials.approve_leave'), 403);
        $d = $request->validate(['pessoa' => ['required', 'integer'], 'periodo' => ['required', 'date_format:Y-m-d'], 'dias' => ['required', 'integer', 'min:1']]);

        return $this->tentar(function () use ($request, $d) {
            $this->ferias->vender($this->biz(), (int) $d['pessoa'], $d['periodo'], (int) $d['dias'], (int) $request->user()->id);

            return 'Venda de férias registrada.';
        });
    }

    public function coletivas(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('essentials.approve_leave') && $request->user()->can('essentials.crud_all_leave'), 403);
        $this->semListas($request, 'de', 'ate');
        $d = $request->validate(['setor_id' => ['nullable', 'integer'], 'de' => ['required', 'date'], 'ate' => ['required', 'date', 'after:de']]);

        return $this->tentar(function () use ($d) {
            $r = $this->ferias->coletivas($this->biz(), isset($d['setor_id']) ? (int) $d['setor_id'] : null, CarbonImmutable::parse($d['de']), CarbonImmutable::parse($d['ate']));
            if ($r['conflitos'] !== []) {
                throw new DomainException('Nada foi lançado. Já têm pedido nesses dias: ' . implode(', ', $r['conflitos']) . '.');
            }

            return 'Férias coletivas lançadas para ' . ($r['lancadas'] === 1 ? '1 pessoa' : "{$r['lancadas']} pessoas") . '.';
        });
    }

    public function arquivo(Request $request, int $id): \Symfony\Component\HttpFoundation\Response
    {
        $r = DB::table('gestao_pessoa_registros')->where('business_id', $this->biz())->where('id', $id)->whereNull('deleted_at')->first();
        abort_unless($r && $r->arquivo && ($this->equipe->podeVer($request->user(), (int) $r->user_id) || (int) $r->responsavel_id === (int) $request->user()->id), 404);
        if ((int) $r->user_id !== (int) $request->user()->id) {
            $this->pessoas->anotarLeitura($request->user(), (int) $r->user_id, 'arquivo');
        }

        return Storage::disk('arquivos')->download($r->arquivo);
    }

    public function copia(Request $request, int $id): \Symfony\Component\HttpFoundation\Response
    {
        try {
            $dados = $this->pessoas->copiaDosDados($request->user(), $id);
        } catch (DomainException $e) {
            abort(403, $e->getMessage());
        }

        return response()->json($dados, 200, ['Content-Disposition' => 'attachment; filename="meus-dados.json"'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }

    public function apagarDados(Request $request, int $id): RedirectResponse
    {
        return $this->tentar(function () use ($request, $id) {
            $n = count($this->pessoas->apagarDadosSemObrigacao($request->user(), $id));

            return ($n === 1 ? '1 dado apagado' : "{$n} dados apagados") . '. O que a lei manda guardar continua.';
        });
    }

    public function vaga(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('user.create'), 403);
        $d = $request->validate(['titulo' => ['required', 'string', 'max:150'], 'setor_id' => ['nullable', 'integer'], 'descricao' => ['nullable', 'string', 'max:1000'], 'prazo' => ['nullable', 'date']]);

        return $this->tentar(fn () => $this->vagas->abrir($this->biz(), $d, (int) $request->user()->id) ? 'Vaga aberta.' : '');
    }

    public function candidato(Request $request, int $id): RedirectResponse
    {
        abort_unless($request->user()->can('user.create'), 403);
        $d = $request->validate(['nome' => ['required', 'string', 'max:150'], 'contato' => ['nullable', 'string', 'max:150'], 'nota' => ['nullable', 'string', 'max:2000']]);

        return $this->tentar(fn () => $this->vagas->candidatar($this->biz(), $id, $d['nome'], ['contato' => $d['contato'] ?? null, 'nota' => $d['nota'] ?? null]) ? 'Candidato incluído.' : '');
    }

    public function etapa(Request $request, int $id): RedirectResponse
    {
        abort_unless($request->user()->can('user.create'), 403);
        $d = $request->validate(['etapa' => ['required', 'in:' . implode(',', VagasEClima::ETAPAS)], 'user_id' => ['nullable', 'integer']]);

        return $this->tentar(function () use ($d, $id) {
            $this->vagas->mover($this->biz(), $id, $d['etapa'], isset($d['user_id']) ? (int) $d['user_id'] : null);

            return 'Etapa atualizada.';
        });
    }

    public function pesquisa(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('user.update'), 403);
        $d = $request->validate(['titulo' => ['required', 'string', 'max:150'], 'perguntas' => ['required', 'array', 'between:1,20'], 'perguntas.*' => ['required', 'string', 'max:300'], 'encerra_em' => ['nullable', 'date', 'after_or_equal:today']]);
        $this->vagas->abrirPesquisa($this->biz(), $d['titulo'], array_values($d['perguntas']), $d['encerra_em'] ?? null, (int) $request->user()->id);

        return back()->with('success', 'Pesquisa aberta.');
    }

    public function responder(Request $request, int $id): RedirectResponse
    {
        $d = $request->validate(['notas' => ['required', 'array', 'min:1'], 'notas.*' => ['required', 'integer', 'between:0,10']]);

        return $this->tentar(function () use ($request, $d, $id) {
            $this->vagas->responder($request->user(), $id, array_values($d['notas']));

            return 'Resposta enviada, sem o seu nome.';
        });
    }

    private function pedidos(Request $request): array
    {
        $u = $request->user();
        $paraMim = $this->pessoas->esperando($u)->pluck('id')->flip();

        return DB::table('gestao_pessoa_registros as r')->join('users as p', 'p.id', '=', 'r.user_id')->where('r.business_id', $this->biz())->whereNull('r.deleted_at')->whereIn('r.tipo', Pessoas::PEDE_SOZINHA)
            ->where(fn ($q) => $q->where('r.responsavel_id', $u->id)->orWhere('r.user_id', $u->id)->orWhereIn('r.id', $paraMim->keys()))
            ->orderByRaw("r.situacao = 'aberto' DESC")->orderByDesc('r.id')->limit(100)->get(['r.id', 'r.user_id', 'p.first_name as pessoa', 'r.tipo', 'r.titulo', 'r.data', 'r.situacao', 'r.arquivo', 'r.dados', 'r.responsavel_id'])
            ->map(function ($r) use ($paraMim) {
                $d = $r->dados ? json_decode(\Illuminate\Support\Facades\Crypt::decryptString($r->dados), true) : [];

                return ['id' => $r->id, 'pessoa' => $r->pessoa, 'tipo' => $r->tipo, 'titulo' => $r->titulo, 'data' => $r->data, 'situacao' => $r->situacao, 'tem_arquivo' => (bool) $r->arquivo, 'valor' => $d['valor'] ?? null,
                    'recusa' => collect($d['aprovacoes'] ?? [])->where('aprovou', false)->pluck('motivo')->first(),
                    'para_mim' => $paraMim->has($r->id)];
            })->all();
    }

    private function guardarArquivo(Request $request, int $id): void
    {
        if ($request->hasFile('arquivo')) {
            $onde = $request->file('arquivo')->store("gestao/{$this->biz()}/pessoas", 'arquivos');
            DB::table('gestao_pessoa_registros')->where('business_id', $this->biz())->where('id', $id)->update(['arquivo' => $onde]);
        }
    }
}

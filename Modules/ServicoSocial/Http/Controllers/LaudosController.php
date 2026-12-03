<?php

namespace Modules\ServicoSocial\Http\Controllers;

use App\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\PacientesDaLinha;
use Modules\ServicoSocial\Entities\Assinatura;
use Modules\ServicoSocial\Entities\Auditoria;
use Modules\ServicoSocial\Entities\Laudo;
use Modules\ServicoSocial\Entities\Perfil;
use Modules\ServicoSocial\Entities\Secao;
use Modules\ServicoSocial\Services\Auditar;
use Modules\ServicoSocial\Services\FontesDaSecao;
use Modules\ServicoSocial\Services\LaudoConjunto;
use Modules\ServicoSocial\Services\ServicoSocialAcesso;

/**
 * Laudo biopsicossocial conjunto (US-SS-003 · Res. CFESS 557/2009 · ADR 0461).
 *
 *  - index: laudos no alcance do usuário, planos para iniciar um laudo, perfil CRESS e (gestor) perfis;
 *  - show:  o laudo em seções, cada uma editável e assinável só pelo seu profissional, e a conclusão;
 *  - seções e conclusão: escrever e assinar com ICP-Brasil.
 *
 * Plano fora do alcance do LinhaCuidado ou de outra empresa → 404. Todo acesso fica na auditoria.
 */
class LaudosController extends Controller
{
    public function __construct(
        private readonly ServicoSocialAcesso $acesso,
        private readonly LaudoConjunto $laudos,
        private readonly FontesDaSecao $fontes,
        private readonly PacientesDaLinha $pacientes,
        private readonly Auditar $auditar,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $biz = $this->empresa($request);
        $gere = $this->acesso->podeGerir($user);
        $perfil = $this->acesso->perfilAtivo($user, $biz);

        return Inertia::render('ServicoSocial/Index', [
            'perfil' => $perfil === null ? null : ['cress_numero' => $perfil->cress_numero, 'cress_regiao' => $perfil->cress_regiao, 'uf' => $perfil->uf],
            'pode_gerir' => $gere,
            'aviso_subsidio' => (string) config('servicosocial.aviso_subsidio'),
            'profissoes' => collect(Secao::profissoes())->map(fn (string $p) => [
                'profissao' => $p,
                'rotulo' => (string) Secao::config($p)['rotulo'],
                'conselho' => (string) Secao::config($p)['conselho'],
                'obrigatoria' => (bool) Secao::config($p)['obrigatoria'],
            ])->all(),
            'laudos' => Inertia::defer(fn () => $this->listar($user)),
            'casos' => Inertia::defer(fn () => $perfil === null ? [] : $this->casosDoAssistenteSocial($user, $biz)),
            // Planos para iniciar um laudo: só quando a tela pede (`only: ['planos']`).
            'planos' => Inertia::optional(fn () => $this->planosParaIniciar($user)),
            'perfis' => $gere ? $this->perfis($biz) : [],
            'usuarios' => $gere ? $this->usuariosDaEmpresa($biz) : [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'plano_id' => ['required', 'integer'],
            'profissoes' => ['array'],
            'profissoes.*' => ['string', Rule::in(Secao::profissoes())],
        ]);
        $user = $request->user();
        $plano = $this->acesso->planoOuFalha((int) $dados['plano_id'], $user);
        abort_unless($this->acesso->podeIniciarLaudo($plano, $user), 403, 'Quem inicia o laudo é o assistente social, o coordenador do caso ou o gestor do Serviço Social.');
        $laudo = $this->laudos->criar($plano, $user, array_values($dados['profissoes'] ?? []));

        return redirect()->to("/servico-social/laudos/{$laudo->id}")->with('success', 'Laudo conjunto iniciado. Cada profissional escreve e assina a sua seção.');
    }

    public function show(Request $request, int $id): Response
    {
        $user = $request->user();
        [$laudo, $plano] = $this->laudoEPlano($id, $request);
        $laudo->load('secoes');
        $this->auditar->registrar((int) $plano->business_id, $user, 'laudo_visto', (int) $plano->id, 'laudo', (int) $laudo->id);

        $membros = Membro::query()->ativos()->where('business_id', $plano->business_id)->where('plano_id', $plano->id)
            ->where('tipo', 'profissional')->get();
        $assinaturas = Assinatura::query()->where('business_id', $laudo->business_id)
            ->where(fn ($q) => $q->where(fn ($s) => $s->where('alvo', 'secao')->whereIn('alvo_id', $laudo->secoes->pluck('id')))
                ->orWhere(fn ($c) => $c->where('alvo', 'conclusao')->where('alvo_id', $laudo->id)))
            ->orderBy('id')->get();
        $nomes = $this->nomes($assinaturas->pluck('user_id')->all());
        $situacao = $laudo->situacao();
        $jaConclusao = $assinaturas->where('alvo', 'conclusao')->pluck('profissao')->filter()->values()->all();
        $minhaProfissaoPendente = $situacao === 'em_conclusao' ? $this->laudos->profissaoDoUsuario($plano, $laudo, $user, $jaConclusao) : null;
        $podeConclusao = $situacao === 'em_conclusao' && $laudo->conclusao_travada_em === null && $this->laudos->profissaoDoUsuario($plano, $laudo, $user) !== null;
        $assinaConclusao = $minhaProfissaoPendente !== null && $this->laudos->conclusaoCompleta($laudo);

        // E1-04/E1-05 (ADR 0478): o rascunho da Jana que vale em cada seção e o estado de cada uma.
        $jana = app(\Modules\ServicoSocial\Services\RascunhoDaJana::class);
        $rascunhos = $jana->daTela($laudo);
        // O texto e as fontes do rascunho só vão para quem é profissional daquela seção; os outros
        // veem só o estado (calculado acima, com todos).
        $secoesPorId = $laudo->secoes->keyBy('id');
        $rascunhosVisiveis = array_filter($rascunhos, function ($r, $secaoId) use ($secoesPorId, $plano, $user) {
            $s = $secoesPorId->get($secaoId);

            return $s !== null && $this->laudos->membroDaSecao($plano, $s, $user) !== null;
        }, ARRAY_FILTER_USE_BOTH);

        return Inertia::render('ServicoSocial/Laudo', [
            'laudo' => [
                'id' => $laudo->id,
                'fhir_id' => $laudo->fhir_id,
                'plano_id' => $plano->id,
                'plano' => $plano->titulo,
                'paciente' => $this->pacientes->nome((int) $laudo->paciente_id) ?? 'Paciente #'.$laudo->paciente_id,
                'situacao' => $situacao,
                'criado_em' => $laudo->created_at?->toIso8601String(),
                'concluido_em' => $laudo->concluido_em?->toIso8601String(),
                'aviso' => (string) config('servicosocial.aviso_subsidio'),
            ],
            'secoes' => $laudo->secoes->sortBy(fn (Secao $s) => array_search($s->profissao, Secao::profissoes(), true))->values()
                ->map(fn (Secao $s) => $this->secaoParaTela($plano, $laudo, $s, $user, $membros, $assinaturas, $nomes))->all(),
            'conclusao' => [
                'perguntas' => collect((array) config('servicosocial.conclusao_perguntas'))->map(fn ($texto, $k) => [
                    'chave' => $k, 'texto' => $texto, 'resposta' => $laudo->conclusao_respostas[$k] ?? null,
                ])->values()->all(),
                'texto' => (string) $laudo->conclusao_texto,
                'aberta' => $situacao !== 'em_secoes',
                'travada' => $laudo->conclusao_travada_em !== null,
                'pode_editar' => $podeConclusao,
                'pode_assinar' => $assinaConclusao,
                'minha_profissao' => $minhaProfissaoPendente,
                'documento' => $assinaConclusao ? $this->laudos->documentoDaConclusao($laudo) : null,
                'assinaturas' => $assinaturas->where('alvo', 'conclusao')->map(fn (Assinatura $a) => [
                    'profissao' => (string) $a->profissao,
                    'rotulo' => (string) (Secao::config((string) $a->profissao)['rotulo'] ?? $a->profissao),
                    'nome' => $nomes[$a->user_id] ?? 'Usuário #'.$a->user_id,
                    'conselho' => trim($a->conselho.' '.$a->registro.($a->uf ? '/'.$a->uf : '')),
                    'em' => $a->created_at?->toIso8601String(),
                ])->values()->all(),
                'faltam' => $laudo->secoes->pluck('profissao')->diff($jaConclusao)
                    ->map(fn ($p) => (string) Secao::config((string) $p)['rotulo'])->values()->all(),
            ],
            'historico' => $this->historico($laudo, $plano),
            'jana' => [
                'rascunhos' => (object) $rascunhosVisiveis,
                'estado' => app(\Modules\ServicoSocial\Services\EstadoDoLaudo::class)->de($laudo, $rascunhos),
                'autorizado' => $jana->autorizado((int) $laudo->business_id, (int) $laudo->paciente_id),
            ],
        ]);
    }

    public function salvarSecao(Request $request, int $id, int $secao): RedirectResponse
    {
        $dados = $request->validate(['texto' => ['required', 'string', 'max:20000']]);
        [$laudo, $plano] = $this->laudoEPlano($id, $request);
        $this->laudos->salvarSecao($plano, $laudo, $this->secao($laudo, $secao), $request->user(), (string) $dados['texto']);

        return back()->with('success', 'Seção salva. Assine quando estiver pronta.');
    }

    public function assinarSecao(Request $request, int $id, int $secao): RedirectResponse
    {
        $dados = $request->validate(['assinatura' => ['required', 'string', 'max:100000']]);
        [$laudo, $plano] = $this->laudoEPlano($id, $request);
        $this->laudos->assinarSecao($plano, $laudo, $this->secao($laudo, $secao), $request->user(), (string) $dados['assinatura']);

        return back()->with('success', 'Seção assinada com ICP-Brasil. Ela não muda mais.');
    }

    public function salvarConclusao(Request $request, int $id): RedirectResponse
    {
        $dados = $request->validate([
            'respostas' => ['array'],
            'respostas.*' => ['nullable', 'boolean'],
            'texto' => ['required', 'string', 'max:20000'],
        ]);
        [$laudo, $plano] = $this->laudoEPlano($id, $request);
        $this->laudos->salvarConclusao($plano, $laudo, $request->user(), (array) ($dados['respostas'] ?? []), (string) $dados['texto']);

        return back()->with('success', 'Conclusão conjunta salva.');
    }

    public function assinarConclusao(Request $request, int $id): RedirectResponse
    {
        $dados = $request->validate(['assinatura' => ['required', 'string', 'max:100000']]);
        [$laudo, $plano] = $this->laudoEPlano($id, $request);
        $laudo = $this->laudos->assinarConclusao($plano, $laudo, $request->user(), (string) $dados['assinatura']);

        return back()->with('success', $laudo->concluido_em !== null ? 'Laudo conjunto concluído com todas as assinaturas.' : 'Conclusão assinada. Faltam as outras profissões.');
    }

    /** @return array{0: Laudo, 1: Plano} laudo da empresa no alcance do usuário; senão 404 */
    private function laudoEPlano(int $id, Request $request): array
    {
        // business_id explícito além do HasBusinessScope (Tier 0 · ADR 0093).
        $laudo = Laudo::query()->where('business_id', $this->empresa($request))->whereKey($id)->firstOrFail();
        $plano = $this->acesso->planoOuFalha((int) $laudo->plano_id, $request->user());

        return [$laudo, $plano];
    }

    private function secao(Laudo $laudo, int $secaoId): Secao
    {
        return Secao::query()->where('business_id', $laudo->business_id)->where('laudo_id', $laudo->id)->whereKey($secaoId)->firstOrFail();
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Membro>  $membros
     * @param  \Illuminate\Support\Collection<int, Assinatura>  $assinaturas
     * @param  array<int, string>  $nomes
     * @return array<string, mixed>
     */
    private function secaoParaTela(Plano $plano, Laudo $laudo, Secao $s, $user, $membros, $assinaturas, array $nomes): array
    {
        $cfg = Secao::config($s->profissao);
        $membro = $this->laudos->membroDaSecao($plano, $s, $user);
        $podeEditar = $membro !== null && ! $s->assinada();
        $a = $s->assinatura_id !== null ? $assinaturas->firstWhere('id', $s->assinatura_id) : null;
        // Texto que veio da Jana e o profissional da seção ainda não revisou: quem não é da seção não lê
        // (o rascunho não é laudo enquanto não passa pelo "Revisei" — E1-04 · ADR 0478).
        $emRevisaoAlheia = $membro === null && \Modules\ServicoSocial\Services\RascunhoDaJana::aguardaRevisao($s);

        return [
            'id' => $s->id,
            'profissao' => $s->profissao,
            'rotulo' => (string) $cfg['rotulo'],
            'conselho' => (string) $cfg['conselho'],
            'obrigatoria' => (bool) $cfg['obrigatoria'],
            'fonte' => $this->fontes->temFonte($s->profissao) ? 'modulo' : 'texto_livre',
            'tem_profissional' => $membros->contains(fn (Membro $m) => $m->papel === $cfg['papel']),
            'texto' => $emRevisaoAlheia ? '' : (string) $s->texto,
            'aguarda_revisao_ia' => $emRevisaoAlheia,
            'dados_modulo' => $s->dados_modulo ?? ($podeEditar ? $this->fontes->resumo($s->profissao, (int) $plano->business_id, (int) $laudo->paciente_id) : null),
            'editado_em' => $s->editado_em?->toIso8601String(),
            'pode_editar' => $podeEditar,
            'documento' => $podeEditar && trim((string) $s->texto) !== '' ? $this->laudos->documentoDaSecao($laudo, $s, $membro) : null,
            'assinatura' => $a === null ? null : [
                'nome' => $nomes[$a->user_id] ?? 'Usuário #'.$a->user_id,
                'conselho' => trim($a->conselho.' '.$a->registro.($a->uf ? '/'.$a->uf : '')),
                'titular' => $a->certificado_titular,
                'cadeia_verificada' => $a->cadeia_verificada,
                'hash' => $a->documento_hash,
                'em' => $a->created_at?->toIso8601String(),
            ],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function listar($user): array
    {
        $laudos = Laudo::query()->with('secoes:id,laudo_id,profissao,assinada_em')
            ->whereIn('plano_id', $this->acesso->planos($user)->select('id'))
            ->latest('id')->limit(200)->get();
        $planos = Plano::query()->whereKey($laudos->pluck('plano_id')->unique()->all())->pluck('titulo', 'id');
        $nomes = $this->pacientes->nomes($laudos->pluck('paciente_id')->map(static fn ($v) => (int) $v)->all());

        return $laudos->map(fn (Laudo $l) => [
            'id' => $l->id,
            'paciente' => $nomes[$l->paciente_id] ?? 'Paciente #'.$l->paciente_id,
            'plano' => (string) ($planos[$l->plano_id] ?? ''),
            'situacao' => $l->situacao(),
            'secoes_assinadas' => $l->secoes->filter(fn (Secao $s) => $s->assinada())->count(),
            'secoes_total' => $l->secoes->count(),
            'criado_em' => $l->created_at?->toIso8601String(),
        ])->values()->all();
    }

    /** @return list<array{id: int, titulo: string, paciente: string}> */
    private function casosDoAssistenteSocial($user, int $biz): array
    {
        $planos = $this->acesso->planos($user)
            ->whereIn('id', Membro::query()->ativos()->where('business_id', $biz)->where('tipo', 'profissional')
                ->where('papel', ServicoSocialAcesso::PAPEL_AS)->where('user_id', (int) $user->getAuthIdentifier())->select('plano_id'))
            ->latest('id')->limit(200)->get();

        return $this->planosParaTela($planos);
    }

    /** @return list<array{id: int, titulo: string, paciente: string}> */
    private function planosParaIniciar($user): array
    {
        $comLaudoAberto = Laudo::query()->whereNull('concluido_em')->pluck('plano_id')->all();
        $planos = $this->acesso->planos($user)->whereIn('situacao', Plano::ABERTAS)
            ->whereNotIn('id', $comLaudoAberto)->latest('id')->limit(200)->get()
            ->filter(fn (Plano $p) => $this->acesso->podeIniciarLaudo($p, $user));

        return $this->planosParaTela($planos);
    }

    /** @param iterable<Plano> $planos @return list<array{id: int, titulo: string, paciente: string}> */
    private function planosParaTela(iterable $planos): array
    {
        $planos = collect($planos);
        $nomes = $this->pacientes->nomes($planos->pluck('paciente_id')->map(static fn ($v) => (int) $v)->all());

        return $planos->map(fn (Plano $p) => [
            'id' => (int) $p->id,
            'titulo' => $p->titulo,
            'paciente' => $nomes[$p->paciente_id] ?? 'Paciente #'.$p->paciente_id,
        ])->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function perfis(int $biz): array
    {
        return Perfil::query()->with('usuario:id,first_name,last_name')->where('business_id', $biz)->orderBy('situacao')->orderBy('id')->get()
            ->map(fn (Perfil $p) => [
                'id' => $p->id,
                'user_id' => $p->user_id,
                'nome' => $p->usuario !== null ? trim($p->usuario->first_name.' '.$p->usuario->last_name) : 'Usuário #'.$p->user_id,
                'cress' => "CRESS {$p->cress_numero} · {$p->cress_regiao}/{$p->uf}",
                'situacao' => $p->situacao,
                'desligado_em' => $p->desligado_em?->toIso8601String(),
            ])->values()->all();
    }

    /** @return list<array{id: int, nome: string}> */
    private function usuariosDaEmpresa(int $biz): array
    {
        return User::query()->where('business_id', $biz)->where('user_type', 'user')->where('status', 'active')
            ->orderBy('first_name')->get(['id', 'first_name', 'last_name'])
            ->map(fn (User $u) => ['id' => (int) $u->id, 'nome' => trim($u->first_name.' '.$u->last_name)])
            ->values()->all();
    }

    /** @param list<int> $ids @return array<int, string> */
    private function nomes(array $ids): array
    {
        return User::query()->whereIn('id', array_values(array_unique($ids)))->get(['id', 'first_name', 'last_name'])
            ->mapWithKeys(fn (User $u) => [(int) $u->id => trim($u->first_name.' '.$u->last_name)])->all();
    }

    /** @return list<array{id: int, acao: string, quem: string, quando: string}> */
    private function historico(Laudo $laudo, Plano $plano): array
    {
        $secoes = $laudo->secoes->pluck('id')->all();
        $eventos = Auditoria::query()->where('business_id', $plano->business_id)->where('plano_id', $plano->id)
            ->where(fn ($q) => $q->where(fn ($l) => $l->where('alvo', 'laudo')->where('alvo_id', $laudo->id))
                ->orWhere(fn ($s) => $s->where('alvo', 'secao')->whereIn('alvo_id', $secoes)))
            ->latest('id')->limit(30)->get();
        $nomes = $this->nomes($eventos->pluck('user_id')->filter()->map(fn ($v) => (int) $v)->all());

        return $eventos->map(fn (Auditoria $a) => [
            'id' => $a->id,
            'acao' => $a->acao,
            'quem' => $a->user_id === null ? 'sistema' : ($nomes[$a->user_id] ?? 'Usuário #'.$a->user_id),
            'quando' => $a->created_at->toIso8601String(),
        ])->values()->all();
    }

    private function empresa(Request $request): int
    {
        return (int) $request->session()->get('user.business_id');
    }
}

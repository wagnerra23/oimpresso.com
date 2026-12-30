<?php

declare(strict_types=1);

namespace Modules\Associacoes\Http\Controllers;

use App\Services\Acesso\ContasDaPessoa;
use App\Services\Funcoes\FuncoesDaEmpresa;
use App\Contact;
use App\Support\Busca\FiltroDePessoa;
use App\Support\Busca\LimiteDeBusca;
use App\Utils\ContactUtil;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\Representante;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\Consentimentos;
use Modules\Associacoes\Services\InicioDaAssociacao;
use Modules\Associacoes\Services\PedidoDeCarteirinha;
use Modules\Associacoes\Services\MascaraCelular;
use Modules\Associacoes\Services\MensalidadesDaAssociada;

/**
 * Associadas da rede (US-ASSOC-003; ADR 0451 D3, D4 e D5).
 *
 *  - A associada É um contato do núcleo: nome e celular moram no `contacts`. Sem CPF e sem dado
 *    clínico. Origem no cadastro igual ao paciente do Fisio (UC-FPI-05..07): contato achado pela
 *    busca no servidor ou criado na hora pelo ContactUtil, sem duplicar celular na empresa.
 *  - Toda consulta passa por {@see AssociacoesAcesso::restringir()}: na empresa da associação, a
 *    equipe dela vê os seus (é a controladora LGPD); na empresa da plataforma, só o representante
 *    vê a associada da associação dele.
 *  - O celular sai MASCARADO na lista. Não existe mais "nome visível para a rede" (aceite
 *    `visivel_rede` retirado na ADR 0469): quem não é da associação não vê a linha.
 *  - Desligar é situação + data; associada não se apaga. Consentimento também não (revoga).
 *  - Gravar exige `associacoes.editar`. Nome e celular não vão para log.
 */
class AssociadasController extends Controller
{
    /** Filtro da lista pela mensalidade (ADR 0470). */
    public const FILTROS_MENSALIDADE = ['inadimplentes', 'em_dia', 'sem_mensalidade'];

    public function __construct(private readonly AssociacoesAcesso $acesso, private readonly Consentimentos $consentimentos) {}

    public function index(Request $request): Response
    {
        $associacaoId = ctype_digit((string) $request->query('associacao', '')) ? (int) $request->query('associacao') : null;
        $situacao = in_array($request->query('situacao'), Associada::SITUACOES, true) ? (string) $request->query('situacao') : '';
        // ADR 0470: filtro pela mensalidade ("inadimplentes" = atrasada).
        $mensalidade = in_array($request->query('mensalidade'), self::FILTROS_MENSALIDADE, true) ? (string) $request->query('mensalidade') : '';
        // PR U1 (U1-02): os números do Início levam a esta lista já filtrada.
        $atalho = self::filtroDoInicio($request);

        return Inertia::render('Associacoes/Associadas', [
            'filtros' => ['associacao' => $associacaoId !== null ? (string) $associacaoId : '', 'situacao' => $situacao, 'mensalidade' => $mensalidade] + $atalho,
            'atalho' => $atalho === [] ? null : self::rotuloDoAtalho($atalho),
            'espaco' => app(\App\Services\Espaco\EspacoDaEmpresa::class)->chave($this->businessId($request)),
            'filtros_mensalidade' => self::FILTROS_MENSALIDADE,
            'pode_editar' => $this->podeEditar($request),
            'situacoes' => Associada::SITUACOES,
            'termos' => $this->consentimentos->textos(),
            'associacoes' => Inertia::defer(fn () => $this->associacoesVisiveis($request)),
            'associadas' => Inertia::defer(fn () => $this->filtrarPeloInicio($request, $this->listar($request, $associacaoId, $situacao, $mensalidade), $atalho)),
            // A tela mostra 500 de cada vez: acima disso ela diz quantos são e leva à lista por página.
            'total_no_filtro' => Inertia::defer(fn () => $this->acesso->restringir(Associada::query()->where('assoc_associadas.business_id', $this->businessId($request)), $request->user())
                ->when($associacaoId !== null, fn ($q) => $q->where('associacao_id', $associacaoId))->when($situacao !== '', fn ($q) => $q->where('situacao', $situacao))->count()),
            // ADR 0470: os 4 KPIs da tela contam a lista sem o filtro de mensalidade.
            'contagem_mensalidade' => ContasDaPessoa::limitada($this->businessId($request)) ? null : Inertia::defer(function () use ($request, $associacaoId, $situacao) {
                $todas = collect($this->listar($request, $associacaoId, $situacao));

                return [
                    'todas' => $todas->count(),
                    'em_dia' => $todas->where('mensalidade.situacao', 'em_dia')->count(),
                    'atrasada' => $todas->where('mensalidade.situacao', 'atrasada')->count(),
                    'sem_mensalidade' => $todas->where('mensalidade.situacao', 'sem_mensalidade')->count(),
                ];
            }),
        ]);
    }

    /**
     * Gera a mensalidade da associada (ADR 0470): plano + assinatura na Cobrança Recorrente e o
     * título no Financeiro, rateado no centro de custo da associação. Regra recusada → 422.
     */
    public function gerarMensalidade(Request $request, int $id, MensalidadesDaAssociada $mensalidades): RedirectResponse
    {
        $associada = $this->associadaAlcancada($request, $id);
        $this->exigirEdicao($request);
        try {
            $r = $mensalidades->gerar($associada);
        } catch (\DomainException $e) {
            throw ValidationException::withMessages(['mensalidade' => $e->getMessage()]);
        }

        return back()->with('success', ($r['novos'] > 0 ? 'Mensalidade gerada.' : ($r['titulos'] > 0 ? 'A mensalidade do período já estava gerada.' : 'Nenhuma mensalidade a gerar agora.')).' Próximo vencimento: '.\Illuminate\Support\Carbon::parse($r['vencimento'])->format('d/m/Y').'.');
    }

    /**
     * Situação e histórico da mensalidade da associada (ADR 0470), para a ficha dela. O link
     * "ver no Financeiro" usa a busca que a lista do Financeiro já tem (o título leva o nome dela).
     */
    public function mensalidade(Request $request, int $id, MensalidadesDaAssociada $mensalidades): JsonResponse
    {
        $associada = $this->associadaAlcancada($request, $id);
        $nome = (string) DB::table('contacts')->where('business_id', (int) $associada->business_id)->where('id', (int) $associada->contact_id)->value('name');

        return response()->json([
            ...$mensalidades->situacao($associada),
            'historico' => $mensalidades->historico($associada),
            'financeiro_url' => '/financeiro/unificado?'.http_build_query(['lente' => 'receber', 'busca' => $nome]),
        ]);
    }

    /** Associada no alcance (empresa + associação D4 + nome visível D5); fora → 404. */
    private function associadaAlcancada(Request $request, int $id): Associada
    {
        $query = Associada::query()->where('assoc_associadas.business_id', $this->businessId($request));
        $this->acesso->restringir($query, $request->user());
        /** @var Associada $associada */
        $associada = $query->findOrFail($id);
        abort_unless($this->nomeVisivel($request, $associada), 404);

        return $associada;
    }

    /**
     * Mesma regra da lista (ADR 0464 D4/D5 · ADR 0469 · ADR 0470 D0): fora da empresa da plataforma,
     * a equipe da associação vê as suas. Na empresa da plataforma (legado com várias fichas), só
     * quem representa a associação da associada; o resto não vê a linha (→ 404).
     */
    private function nomeVisivel(Request $request, Associada $a): bool
    {
        if (! $this->acesso->ehEmpresaDaPlataforma($this->businessId($request))) {
            return true;
        }

        return Representante::query()->where('user_id', (int) $request->user()->id)->where('associacao_id', (int) $a->associacao_id)->exists();
    }
    /**
     * Busca de contato para o cadastro: nome ou celular, até 20, da empresa, sem ser associada.
     * Seguimento U2 (refutação r3): o número compara como na busca global ({@see FiltroDePessoa}) —
     * só os 4 últimos exatos, o celular completo ou o CPF completo; nunca trecho do meio — e a busca
     * por número conta no limite por minuto ({@see LimiteDeBusca}). O celular volta mascarado.
     */
    public function contatos(Request $request): JsonResponse
    {
        $this->exigirEdicao($request);
        $biz = $this->businessId($request);
        $q = trim((string) $request->query('q', ''));
        LimiteDeBusca::exigir($request->user(), $q);

        $contatos = Contact::query()
            ->where('contacts.business_id', $biz)
            ->whereIn('contacts.type', ['customer', 'both'])
            ->whereNotExists(fn ($s) => $s->from('assoc_associadas')
                ->whereColumn('assoc_associadas.contact_id', 'contacts.id')
                ->where('assoc_associadas.situacao', '!=', 'desligada')
                ->where('assoc_associadas.business_id', $biz))
            ->when($q !== '', fn ($w) => FiltroDePessoa::aplicar($w, $q))
            // Decisão 2026-12-04: a busca mostra só contatos da PRÓPRIA associação. Na empresa de uma
            // associação a empresa inteira é dela; numa empresa com várias fichas, o representante só
            // vê os contatos cadastrados por quem representa a associação dele (UC-ASSOCI-22).
            ->when($this->acesso->associacoesVisiveis($request->user()) !== null, fn ($w) => $w->whereIn(
                'contacts.created_by',
                \Modules\Associacoes\Entities\Representante::query()->where('business_id', $biz)
                    ->whereIn('associacao_id', $this->acesso->associacoesVisiveis($request->user()) ?: [0])
                    ->pluck('user_id')->map(static fn ($v) => (int) $v)->all() ?: [0],
            ))
            ->orderBy('contacts.name')
            ->limit(20)
            ->get(['contacts.id', 'contacts.name', 'contacts.mobile'])
            ->map(fn ($c) => ['id' => (int) $c->id, 'nome' => (string) $c->name, 'telefone' => self::mascarar((string) $c->mobile)])
            ->all();

        return response()->json(['contatos' => $contatos]);
    }

    public function store(Request $request, ContactUtil $contactUtil): RedirectResponse
    {
        $this->exigirEdicao($request);
        $biz = $this->businessId($request);
        $user = $request->user();
        $visiveis = $this->acesso->associacoesVisiveis($user);

        $dados = $request->validate([
            'associacao_id' => ['required', 'integer', Rule::exists('assoc_associacoes', 'id')->where('business_id', $biz)],
            'entrou_em' => ['required', 'date', 'before_or_equal:today'],
            'contact_id' => [
                'nullable', 'required_without:novo_contato', 'integer',
                Rule::exists('contacts', 'id')->where('business_id', $biz)->whereNull('deleted_at'),
                // Quem saiu pode voltar: a volta reabre o mesmo cadastro.
                Rule::unique('assoc_associadas', 'contact_id')->where('business_id', $biz)->where(fn ($q) => $q->where('situacao', '!=', 'desligada')),
            ],
            'novo_contato' => ['nullable', 'array', 'required_without:contact_id'],
            'novo_contato.nome' => ['required_with:novo_contato', 'nullable', 'string', 'max:191'],
            'novo_contato.telefone' => ['required_with:novo_contato', 'nullable', 'string', 'max:30'],
            'novo_contato.cidade' => ['nullable', 'string', 'max:120'],
            'consentimentos' => ['required', 'array'],
            'consentimentos.'.Consentimentos::ASSOCIADA => ['accepted'],
            'consentimentos.*' => ['boolean'],
        ], [
            'associacao_id.exists' => 'Associação não encontrada.',
            'contact_id.unique' => 'Este contato já faz parte da associação.',
            'contact_id.exists' => 'Contato não encontrado nesta empresa.',
            'contact_id.required_without' => 'Escolha um contato ou cadastre um novo.',
            'novo_contato.required_without' => 'Escolha um contato ou cadastre um novo.',
            'novo_contato.nome.required_with' => 'Informe o nome.',
            'novo_contato.telefone.required_with' => 'Informe o celular.',
            'consentimentos.required' => 'O aceite para fazer parte da associação é obrigatório.',
            'consentimentos.'.Consentimentos::ASSOCIADA.'.accepted' => 'O aceite para fazer parte da associação é obrigatório.',
        ]);

        // Representante só cadastra na associação dele (D4). 403, não 422: é alcance, não dado.
        abort_if($visiveis !== null && ! in_array((int) $dados['associacao_id'], $visiveis, true), 403);
        // ADR 0464: associação que aderiu cadastra os seus na empresa dela, não na federação.
        if (Associacao::query()->whereKey((int) $dados['associacao_id'])->whereNotNull('empresa_id')->exists()) {
            throw ValidationException::withMessages([
                'associacao_id' => 'Esta associação já tem empresa própria: os associados são cadastrados lá, pela equipe dela.',
            ]);
        }

        $novo = isset($dados['contact_id']) ? null : $this->novoContatoSemDuplicar($biz, (array) ($dados['novo_contato'] ?? []));
        // Só as finalidades da lista fechada da config; as marcadas com true.
        $aceites = array_values(array_filter(
            $this->consentimentos->finalidades(),
            fn (string $f) => filter_var($dados['consentimentos'][$f] ?? false, FILTER_VALIDATE_BOOLEAN),
        ));

        $associada = DB::transaction(function () use ($dados, $biz, $novo, $user, $contactUtil, $aceites) {
            $contactId = $novo === null ? (int) $dados['contact_id'] : $this->criarContato($contactUtil, $biz, (int) $user->id, $novo);

            $saiu = Associada::query()->where('business_id', $biz)->where('contact_id', $contactId)->where('situacao', 'desligada')->lockForUpdate()->first();
            if ($saiu !== null) {
                try {
                    $associada = app(\Modules\Associacoes\Services\VidaDoAssociado::class)->voltar($saiu, \Illuminate\Support\Carbon::parse($dados['entrou_em']), (int) $dados['associacao_id']);
                } catch (\DomainException $e) {
                    throw ValidationException::withMessages(['entrou_em' => $e->getMessage()]);
                }
                foreach ($aceites as $f) {
                    $this->consentimentos->conceder($associada, $f, 'cadastro');
                }

                return $associada;
            }

            $associada = Associada::query()->create([
                'business_id' => $biz,
                'associacao_id' => (int) $dados['associacao_id'],
                'contact_id' => $contactId,
                'entrou_em' => $dados['entrou_em'],
                'situacao' => 'ativa',
            ]);
            foreach ($aceites as $f) {
                $this->consentimentos->conceder($associada, $f, 'cadastro');
            }

            return $associada;
        });

        // US-ASSOC-032 · "Gerar para novas associadas": com a chave ligada na regra da mensalidade, a
        // associada já sai com a assinatura. Fora da transação do cadastro: se o Financeiro recusar,
        // o cadastro fica e a tela avisa o motivo (dá para gerar depois, na ficha dela).
        try {
            $gerada = app(MensalidadesDaAssociada::class)->gerarSeAutomatica($associada);
        } catch (\DomainException $e) {
            return redirect()->route('associacoes.associadas.index')
                ->with('success', 'Associado cadastrado.')
                ->with('warning', 'A mensalidade não foi gerada: '.$e->getMessage());
        }

        return redirect()->route('associacoes.associadas.index')->with('success', $gerada === null
            ? 'Associado cadastrado.'
            : 'Associado cadastrado, já com a mensalidade. Primeiro vencimento: '.\Illuminate\Support\Carbon::parse($gerada['vencimento'])->format('d/m/Y').'.');
    }

    /** @return list<array{id: int, nome: string, cidade: string}> */
    private function associacoesVisiveis(Request $request): array
    {
        $query = Associacao::query()->where('assoc_associacoes.business_id', $this->businessId($request));
        $this->acesso->restringir($query, $request->user(), 'id');

        return $query->orderBy('nome')->get(['id', 'nome', 'cidade'])
            ->map(fn ($a) => ['id' => (int) $a->getAttribute('id'), 'nome' => (string) $a->getAttribute('nome'), 'cidade' => (string) $a->getAttribute('cidade')])
            ->values()->all();
    }

    /** Desligar: situação + data. Nunca apaga; repetir não muda a data do primeiro desligamento. */
    public function desligar(Request $request, int $id): RedirectResponse
    {
        $this->exigirEdicao($request);
        $dados = $request->validate(['desligada_em' => ['required', 'date', 'before_or_equal:today']]);
        // business_id explícito além do HasBusinessScope (ADR 0093), e o alcance por associação (D4).
        $query = Associada::query()->where('assoc_associadas.business_id', $this->businessId($request));
        $this->acesso->restringir($query, $request->user());
        /** @var Associada $associada */
        $associada = $query->findOrFail($id);

        // Com a função "sair_sem_cobranca" ligada, sair encerra a cobrança junto: ou os dois acontecem, ou
        // nenhum. Desligada (o padrão), nada muda na cobrança e a tela avisa que ela continua.
        $para = app(FuncoesDaEmpresa::class)->ligada((int) $associada->business_id, 'associacoes', 'sair_sem_cobranca');
        $cobranca = DB::transaction(function () use ($associada, $dados, $para) {
            if ($associada->situacao !== 'desligada') {
                $associada->fill(['situacao' => 'desligada', 'desligada_em' => $dados['desligada_em']])->save();
            }

            $m = app(MensalidadesDaAssociada::class);

            return $para ? $m->encerrar($associada) : ['assinaturas' => 0, 'em_aberto' => 0, 'segue' => $m->cobrando($associada)];
        });
        // O link já não abre para desligada (PortalAssociadaService::resolver); o aparelho lembrado
        // cai junto, para não voltar sozinho se ela for religada (UC-AMB-21).
        app(\Modules\Associacoes\Services\AparelhosDaAssociada::class)->revogarDaAssociada((int) $associada->business_id, (int) $associada->id);

        $resposta = back()->with('success', $cobranca['assinaturas'] > 0
            ? 'Associado desligado e mensalidade encerrada. O cadastro continua guardado.'
            : 'Associado desligado. O cadastro continua guardado.');

        if ($cobranca['segue'] ?? false) {
            return $resposta->with('warning', 'A mensalidade continua sendo gerada. Para parar, use "Parar a mensalidade" em Gestão, Associados.');
        }

        return $cobranca['em_aberto'] > 0
            ? $resposta->with('warning', $cobranca['em_aberto'] === 1
                ? 'Ficou 1 mensalidade em aberto no Financeiro. Receba ou cancele por lá.'
                : "Ficaram {$cobranca['em_aberto']} mensalidades em aberto no Financeiro. Receba ou cancele por lá.")
            : $resposta;
    }

    /**
     * Retirar uma autorização opcional a pedido da associada (por telefone, no encontro). Grava
     * `revoked_at` pelo mesmo {@see Consentimentos} do app; nada se apaga. `associada` não se
     * retira aqui: sair da associação é desligar.
     */
    public function revogarConsentimento(Request $request, int $id, string $finalidade): RedirectResponse
    {
        $this->exigirEdicao($request);
        if (! in_array($finalidade, $this->consentimentos->finalidades(), true) || $finalidade === Consentimentos::ASSOCIADA) {
            throw ValidationException::withMessages(['finalidade' => 'Esta autorização não se retira aqui. Para sair da associação, use Desligar.']);
        }
        // business_id explícito além do HasBusinessScope (ADR 0093), e o alcance por associação (D4).
        $query = Associada::query()->where('assoc_associadas.business_id', $this->businessId($request));
        $this->acesso->restringir($query, $request->user());
        /** @var Associada $associada */
        $associada = $query->findOrFail($id);

        $this->consentimentos->revogar($associada, $finalidade);

        return back()->with('success', 'Autorização retirada. O registro do aceite continua guardado.');
    }

    /** @return list<array<string, mixed>> */
    private function listar(Request $request, ?int $associacaoId, string $situacao, string $mensalidade = ''): array
    {
        $user = $request->user();
        // business_id explícito além do HasBusinessScope (ADR 0093), e o alcance por associação (D4).
        $query = Associada::query()->where('assoc_associadas.business_id', $this->businessId($request));
        $this->acesso->restringir($query, $user);
        $linhas = $query
            ->with(['contato:id,name,mobile,city', 'associacao:id,nome,cidade'])
            ->when($associacaoId !== null, fn ($q) => $q->where('associacao_id', $associacaoId))
            ->when($situacao !== '', fn ($q) => $q->where('situacao', $situacao))
            ->orderByDesc('entrou_em')->orderByDesc('id')
            ->limit(500)
            ->get();

        // Na empresa da plataforma, só quem representa a associação vê a associada (ADR 0469).
        $representadas = Representante::query()->where('user_id', (int) $user->id)->pluck('associacao_id')->map(static fn ($v) => (int) $v)->all();
        $ids = $linhas->pluck('id')->map(static fn ($v) => (int) $v)->all();
        // Uma consulta por finalidade (lista fechada da config), nunca uma por associada.
        $vigentes = [];
        foreach ($this->consentimentos->finalidades() as $f) {
            $vigentes[$f] = $this->consentimentos->comVigente($this->businessId($request), $ids, $f);
        }
        // Área da associada (US-ASSOC-005): só a data até quando o link do app vale (o link antigo da área saiu
        // em 2026-12-05). Token e PIN nunca saem na lista; o banco só tem os hashes. Uma consulta para a página.
        $areaAte = app(\Modules\Associacoes\Services\LinkDoAppDaAssociada::class)->validoAte(
            $this->businessId($request),
            $linhas->pluck('contact_id')->map(static fn ($v) => (int) $v)->values()->all()
        );

        // Etapa da carteirinha (US-ASSOC-019): uma consulta para a página.
        $carteirinhas = app(\Modules\Associacoes\Services\PedidoDeCarteirinha::class)->etapas($this->businessId($request), $ids);
        // US-ASSOC-010: lançado no Argus pela pessoa da associação (só a data, sem integração).
        $argus = app(\Modules\Associacoes\Services\PedidoDeCarteirinha::class)->argus($this->businessId($request), $ids);


        // ADR 0464 D4/D5 · ADR 0469. Fora da empresa da plataforma, a equipe vê os seus com nome
        // (a associação é a controladora). Na empresa da plataforma, quem não representa a
        // associação (o superadmin, o Admin pelo Gate::before) não vê a linha: a plataforma vê só
        // o agregado, e o detalhe se vê entrando na empresa da associação (Modo Suporte).
        // Exceção decidida pelo [W] em 2026-12-03: o superadmin da plataforma tem acesso geral.
        $daPropriaAssociacao = ! $this->acesso->ehEmpresaDaPlataforma($this->businessId($request));
        $geral = ! $daPropriaAssociacao && $user->can('superadmin');
        $linhas = $linhas->filter(fn ($a) => $daPropriaAssociacao || $geral
            || in_array((int) $a->associacao_id, $representadas, true))->values();

        // ADR 0470: situação da mensalidade, poucas consultas para a página inteira.
        // Quem só vê parte das contas não sabe quem está em dia: a lista vem sem a mensalidade.
        $parte = ContasDaPessoa::limitada($this->businessId($request));
        $mensal = $parte ? [] : app(MensalidadesDaAssociada::class)->situacoes(
            $this->businessId($request),
            $linhas->pluck('contact_id')->map(static fn ($v) => (int) $v)->values()->all()
        );
        if ($mensalidade !== '' && ! $parte) {
            $quer = $mensalidade === 'inadimplentes' ? 'atrasada' : $mensalidade;
            $linhas = $linhas->filter(fn ($a) => ($mensal[(int) $a->contact_id]['situacao'] ?? 'sem_mensalidade') === $quer)->values();
        }

        return $linhas->map(function ($a) use ($vigentes, $areaAte, $carteirinhas, $argus, $mensal, $parte) {
            /** @var Associada $a */
            $contato = $a->contato;

            return [
                'id' => (int) $a->id,
                'nome' => (string) $contato?->getAttribute('name'), // quem não podia ver o nome já saiu da lista acima
                'celular' => self::mascarar((string) $contato?->getAttribute('mobile')),
                'cidade' => (string) ($contato?->getAttribute('city') ?: $a->associacao?->getAttribute('cidade')),
                'associacao' => (string) $a->associacao?->getAttribute('nome'),
                'situacao' => (string) $a->situacao,
                'entrou_em' => $a->entrou_em?->format('Y-m-d'),
                'desligada_em' => $a->desligada_em?->format('Y-m-d'),
                // Só sim/não por finalidade, sem data nem canal: é o que a tela precisa (D5).
                'autorizacoes' => array_map(static fn (array $comAceite) => in_array((int) $a->id, $comAceite, true), $vigentes),
                'area_ate' => isset($areaAte[(int) $a->contact_id]) ? substr($areaAte[(int) $a->contact_id], 0, 10) : null,
                'carteirinha' => $carteirinhas[(int) $a->id] ?? null,
                'argus_em' => $argus[(int) $a->id] ?? null,
                'mensalidade' => $parte ? null : $mensal[(int) $a->contact_id] ?? ['situacao' => 'sem_mensalidade', 'meses' => 0],
            ];
        })->all();
    }

    /**
     * Filtros que vêm dos números do Início (PR U1): etapa da carteirinha, aceite pendente e prazo
     * de direitos na semana. Valor fora da lista é ignorado.
     *
     * @return array<string, string>
     */
    private static function filtroDoInicio(Request $request): array
    {
        $f = [];
        $c = (string) $request->query('carteirinha', '');
        if ($c === 'andamento' || in_array($c, ['1', '2', '3', '4', '5', '6'], true)) {
            $f['carteirinha'] = $c;
        }
        if ($request->query('aceite') === 'pendente') {
            $f['aceite'] = 'pendente';
        }
        if ($request->query('prazo') === 'semana') {
            $f['prazo'] = 'semana';
        }

        return $f;
    }

    /** @param  array<string, string>  $f */
    private static function rotuloDoAtalho(array $f): string
    {
        $partes = [];
        if (isset($f['carteirinha'])) {
            $partes[] = $f['carteirinha'] === 'andamento'
                ? 'com o laudo em andamento'
                : 'na etapa "'.(PedidoDeCarteirinha::ETAPAS[(int) $f['carteirinha']]['titulo'] ?? '').'"';
        }
        if (isset($f['aceite'])) {
            $partes[] = 'com o aceite pendente';
        }
        if (isset($f['prazo'])) {
            $partes[] = 'com prazo de direitos nesta semana';
        }

        return 'Associados '.implode(' e ', $partes);
    }

    /**
     * @param  list<array<string, mixed>>  $linhas
     * @param  array<string, string>  $f
     * @return list<array<string, mixed>>
     */
    private function filtrarPeloInicio(Request $request, array $linhas, array $f): array
    {
        if ($f === []) {
            return $linhas;
        }
        $comPrazo = null;
        if (isset($f['prazo'])) {
            $comPrazo = array_values(array_filter(array_column(
                app(InicioDaAssociacao::class)->prazosDaSemana($request->user(), $this->businessId($request)),
                'associado_id'
            )));
        }

        return array_values(array_filter($linhas, function (array $a) use ($f, $comPrazo) {
            if (isset($f['carteirinha'])) {
                $etapa = $a['carteirinha'] ?? null;
                $ok = $f['carteirinha'] === 'andamento' ? ($etapa !== null && $etapa < 6) : $etapa === (int) $f['carteirinha'];
                if (! $ok) {
                    return false;
                }
            }
            // Aceite pendente é contado entre os ATIVOS no Início ({@see InicioDaAssociacao}): o
            // desligado sem aceite não falta dar aceite, e a lista tem de bater com o número.
            if (isset($f['aceite']) && (($a['autorizacoes'][Consentimentos::ASSOCIADA] ?? false) || $a['situacao'] !== 'ativa')) {
                return false;
            }

            return $comPrazo === null || in_array((int) $a['id'], $comPrazo, true);
        }));
    }

    /** Delegado a {@see MascaraCelular} (mesma máscara do painel da rede). */
    public static function mascarar(string $celular): string
    {
        return MascaraCelular::aplicar($celular);
    }

    /**
     * @param  array<string, mixed>  $entrada
     * @return array{nome: string, celular: string, cidade: string}
     */
    private function novoContatoSemDuplicar(int $biz, array $entrada): array
    {
        $nome = trim((string) ($entrada['nome'] ?? ''));
        $celular = preg_replace('/\D/', '', (string) ($entrada['telefone'] ?? '')) ?? '';
        if ($nome === '') {
            throw ValidationException::withMessages(['novo_contato.nome' => 'Informe o nome.']);
        }
        if (strlen($celular) < 10 || strlen($celular) > 13) {
            throw ValidationException::withMessages(['novo_contato.telefone' => 'Celular inválido: informe DDD e número.']);
        }
        $soNumero = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(mobile, ''), ' ', ''), '-', ''), '(', ''), ')', ''), '+', ''), '.', '')";
        $existe = DB::table('contacts')->where('business_id', $biz)->whereNull('deleted_at')->whereRaw($soNumero.' = ?', [$celular])->exists();
        if ($existe) {
            throw ValidationException::withMessages([
                'novo_contato.telefone' => 'Já existe um contato com este celular. Escolha-o em "Contato existente".',
            ]);
        }

        return ['nome' => $nome, 'celular' => $celular, 'cidade' => trim((string) ($entrada['cidade'] ?? ''))];
    }

    /** @param  array{nome: string, celular: string, cidade: string}  $novo */
    private function criarContato(ContactUtil $contactUtil, int $biz, int $userId, array $novo): int
    {
        $criado = $contactUtil->createNewContact(array_filter([
            'business_id' => $biz,
            'type' => 'customer',
            'is_customer' => 1,
            'contact_type' => 'person',
            'name' => $novo['nome'],
            'mobile' => $novo['celular'],
            'city' => $novo['cidade'] !== '' ? $novo['cidade'] : null,
            'contact_status' => 'active',
            'created_by' => $userId,
        ], static fn ($v) => $v !== null));
        $contact = $criado['data'];
        $contactUtil->activityLog($contact, 'added');

        return (int) $contact->id;
    }

    private function businessId(Request $request): int
    {
        return (int) $request->session()->get('user.business_id');
    }

    private function podeEditar(Request $request): bool
    {
        $u = $request->user();

        return $u !== null && ($u->can(AssociacoesAcesso::PERMISSAO_EDITAR) || $u->can('superadmin'));
    }

    private function exigirEdicao(Request $request): void
    {
        abort_unless($this->podeEditar($request), 403);
    }
}

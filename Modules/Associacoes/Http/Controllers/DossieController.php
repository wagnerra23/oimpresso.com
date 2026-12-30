<?php

namespace Modules\Associacoes\Http\Controllers;

use App\Contracts\Rede\ProjetosDaCaptacao;
use App\Rules\SenhaNova;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Associacoes\Entities\Assembleia;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Services\AlcanceMrosc;
use Modules\Associacoes\Services\MensalidadesDaAssociada;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\BibliotecaDeLeis;
use Modules\Associacoes\Services\CobrancaVivaFibro;
use Modules\Associacoes\Services\DocumentosDaAssociacao;
use Modules\Associacoes\Services\EmpresaDaAssociacao;
use Modules\Associacoes\Services\GerenteNoDossie;
use Modules\Associacoes\Services\ProntidaoDaRede;

/**
 * Dossiê da associação ([W] 2026-12-02): tudo que a rede sabe de uma associação numa tela só —
 * leis que valem para ela, verbas que já pode pedir (MROSC), documentos e certidões, projetos e
 * emendas da Captação e a parte interna, que só a diretoria da rede vê.
 *
 * Acesso ([W] 2026-12-02): o administrador do sistema abre todos; a associação pagante (plano
 * Premium) abre só o dela, pelo alcance D4. A aba Interno e as edições são só do administrador.
 *
 * Dados do Gerente de Associações (ADR 0477 · US-ASSOC-032): quando a ficha está ligada a uma linha do
 * mapeamento da plataforma (`assoc_mapa.associacao_id`), o retrato ganha os blocos do Gerente
 * ({@see GerenteNoDossie}). A associação vê liderança, oportunidades e pesquisa de nível; contatos,
 * prioridade, decisão e observações internas (`obs`/`obsContato`) só o superadmin — nem saem do servidor.
 */
class DossieController extends Controller
{
    public function __construct(
        private readonly AssociacoesAcesso $acesso,
        private readonly BibliotecaDeLeis $leis,
        private readonly DocumentosDaAssociacao $documentos,
        private readonly ProntidaoDaRede $prontidao,
        private readonly EmpresaDaAssociacao $empresas,
        private readonly CobrancaVivaFibro $cobranca,
        private readonly GerenteNoDossie $gerente,
    ) {}

    public const PLANOS = ['associacao', 'premium'];

    public function show(Request $request, int $id): Response
    {
        $biz = $this->empresa($request);
        $a = $this->alcancada($request, $id);
        $rede = $this->podeEditar($request);
        abort_unless($rede || $a->getAttribute('plano') === 'premium', 403);
        // Ler nunca para por cobrança (ADR 0476 D3): assinatura suspensa só barra a ESCRITA, no middleware.
        $uf = (string) ($a->getAttribute('uf') ?: 'SC');
        $catalogo = ProntidaoDaRede::catalogo();
        $desde = $this->cnpjDesde($a);
        $prontidao = $this->prontidao->calcular($biz, [(int) $a->id], null, $desde['origem'] === 'mapa' ? [(int) $a->id => (string) $desde['data']] : [])[0] ?? null;

        return Inertia::render('Associacoes/Dossie', [
            'associacao' => [
                'id' => (int) $a->id,
                'nome' => (string) $a->nome,
                'sigla' => $a->sigla,
                'cidade' => (string) $a->cidade,
                'uf' => $uf,
                'regiao' => $a->regiao,
                'cnpj' => $a->cnpj,
                'fundada_em' => $a->fundada_em?->toDateString(),
                // Tempo de CNPJ (MROSC): abertura do CNPJ do mapeamento ligado, senão a data da ficha.
                'cnpj_desde' => $desde['data'],
                'cnpj_desde_origem' => $desde['origem'],
                'situacao' => (string) $a->situacao,
                'plano' => $a->getAttribute('plano'),
            ],
            'empresa' => $rede ? $this->empresaPropria($a) : null,
            'cobranca' => $rede ? $this->cobranca->resumo($biz, (int) $a->id) : null,
            // Biblioteca central: uma só, mesmo quando a associação é uma empresa própria.
            'leis' => $this->leis->daAssociacao(BibliotecaDeLeis::empresaCentral() ?? $biz, (string) $a->cidade, $uf),
            'mrosc' => self::mrosc($desde['data'] !== null ? CarbonImmutable::parse($desde['data']) : null),
            'oportunidades' => collect($prontidao['oportunidades'] ?? [])->map(fn ($o) => $o + [
                'com_quem' => (string) ($catalogo['oportunidades'][$o['chave']]['com_quem'] ?? ''),
                'base' => (string) ($catalogo['oportunidades'][$o['chave']]['base'] ?? ''),
            ])->values()->all(),
            'tem' => $prontidao['tem'] ?? [],
            'catalogoDocumentos' => $catalogo['documentos'] + ['fundada_em' => 'Data de fundação na ficha'],
            'documentos' => $this->documentos->daFicha($a),
            'projetos' => $this->projetos($biz, $a),
            'emendas' => $this->emendas($biz, $a),
            'interno' => $rede ? $this->interno($biz, $a) : null,
            'podeEditar' => $rede && $this->podeEditar($request),
            // US-ASSOC-032 (canvas AssocDossie): o retrato da gestão — associadas, diretoria, dinheiro
            // da mensalidade e assembleias. Tudo lido do sistema, na empresa da sessão.
            'gestao' => $this->gestao($biz, $a),
            // Blocos do Gerente de Associações (plataforma), filtrados pelo papel de quem abre.
            'gerente' => $this->gerenteDaFicha($a, $rede),
        ]);
    }

    /**
     * Desde quando conta o CNPJ (Lei 13.019/2014, art. 33, V, a). Vale a ABERTURA DO CNPJ: a da linha do
     * mapeamento ligada a esta ficha ({@see GerenteNoDossie::linhaDaAssociacao}, levantada na Receita)
     * quando existe; senão a data da ficha. A ficha pode trazer a fundação (ex.: AGFESC fundada em
     * 05/09/2023, CNPJ aberto em 12/03/2024) — por isso a origem vai junto, para o rótulo dizer qual é.
     *
     * @return array{data: ?string, origem: ?string}
     */
    private function cnpjDesde(Associacao $a): array
    {
        $linha = $this->gerente->linhaDaAssociacao($a);
        $abertura = $linha !== null ? AlcanceMrosc::abertura(is_scalar($linha->abertura ?? null) ? (string) $linha->abertura : null) : null;
        if ($abertura !== null) {
            return ['data' => $abertura['data']->format('Y-m-d'), 'origem' => 'mapa'];
        }

        return $a->fundada_em !== null ? ['data' => $a->fundada_em->toDateString(), 'origem' => 'ficha'] : ['data' => null, 'origem' => null];
    }

    /** @return array<string, mixed>|null */
    private function gerenteDaFicha(Associacao $a, bool $superadmin): ?array
    {
        $linha = $this->gerente->linhaDaAssociacao($a);

        return $linha === null ? null : GerenteNoDossie::blocos((array) $linha, $superadmin);
    }

    /** @return array<string, mixed> */
    private function gestao(int $biz, Associacao $a): array
    {
        $mensal = app(MensalidadesDaAssociada::class);
        $ativas = Associada::query()->where('business_id', $biz)->where('associacao_id', (int) $a->id)
            ->where('situacao', 'ativa')->pluck('contact_id')->map('intval')->values()->all();
        $parte = \App\Services\Acesso\ContasDaPessoa::limitada($biz);
        $titulos = $parte ? collect() : $mensal->titulosDeMensalidade($biz, $ativas);
        $mes = now()->format('Y-m');
        $hoje = now()->toDateString();
        $doMes = $titulos->filter(fn ($t) => (string) $t->competencia_mes === $mes || substr((string) $t->vencimento, 0, 7) === $mes);
        $vencidos = $titulos->filter(fn ($t) => in_array($t->status, ['aberto', 'parcial'], true) && (string) $t->vencimento < $hoje);
        $contaId = $mensal->contaQueRecebe($biz, (int) $a->id);
        $conta = $contaId === null ? null : collect($mensal->contasDoFinanceiro($biz))->firstWhere('id', $contaId);

        $assembleias = Schema::hasTable('assoc_assembleias')
            ? Assembleia::query()->where('business_id', $biz)->where('associacao_id', (int) $a->id)->orderByDesc('data')->limit(50)->get()
            : collect();
        $proxima = $assembleias->filter(fn (Assembleia $x) => $x->situacao === 'convocada' && $x->data->gte(now()->startOfDay()))->sortBy('data')->first();

        return [
            'ativas' => count($ativas),
            'diretoria' => is_array($a->diretoria) ? $a->diretoria : [],
            'diretoria_atualizada_em' => $a->diretoria_atualizada_em?->toDateString(),
            'financas' => $parte ? null : [
                'mes' => $mes,
                'previsto' => round((float) $doMes->sum('valor_total'), 2),
                'recebido' => round((float) $doMes->where('status', 'quitado')->sum('valor_total'), 2),
                'em_aberto' => round((float) $vencidos->sum('valor_aberto'), 2),
                'inadimplentes' => $vencidos->pluck('cliente_id')->unique()->count(),
                'regra_valor' => $a->mensalidade_valor !== null ? (float) $a->mensalidade_valor : null,
                'conta' => $conta['nome'] ?? null,
            ],
            'assembleias' => $assembleias->take(4)->map(fn (Assembleia $x) => [
                'id' => (int) $x->id,
                'tipo' => $x->tipo,
                'data' => $x->data->format('Y-m-d\TH:i'),
                'situacao' => $x->situacao === 'realizada' && $x->ata_documento_id === null ? 'sem_ata' : $x->situacao,
                'edital_publicado_em' => $x->edital_publicado_em?->toDateString(),
            ])->values()->all(),
            'assembleias_no_ano' => $assembleias->filter(fn (Assembleia $x) => $x->data->year === now()->year && $x->situacao !== 'cancelada')->count(),
            'proxima_assembleia' => $proxima?->data->format('Y-m-d\TH:i'),
            'atualizado_em' => $hoje,
        ];
    }

    public function notas(Request $request, int $id): RedirectResponse
    {
        $this->exigirAdmin($request);
        $a = $this->alcancada($request, $id);
        $dados = $request->validate(['notas' => ['nullable', 'string', 'max:10000']]);
        DB::table('assoc_associacoes')->where('business_id', $this->empresa($request))->where('id', $a->id)
            ->update(['notas_internas' => $dados['notas'] ?? null, 'updated_at' => now()]);

        return back()->with('success', 'Notas internas salvas.');
    }

    public function plano(Request $request, int $id): RedirectResponse
    {
        $this->exigirAdmin($request);
        $a = $this->alcancada($request, $id);
        $dados = $request->validate(['plano' => ['nullable', 'in:'.implode(',', self::PLANOS)]]);
        DB::table('assoc_associacoes')->where('business_id', $this->empresa($request))->where('id', $a->id)
            ->update(['plano' => $dados['plano'] ?? null, 'updated_at' => now()]);
        $this->empresas->sincronizarPlano($this->empresa($request), (int) $a->id, $dados['plano'] ?? null);

        return back()->with('success', 'Plano atualizado.');
    }

    /** Cria a empresa própria da associação ([W] 2026-12-02 · ADR 0463 D1). Só o administrador. */
    public function criarEmpresa(Request $request, int $id): RedirectResponse
    {
        $this->exigirAdmin($request);
        $a = $this->alcancada($request, $id);
        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:191', 'unique:users,email'],
            'usuario' => ['required', 'string', 'min:4', 'max:60', 'alpha_dash', 'unique:users,username'],
            'senha' => ['bail', 'required', 'string', 'min:8', 'max:120', ...(app(\App\Services\Acesso\RegrasDaPlataforma::class)->vale('senha_em_todo_cadastro') ? [new SenhaNova($request->input('usuario'), $request->input('email'))] : [])],
        ], [
            'email.unique' => 'Este e-mail já tem usuário no sistema.',
            'usuario.unique' => 'Este usuário já existe. Escolha outro.',
            'usuario.alpha_dash' => 'Use só letras, números, - e _.',
            'senha.min' => 'A senha precisa de pelo menos 8 caracteres.',
        ]);
        try {
            $novo = $this->empresas->criar($this->empresa($request), (int) $a->id, $dados, (int) $request->user()->id);
        } catch (\RuntimeException $e) {
            return back()->withErrors(['empresa' => $e->getMessage()]);
        }

        return back()->with('success', "Empresa da associação criada (#{$novo}). Acesso: {$dados['usuario']}.");
    }

    /** Gera ou troca a assinatura VivaFibro da associação, com o teste grátis da config (US-ASSOC-018). */
    public function assinar(Request $request, int $id): RedirectResponse
    {
        $this->exigirAdmin($request);
        $a = $this->alcancada($request, $id);
        $dados = $request->validate([
            'plano' => ['required', 'in:'.implode(',', self::PLANOS)],
            'ciclo' => ['required', 'in:'.implode(',', CobrancaVivaFibro::ciclos())],
        ]);
        try {
            $assinatura = $this->cobranca->assinar($this->empresa($request), (int) $a->id, $dados['plano'], $dados['ciclo'], (int) $request->user()->id);
        } catch (\RuntimeException $e) {
            return back()->withErrors(['cobranca' => $e->getMessage()]);
        }
        $this->empresas->sincronizarPlano($this->empresa($request), (int) $a->id, $dados['plano']);

        return back()->with('success', "Assinatura #{$assinatura} criada: ".CobrancaVivaFibro::trialDias().' dias grátis, depois cobrança por Pix.');
    }

    /** @return array{id: int, nome: string}|null */
    private function empresaPropria(Associacao $a): ?array
    {
        $id = (int) ($a->getAttribute('empresa_id') ?? 0);
        if ($id <= 0) {
            return null;
        }

        return ['id' => $id, 'nome' => (string) (DB::table('business')->where('id', $id)->value('name') ?? '')];
    }

    /**
     * Prazos do MROSC (Lei 13.019/2014, art. 33, V, a): no mínimo 1 ano de CNPJ com os Municípios,
     * 2 anos com o Distrito Federal e 3 anos com os Estados e a União (US-ASSOC-032 corrigiu o Estado,
     * que estava com 2).
     *
     * @return list<array{ente: string, anos: int, a_partir_de: string|null, pode: bool}>
     */
    public static function mrosc(?CarbonImmutable $fundada, ?CarbonImmutable $hoje = null): array
    {
        $hoje = ($hoje ?? CarbonImmutable::today())->startOfDay();
        $saida = [];
        foreach (['Município' => 1, 'Distrito Federal' => 2, 'Estado' => 3, 'União' => 3] as $ente => $anos) {
            $data = $fundada?->startOfDay()->addYears($anos);
            $saida[] = [
                'ente' => $ente,
                'anos' => $anos,
                'a_partir_de' => $data?->toDateString(),
                'pode' => $data !== null && $data->lte($hoje),
            ];
        }

        return $saida;
    }

    /** @return list<array<string, mixed>> */
    private function projetos(int $biz, Associacao $a): array
    {
        $cnpj = preg_replace('/\D/', '', (string) $a->cnpj);

        // Dono é a Captação: lido pelo contrato do núcleo, sem tocar `captacao_projetos` (D5 · ADR 0485).
        return app(ProjetosDaCaptacao::class)->projetos($biz)
            ->filter(fn ($p) => ($cnpj !== '' && preg_replace('/\D/', '', (string) $p->proponente_cnpj) === $cnpj)
                || mb_strtolower(trim((string) $p->proponente_nome)) === mb_strtolower(trim((string) $a->nome))
                || ($a->sigla && mb_strtolower(trim((string) $p->proponente_nome)) === mb_strtolower(trim((string) $a->sigla))))
            ->map(fn ($p) => [
                'id' => (int) $p->id,
                'titulo' => (string) $p->titulo,
                'situacao' => (string) $p->situacao,
                'valor' => $p->valor_aprovado !== null ? (float) $p->valor_aprovado : ($p->valor_solicitado !== null ? (float) $p->valor_solicitado : null),
            ])->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function emendas(int $biz, Associacao $a): array
    {
        $cnpj = preg_replace('/\D/', '', (string) $a->cnpj);

        // Dono é a Captação: lido pelo contrato do núcleo, sem tocar `captacao_emendas` (D5 · ADR 0485).
        return app(ProjetosDaCaptacao::class)->emendas($biz)
            ->filter(fn ($e) => ($cnpj !== '' && preg_replace('/\D/', '', (string) $e->beneficiaria_cnpj) === $cnpj)
                || mb_strtolower(trim((string) $e->beneficiaria_nome)) === mb_strtolower(trim((string) $a->nome)))
            ->map(fn ($e) => [
                'id' => (int) $e->id,
                'titulo' => trim($e->numero.'/'.$e->ano.' · '.$e->deputado_nome),
                'situacao' => (string) $e->situacao,
                'valor' => (float) $e->valor_indicado,
            ])->values()->all();
    }

    /** @return array<string, mixed> */
    private function interno(int $biz, Associacao $a): array
    {
        $mapa = null;
        $cnpj = preg_replace('/\D/', '', (string) $a->cnpj);
        if ($cnpj !== '' && Schema::hasTable('assoc_mapa')) {
            $linha = DB::table('assoc_mapa')->where('business_id', $biz)->whereNotNull('cnpj')->get(['cnpj', 'interno', 'publico'])
                ->first(fn ($m) => preg_replace('/\D/', '', (string) $m->cnpj) === $cnpj);
            if ($linha !== null) {
                $mapa = (array) json_decode((string) ($linha->interno ?? '{}'), true);
                $pub = (array) json_decode((string) ($linha->publico ?? '{}'), true);
                foreach (['insta', 'fb', 'fonte'] as $k) {
                    if (! empty($pub[$k]) && ! isset($mapa[$k])) {
                        $mapa[$k] = $pub[$k];
                    }
                }
            }
        }

        return [
            'notas' => (string) (DB::table('assoc_associacoes')->where('id', $a->id)->value('notas_internas') ?? ''),
            'mapa' => $mapa,
        ];
    }

    private function alcancada(Request $request, int $id): Associacao
    {
        /** @var Associacao $a */
        $a = $this->acesso->restringir(Associacao::query(), $request->user(), 'id')
            ->where('business_id', $this->empresa($request))
            ->findOrFail($id);

        return $a;
    }

    private function empresa(Request $request): int
    {
        return (int) $request->session()->get('user.business_id');
    }

    private function podeEditar(Request $request): bool
    {
        return (bool) $request->user()?->can('superadmin');
    }

    private function exigirAdmin(Request $request): void
    {
        abort_unless($this->podeEditar($request), 403);
    }
}

<?php

namespace Modules\Juridico\Http\Controllers;

use App\Contact;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\Prazo;
use Modules\Juridico\Entities\Prova;
use Modules\Juridico\Entities\ProvaQuesito;
use Modules\Juridico\Services\AcoesDoCaso;
use Modules\Juridico\Services\DossieDoCaso;
use Modules\Juridico\Services\JuridicoAcesso;
use Modules\Juridico\Services\PainelDoCaso;
use Modules\Juridico\Services\RegistroDeAcesso;

/**
 * Modo escritório do Juridico (AdvPerícia · US-JURIDICO-013/014 · ADR 0468).
 *
 *  - index: caixa de casos do escritório (PT-01), só `origem = escritorio` da empresa da sessão, com o próximo prazo;
 *  - store: abre o caso para um cliente (contact) da própria empresa; o responsável é o advogado da sessão;
 *  - show:  o caso (PT-03) com as abas do lote J2. Cada onda preenche a sua aba; sem dado, a aba diz o que falta;
 *  - ligar: grava a ligação prova → quesito na matriz (só inclusão: mudar a força grava outra linha).
 *
 * O caso da associação (J1) nunca aparece aqui, e o do escritório nunca aparece na caixa do J1.
 */
class EscritorioController extends Controller
{
    /** Abas do caso; cada uma é preenchida por uma onda do lote J2 (LOTE-J2.md). */
    public const ABAS = [
        'visao' => 'Visão geral',
        'provas' => 'Provas',
        'matriz' => 'Matriz',
        'lacunas' => 'Lacunas',
        'tempo' => 'Linha do tempo',
        'dossie' => 'Dossiê',
    ];

    public function __construct(
        private readonly JuridicoAcesso $acesso,
        private readonly PainelDoCaso $painel,
        private readonly AcoesDoCaso $acoes,
        private readonly DossieDoCaso $dossie,
        private readonly RegistroDeAcesso $registro,
    ) {}

    public function index(Request $request): Response
    {
        $biz = (int) $request->session()->get('user.business_id');
        // Página e busca no servidor: a lista não carrega a carteira inteira.
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 80);
        $like = '%'.addcslashes($q, '%_\\').'%';
        $num = (string) preg_replace('/\D/', '', $q);
        $pagina = $this->acesso->casosDoEscritorio()->when($q !== '', fn ($s) => $s->where(fn ($w) => $w->whereIn('jr_casos.contact_id', Contact::query()->where('business_id', $biz)->where('name', 'like', $like)->select('id'))
            ->orWhere('jr_casos.titulo', 'like', $like)->when(strlen($num) >= 7, fn ($x) => $x->orWhereIn('jr_casos.id', \Illuminate\Support\Facades\DB::table('jr_processos')->where('business_id', $biz)->where('numero', 'like', $num.'%')->select('caso_id')))))
            ->orderByDesc('jr_casos.id')->paginate(50, ['jr_casos.*'], 'pagina');
        $casos = collect($pagina->items());
        $nomes = $this->nomesDosClientes($biz, $casos->pluck('contact_id')->filter()->all());
        $prazos = Prazo::query()->whereIn('caso_id', $casos->pluck('id'))->whereNull('cumprido_em')->orderBy('vence_em')->get()->groupBy('caso_id');
        $alerta = now()->startOfDay()->addDays((int) config('juridico.dias_alerta', 5));

        return Inertia::render('Juridico/Escritorio', [
            'aviso' => (string) config('juridico.aviso_escritorio'),
            'beneficios' => collect((array) config('juridico.beneficios_alvo'))->map(fn ($rotulo, $chave) => ['valor' => $chave, 'rotulo' => $rotulo])->values(),
            'tem_perfil_oab' => $this->acesso->advogadoDo($request->user()) !== null,
            'q' => $q,
            'paginacao' => ['pagina' => $pagina->currentPage(), 'paginas' => $pagina->lastPage(), 'total' => $pagina->total()],
            'casos' => $casos->map(function (Caso $c) use ($nomes, $prazos, $alerta) {
                $proximo = $prazos->get($c->id)?->first();

                return [
                    'id' => $c->id,
                    'cliente' => $nomes[$c->contact_id] ?? '—',
                    'beneficio' => (string) (config('juridico.beneficios_alvo')[$c->beneficio_alvo] ?? $c->titulo ?? '—'),
                    'situacao' => (string) (config('juridico.situacoes_caso')[$c->situacao] ?? $c->situacao),
                    'aberto_em' => $c->created_at?->toDateString(),
                    'proximo_prazo' => $proximo?->vence_em->toDateString(),
                    'prazo_alerta' => $proximo !== null && $proximo->vence_em->lessThanOrEqualTo($alerta),
                ];
            })->values(),
            // Clientes só quando o formulário de novo caso abre (partial reload `only: ['clientes']`), pela busca `cliente`:
            // com muita gente no cadastro, qualquer uma é achada pelo nome.
            'clientes' => Inertia::optional(fn () => Contact::query()->where('business_id', $biz)->whereIn('type', ['customer', 'both'])
                ->when(trim((string) $request->query('cliente', '')) !== '', fn ($s) => $s->where('name', 'like', '%'.addcslashes(trim((string) $request->query('cliente')), '%_\\').'%'))
                ->orderBy('name')->limit(50)->get(['id', 'name'])->map(fn (Contact $c) => ['id' => (int) $c->id, 'nome' => (string) $c->name])->values()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $biz = (int) $request->session()->get('user.business_id');
        $dados = $request->validate([
            'contact_id' => ['required', 'integer', Rule::exists('contacts', 'id')->where('business_id', $biz)->whereIn('type', ['customer', 'both'])],
            'beneficio_alvo' => ['required', Rule::in(array_keys((array) config('juridico.beneficios_alvo')))],
            'ciente' => ['nullable', 'boolean'],
        ], [], ['contact_id' => 'cliente', 'beneficio_alvo' => 'benefício pretendido']);

        $advogado = $this->acesso->advogadoDo($request->user());
        if ($advogado === null) {
            return back()->withErrors(['contact_id' => 'Cadastre antes o seu registro na OAB, em Jurídico, na aba Casos.']);
        }

        $conflitos = [];
        if (app(\App\Services\Funcoes\FuncoesDaEmpresa::class)->ligada($biz, 'juridico', 'conflito')) {
            $cli = \Illuminate\Support\Facades\DB::table('contacts')->where('business_id', $biz)->where('id', (int) $dados['contact_id'])->first(['name', 'cpf_cnpj', 'tax_number']);
            $conflitos = app(\Modules\Juridico\Services\Escritorio\ProcessosDoCaso::class)->conflitos($biz, (string) $cli?->name, $cli?->cpf_cnpj ?: $cli?->tax_number);
            if ($conflitos !== [] && ! $request->boolean('ciente')) {
                return back()->withErrors(['ciente' => 'Possível conflito de interesse: '.\Modules\Juridico\Services\Escritorio\ProcessosDoCaso::emFrase($conflitos).'. Confira antes de abrir.']);
            }
        }

        $caso = Caso::create([
            'business_id' => $biz,
            'origem' => Caso::ORIGEM_ESCRITORIO,
            'advogado_id' => $advogado->id,
            'contact_id' => (int) $dados['contact_id'],
            'beneficio_alvo' => $dados['beneficio_alvo'],
            'tipo' => (string) config('juridico.tipo_por_beneficio')[$dados['beneficio_alvo']],
            'situacao' => 'novo',
        ]);

        $unidade = app(\Modules\Juridico\Services\Escritorio\EquipeDoEscritorio::class)->unidadeDoNovo($biz, $request->user());
        $unidade !== null && $caso->forceFill(['unidade_id' => $unidade])->save();

        $this->registro->doCaso($caso, $request->user(), 'caso_aberto', ['beneficio_alvo' => $caso->beneficio_alvo] + ($conflitos !== [] ? ['conflito_conferido' => true] : []));

        return redirect()->route('juridico.escritorio.casos.show', $caso->id);
    }

    public function show(Request $request, int $id): Response
    {
        $caso = $this->acesso->casoDoEscritorioOuFalha($id);
        $nomes = $this->nomesDosClientes((int) $request->session()->get('user.business_id'), [(int) $caso->contact_id]);
        $aba = array_key_exists((string) $request->query('aba'), self::ABAS) ? (string) $request->query('aba') : 'visao';
        $this->registro->doCaso($caso, $request->user(), 'caso_visto');

        // CNIS, procuração e contrato e prazos do J1, na Visão geral (mesma montagem do caso da associação).
        $acoes = $aba === 'visao'
            ? ['cnis' => $this->dossie->cnis($caso), ...$this->acoes->props($request, $caso, true)]
            : [];
        if ($aba === 'provas') {
            $this->registro->doCaso($caso, $request->user(), 'provas_vistas');
            $acoes['provas_do_caso'] = Prova::query()->where('caso_id', $caso->id)->orderByDesc('data_documento')->orderByDesc('id')->get()
                ->map(fn (Prova $p) => [
                    'id' => (int) $p->id,
                    'titulo' => $p->titulo,
                    'tipo' => (string) (config('juridico.tipos_prova')[$p->tipo] ?? $p->tipo),
                    'origem' => $p->origem,
                    'data' => $p->data_documento?->toDateString(),
                    'leitura' => $p->leitura,
                    'tem_arquivo' => $p->arquivo !== null,
                ])->values();
            $acoes['tipos_prova'] = collect((array) config('juridico.tipos_prova'))->map(fn ($r, $k) => ['valor' => $k, 'rotulo' => $r])->values();
            $acoes['ocr_ligado'] = app(\Modules\Juridico\Services\Provas\LeituraDaProva::class)->ligada();
        }
        if ($aba === 'tempo') {
            $acoes['linha_do_tempo'] = $this->painel->linhaDoTempo($caso);
        }
        // Matriz e lacunas usam a mesma montagem; as provas do caso alimentam o formulário de ligação.
        if (in_array($aba, ['matriz', 'lacunas'], true)) {
            $acoes['matriz'] = $this->painel->matriz($caso);
            $acoes['provas'] = Prova::query()->where('caso_id', $caso->id)->orderByDesc('data_documento')->orderByDesc('id')->get(['id', 'titulo', 'tipo', 'data_documento'])
                ->map(fn (Prova $p) => ['id' => (int) $p->id, 'titulo' => $p->titulo, 'tipo' => (string) (config('juridico.tipos_prova')[$p->tipo] ?? $p->tipo), 'data' => $p->data_documento?->toDateString()])
                ->values();
            $acoes['forcas'] = collect((array) config('juridico.forcas_prova'))->map(fn ($r, $k) => ['valor' => $k, 'rotulo' => $r])->values();
            $sugestoes = app(\Modules\Juridico\Services\Quesitos\SugestoesDaMatriz::class);
            $acoes['sugestoes'] = $sugestoes->pendentes($caso);
            $acoes['ia_sugestao'] = $sugestoes->ligada();
            $acoes['completude_por_beneficio'] = app(\Modules\Juridico\Services\Quesitos\CompletudePorBeneficio::class)->doCaso($caso);
            if ($aba === 'lacunas') {
                $acoes['lacunas_do_caso'] = app(\Modules\Juridico\Services\Lacunas\LacunasDoCaso::class)->calcular($caso, $nomes[$caso->contact_id] ?? 'cliente');
            }
        }

        return Inertia::render('Juridico/EscritorioCaso', [
            ...$acoes,
            'aviso' => (string) config('juridico.aviso_escritorio'),
            'caso' => [
                'id' => $caso->id,
                'cliente' => $nomes[$caso->contact_id] ?? '—',
                'beneficio' => (string) (config('juridico.beneficios_alvo')[$caso->beneficio_alvo] ?? '—'),
                'situacao' => (string) (config('juridico.situacoes_caso')[$caso->situacao] ?? $caso->situacao),
                // CNIS, quesitos e tempo de contribuição são do INSS: num caso cível só atrapalham.
                'previdenciario' => in_array((string) $caso->area, ['', 'previdenciario'], true),
                // US-JURIDICO-021: encerrar pede o resultado; exportar vale sempre (nada é apagado).
                'encerrado' => $caso->situacao === 'encerrado',
            ],
            'resultados' => collect((array) config('juridico.resultados_caso'))->map(fn ($rotulo, $valor) => ['value' => (string) $valor, 'label' => (string) $rotulo])->values(),
            // Painel da aba Visão geral: só conta o que existe (sem dado → null e a tela mostra a ação).
            'painel' => Inertia::defer(fn () => $this->painel->montar($caso)),
            'abas' => collect(self::ABAS)->map(fn ($rotulo, $chave) => ['chave' => $chave, 'rotulo' => $rotulo])->values(),
            'aba' => $aba,
        ]);
    }

    public function ligar(Request $request, int $id): RedirectResponse
    {
        $caso = $this->acesso->casoDoEscritorioOuFalha($id);
        $dados = $request->validate([
            'prova_id' => ['required', 'integer', Rule::in(Prova::query()->where('caso_id', $caso->id)->pluck('id')->all())],
            'quesito_id' => ['required', 'integer', Rule::in($this->painel->quesitosDoBeneficio($caso->beneficio_alvo)->pluck('id')->all())],
            'forca' => ['required', Rule::in(ProvaQuesito::FORCAS)],
        ], [], ['prova_id' => 'prova', 'quesito_id' => 'quesito', 'forca' => 'força']);

        ProvaQuesito::query()->create([
            'business_id' => $caso->business_id,
            'prova_id' => (int) $dados['prova_id'],
            'quesito_id' => (int) $dados['quesito_id'],
            'forca' => $dados['forca'],
            'registrado_por' => (int) $request->user()->getAuthIdentifier(),
        ]);
        $this->registro->doCaso($caso, $request->user(), 'matriz_ligada', ['prova_id' => (int) $dados['prova_id'], 'quesito_id' => (int) $dados['quesito_id'], 'forca' => $dados['forca']]);

        return back()->with('status', ['success' => true, 'msg' => 'Ligação registrada na matriz.']);
    }

    /**
     * Nome do cliente pelo Model do dono (contacts é núcleo), sempre filtrado pela empresa da sessão.
     *
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    private function nomesDosClientes(int $businessId, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return Contact::query()->where('business_id', $businessId)->whereIn('id', $ids)->pluck('name', 'id')->map('strval')->all();
    }
}

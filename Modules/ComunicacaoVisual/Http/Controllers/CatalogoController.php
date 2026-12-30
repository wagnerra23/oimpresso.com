<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\ComunicacaoVisual\Entities\Acabamento;
use Modules\ComunicacaoVisual\Entities\Material;
use Modules\ComunicacaoVisual\Http\Controllers\Concerns\ExigeRecurso;
use Modules\ComunicacaoVisual\Services\CatalogoInicial;
use Modules\ComunicacaoVisual\Services\CatalogoPronto;
use Modules\ComunicacaoVisual\Services\MaterialComEstoque;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;

/**
 * US-COMVIS-002 — catálogo de materiais e acabamentos da empresa (auditoria de uso 2026-12-06, lacuna B2).
 *
 *   GET  /comunicacao-visual/materiais                           → tela ComunicacaoVisual/Materiais
 *   POST /comunicacao-visual/api/materiais                       → 201 { material }
 *   PUT  /comunicacao-visual/api/materiais/{id}                  → { material }
 *   POST /comunicacao-visual/api/acabamentos                     → 201 { acabamento }
 *   PUT  /comunicacao-visual/api/acabamentos/{id}                → { acabamento }
 *   POST /comunicacao-visual/api/materiais/{id}/controlar-estoque → { product_id } (UC-CVMAT-07, exige `product.update`)
 *   POST /comunicacao-visual/api/materiais/catalogo-pronto       → { materiais, acabamentos, produtos, sem_produto, motivo }
 *
 * Quem cuida do catálogo: `comvis.material.manage` ou superadmin. Nada se apaga: material ou
 * acabamento que saiu de uso é desativado (`ativo: false`) e some do seletor da calculadora; os
 * orçamentos antigos guardam o preço do dia em que foram feitos.
 *
 * US-SELL-087: o material pode apontar para o produto da venda; aí a Venda V3 cobra por este cadastro.
 *
 * Esta tela grava o PREÇO DE CATÁLOGO que a empresa digita. Ela não calcula orçamento: a conta
 * por m² continua no OrcamentoCalculator, intocada.
 *
 * Tier 0 (ADR 0093): `business_id` da sessão, explícito em toda consulta; item de outra empresa é 404.
 */
class CatalogoController extends Controller
{
    use ExigeRecurso;

    public const UNIDADES = ['m2', 'unidade', 'metro_linear'];

    public const TIPOS_ACABAMENTO = ['m_linear', 'unitario', 'm2', 'fixo'];

    public function __construct(private readonly CatalogoInicial $catalogoInicial, private readonly CatalogoPronto $catalogoPronto, private readonly MaterialComEstoque $estoque) {}

    public function index(): Response
    {
        $biz = $this->empresa();
        $this->catalogoInicial->garantirAoAbrir($biz);
        app(RecursosDaGrafica::class)->ligarPorPadraoAoAbrir($biz); // UC-CVMUD-22

        return Inertia::render('ComunicacaoVisual/Materiais', [
            'bizName' => session('business.name', 'oimpresso'),
            'materiais' => Inertia::defer(function () use ($biz) {
                $lista = Material::query()->where('comvis_materiais.business_id', $biz)
                    ->orderByDesc('ativo')->orderBy('categoria')->orderBy('nome')->get();
                $ids = $lista->pluck('product_id')->filter()->map(fn ($id) => (int) $id)->values()->all();
                $produtos = $this->nomesDosProdutos($biz, $ids);
                $saldos = $this->estoque->saldos($biz, $ids);

                return $lista->map(fn (Material $m) => $this->formatoMaterial($m, $produtos) + ['estoque_m2' => $m->product_id === null ? null : ($saldos[(int) $m->product_id] ?? null)])->values();
            }),
            'acabamentos' => Inertia::defer(fn () => Acabamento::query()
                ->where('cv_acabamentos.business_id', $biz)
                ->orderByDesc('ativo')->orderBy('nome')
                ->get()->map(fn (Acabamento $a) => $this->formatoAcabamento($a))->values()),
            'podeEstoque' => ['controlar' => $this->pode(['product.update']), 'lancar' => $this->pode(['product.opening_stock'])],
            'regrasDePreco' => RegraDePrecoController::paraTela($biz, false),
            'funcoes' => app(RecursosDaGrafica::class)->paraTela($biz),
            'sugestao' => Inertia::defer(fn () => $this->catalogoPronto->sugestao($biz) + ['podeCriarProduto' => $this->podeCriarProduto()]),
        ]);
    }

    public function materialStore(Request $request): JsonResponse
    {
        $biz = $this->empresa();
        $dados = $this->validarMaterial($request, $biz, null);
        $material = Material::create($dados + ['business_id' => $biz, 'ativo' => true]);

        return response()->json(['material' => $this->formatoMaterial($material->refresh())], 201);
    }

    public function materialUpdate(Request $request, int $id): JsonResponse
    {
        $biz = $this->empresa();
        $material = Material::query()->where('comvis_materiais.business_id', $biz)->find($id)
            ?? abort(404, 'Material não encontrado.');
        $material->update($this->validarMaterial($request, $biz, (int) $material->id));

        return response()->json(['material' => $this->formatoMaterial($material->refresh())]);
    }

    public function acabamentoStore(Request $request): JsonResponse
    {
        $biz = $this->empresa();
        $dados = $this->validarAcabamento($request, $biz, null);
        $acabamento = Acabamento::create($dados + ['business_id' => $biz, 'ativo' => true]);

        return response()->json(['acabamento' => $this->formatoAcabamento($acabamento->refresh())], 201);
    }

    public function acabamentoUpdate(Request $request, int $id): JsonResponse
    {
        $biz = $this->empresa();
        $acabamento = Acabamento::query()->where('cv_acabamentos.business_id', $biz)->find($id)
            ?? abort(404, 'Acabamento não encontrado.');
        $acabamento->update($this->validarAcabamento($request, $biz, (int) $acabamento->id));

        return response()->json(['acabamento' => $this->formatoAcabamento($acabamento->refresh())]);
    }

    /** UC-CVMAT-07: liga o controle de estoque do produto do material. É alçada do cadastro de produtos também. */
    public function controlarEstoque(int $id): JsonResponse
    {
        $biz = $this->empresa();
        $this->exigirPermissao(['product.update']);

        return $this->tentar(fn () => ['product_id' => $this->estoque->ligar($biz, $id)]);
    }

    /** Catálogo pronto (UC-CVCAT-02/04): cria o que a pessoa confirmou, só na empresa da sessão. */
    public function catalogoPronto(Request $request): JsonResponse
    {
        $biz = $this->empresa();
        $item = fn (string $lista, int $max) => [
            $lista => ['present', 'array', 'max:500'],
            "{$lista}.*.nome" => ['required', 'string', 'max:150'],
            "{$lista}.*.preco" => ['required', 'numeric', 'gt:0', "max:{$max}"],
        ];
        $dados = validator($request->all(), $item('materiais', 9999999) + $item('acabamentos', 999999), [
            'materiais.*.preco.*' => 'Informe um preço maior que zero para cada material marcado.',
            'acabamentos.*.preco.*' => 'Informe um preço maior que zero para cada acabamento marcado.',
        ])->validate();

        return response()->json($this->catalogoPronto->aplicar(
            $biz, (int) auth()->id(), $dados['materiais'], $dados['acabamentos'], $this->podeCriarProduto(),
        ));
    }

    /** Criar produto é a alçada do cadastro de produtos, não a do catálogo da gráfica. */
    private function podeCriarProduto(): bool
    {
        return auth()->user()->can('superadmin') || auth()->user()->can('product.create');
    }

    /** @return array<string, mixed> */
    private function validarMaterial(Request $request, int $biz, ?int $ignorar): array
    {
        $novo = $ignorar === null;
        $entrada = $this->aparar($request->all(), ['nome', 'categoria']);
        $req = $novo ? 'required' : 'sometimes';

        $dados = validator($entrada, [
            'nome' => [$req, 'string', 'max:150'],
            'categoria' => [$req, 'string', 'max:50'],
            'unidade' => ['sometimes', Rule::in(self::UNIDADES)],
            'preco_venda_m2' => [$req, 'numeric', 'min:0', 'max:9999999'],
            'preco_custo_m2' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:9999999'],
            'minimo_m2' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:9999'],
            'perda_pct' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'],
            'largura_bobina_m' => ['sometimes', 'nullable', 'numeric', 'gt:0', 'max:999'],
            'preco_solda_m' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:9999999'],
            // US-COMVIS-032 e 034: só têm efeito com a função ligada na empresa.
            'chapa_largura_m' => ['sometimes', 'nullable', 'numeric', 'gt:0', 'max:999', 'required_with:chapa_altura_m'],
            'chapa_altura_m' => ['sometimes', 'nullable', 'numeric', 'gt:0', 'max:999', 'required_with:chapa_largura_m'],
            'preco_aplicacao_m2' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:9999999'],
            'garantia_meses' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:240'],
            'secagem_horas' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:720'],
            'product_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'ativo' => [$novo ? 'prohibited' : 'sometimes', 'boolean'],
            'observacoes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ], [
            'nome.required' => 'Dê um nome ao material.',
            'categoria.required' => 'Diga a categoria (lona, vinil, ACM…).',
            'preco_venda_m2.required' => 'Informe o preço de venda.',
            'preco_venda_m2.min' => 'O preço de venda não pode ser negativo.',
            'perda_pct.max' => 'A perda vai de 0 a 100%.',
            'largura_bobina_m.gt' => 'A largura da bobina tem de ser maior que zero.',
        ])->validate();

        $this->naoRepetido(Material::query()->where('comvis_materiais.business_id', $biz), $dados, $ignorar,
            'Já existe um material com esse nome.');

        $this->conferirProduto($dados, $biz, $ignorar);

        // Custo zerado quando vier vazio: a coluna é NOT NULL default 0.
        if (array_key_exists('preco_custo_m2', $dados) && $dados['preco_custo_m2'] === null) {
            $dados['preco_custo_m2'] = 0;
        }

        return $dados;
    }

    /** @return array<string, mixed> */
    private function validarAcabamento(Request $request, int $biz, ?int $ignorar): array
    {
        $novo = $ignorar === null;
        $entrada = $this->aparar($request->all(), ['nome']);
        $req = $novo ? 'required' : 'sometimes';

        $dados = validator($entrada, [
            'nome' => [$req, 'string', 'max:150'],
            'tipo' => [$req, Rule::in(self::TIPOS_ACABAMENTO)],
            'preco' => [$req, 'numeric', 'min:0', 'max:999999'],
            'ativo' => [$novo ? 'prohibited' : 'sometimes', 'boolean'],
            'observacoes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ], [
            'nome.required' => 'Dê um nome ao acabamento.',
            'tipo.required' => 'Diga como o acabamento é cobrado.',
            'tipo.in' => 'Cobrança do acabamento: por metro linear, por unidade, por m² ou valor fixo.',
            'preco.required' => 'Informe o preço do acabamento.',
            'preco.min' => 'O preço não pode ser negativo.',
        ])->validate();

        $this->naoRepetido(Acabamento::query()->where('cv_acabamentos.business_id', $biz), $dados, $ignorar,
            'Já existe um acabamento com esse nome.');

        return $dados;
    }

    /**
     * Produto que a venda usa (US-SELL-087 · UC-CVMAT-06): desta empresa, cadastrado em m², e em um
     * material só. O material também tem de ser cobrado por m², senão a conta da venda não existe.
     *
     * @param  array<string, mixed>  $dados
     */
    private function conferirProduto(array $dados, int $biz, ?int $ignorar): void
    {
        $antes = $ignorar === null ? null : Material::query()->where('comvis_materiais.business_id', $biz)->find($ignorar);
        $produtoId = array_key_exists('product_id', $dados) ? $dados['product_id'] : $antes?->product_id;
        // Desativar não exige nada: a venda já não usa material desativado.
        if (empty($produtoId) || ($dados['ativo'] ?? $antes?->ativo ?? true) === false) {
            return;
        }
        if (($dados['unidade'] ?? $antes?->unidade ?? 'm2') !== 'm2') {
            throw ValidationException::withMessages(['product_id' => 'Só material cobrado por m² liga a um produto da venda.']);
        }
        $produto = DB::table('products as p')->leftJoin('units as u', 'u.id', '=', 'p.unit_id')
            ->where('p.business_id', $biz)->where('p.id', (int) $produtoId)->first(['p.id', 'u.short_name']);
        if ($produto === null) {
            throw ValidationException::withMessages(['product_id' => 'Produto não encontrado.']);
        }
        if (! in_array(mb_strtolower(trim((string) $produto->short_name)), ['m2', 'm²'], true)) {
            throw ValidationException::withMessages(['product_id' => 'A unidade desse produto não é m². Troque a unidade no cadastro do produto.']);
        }
        $outro = Material::query()->where('comvis_materiais.business_id', $biz)->where('product_id', (int) $produtoId)->where('ativo', true)
            ->when($ignorar !== null, fn ($q) => $q->where('id', '!=', $ignorar))->value('nome');
        if ($outro !== null) {
            throw ValidationException::withMessages(['product_id' => "Esse produto já está ligado ao material {$outro}."]);
        }
    }

    /**
     * @param  array<int, mixed>  $ids
     * @return array<int, string>
     */
    private function nomesDosProdutos(int $biz, array $ids): array
    {
        return $ids === [] ? [] : DB::table('products')->where('business_id', $biz)->whereIn('id', $ids)->pluck('name', 'id')->all();
    }

    /** Nome repetido na empresa (sem diferença de maiúscula) é recusado, contando os desativados. */
    private function naoRepetido($query, array $dados, ?int $ignorar, string $mensagem): void
    {
        if (! isset($dados['nome'])) {
            return;
        }
        $repetido = $query->whereRaw('LOWER(nome) = ?', [mb_strtolower($dados['nome'])])
            ->when($ignorar !== null, fn ($q) => $q->where('id', '!=', $ignorar))
            ->exists();
        if ($repetido) {
            throw ValidationException::withMessages(['nome' => $mensagem]);
        }
    }

    /** @param list<string> $campos */
    private function aparar(array $entrada, array $campos): array
    {
        foreach ($campos as $c) {
            if (isset($entrada[$c]) && is_string($entrada[$c])) {
                $entrada[$c] = trim($entrada[$c]);
            }
        }

        return $entrada;
    }

    /** @return array<string, mixed> */
    private function formatoMaterial(Material $m, ?array $produtos = null): array
    {
        $num = fn ($v) => $v === null ? null : (float) $v;
        $produtoId = $m->product_id === null ? null : (int) $m->product_id;
        $produtos ??= $this->nomesDosProdutos((int) $m->business_id, $produtoId === null ? [] : [$produtoId]);

        return [
            'id' => (int) $m->id,
            'nome' => (string) $m->nome,
            'categoria' => (string) $m->categoria,
            'unidade' => (string) $m->unidade,
            'preco_venda_m2' => (float) $m->preco_venda_m2,
            'preco_custo_m2' => (float) $m->preco_custo_m2,
            'minimo_m2' => $num($m->minimo_m2),
            'perda_pct' => $num($m->perda_pct),
            'largura_bobina_m' => $num($m->largura_bobina_m),
            'preco_solda_m' => $num($m->preco_solda_m),
            'chapa_largura_m' => $num($m->chapa_largura_m),
            'chapa_altura_m' => $num($m->chapa_altura_m),
            'preco_aplicacao_m2' => $num($m->preco_aplicacao_m2),
            'garantia_meses' => $m->garantia_meses === null ? null : (int) $m->garantia_meses,
            'secagem_horas' => $m->secagem_horas === null ? null : (int) $m->secagem_horas,
            'product_id' => $produtoId,
            'produto' => $produtoId === null ? null : ($produtos[$produtoId] ?? null),
            'ativo' => (bool) $m->ativo,
            'observacoes' => $m->observacoes,
        ];
    }

    /** @return array<string, mixed> */
    private function formatoAcabamento(Acabamento $a): array
    {
        return [
            'id' => (int) $a->id,
            'nome' => (string) $a->nome,
            'tipo' => (string) $a->tipo,
            'preco' => (float) $a->preco,
            'ativo' => (bool) $a->ativo,
            'observacoes' => $a->observacoes,
        ];
    }

    private function empresa(): int
    {
        $user = auth()->user();
        if (! $user->can('superadmin') && ! $user->can('comvis.material.manage')) {
            abort(403, 'Sem permissão no catálogo da Comunicação Visual (comvis.material.manage).');
        }

        return (int) (session('user.business_id') ?? session('business.id'));
    }
}

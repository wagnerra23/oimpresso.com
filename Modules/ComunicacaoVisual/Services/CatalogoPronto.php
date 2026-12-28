<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use App\Utils\ModuleUtil;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Database\Seeders\MaterialSeeder;
use Modules\ComunicacaoVisual\Entities\Acabamento;
use Modules\ComunicacaoVisual\Entities\Material;
use Modules\NfeBrasil\Services\Tributacao\NaturezaFiscalService;

/**
 * Catálogo pronto de gráfica (UC-CVCAT-02 · UC-CVCAT-04): a empresa confere os preços sugeridos numa tela só
 * e sai com materiais, acabamentos e os produtos em m² já ligados, prontos para orçar na Venda V3.
 *
 * `sugestao()` é o que FALTA na empresa, e só ela decide o que `aplicar()` pode criar:
 *   - material do catálogo que a empresa não tem (o nome é único por empresa);
 *   - material ativo em m² que já existe e ainda não tem produto. Entra com o preço DELE. Mínimo, perda,
 *     bobina e emenda só são sugeridos quando o campo está vazio e o material é do catálogo;
 *   - acabamento do catálogo que a empresa não tem.
 * Repetir não duplica: o que já foi feito sai da sugestão. Material desativado ou já ligado não é tocado.
 *
 * Os números daqui são ponto de partida, não tabela de mercado: a tela mostra todos antes de gravar e o
 * preço gravado é o que a pessoa confirmou. Nenhuma conta de orçamento mora aqui (OrcamentoCalculator).
 *
 * Tier 0 (ADR 0093): `business_id` explícito em toda consulta; nome de outra empresa não existe na sugestão.
 */
final class CatalogoPronto
{
    /** Além dos 5 do MaterialSeeder: [nome, categoria, custo, venda]. */
    private const MAIS_MATERIAIS = [
        ['Lona Mesh Perfurada', 'lona', 20, 55],
        ['Vinil Adesivo Transparente', 'vinil_adesivo', 27, 65],
        ['Vinil Adesivo Perfurado', 'vinil_adesivo', 30, 75],
        ['PS 2mm Branco', 'chapa', 45, 110],
        ['PVC Expandido 3mm', 'chapa', 55, 130],
    ];

    /** Por categoria: [mínimo m², perda %, largura da bobina m, emenda por metro]. */
    private const REGRAS = [
        'lona' => [0.5, 5, 3.2, 8],
        'vinil_adesivo' => [0.5, 5, null, null],
        'plotter_vinil' => [0.5, 10, null, null],
        'acm' => [0.25, 10, null, null],
        'chapa' => [0.25, 10, null, null],
    ];

    /** [nome, cobrança, preço]. */
    private const ACABAMENTOS = [
        ['Ilhós', 'unitario', 1.5],
        ['Bainha', 'm_linear', 4],
        ['Reforço com corda', 'm_linear', 5],
        ['Bastão e cordão', 'fixo', 15],
        ['Laminação', 'm2', 20],
        ['Recorte eletrônico', 'm2', 15],
        ['Máscara de transferência', 'm2', 12],
        ['Refile', 'm_linear', 2],
    ];

    public function __construct(private readonly ProdutoSemEstoque $novo, private readonly ModuleUtil $modulos) {}

    /**
     * @return array{temProdutoLigado: bool, materiais: list<array<string, mixed>>, acabamentos: list<array<string, mixed>>}
     */
    public function sugestao(int $businessId): array
    {
        $daEmpresa = Material::query()->where('comvis_materiais.business_id', $businessId)->orderBy('id')->get()
            ->keyBy(fn (Material $m) => $this->chave((string) $m->nome));

        $linhas = [];
        foreach ($this->catalogo() as $chave => $padrao) {
            if (! $daEmpresa->has($chave)) {
                $linhas[] = ['id' => null] + $padrao;
            }
        }
        foreach ($daEmpresa as $chave => $m) {
            if (! $m->ativo || $m->product_id !== null || ($m->unidade ?? 'm2') !== 'm2') {
                continue;
            }
            $padrao = $this->catalogo()[$chave] ?? null;
            $regra = fn (string $campo) => $m->{$campo} !== null ? (float) $m->{$campo} : ($padrao[$campo] ?? null);
            $linhas[] = [
                'id' => (int) $m->id, 'nome' => (string) $m->nome, 'categoria' => (string) $m->categoria,
                'preco_custo_m2' => (float) $m->preco_custo_m2, 'preco' => (float) $m->preco_venda_m2,
                'minimo_m2' => $regra('minimo_m2'), 'perda_pct' => $regra('perda_pct'),
                'largura_bobina_m' => $regra('largura_bobina_m'), 'preco_solda_m' => $regra('preco_solda_m'),
            ];
        }
        usort($linhas, fn (array $a, array $b) => [$a['categoria'], $a['nome']] <=> [$b['categoria'], $b['nome']]);

        $acabamentos = Acabamento::query()->where('cv_acabamentos.business_id', $businessId)->pluck('nome')
            ->map(fn ($n) => $this->chave((string) $n))->all();

        return [
            'temProdutoLigado' => $daEmpresa->contains(fn (Material $m) => $m->product_id !== null),
            'materiais' => $linhas,
            'acabamentos' => array_values(array_map(
                fn (array $a) => ['nome' => $a[0], 'tipo' => $a[1], 'preco' => (float) $a[2]],
                array_filter(self::ACABAMENTOS, fn (array $a) => ! in_array($this->chave($a[0]), $acabamentos, true)),
            )),
        ];
    }

    /**
     * Grava o que a pessoa confirmou. Nome fora da sugestão é ignorado.
     *
     * @param  array<int, array{nome: string, preco: float|int}>  $materiais
     * @param  array<int, array{nome: string, preco: float|int}>  $acabamentos
     * @return array{materiais: int, acabamentos: int, produtos: int, sem_produto: list<string>, motivo: string|null}
     */
    public function aplicar(int $businessId, int $autor, array $materiais, array $acabamentos, bool $podeCriarProduto): array
    {
        return DB::transaction(function () use ($businessId, $autor, $materiais, $acabamentos, $podeCriarProduto) {
            // Trava a empresa: dois cliques ao mesmo tempo não criam em dobro.
            DB::table('business')->where('id', $businessId)->lockForUpdate()->value('id');
            $sugestao = $this->sugestao($businessId);
            $r = ['materiais' => 0, 'acabamentos' => 0, 'produtos' => 0, 'sem_produto' => [], 'motivo' => null];

            $precos = $this->precos($materiais);
            foreach ($sugestao['materiais'] as $linha) {
                $preco = $precos[$this->chave($linha['nome'])] ?? null;
                if ($preco === null) {
                    continue;
                }
                $material = $this->gravarMaterial($businessId, $linha, $preco);
                $r['materiais'] += $linha['id'] === null ? 1 : 0;

                [$produtoId, $motivo] = $podeCriarProduto
                    ? $this->produto($businessId, $autor, $linha['nome'], $preco, (float) $linha['preco_custo_m2'])
                    : [null, 'Seu acesso não cria produto: peça a quem cuida do cadastro para ligar os materiais.'];
                if ($produtoId === null) {
                    $r['sem_produto'][] = $linha['nome'];
                    $r['motivo'] ??= $motivo;
                    continue;
                }
                $material->update(['product_id' => $produtoId]);
                $r['produtos']++;
            }

            $precos = $this->precos($acabamentos);
            foreach ($sugestao['acabamentos'] as $linha) {
                $preco = $precos[$this->chave($linha['nome'])] ?? null;
                if ($preco !== null) {
                    Acabamento::create(['business_id' => $businessId, 'nome' => $linha['nome'], 'tipo' => $linha['tipo'], 'preco' => $preco, 'ativo' => true]);
                    $r['acabamentos']++;
                }
            }

            return $r;
        });
    }

    /** @param array<string, mixed> $linha */
    private function gravarMaterial(int $businessId, array $linha, float $preco): Material
    {
        $dados = array_intersect_key($linha, array_flip(['minimo_m2', 'perda_pct', 'largura_bobina_m', 'preco_solda_m'])) + ['preco_venda_m2' => $preco];
        if ($linha['id'] !== null) {
            $material = Material::query()->where('comvis_materiais.business_id', $businessId)->findOrFail($linha['id']);
            $material->update($dados);

            return $material;
        }

        return Material::create($dados + [
            'business_id' => $businessId, 'nome' => $linha['nome'], 'categoria' => $linha['categoria'], 'unidade' => 'm2',
            'preco_custo_m2' => $linha['preco_custo_m2'], 'ativo' => true,
        ]);
    }

    /**
     * O produto da venda: o que já existe com esse nome em m² e livre, ou um novo, com o custo do material. O que já existe
     * não tem preço nem custo mexido.
     *
     * @return array{0: int|null, 1: string|null} [id, por que não deu]
     */
    private function produto(int $businessId, int $autor, string $nome, float $preco, float $custo): array
    {
        $existentes = DB::table('products as p')->leftJoin('units as u', 'u.id', '=', 'p.unit_id')
            ->where('p.business_id', $businessId)->whereRaw('LOWER(p.name) = ?', [$this->chave($nome)])
            ->orderBy('p.id')->get(['p.id', 'p.is_inactive', 'p.not_for_selling', 'u.short_name']);
        foreach ($existentes as $p) {
            if ($this->emM2((string) $p->short_name) && ! $p->is_inactive && ! $p->not_for_selling
                && ! Material::query()->where('comvis_materiais.business_id', $businessId)->where('product_id', $p->id)->where('ativo', true)->exists()) {
                return [(int) $p->id, null];
            }
        }
        if ($existentes->isNotEmpty()) {
            return [null, 'Já existe produto com esse nome, mas em outra unidade, fora de venda ou ligado a outro material. Escolha o produto em Editar.'];
        }
        if (! $this->modulos->isQuotaAvailable('products', $businessId)) {
            return [null, 'O pacote da empresa chegou ao limite de produtos.'];
        }
        $produto = $this->novo->criar($businessId, $autor, $nome, null, $this->unidadeM2($businessId, $autor), $preco, 'exclusive', $custo);
        // Mercadoria ou serviço é decisão do contador (D-NATUREZA): entra na fila dele, como no faturamento da OS.
        if (NaturezaFiscalService::disponivel()) {
            app(NaturezaFiscalService::class)->marcarPendente($businessId, (int) $produto->id);
        }

        return [(int) $produto->id, null];
    }

    /** A unidade m² da empresa, com casas decimais; cria se faltar. */
    private function unidadeM2(int $businessId, int $autor): int
    {
        $unidade = DB::table('units')->where('business_id', $businessId)->whereNull('deleted_at')
            ->whereIn(DB::raw('LOWER(TRIM(short_name))'), ['m2', 'm²'])->orderByDesc('allow_decimal')->orderBy('id')->first(['id', 'allow_decimal']);
        if ($unidade === null) {
            return (int) DB::table('units')->insertGetId([
                'business_id' => $businessId, 'actual_name' => 'Metro quadrado', 'short_name' => 'm²', 'allow_decimal' => 1,
                'created_by' => $autor, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        if ((int) $unidade->allow_decimal !== 1) {
            DB::table('units')->where('business_id', $businessId)->where('id', $unidade->id)->update(['allow_decimal' => 1, 'updated_at' => now()]);
        }

        return (int) $unidade->id;
    }

    /** @return array<string, array<string, mixed>> */
    private function catalogo(): array
    {
        $itens = array_map(fn (array $m) => [$m['nome'], $m['categoria'], $m['preco_custo_m2'], $m['preco_venda_m2']], MaterialSeeder::MATERIAIS_DEFAULT);
        $catalogo = [];
        foreach (array_merge($itens, self::MAIS_MATERIAIS) as [$nome, $categoria, $custo, $venda]) {
            [$minimo, $perda, $bobina, $emenda] = array_map(fn ($v) => $v === null ? null : (float) $v, self::REGRAS[$categoria]);
            $catalogo[$this->chave($nome)] = [
                'nome' => $nome, 'categoria' => $categoria, 'preco_custo_m2' => (float) $custo, 'preco' => (float) $venda,
                'minimo_m2' => $minimo, 'perda_pct' => $perda, 'largura_bobina_m' => $bobina, 'preco_solda_m' => $emenda,
            ];
        }

        return $catalogo;
    }

    /**
     * @param  array<int, array{nome: string, preco: float|int}>  $linhas
     * @return array<string, float>
     */
    private function precos(array $linhas): array
    {
        $precos = [];
        foreach ($linhas as $l) {
            $precos[$this->chave((string) $l['nome'])] = round((float) $l['preco'], 2, PHP_ROUND_HALF_UP);
        }

        return $precos;
    }

    private function chave(string $nome): string
    {
        return mb_strtolower(trim($nome));
    }

    private function emM2(string $unidade): bool
    {
        return in_array(mb_strtolower(trim($unidade)), ['m2', 'm²'], true);
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Illuminate\Support\Facades\DB;
use Modules\Vestuario\Services\GradeCurvaService;

/**
 * Gerador de grade cor × tamanho no Novo produto (chave `grade_cruzada`): as grades prontas e as cores que a empresa já
 * usa. A tela cruza e manda cada par como "M/Preto", o formato que a compra, a venda e as etiquetas já leem.
 * Tier 0: cores e grades são só da empresa.
 */
final class GradeCruzada
{
    /** Modelo de variação em que os pares entram; o servidor cria no primeiro salvar, se a empresa não tem. */
    public const MODELO = 'Tamanho e cor';

    /** Grades prontas oferecidas, na ordem da tela. As que a empresa gravou nas configurações do Vestuário vêm depois. */
    private const PRONTAS = ['adulto_basico', 'adulto_extendido', 'feminino_numerico', 'masculino_numerico', 'infantil_numerico', 'unico'];

    public function __construct(private readonly RegrasDaLoja $regras, private readonly GradeCurvaService $curvas) {}

    /** Vazio com a chave desligada: a tela nem recebe a prop. */
    public function paraOCadastro(int $businessId): array
    {
        if (! $this->regras->ligada($businessId, 'grade_cruzada')) {
            return [];
        }

        return ['gradeCruzada' => ['modelo' => self::MODELO, 'grades' => $this->grades($businessId), 'cores' => $this->coresUsadas($businessId)]];
    }

    /** @return list<array{id: string, nome: string, tamanhos: list<string>}> as grades prontas e as da empresa */
    public function grades(int $businessId): array
    {
        $curvas = $this->curvas->listarCurvas($businessId);
        $daEmpresa = array_diff(array_keys($curvas), [...self::PRONTAS, 'infantil_idade']);
        $grades = [];
        foreach ([...self::PRONTAS, ...$daEmpresa] as $id) {
            $tamanhos = array_values(array_filter(array_map('strval', (array) ($curvas[$id]['tamanhos'] ?? [])), fn ($t) => $t !== '' && ! str_contains($t, '/')));
            if ($tamanhos !== []) {
                $grades[] = ['id' => (string) $id, 'nome' => (string) ($curvas[$id]['nome'] ?? $id), 'tamanhos' => $tamanhos];
            }
        }

        return $grades;
    }

    /** O modelo "Tamanho e cor" pode vir só pelo nome: o cadastro acha ou cria (`createVariableProductVariations`). */
    public function aceitaSemModelo(int $businessId, mixed $linha): bool
    {
        return is_array($linha) && ($linha['name'] ?? null) === self::MODELO && $this->regras->ligada($businessId, 'grade_cruzada');
    }

    /** @return list<string> */
    private function coresUsadas(int $businessId): array
    {
        $nomes = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $businessId)
            ->where('p.type', 'variable')->whereNull('p.deleted_at')->whereNull('v.deleted_at')->where('v.name', 'like', '%/%')->distinct()->orderBy('v.name')->limit(3000)->pluck('v.name');
        $doModelo = DB::table('variation_value_templates as x')->join('variation_templates as m', 'm.id', '=', 'x.variation_template_id')
            ->where('m.business_id', $businessId)->whereIn('m.name', ['Cor', 'Cores'])->pluck('x.name');
        $cores = [];
        foreach ($nomes as $nome) {
            [$tamanho, $cor] = TamanhoECor::separar((string) $nome);
            if ($cor !== '' && TamanhoECor::pareceTamanho($tamanho)) {
                $cores[mb_strtolower($cor)] ??= $cor;
            }
        }
        foreach ($doModelo as $cor) {
            $cores[mb_strtolower((string) $cor)] ??= (string) $cor;
        }
        ksort($cores);

        return array_values($cores);
    }
}

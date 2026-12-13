<?php

declare(strict_types=1);

namespace App\Services\Sells;

use App\Transaction;
use App\TransactionSellLine;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Medidas e dados de produção de cada linha da venda da V3 (US-SELL-081 · UC-V417..V420).
 *
 * A V3 manda `producao_linhas[]` alinhado por posição com `products[]`: peças, altura, largura, a
 * área que virou a quantidade, o tipo de impressão, o local da aplicação e o funcionário. Antes isso
 * ficava só na tela e sumia ao gravar (UC-V416), e reabrir um orçamento de gráfica perdia as medidas.
 *
 * Só o ramo `origem_tela` do `SellPosController` (store e update) chama `gravar`, dentro da mesma
 * transação da venda: se falhar, nada fica pela metade. Não mexe em valor nem em estoque — a
 * quantidade faturada continua sendo a de `transaction_sell_lines`.
 *
 * A leitura (`daLinha`, `daVenda`) é o contrato com quem monta a OS da produção.
 *
 * Tier 0 (ADR 0093): `business_id` em toda escrita e em toda consulta; funcionário de outra empresa
 * não entra.
 */
class MedidasDaLinhaV3
{
    public const TABELA = 'sell_line_producao';

    /** Teto de sanidade das medidas, em metros (e m² na área). Acima disso é digitação errada. */
    private const MEDIDA_MAXIMA = 100000.0;

    private const PECAS_MAXIMAS = 1000000;

    /** @var array<int, bool> funcionário → é desta empresa (uma consulta por id em cada gravação) */
    private array $funcionarios = [];

    /**
     * Regrava as medidas das linhas desta venda. `producao_linhas` ausente (tela antiga, outro
     * cliente da rota) mantém o que já estava; presente, substitui o conjunto inteiro da venda, e a
     * linha removida na edição perde as medidas junto.
     *
     * Alinhamento: o produto com `transaction_sell_lines_id` desta venda é aquela linha; os demais
     * são as linhas novas, na ordem em que o `createOrUpdateSellLines` as criou (ordem de `products`).
     */
    public function gravar(Transaction $venda, mixed $produtos, mixed $producaoLinhas): void
    {
        if (! is_array($producaoLinhas)) {
            return;
        }

        $businessId = (int) $venda->business_id;
        $vendaId = (int) $venda->id;

        // Só as linhas de topo: combo e modificador são filhos e não vêm em `products`.
        $linhas = TransactionSellLine::where('transaction_id', $vendaId)
            ->whereNull('parent_sell_line_id')
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
        $daVenda = array_flip($linhas);

        $listaProdutos = is_array($produtos) ? array_values($produtos) : [];
        $entradas = array_values($producaoLinhas);

        $informadas = [];
        foreach ($listaProdutos as $p) {
            $id = is_array($p) ? (int) ($p['transaction_sell_lines_id'] ?? 0) : 0;
            if (isset($daVenda[$id])) {
                $informadas[$id] = true;
            }
        }
        // As linhas da venda que nenhum produto apontou são as novas, na ordem em que foram criadas.
        $novas = array_filter($linhas, fn (int $id): bool => ! isset($informadas[$id]));

        $agora = now();
        $registros = [];
        foreach ($listaProdutos as $i => $p) {
            $id = is_array($p) ? (int) ($p['transaction_sell_lines_id'] ?? 0) : 0;
            $sellLineId = isset($daVenda[$id]) ? $id : array_shift($novas);
            if ($sellLineId === null) {
                continue;
            }
            $dados = $this->normalizar($entradas[$i] ?? null, $businessId);
            if ($dados === null) {
                continue;
            }
            $registros[] = $dados + [
                'business_id' => $businessId,
                'transaction_id' => $vendaId,
                'transaction_sell_line_id' => $sellLineId,
                'created_at' => $agora,
                'updated_at' => $agora,
            ];
        }

        DB::table(self::TABELA)->where('business_id', $businessId)->where('transaction_id', $vendaId)->delete();
        if ($registros !== []) {
            DB::table(self::TABELA)->insert($registros);
        }
    }

    /**
     * Medidas de uma linha, ou null quando a linha não tem (item comum, venda fora da V3).
     *
     * @return array{transaction_sell_line_id:int, pecas:int, altura:float|null, largura:float|null, area:float|null, tipo_impressao:string|null, local_aplicacao:string|null, funcionario_id:int|null}|null
     */
    public static function daLinha(int $businessId, int $sellLineId): ?array
    {
        $linha = DB::table(self::TABELA)
            ->where('business_id', $businessId)
            ->where('transaction_sell_line_id', $sellLineId)
            ->first();

        return $linha === null ? null : self::comoArray($linha);
    }

    /**
     * Medidas de todas as linhas de uma venda, pelo id da linha.
     *
     * @return array<int, array{transaction_sell_line_id:int, pecas:int, altura:float|null, largura:float|null, area:float|null, tipo_impressao:string|null, local_aplicacao:string|null, funcionario_id:int|null}>
     */
    public static function daVenda(int $businessId, int $transactionId): array
    {
        $porLinha = [];
        $linhas = DB::table(self::TABELA)
            ->where('business_id', $businessId)
            ->where('transaction_id', $transactionId)
            ->get();
        foreach ($linhas as $linha) {
            $dados = self::comoArray($linha);
            $porLinha[$dados['transaction_sell_line_id']] = $dados;
        }

        return $porLinha;
    }

    /**
     * @return array{transaction_sell_line_id:int, pecas:int, altura:float|null, largura:float|null, area:float|null, tipo_impressao:string|null, local_aplicacao:string|null, funcionario_id:int|null}
     */
    private static function comoArray(object $linha): array
    {
        $decimal = fn ($v): ?float => $v === null ? null : (float) $v;

        return [
            'transaction_sell_line_id' => (int) $linha->transaction_sell_line_id,
            'pecas' => (int) $linha->pecas,
            'altura' => $decimal($linha->altura),
            'largura' => $decimal($linha->largura),
            'area' => $decimal($linha->area),
            'tipo_impressao' => $linha->tipo_impressao === null ? null : (string) $linha->tipo_impressao,
            'local_aplicacao' => $linha->local_aplicacao === null ? null : (string) $linha->local_aplicacao,
            'funcionario_id' => $linha->funcionario_id === null ? null : (int) $linha->funcionario_id,
        ];
    }

    /**
     * Uma entrada de `producao_linhas` → colunas da tabela, ou null quando não há nada a guardar
     * (item sem medida e sem dado de produção). Número inválido ou negativo vira ausência, nunca 0
     * inventado; texto vazio vira null.
     *
     * @return array{pecas:int, altura:float|null, largura:float|null, area:float|null, tipo_impressao:string|null, local_aplicacao:string|null, funcionario_id:int|null}|null
     */
    private function normalizar(mixed $entrada, int $businessId): ?array
    {
        if (! is_array($entrada)) {
            return null;
        }

        $pecas = $this->medida($entrada['pecas'] ?? null);
        $dados = [
            'pecas' => $pecas === null || $pecas < 1 ? 1 : (int) min(floor($pecas), self::PECAS_MAXIMAS),
            'altura' => $this->medida($entrada['altura'] ?? null),
            'largura' => $this->medida($entrada['largura'] ?? null),
            'area' => $this->medida($entrada['area'] ?? null),
            'tipo_impressao' => $this->texto($entrada['tipo_impressao'] ?? null),
            'local_aplicacao' => $this->texto($entrada['local_aplicacao'] ?? null),
            'funcionario_id' => $this->funcionario($entrada['funcionario_id'] ?? null, $businessId),
        ];

        $semNada = $dados['pecas'] === 1 && $dados['altura'] === null && $dados['largura'] === null
            && $dados['area'] === null && $dados['tipo_impressao'] === null
            && $dados['local_aplicacao'] === null && $dados['funcionario_id'] === null;

        return $semNada ? null : $dados;
    }

    /** Número da tela (JSON number ou texto com ponto ou vírgula decimal), 4 casas, ou null. */
    private function medida(mixed $valor): ?float
    {
        if (is_string($valor)) {
            $valor = trim($valor);
            // Vírgula = decimal pt-BR; aí o ponto só pode ser milhar.
            if (str_contains($valor, ',')) {
                $valor = str_replace(',', '.', str_replace('.', '', $valor));
            }
        }
        if (! is_int($valor) && ! is_float($valor) && ! (is_string($valor) && is_numeric($valor))) {
            return null;
        }
        $n = (float) $valor;
        if (! is_finite($n) || $n <= 0 || $n > self::MEDIDA_MAXIMA) {
            return null;
        }

        return round($n, 4);
    }

    private function texto(mixed $valor): ?string
    {
        if (! is_string($valor)) {
            return null;
        }
        $t = trim($valor);

        return $t === '' ? null : mb_substr($t, 0, 80);
    }

    private function funcionario(mixed $valor, int $businessId): ?int
    {
        $id = is_int($valor) || (is_string($valor) && ctype_digit($valor)) ? (int) $valor : 0;
        if ($id <= 0) {
            return null;
        }
        $this->funcionarios[$id] ??= DB::table('users')->where('id', $id)->where('business_id', $businessId)->exists();
        if (! $this->funcionarios[$id]) {
            Log::warning('Medidas da V3: funcionário fora da empresa ignorado', [
                'business_id' => $businessId, 'funcionario_id' => $id,
            ]);

            return null;
        }

        return $id;
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Sells;

use App\Contracts\Grafica\PrecoPorMedida;
use App\Transaction;
use App\TransactionSellLine;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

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
 * Linha montada pelo cadastro da gráfica (US-SELL-087 · UC-V444): a entrada traz `composicao` (preço
 * por m² e acabamentos escolhidos). O servidor refaz a conta e confere com a quantidade e o unitário
 * que a venda gravou; se não fechar, recusa a venda inteira. O que guarda é o retrato que ELE calculou.
 * Orçamento reaberto sem mexer na linha mantém o retrato do dia, mesmo que o cadastro tenha mudado.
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

    /** Prioridades da aba Produção (UC-V449). Fora da lista vira ausência. */
    public const PRIORIDADES = ['normal', 'urgente', 'programada'];

    /** Instruções de produção e observação interna (UC-V449/V450): a coluna e o tamanho do texto. */
    private const TEXTOS = ['acabamento' => 80, 'arquivo_arte' => 255, 'obs_producao' => 1000, 'obs_interna' => 1000];

    /** @var array<int, bool> posto → é desta empresa */
    private array $postos = [];

    /** @var array<int, bool> local → é desta empresa */
    private array $locais = [];

    public function __construct(private readonly PrecoPorMedida $precoPorMedida) {}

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
        $gravadas = TransactionSellLine::where('transaction_id', $vendaId)
            ->whereNull('parent_sell_line_id')
            ->orderBy('id')
            ->get(['id', 'product_id', 'quantity', 'unit_price_before_discount', 'unit_price'])
            ->keyBy('id');
        $linhas = $gravadas->keys()->map(fn ($id): int => (int) $id)->all();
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

        $antes = self::daVenda($businessId, $vendaId);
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
            $composicao = $this->composicao($businessId, $gravadas[$sellLineId], $dados, $entradas[$i] ?? null, $antes[$sellLineId] ?? null);
            $registros[] = $dados + [
                'composicao' => $composicao === null ? null : json_encode($composicao, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR),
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
     * O retrato do preço da linha montada pelo cadastro da gráfica, ou null na linha comum.
     *
     * @param  array<string, mixed>  $dados  medidas já normalizadas
     * @param  array<string, mixed>|null  $antes  o que esta mesma linha tinha gravado
     * @return array<string, mixed>|null
     *
     * @throws PrecoDaGraficaMudouException
     */
    private function composicao(int $businessId, TransactionSellLine $linha, array $dados, mixed $entrada, ?array $antes): ?array
    {
        $pedido = is_array($entrada) && is_array($entrada['composicao'] ?? null) ? $entrada['composicao'] : null;
        if ($pedido === null) {
            return null;
        }
        $escolhas = $this->escolhas($pedido['acabamentos'] ?? []);
        $preco = $this->medida($pedido['preco_m2'] ?? null);
        $quantidade = (float) $linha->getRawOriginal('quantity');
        $unitario = (float) ($linha->getRawOriginal('unit_price_before_discount') ?? $linha->getRawOriginal('unit_price'));

        $retrato = $antes['composicao'] ?? null;
        if (is_array($retrato) && $this->mesmaLinha($retrato, $antes, $dados, $escolhas, $preco) && self::fecha($retrato, $quantidade, $unitario)) {
            return $retrato;
        }

        $produto = (string) DB::table('products')->where('business_id', $businessId)->where('id', $linha->product_id)->value('name');
        try {
            $conta = $this->precoPorMedida->calcular($businessId, (int) $linha->product_id, [
                'pecas' => $dados['pecas'], 'largura_m' => (float) $dados['largura'], 'altura_m' => (float) $dados['altura'],
                'preco_m2' => $preco, 'acabamentos' => $escolhas,
            ]);
        } catch (\InvalidArgumentException $e) {
            throw new PrecoDaGraficaMudouException($produto, $e->getMessage());
        }
        if ($conta === null) {
            throw new PrecoDaGraficaMudouException($produto, 'o material deste produto não está mais ativo na Comunicação Visual.');
        }
        if (! self::fecha($conta, $quantidade, $unitario)) {
            throw new PrecoDaGraficaMudouException($produto, 'o preço do cadastro mudou ou não confere com o da tela.');
        }

        return $conta + ['escolhas' => $escolhas];
    }

    /** Quantidade igual (4 casas) e quantidade × unitário no centavo do total calculado. */
    private static function fecha(array $conta, float $quantidade, float $unitario): bool
    {
        return abs($quantidade - (float) ($conta['quantidade'] ?? -1)) < 0.00005
            && abs($quantidade * $unitario - (float) ($conta['total'] ?? -1)) < 0.005;
    }

    /** A linha reaberta é a mesma: mesmas medidas, mesmo preço por m² e mesmas escolhas de acabamento. */
    private function mesmaLinha(array $retrato, array $antes, array $dados, array $escolhas, ?float $preco): bool
    {
        foreach (['pecas', 'altura', 'largura'] as $campo) {
            if (abs((float) $antes[$campo] - (float) $dados[$campo]) > 0.00005) {
                return false;
            }
        }

        return abs((float) ($retrato['preco_m2'] ?? -1) - (float) $preco) < 0.005
            && $this->escolhas($retrato['escolhas'] ?? []) == $escolhas;
    }

    /** @return list<array{acabamento_id:int, quantidade:float|null, metros:float|null}> */
    private function escolhas(mixed $lista): array
    {
        return array_values(array_map(fn (array $a): array => [
            'acabamento_id' => (int) ($a['acabamento_id'] ?? 0),
            'quantidade' => $this->medida($a['quantidade'] ?? null),
            'metros' => $this->medida($a['metros'] ?? null),
        ], array_filter(is_array($lista) ? $lista : [], 'is_array')));
    }

    /**
     * Medidas de uma linha, ou null quando a linha não tem (item comum, venda fora da V3).
     *
     * @return array{transaction_sell_line_id:int, pecas:int, altura:float|null, largura:float|null, area:float|null, tipo_impressao:string|null, local_aplicacao:string|null, funcionario_id:int|null, acabamento:string|null, posto_id:int|null, prioridade:string|null, local_estoque_id:int|null, prazo_equipe:string|null, prazo_etapa:string|null, obs_producao:string|null, arquivo_arte:string|null, obs_interna:string|null, composicao:array<string, mixed>|null}|null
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
     * @return array<int, array{transaction_sell_line_id:int, pecas:int, altura:float|null, largura:float|null, area:float|null, tipo_impressao:string|null, local_aplicacao:string|null, funcionario_id:int|null, acabamento:string|null, posto_id:int|null, prioridade:string|null, local_estoque_id:int|null, prazo_equipe:string|null, prazo_etapa:string|null, obs_producao:string|null, arquivo_arte:string|null, obs_interna:string|null, composicao:array<string, mixed>|null}>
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
     * As medidas que ainda dizem a verdade. A tela de edição de sempre troca a quantidade sem conhecer as medidas:
     * quando a quantidade da linha deixa de ser a que saiu delas, o papel mostraria uma peça que não é a vendida, então
     * a medida some e fica a quantidade (UC-V462). Um centésimo cobre a casa decimal da empresa.
     *
     * @return array<int, array{transaction_sell_line_id:int, pecas:int, altura:float|null, largura:float|null, area:float|null, tipo_impressao:string|null, local_aplicacao:string|null, funcionario_id:int|null, acabamento:string|null, posto_id:int|null, prioridade:string|null, local_estoque_id:int|null, prazo_equipe:string|null, prazo_etapa:string|null, obs_producao:string|null, arquivo_arte:string|null, obs_interna:string|null, composicao:array<string, mixed>|null}>
     */
    public static function queValem(int $businessId, int $transactionId): array
    {
        $medidas = self::daVenda($businessId, $transactionId);
        $quantidades = $medidas === [] ? [] : DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')
            ->where('t.business_id', $businessId)->where('l.transaction_id', $transactionId)->pluck('l.quantity', 'l.id')->all();

        return array_filter($medidas, function (array $m) use ($quantidades): bool {
            $daMedida = $m['composicao']['quantidade'] ?? $m['area'];

            return $daMedida === null || abs((float) ($quantidades[$m['transaction_sell_line_id']] ?? 0) - (float) $daMedida) <= 0.0100001;
        });
    }

    /** "3 peças de 2,37 × 0,73 m", como a Venda V3 escreve ao lançar (`calculo-item.ts`). A terceira casa aparece só quando não é zero. */
    public static function porExtenso(int $pecas, ?float $altura, float $largura): string
    {
        $m = fn (float $v): string => number_format($v, (int) round($v * 1000) % 10 === 0 ? 2 : 3, ',', '.');

        return $pecas.($pecas === 1 ? ' peça' : ' peças').' de '.($altura !== null ? $m($altura).' × ' : '').$m($largura).' m';
    }

    /**
     * "3 peças de 2,37 × 0,73 m", pelo id da linha; só as linhas que têm medida (UC-V462).
     *
     * @return array<int, string>
     */
    public static function textosDaVenda(int $businessId, int $transactionId): array
    {
        if (! Schema::hasTable(self::TABELA)) {
            return [];
        }

        return array_map(
            fn (array $m): string => self::porExtenso((int) $m['pecas'], $m['altura'], (float) $m['largura']),
            array_filter(self::queValem($businessId, $transactionId), fn (array $m): bool => $m['largura'] !== null),
        );
    }

    /**
     * @return array{transaction_sell_line_id:int, pecas:int, altura:float|null, largura:float|null, area:float|null, tipo_impressao:string|null, local_aplicacao:string|null, funcionario_id:int|null, acabamento:string|null, posto_id:int|null, prioridade:string|null, local_estoque_id:int|null, prazo_equipe:string|null, prazo_etapa:string|null, obs_producao:string|null, arquivo_arte:string|null, obs_interna:string|null, composicao:array<string, mixed>|null}
     */
    private static function comoArray(object $linha): array
    {
        $decimal = fn ($v): ?float => $v === null ? null : (float) $v;
        $texto = fn ($v): ?string => $v === null ? null : (string) $v;

        return [
            'transaction_sell_line_id' => (int) $linha->transaction_sell_line_id,
            'pecas' => (int) $linha->pecas,
            'altura' => $decimal($linha->altura),
            'largura' => $decimal($linha->largura),
            'area' => $decimal($linha->area),
            'tipo_impressao' => $linha->tipo_impressao === null ? null : (string) $linha->tipo_impressao,
            'local_aplicacao' => $linha->local_aplicacao === null ? null : (string) $linha->local_aplicacao,
            'funcionario_id' => $linha->funcionario_id === null ? null : (int) $linha->funcionario_id,
            // UC-V449/V450: ausentes antes da migration de 2026-12-22, por isso o `?? null`.
            'acabamento' => $texto($linha->acabamento ?? null),
            'posto_id' => isset($linha->posto_id) ? (int) $linha->posto_id : null,
            'prioridade' => $texto($linha->prioridade ?? null),
            'local_estoque_id' => isset($linha->local_estoque_id) ? (int) $linha->local_estoque_id : null,
            'prazo_equipe' => isset($linha->prazo_equipe) ? substr((string) $linha->prazo_equipe, 0, 10) : null,
            'prazo_etapa' => isset($linha->prazo_etapa) ? substr((string) $linha->prazo_etapa, 0, 10) : null,
            'obs_producao' => $texto($linha->obs_producao ?? null),
            'arquivo_arte' => $texto($linha->arquivo_arte ?? null),
            'obs_interna' => $texto($linha->obs_interna ?? null),
            'composicao' => is_array($retrato = json_decode((string) ($linha->composicao ?? ''), true)) ? $retrato : null,
        ];
    }

    /**
     * Uma entrada de `producao_linhas` → colunas da tabela, ou null quando não há nada a guardar
     * (item sem medida e sem dado de produção). Número inválido ou negativo vira ausência, nunca 0
     * inventado; texto vazio vira null.
     *
     * @return array<string, mixed>|null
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
        ] + ($this->temInstrucoes() ? $this->instrucoes($entrada, $businessId) : []);

        $semNada = $dados['pecas'] === 1 && count(array_filter(array_slice($dados, 1, null, true), fn ($v) => $v !== null)) === 0;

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

    private function texto(mixed $valor, int $max = 80): ?string
    {
        if (! is_string($valor)) {
            return null;
        }
        $t = trim($valor);

        return $t === '' ? null : mb_substr($t, 0, $max);
    }

    /**
     * Instruções de produção e observação interna (UC-V449/V450). Posto e local de outra empresa
     * não entram (Tier 0); prioridade fora da lista e data inválida viram ausência. São instruções:
     * o local de estoque não reserva nem baixa nada.
     *
     * @return array{acabamento:?string, posto_id:?int, prioridade:?string, local_estoque_id:?int, prazo_equipe:?string, prazo_etapa:?string, obs_producao:?string, arquivo_arte:?string, obs_interna:?string}
     */
    private function instrucoes(array $entrada, int $businessId): array
    {
        $prioridade = is_string($entrada['prioridade'] ?? null) ? mb_strtolower(trim($entrada['prioridade'])) : '';
        $textos = [];
        foreach (self::TEXTOS as $coluna => $max) {
            $textos[$coluna] = $this->texto($entrada[$coluna] ?? null, $max);
        }

        return [
            'acabamento' => $textos['acabamento'],
            'posto_id' => $this->daEmpresa($entrada['posto_id'] ?? null, $businessId, 'pcp_postos', $this->postos),
            'prioridade' => in_array($prioridade, self::PRIORIDADES, true) ? $prioridade : null,
            'local_estoque_id' => $this->daEmpresa($entrada['local_estoque_id'] ?? null, $businessId, 'business_locations', $this->locais),
            'prazo_equipe' => $this->data($entrada['prazo_equipe'] ?? null),
            'prazo_etapa' => $this->data($entrada['prazo_etapa'] ?? null),
            'obs_producao' => $textos['obs_producao'],
            'arquivo_arte' => $textos['arquivo_arte'],
            'obs_interna' => $textos['obs_interna'],
        ];
    }

    private ?bool $temInstrucoes = null;

    /** As colunas de UC-V449/V450 só existem depois da migration de 2026-12-22. */
    private function temInstrucoes(): bool
    {
        return $this->temInstrucoes ??= \Illuminate\Support\Facades\Schema::hasColumn(self::TABELA, 'acabamento');
    }

    /** Id de um cadastro desta empresa, ou null (tabela ausente, id inválido ou de outra empresa). */
    private function daEmpresa(mixed $valor, int $businessId, string $tabela, array &$cache): ?int
    {
        $id = is_int($valor) || (is_string($valor) && ctype_digit($valor)) ? (int) $valor : 0;
        if ($id <= 0) {
            return null;
        }
        $cache[$id] ??= \Illuminate\Support\Facades\Schema::hasTable($tabela)
            && DB::table($tabela)->where('id', $id)->where('business_id', $businessId)->exists();
        if (! $cache[$id]) {
            Log::warning('Medidas da V3: cadastro fora da empresa ignorado', [
                'business_id' => $businessId, 'tabela' => $tabela, 'id' => $id,
            ]);

            return null;
        }

        return $id;
    }

    /** Data AAAA-MM-DD válida, ou null. */
    private function data(mixed $valor): ?string
    {
        if (! is_string($valor) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', trim($valor), $m)) {
            return null;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? trim($valor) : null;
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

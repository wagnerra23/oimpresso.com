<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * As regras de preço de uma empresa, carregadas uma vez por cálculo (US-COMVIS-032).
 * `daEmpresa` devolve null com a função "regras_preco" desligada: a calculadora faz a conta de sempre.
 *
 * Preço do m² da peça, quando ninguém digitou um (`preco_automatico`):
 *   contrato do cliente vigente → maior faixa alcançada (por peças ou por m²) → tabela do material
 * Linhas somadas à peça, junto dos acabamentos, cada uma arredondada a 2 casas (HALF_UP):
 *   preparo (fixo por trabalho) · dificuldade e tipo de impressão escolhidos · urgência (% de material + acabamentos)
 *   pedido mínimo: a primeira peça recebe o complemento até o mínimo
 * Instalação por componente: km × R$/km + pessoas × horas × R$/hora, mais altura e equipamentos.
 * Peça com preço próprio (US-COMVIS-066): letra caixa pela altura da letra, ou parte do veículo, vezes a quantidade.
 * Estrutura (metro corrido ou barra inteira) e luminoso (módulos de LED pela área, fonte pelos watts com 20% de folga)
 * são opções da peça.
 *
 * Tudo entra como linha da peça, então total, PDF, link do cliente, OS e venda somam como já somavam.
 * Tier 0 (ADR 0093): só regras do `$businessId`.
 */
final class RegrasDePreco
{
    /** @param Collection<int, \stdClass> $regras */
    private function __construct(private readonly Collection $regras) {}

    public static function daEmpresa(?int $businessId): ?self
    {
        if ($businessId === null || ! app(RecursosDaGrafica::class)->ligado($businessId, 'regras_preco')) {
            return null;
        }
        $hoje = Carbon::today()->toDateString();

        return new self(DB::table('comvis_regras_preco')->where('business_id', $businessId)->where('ativo', true)
            ->where(fn ($q) => $q->whereNull('vale_de')->orWhere('vale_de', '<=', $hoje))
            ->where(fn ($q) => $q->whereNull('vale_ate')->orWhere('vale_ate', '>=', $hoje))
            ->orderBy('id')->get());
    }

    /**
     * Preço da peça pela regra. Null = usa a tabela do material.
     *
     * @return array{preco: float|null, subtotal: float|null, origem: string, regra: string}|null
     *         `subtotal` preenchido = preço por peça (quantidade × valor), que não passa por m²
     */
    public function preco(?int $materialId, ?int $contatoId, float $areaM2, int $qtd, float $precoDaTabela): ?array
    {
        if ($materialId === null) {
            return null;
        }
        $contrato = $contatoId === null ? null : $this->regras->first(fn ($r) => $r->tipo === 'contrato'
            && (int) $r->contato_id === $contatoId && (int) $r->material_id === $materialId);
        if ($contrato !== null) {
            return ['preco' => self::dinheiro($contrato->valor), 'subtotal' => null, 'origem' => 'contrato', 'regra' => (string) $contrato->nome];
        }
        $faixa = fn (string $tipo, float $base) => $this->regras
            ->filter(fn ($r) => $r->tipo === $tipo && (int) $r->material_id === $materialId && (float) $r->a_partir_de <= $base)
            ->sortByDesc(fn ($r) => (float) $r->a_partir_de)->first();
        if (($f = $faixa('faixa_unidade', (float) $qtd)) !== null) {
            return ['preco' => null, 'subtotal' => self::dinheiro($qtd * (float) $f->valor), 'origem' => 'faixa', 'regra' => (string) $f->nome];
        }
        if (($f = $faixa('faixa_m2', $areaM2)) !== null) {
            $preco = $f->modo === 'percentual' ? $precoDaTabela * (1 - (float) $f->valor / 100) : (float) $f->valor;

            return ['preco' => self::dinheiro($preco), 'subtotal' => null, 'origem' => 'faixa', 'regra' => (string) $f->nome];
        }

        return null;
    }

    /**
     * Peça que não se vende por m² (US-COMVIS-066): letra caixa ou parte do veículo.
     * Letra: entre as regras com o mesmo nome da escolhida, vale a de maior altura que a letra alcança.
     *
     * @return array{preco: null, subtotal: float, origem: string, regra: string, custo: float|null} custo nulo: ninguém disse quanto custa cada uma
     *
     * @throws InvalidArgumentException regra que não existe mais, ou letra menor que a menor da tabela
     */
    public function porPeca(int $indice, int $regraId, float $alturaM, int $qtd): array
    {
        $r = $this->regras->first(fn ($r) => (int) $r->id === $regraId && in_array($r->tipo, ['letra', 'veiculo'], true))
            ?? throw new InvalidArgumentException("Item #{$indice}: o preço por peça escolhido não está mais disponível.");
        if ($r->tipo === 'letra') {
            $cm = round($alturaM * 100, 3);
            $r = $this->regras->filter(fn ($x) => $x->tipo === 'letra' && $x->nome === $r->nome && (float) $x->a_partir_de <= $cm)->sortByDesc(fn ($x) => (float) $x->a_partir_de)->first()
                ?? throw new InvalidArgumentException("Item #{$indice}: \"{$r->nome}\" não tem preço para letra de ".self::num($cm).' cm.');
        }

        return ['preco' => null, 'subtotal' => self::dinheiro($qtd * (float) $r->valor), 'origem' => 'peca', 'regra' => (string) $r->nome, 'custo' => $r->fator === null ? null : self::dinheiro($qtd * (float) $r->fator)];
    }

    /**
     * Linhas de uma peça: preparo e as opções escolhidas (dificuldade, tipo de impressão).
     *
     * @param  list<int>  $escolhidas
     * @return list<array<string, mixed>>
     *
     * @throws InvalidArgumentException opção que não existe mais
     */
    public function linhasDaPeca(int $indice, ?int $materialId, array $escolhidas, float $areaM2, float $subtotal, float $largura = 0, float $altura = 0, int $qtd = 1): array
    {
        $linhas = [];
        foreach ($this->regras as $r) {
            if ($r->tipo === 'preparo' && ($r->material_id === null || (int) $r->material_id === $materialId)) {
                $linhas[] = self::linha($r, 1, (float) $r->valor);
            }
        }
        foreach (array_unique($escolhidas) as $id) {
            $r = $this->regras->first(fn ($r) => (int) $r->id === $id && in_array($r->tipo, ['dificuldade', 'impressao', 'estrutura', 'led'], true))
                ?? throw new InvalidArgumentException("Item #{$indice}: a opção de preço {$id} não está mais disponível.");
            if ($r->tipo === 'estrutura') {
                $linhas[] = $this->estrutura($r, $largura, $altura, $qtd);

                continue;
            }
            if ($r->tipo === 'led') {
                array_push($linhas, ...$this->luminoso($r, $areaM2, $indice));

                continue;
            }
            [$base, $valor] = match ($r->modo) {
                'percentual' => [$subtotal, $subtotal * (float) $r->valor / 100],
                'm2' => [$areaM2, $areaM2 * (float) $r->valor],
                default => [1, (float) $r->valor],
            };
            $linhas[] = self::linha($r, $base, $valor);
        }

        return $linhas;
    }

    /** Metro corrido, ou barras inteiras com a sobra dita na linha. @return array<string, mixed> */
    private function estrutura(object $r, float $largura, float $altura, int $qtd): array
    {
        ['cortes' => $cortes, 'metros' => $metros] = EstruturaEmBarras::cortes($largura, $altura, $qtd, (float) $r->fator);
        if ($r->modo === 'metro') {
            return ['nome' => $r->nome.': '.self::num($metros).' m'] + self::linha($r, $metros, $metros * (float) $r->valor);
        }
        $b = EstruturaEmBarras::encaixar($cortes, (float) $r->a_partir_de);

        return ['nome' => sprintf('%s: %d %s de %s m, sobra %s m', $r->nome, $b['barras'], $b['barras'] === 1 ? 'barra' : 'barras', self::num((float) $r->a_partir_de), self::num($b['sobra_m']))]
            + self::linha($r, $b['barras'], $b['barras'] * (float) $r->valor);
    }

    /** Módulos pela área e a fonte mais barata que aguenta, com 20% de folga. @return list<array<string, mixed>> */
    private function luminoso(object $r, float $areaM2, int $indice): array
    {
        $modulos = (int) ceil(round($areaM2 * (float) $r->a_partir_de, 6));
        $watts = round($modulos * (float) $r->fator * 1.2, 3);
        $fonte = $this->regras->where('tipo', 'fonte')->filter(fn ($f) => (float) $f->a_partir_de > 0)
            ->map(fn ($f) => ['f' => $f, 'n' => $n = (int) ceil(round($watts / (float) $f->a_partir_de, 6)), 'valor' => $n * (float) $f->valor])
            ->sortBy([['valor', 'asc'], ['n', 'asc']])->first() ?? throw new InvalidArgumentException("Item #{$indice}: cadastre uma fonte nas regras de preço para o luminoso.");

        return [['nome' => "{$r->nome}: {$modulos} módulos"] + self::linha($r, $modulos, $modulos * (float) $r->valor),
            ['nome' => "{$fonte['f']->nome}: {$fonte['n']} de ".self::num((float) $fonte['f']->a_partir_de).' W'] + self::linha($fonte['f'], $fonte['n'], $fonte['valor'])];
    }

    /** @return array<string, mixed>|null linha de urgência de uma peça, sobre material + acabamentos dela */
    public function urgencia(?int $regraId, float $base): ?array
    {
        if ($regraId === null) {
            return null;
        }
        $r = $this->regras->first(fn ($r) => (int) $r->id === $regraId && $r->tipo === 'urgencia')
            ?? throw new InvalidArgumentException('A taxa de urgência escolhida não está mais disponível.');

        return self::linha($r, $base, $base * (float) $r->valor / 100);
    }

    /** @return array<string, mixed>|null complemento até o pedido mínimo, para a primeira peça */
    public function complemento(float $pecas): ?array
    {
        $r = $this->regras->where('tipo', 'pedido_minimo')->sortByDesc(fn ($r) => (float) $r->valor)->first();

        return $r === null || $pecas <= 0 || $pecas >= (float) $r->valor ? null : self::linha($r, 1, (float) $r->valor - $pecas);
    }

    public function margemMinima(): ?float
    {
        $r = $this->regras->where('tipo', 'margem_minima')->sortByDesc(fn ($r) => (float) $r->valor)->first();

        return $r === null ? null : (float) $r->valor;
    }

    /** Limite de alterações de arte e o valor de cada uma além dele. @return array{limite: int, valor: float}|null */
    public function alteracaoDeArte(): ?array
    {
        $r = $this->regras->firstWhere('tipo', 'alteracao_arte');

        return $r === null ? null : ['limite' => (int) $r->a_partir_de, 'valor' => self::dinheiro($r->valor)];
    }

    /**
     * Instalação por componente.
     *
     * @param  array{km?: mixed, pessoas?: mixed, horas?: mixed, altura_m?: mixed, equipamentos?: list<int>, dias_equipamento?: mixed, horarios?: list<int>, diarias?: mixed, noites?: mixed}  $d
     * @return array{entrada: array<string, mixed>, linhas: list<array{nome: string, valor: float}>, total: float}
     */
    public function instalacao(array $d): array
    {
        $n = fn (string $k) => max(0.0, round((float) ($d[$k] ?? 0), 2));
        $valor = fn (string $tipo) => $this->regras->firstWhere('tipo', $tipo);
        $linhas = [];
        $somar = function (string $nome, float $v) use (&$linhas) {
            if (($v = self::dinheiro($v)) > 0) {
                $linhas[] = ['nome' => $nome, 'valor' => $v];
            }

            return $v;
        };
        $exigir = fn (string $tipo, string $oQue) => $valor($tipo) ?? throw new InvalidArgumentException("Cadastre o valor de {$oQue} nas regras de preço.");
        if ($n('km') > 0) {
            $somar(sprintf('Deslocamento %s km', self::num($n('km'))), $n('km') * (float) $exigir('instalacao_km', 'km rodado')->valor);
        }
        $equipe = 0.0;
        if ($n('pessoas') > 0 && $n('horas') > 0) {
            $equipe = $somar(sprintf('%s pessoas × %s h', self::num($n('pessoas')), self::num($n('horas'))),
                $n('pessoas') * $n('horas') * (float) $exigir('instalacao_hora', 'hora de instalação')->valor);
        }
        $altura = $this->regras->filter(fn ($r) => $r->tipo === 'instalacao_altura' && $n('altura_m') > 0 && (float) $r->a_partir_de <= $n('altura_m'))
            ->sortByDesc(fn ($r) => (float) $r->a_partir_de)->first();
        if ($altura !== null) {
            $somar((string) $altura->nome, $altura->modo === 'percentual' ? $equipe * (float) $altura->valor / 100 : (float) $altura->valor);
        }
        $equipamentos = array_values(array_unique(array_map('intval', $d['equipamentos'] ?? [])));
        foreach ($equipamentos as $id) {
            $r = $this->regras->first(fn ($r) => (int) $r->id === $id && $r->tipo === 'instalacao_equipamento')
                ?? throw new InvalidArgumentException('O equipamento escolhido não está mais disponível.');
            $dias = max(1, (int) $n('dias_equipamento')); // US-COMVIS-066: diária de munck, andaime ou plataforma
            $somar($r->nome.($dias > 1 ? " × {$dias} dias" : ''), $dias * (float) $r->valor);
        }
        $horarios = array_values(array_unique(array_map('intval', $d['horarios'] ?? [])));
        foreach ($horarios as $id) {
            $r = $this->regras->first(fn ($r) => (int) $r->id === $id && $r->tipo === 'instalacao_horario')
                ?? throw new InvalidArgumentException('O adicional de horário escolhido não está mais disponível.');
            $equipe > 0 || throw new InvalidArgumentException('Informe pessoas e horas para calcular o adicional de horário.');
            $somar((string) $r->nome, $equipe * (float) $r->valor / 100);
        }
        foreach (['diarias' => ['instalacao_diaria', 'diária de viagem', 'diárias'], 'noites' => ['instalacao_hospedagem', 'hospedagem', 'noites']] as $campo => [$tipo, $oQue, $plural]) {
            if ($n($campo) > 0) {
                $n('pessoas') > 0 || throw new InvalidArgumentException('Informe quantas pessoas viajam.');
                $somar(sprintf('%s pessoas × %s %s', self::num($n('pessoas')), self::num($n($campo)), $plural), $n('pessoas') * $n($campo) * (float) $exigir($tipo, $oQue)->valor);
            }
        }

        return ['entrada' => ['km' => $n('km'), 'pessoas' => $n('pessoas'), 'horas' => $n('horas'), 'altura_m' => $n('altura_m'), 'equipamentos' => $equipamentos]
            + array_filter(['dias_equipamento' => (int) $n('dias_equipamento'), 'horarios' => $horarios, 'diarias' => $n('diarias'), 'noites' => $n('noites')]),
            'linhas' => $linhas, 'total' => self::dinheiro(array_sum(array_column($linhas, 'valor')))];
    }

    /** Medida que parece centímetro digitado como metro. */
    public static function aviso(string $descricao, float $largura, float $altura): ?string
    {
        return ($largura >= 10 && $altura >= 10) || max($largura, $altura) >= 50
            ? sprintf('"%s" está com %s × %s metros. A medida não era em centímetros?', $descricao, self::num($largura), self::num($altura)) : null;
    }

    /** Quantas chapas inteiras as peças gastam, sem girar umas e outras na mesma chapa. Peça maior que a chapa usa várias. */
    public static function chapas(float $largura, float $altura, int $qtd, float $chapaL, float $chapaA): int
    {
        $porChapa = self::cabem($largura, $altura, $chapaL, $chapaA);
        if ($porChapa > 0) {
            return (int) ceil($qtd / $porChapa);
        }
        $pede = fn (float $l, float $a) => (int) ceil(round($l / $chapaL, 6)) * (int) ceil(round($a / $chapaA, 6));

        return $qtd * min($pede($largura, $altura), $pede($altura, $largura));
    }

    /** Quantas peças iguais saem de uma chapa ou de um retalho, todas no mesmo sentido (o melhor dos dois). */
    public static function cabem(float $largura, float $altura, float $chapaL, float $chapaA): int
    {
        $cabe = fn (float $l, float $a) => (int) floor(round($chapaL / $l, 6)) * (int) floor(round($chapaA / $a, 6));

        return max($cabe($largura, $altura), $cabe($altura, $largura));
    }

    /** @return array<string, mixed> mesma forma de um acabamento, sem `acabamento_id` (como a emenda) */
    private static function linha(object $r, float $base, float $valor): array
    {
        return ['acabamento_id' => null, 'regra_id' => (int) $r->id, 'nome' => (string) $r->nome, 'tipo' => 'regra_'.$r->tipo,
            'preco' => self::dinheiro($r->valor), 'base' => round($base, 3, PHP_ROUND_HALF_UP), 'valor' => self::dinheiro($valor)];
    }

    private static function dinheiro(mixed $v): float
    {
        return round((float) $v, 2, PHP_ROUND_HALF_UP);
    }

    private static function num(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, ',', '.'), '0'), ',');
    }
}

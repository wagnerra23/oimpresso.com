<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Gerente\TrabalhoLongo;

use Carbon\CarbonImmutable;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\Ferramentas\CaixaDaEmpresaFerramenta;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\Ferramentas\CartoesDoMotorFerramenta;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\Ferramentas\ClientesParadosFerramenta;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\Ferramentas\ComprasPorFornecedorFerramenta;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\Ferramentas\OsAtrasadasFerramenta;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\Ferramentas\TitulosAVencerFerramenta;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\Ferramentas\TitulosVencidosFerramenta;

/**
 * As ferramentas de leitura do trabalhador: o catálogo que a IA vê, a conferência dos argumentos
 * (a IA nunca passa nada cru para uma consulta) e a execução. Toda ferramenta lê só a empresa do
 * trabalho (`business_id` vem do trabalho, nunca da IA). Nada de internet, nada de fora.
 */
class CaixaDeFerramentas
{
    /** @var array<string, FerramentaDeLeitura> */
    private array $ferramentas = [];

    public function __construct(
        ClientesParadosFerramenta $clientesParados,
        TitulosVencidosFerramenta $titulosVencidos,
        TitulosAVencerFerramenta $titulosAVencer,
        OsAtrasadasFerramenta $osAtrasadas,
        ComprasPorFornecedorFerramenta $compras,
        CartoesDoMotorFerramenta $cartoes,
        CaixaDaEmpresaFerramenta $caixa,
    ) {
        foreach (func_get_args() as $f) {
            $this->ferramentas[$f->nome()] = $f;
        }
    }

    public function tem(string $nome): bool
    {
        return isset($this->ferramentas[$nome]);
    }

    public function ferramenta(string $nome): FerramentaDeLeitura
    {
        return $this->ferramentas[$nome] ?? throw new \InvalidArgumentException('Ferramenta desconhecida: '.$nome);
    }

    /**
     * O que a IA vê para planejar: nome, para que serve e os parâmetros (tipo, padrão, faixa).
     *
     * @return list<array{nome: string, descricao: string, parametros: array<string, mixed>, propoe: ?string}>
     */
    public function catalogo(): array
    {
        $saida = [];
        foreach ($this->ferramentas as $f) {
            $saida[] = [
                'nome'       => $f->nome(),
                'descricao'  => $f->descricao(),
                'parametros' => $f->parametros(),
                'propoe'     => $f instanceof ProponeCartoes ? $f->acao() : null,
            ];
        }

        return $saida;
    }

    /**
     * Argumentos conferidos: só os parâmetros que a ferramenta declara, inteiros dentro da faixa,
     * texto só com letras, números e espaço (e cortado no tamanho). O resto cai no padrão.
     *
     * @param  array<string, mixed>  $args
     * @return array<string, int|string>
     */
    public function argumentos(string $nome, array $args): array
    {
        $saida = [];
        foreach ($this->ferramenta($nome)->parametros() as $chave => $p) {
            $v = $args[$chave] ?? null;
            if ($p['tipo'] === 'inteiro') {
                $n = is_numeric($v) ? (int) round((float) $v) : (int) $p['padrao'];
                $saida[$chave] = max((int) ($p['min'] ?? PHP_INT_MIN), min((int) ($p['max'] ?? PHP_INT_MAX), $n));

                continue;
            }
            $t = is_string($v) ? $v : (string) $p['padrao'];
            $t = (string) preg_replace('/[^\p{L}\p{N} ]+/u', ' ', $t);
            $t = trim((string) preg_replace('/\s+/u', ' ', $t));
            $saida[$chave] = mb_substr($t, 0, (int) ($p['max'] ?? 60));
        }

        return $saida;
    }

    /**
     * @param  array<string, int|string>  $args  já conferidos por {@see argumentos()}
     * @return array{resumo: string, colunas: list<string>, linhas: list<list<string>>, chaves: list<string|null>, de_onde: string}
     */
    public function ler(int $businessId, string $nome, array $args, CarbonImmutable $hoje): array
    {
        if ($businessId <= 0) {
            throw new \InvalidArgumentException('business_id obrigatório nas ferramentas do trabalhador.');
        }

        return $this->ferramenta($nome)->ler($businessId, $args, $hoje);
    }
}

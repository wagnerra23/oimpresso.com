<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;

/** Os números que o contador mandou contra os da tela, linha por linha, com as diferenças (US-FIN-105). Nada é gravado. */
final class ConferirComContador extends ConsultaDoResultado
{
    public function chave(): string
    {
        return 'conferir_com_contador';
    }

    public function campos(int $biz): array
    {
        return [['nome' => 'mes', 'rotulo' => 'Mês', 'tipo' => 'mes', 'obrigatorio' => true, 'padrao' => now()->subMonthNoOverflow()->format('Y-m')],
            ['nome' => 'contador', 'rotulo' => 'Números do contador, sem sinal (deixe em branco o que ele não mandou)', 'tipo' => 'pares', 'opcoes' => $this->opcoes($biz)]];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [$mes] = self::mesInteiro($d);
        $nossos = self::linhas($biz, $mes);
        $porPlano = app(\Modules\Financeiro\Services\DreService::class);
        $linhas = [];
        $diferentes = 0;
        $textos = array_column($this->opcoes($biz), 'texto', 'id');
        foreach ((array) ($d['contador'] ?? []) as $id => $valor) {
            if ($valor === null || $valor === '' || ! isset($textos[$id])) {
                continue;
            }
            $lido = \Modules\Financeiro\Http\Requests\ValorDigitado::ler($valor);
            if (! is_numeric($lido)) {
                throw new \DomainException(\Modules\Financeiro\Http\Requests\ValorDigitado::MENSAGEM);
            }
            $deles = self::centavos($lido);
            $aqui = abs(str_starts_with((string) $id, 'linha:')
                ? ($nossos[$textos[$id]]['centavos'] ?? 0)
                : $porPlano->totalDoPlano($biz, $mes, (int) substr((string) $id, 6)));
            $diferentes += $aqui === $deles ? 0 : 1;
            $linhas[] = [$textos[$id], self::reais($aqui), self::reais($deles), $aqui === $deles ? 'Igual' : self::reais($aqui - $deles)];
        }
        if ($linhas === []) {
            throw new \DomainException('Preencha ao menos um número do contador.');
        }

        return $this->quadro(['Linha', 'Aqui', 'Contador', 'Diferença'], $linhas, [['Linhas conferidas', (string) count($linhas)], ['Com diferença', (string) $diferentes]]);
    }

    /** @return list<array{id: string, texto: string}> */
    private function opcoes(int $biz): array
    {
        return [...array_map(fn (array $s) => ['id' => 'linha:'.$s['id'], 'texto' => $s['texto']], self::secoes()),
            ['id' => 'linha:receita_liquida', 'texto' => 'Receita líquida'], ['id' => 'linha:lucro_bruto', 'texto' => 'Lucro bruto'], ['id' => 'linha:resultado', 'texto' => 'Resultado operacional'],
            ...array_map(fn (array $p) => ['id' => 'plano:'.$p['id'], 'texto' => $p['texto']], $this->opcoesDePlanos($biz, ['receita', 'despesa', 'custo']))];
    }
}

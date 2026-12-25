<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Modules\Financeiro\Services\Conciliacao\CartaoNoExtrato;

/** O que a operadora deve depositar por dia, já sem a taxa, contra o que apareceu no extrato (US-FIN-101). */
final class ConferirCartao extends Consulta
{
    public function chave(): string
    {
        return 'cartao';
    }

    public function campos(int $biz): array
    {
        return [
            ['nome' => 'mes', 'rotulo' => 'Mês do depósito', 'tipo' => 'mes', 'obrigatorio' => true, 'padrao' => now()->format('Y-m')],
            ['nome' => 'conta', 'rotulo' => 'Conta onde cai', 'tipo' => 'escolha', 'obrigatorio' => true, 'opcoes' => $this->opcoesDeContas($biz)],
            ['nome' => 'texto', 'rotulo' => 'Como a operadora aparece no extrato', 'tipo' => 'texto', 'obrigatorio' => true, 'dica' => 'Um pedaço do texto da linha, como o nome da operadora.'],
        ];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [, $de, $ate] = self::mesInteiro($d);
        $conta = $this->contaDaEmpresa($biz, $d['conta'] ?? 0);
        ['bruto' => $bruto, 'liquido' => $esperado, 'caiu' => $caiu] = app(CartaoNoExtrato::class)->doPeriodo($biz, $conta, (string) ($d['texto'] ?? ''), $de, $ate);
        $dias = array_unique([...array_keys($esperado), ...array_keys($caiu)]);
        sort($dias);
        $linhas = array_map(function (string $dia) use ($bruto, $esperado, $caiu): array {
            [$e, $c] = [$esperado[$dia] ?? 0, $caiu[$dia] ?? 0];

            return [self::dia($dia), self::reais($bruto[$dia] ?? 0), self::reais($e), self::reais($c), $e === $c ? 'Confere' : ($dia > now()->toDateString() ? 'Ainda vai cair' : ($c < $e ? 'Faltam ' : 'Sobram ').self::reais(abs($e - $c)))];
        }, $dias);

        return $this->quadro(['Cai em', 'Vendido no cartão', 'Deve cair', 'Caiu', 'Situação'], $linhas,
            [['Taxa da operadora', self::reais(array_sum($bruto) - array_sum($esperado))], ['Deve cair no mês', self::reais(array_sum($esperado))], ['Caiu no mês', self::reais(array_sum($caiu))]],
            ['Fim de semana e feriado empurram o depósito: confira a soma de dois dias vizinhos antes de reclamar com a operadora.']);
    }
}

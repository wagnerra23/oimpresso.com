<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;

/** Conta combinada em outra moeda (US-FIN-101): lança em reais pela cotação do dia e guarda o valor na moeda. A variação sai em "Atualizar pela cotação". */
final class ContaEmMoeda extends Rotina
{
    public const MOEDAS = ['USD' => 'Dólar', 'EUR' => 'Euro', 'GBP' => 'Libra', 'ARS' => 'Peso argentino', 'PYG' => 'Guarani', 'CNY' => 'Yuan'];

    public function chave(): string
    {
        return 'moeda';
    }

    public function paraFazer(): array
    {
        return ['financeiro.lancamentos.create'];
    }

    public function campos(int $biz): array
    {
        return [
            ['nome' => 'tipo', 'rotulo' => 'Conta a', 'tipo' => 'escolha', 'obrigatorio' => true, 'padrao' => 'pagar', 'opcoes' => [['id' => 'pagar', 'texto' => 'Pagar'], ['id' => 'receber', 'texto' => 'Receber']]],
            ['nome' => 'pessoa', 'rotulo' => 'Pessoa', 'tipo' => 'escolha', 'obrigatorio' => true, 'opcoes' => $this->opcoesDeContatos($biz, ['customer', 'supplier', 'both'])],
            ['nome' => 'moeda', 'rotulo' => 'Moeda', 'tipo' => 'escolha', 'obrigatorio' => true, 'opcoes' => self::moedas()],
            ['nome' => 'valor', 'rotulo' => 'Valor na moeda', 'tipo' => 'numero', 'obrigatorio' => true],
            ['nome' => 'cotacao', 'rotulo' => 'Cotação em reais', 'tipo' => 'numero', 'obrigatorio' => true],
            ['nome' => 'vencimento', 'rotulo' => 'Vence em', 'tipo' => 'data', 'obrigatorio' => true],
            ['nome' => 'plano', 'rotulo' => 'Plano de contas', 'tipo' => 'escolha', 'opcoes' => $this->opcoesDePlanos($biz, ['receita', 'despesa', 'custo'])],
        ];
    }

    /** @return list<array{id: string, texto: string}> */
    public static function moedas(): array
    {
        return array_map(fn (string $id, string $t) => ['id' => $id, 'texto' => $t], array_keys(self::MOEDAS), self::MOEDAS);
    }

    public static function cotacao(array $d): float
    {
        $c = round((float) ($d['cotacao'] ?? 0), 6);

        return $c > 0 && $c < 100000 ? $c : throw new \DomainException('Informe a cotação.');
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [$pessoa, $moeda, $valor, $cotacao, $reais, $venc] = $this->conta($biz, $d);

        return $this->quadro(['Pessoa', 'Valor na moeda', 'Cotação', 'Vence em', 'Em reais'], [[$pessoa, "{$moeda} ".number_format($valor, 2, ',', '.'), number_format($cotacao, 4, ',', '.'), $venc->format('d/m/Y'), self::reais($reais)]]);
    }

    public function fazer(int $biz, array $d, User $quem): string
    {
        [$pessoa, $moeda, $valor, $cotacao, $reais, $venc] = $this->conta($biz, $d);
        $t = $this->lancar($biz, $d['tipo'], $reais, $pessoa, $venc->toDateString(), $quem, ['cliente_id' => (int) $d['pessoa'], 'plano_conta_id' => $this->planoDaEmpresa($biz, $d['plano'] ?? null),
            'observacoes' => "{$moeda} ".number_format($valor, 2, ',', '.').' à cotação de '.number_format($cotacao, 4, ',', '.'), 'metadata' => ['moeda' => $moeda, 'valor_na_moeda' => $valor, 'cotacao' => $cotacao]]);

        return "Conta {$t->numero}: ".self::reais($reais).'.';
    }

    /** @return array{0: string, 1: string, 2: float, 3: float, 4: int, 5: \Carbon\CarbonImmutable} */
    private function conta(int $biz, array $d): array
    {
        $p = $this->contatoDaEmpresa($biz, $d['pessoa'] ?? 0);
        $valor = round((float) ($d['valor'] ?? 0), 2);
        $cotacao = self::cotacao($d);
        $reais = (int) round($valor * $cotacao * 100);
        if (! isset(self::MOEDAS[$d['moeda'] ?? '']) || ! in_array($d['tipo'] ?? '', ['pagar', 'receber'], true) || $reais < 1) {
            throw new \DomainException('Escolha o tipo, a moeda e o valor.');
        }

        return [(string) ($p->name ?: $p->supplier_business_name), $d['moeda'], $valor, $cotacao, $reais, self::data($d, 'vencimento')];
    }
}

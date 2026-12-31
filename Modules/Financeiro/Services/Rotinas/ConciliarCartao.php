<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Modules\Financeiro\Services\Conciliacao\CartaoNoExtrato;
use Modules\Financeiro\Services\Conciliacao\ConciliacaoComBaixa;

/**
 * Concilia o depósito da operadora do cartão (US-FIN-106): a linha do extrato que fecha com o vendido menos a taxa fica
 * resolvida, e a taxa vira despesa paga. O que não fecha no centavo fica para a pessoa olhar.
 */
final class ConciliarCartao extends Rotina
{
    public function chave(): string
    {
        return 'cartao';
    }

    public function paraFazer(): array
    {
        return ['financeiro.conciliacao.manage'];
    }

    public function nome(): string
    {
        return 'Conciliar o cartão';
    }

    public function descricao(): string
    {
        return 'Dá por resolvido o depósito que fecha com as vendas e lança a taxa da operadora como despesa.';
    }

    public function campos(int $biz): array
    {
        return app(ConferirCartao::class)->campos($biz);
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [$grupos] = $this->conta($biz, $d);
        $taxa = fn (array $g): int => $g['bruto'] - $g['liquido'];

        return $this->quadro(['Caiu em', 'Vendido no cartão', 'Taxa', 'Depósito', 'Linhas do extrato'],
            array_map(fn (array $g) => [self::dia($g['ate']), self::reais($g['bruto']), self::reais($taxa($g)), self::reais($g['liquido']), (string) count($g['linhas'])], $grupos),
            [['Depósitos que fecham', (string) count($grupos)], ['Taxa a lançar', self::reais(array_sum(array_map($taxa, $grupos)))]],
            ['Só entra o que fecha no centavo. O resto aparece em "Cartão: taxa e prazo", com a diferença. Para desfazer, reabra a linha na Conciliação.']);
    }

    public function fazer(int $biz, array $d, User $quem): string
    {
        [$grupos, $texto] = $this->conta($biz, $d);
        if ($grupos === []) {
            throw new \DomainException('Nenhum depósito do mês fecha com as vendas e está sem conciliar.');
        }
        $taxas = 0;
        foreach ($grupos as $g) {
            $taxas += $g['bruto'] - $g['liquido'];
            app(ConciliacaoComBaixa::class)->depositoDoCartao($biz, $g['linhas'], $g['bruto'] - $g['liquido'], $texto, (int) $quem->id);
        }

        return count($grupos).' depósito(s) do cartão conciliado(s). Taxa lançada: '.self::reais($taxas).'.';
    }

    /** @return array{0: list<array{de: string, ate: string, bruto: int, liquido: int, linhas: list<array{origem: string, id: int, valor: int, livre: bool}>}>, 1: string} */
    private function conta(int $biz, array $d): array
    {
        [, $de, $ate] = self::mesInteiro($d);
        $texto = trim((string) ($d['texto'] ?? ''));

        return [CartaoNoExtrato::queFecham(app(CartaoNoExtrato::class)->doPeriodo($biz, $this->contaDaEmpresa($biz, $d['conta'] ?? 0), $texto, $de, $ate)), $texto];
    }
}

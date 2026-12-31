<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

/** A partir de que valor a conta a pagar pede aprovação, e como voltar a não pedir (US-FIN-101). A trava está em `AlcadaDePagamento`. */
final class Alcada extends Regra
{
    private const PEDIR = 'pedir';

    private const TIRAR = 'tirar';

    public function chave(): string
    {
        return 'alcada';
    }

    public function campos(int $biz): array
    {
        return [
            ['nome' => 'acao', 'rotulo' => 'O que fazer', 'tipo' => 'escolha', 'padrao' => self::PEDIR,
                'opcoes' => [['id' => self::PEDIR, 'texto' => 'Pedir aprovação a partir de um valor'], ['id' => self::TIRAR, 'texto' => 'Tirar o limite']]],
            ['nome' => 'limite', 'rotulo' => 'Pedir aprovação a partir de', 'tipo' => 'valor', 'padrao' => ($this->atual($biz)['limite'] ?? 0) ?: null,
                'dica' => 'Quem lançou a conta não aprova a própria. Confira se há outra pessoa com permissão de aprovar.'],
        ];
    }

    public function previa(int $biz, array $d, \App\User $quem): array
    {
        $p = parent::previa($biz, $d, $quem);
        if (($d['acao'] ?? '') === self::TIRAR) {
            $p['avisos'][] = 'As contas novas deixam de pedir aprovação. As que já esperam aprovação continuam esperando, mas sem limite quem lançou uma delas passa a poder aprová-la.';
        }

        return $p;
    }

    protected function regra(int $biz, array $d): array
    {
        if (($d['acao'] ?? '') === self::TIRAR) {
            return ($this->atual($biz)['limite'] ?? 0) > 0 ? ['limite' => 0] : throw new \DomainException('A empresa já está sem limite.');
        }
        $limite = self::centavos($d['limite'] ?? 0);

        return $limite >= 1 ? ['limite' => $limite / 100] : throw new \DomainException('Informe o valor do limite. Para não pedir mais aprovação, escolha "Tirar o limite".');
    }

    protected function dizer(array $r): array
    {
        return [['Pede aprovação a partir de', self::centavos($r['limite']) > 0 ? self::reais(self::centavos($r['limite'])) : 'Sem limite']];
    }
}

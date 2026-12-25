<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

/** A partir de que valor a conta a pagar pede aprovação (US-FIN-101). A trava está em `AlcadaDePagamento`. */
final class Alcada extends Regra
{
    public function chave(): string
    {
        return 'alcada';
    }

    public function campos(int $biz): array
    {
        return [['nome' => 'limite', 'rotulo' => 'Pedir aprovação a partir de', 'tipo' => 'valor', 'obrigatorio' => true, 'padrao' => $this->atual($biz)['limite'] ?? null,
            'dica' => 'Quem lançou a conta não aprova a própria. Confira se há outra pessoa com permissão de aprovar.']];
    }

    protected function regra(int $biz, array $d): array
    {
        $limite = self::centavos($d['limite'] ?? 0);

        return $limite >= 1 ? ['limite' => $limite / 100] : throw new \DomainException('Informe o valor do limite.');
    }

    protected function dizer(array $r): array
    {
        return [['Pede aprovação a partir de', self::reais(self::centavos($r['limite']))]];
    }
}

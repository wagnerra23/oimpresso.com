<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro;

/** Rotina que só guarda uma regra da empresa, nas opções da própria função (US-FIN-101). */
abstract class Regra extends Rotina
{
    /** @param array<string, mixed> $d @return array<string, mixed> já conferido */
    abstract protected function regra(int $biz, array $d): array;

    /** @param array<string, mixed> $r @return list<array{0: string, 1: string}> */
    abstract protected function dizer(array $r): array;

    public function permissoes(): array
    {
        return ['business_settings.access'];
    }

    public function paraFazer(): array
    {
        return ['business_settings.access'];
    }

    /** @return array<string, mixed> */
    protected function atual(int $biz): array
    {
        return app(RecursosDoFinanceiro::class)->opcoes($biz, $this->chave());
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        $antes = $this->atual($biz);
        $antes = $antes === [] ? [] : array_column($this->dizer($antes), 1, 0);

        return $this->quadro(['Regra', 'Hoje', 'Fica'], array_map(fn (array $l) => [$l[0], $antes[$l[0]] ?? 'Sem regra', $l[1]], $this->dizer($this->regra($biz, $d))));
    }

    public function fazer(int $biz, array $d, User $quem): string
    {
        $r = $this->regra($biz, $d);
        app(RecursosDoFinanceiro::class)->definir($biz, $this->chave(), true, (int) $quem->id, $r);

        return implode('; ', array_map(fn (array $l) => "{$l[0]}: {$l[1]}", $this->dizer($r))).'.';
    }
}

<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Gerente\Receitas;

use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Trabalho;
use Modules\Forja\Services\Motor\Gerente\Passos;

/**
 * Aviso de lembrete, rotina ou vigia: o gerente avisou (passo feito, com o que disse) e o próximo
 * passo é do dono (ligar pro fornecedor, ver quem está devendo, ver o estoque da lona).
 *
 * O dono marca "Feito" na tela. Aviso que ninguém marcou fecha sozinho depois de
 * `gerente_aviso_dias` (o assunto já passou), e o aviso seguinte da mesma rotina fecha o anterior
 * ({@see \Modules\Forja\Services\Motor\Gerente\TrabalhosDoGerente::criarAviso}).
 */
final class AvisoReceita implements ReceitaDeTrabalho
{
    public const TIPO = 'aviso';

    public function tipo(): string
    {
        return self::TIPO;
    }

    /** @return list<array<string, mixed>> */
    public static function passosIniciais(string $oQueAvisou, string $paraODono, CarbonImmutable $quando): array
    {
        $passos = [
            Passos::novo('avisar', 'Avisar você', Passos::GERENTE),
            Passos::novo('fazer', $paraODono, Passos::DONO),
        ];

        return Passos::feito($passos, 0, $oQueAvisou, null, $quando);
    }

    public function avancar(Trabalho $trabalho, array $passos, CarbonImmutable $hoje): array
    {
        $i = Passos::atual($passos);
        if ($i === null) {
            return $passos;
        }
        $dias = max(1, (int) config('projectmgmt.motor.gerente_aviso_dias', 7));
        $criado = CarbonImmutable::parse((string) $trabalho->created_at);
        if ($hoje->startOfDay()->greaterThanOrEqualTo($criado->startOfDay()->addDays($dias))) {
            return Passos::encerrar($passos, $i, 'Fechado sozinho depois de '.$dias.' dias.');
        }

        return $passos;
    }
}

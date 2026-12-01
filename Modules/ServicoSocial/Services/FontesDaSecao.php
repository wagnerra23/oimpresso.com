<?php

namespace Modules\ServicoSocial\Services;

use Modules\ServicoSocial\Contracts\FonteDaSecao;
use Modules\ServicoSocial\Entities\Secao;
use Throwable;

/**
 * Resolve a fonte de cada seção pela config `servicosocial.secoes.<profissão>.fonte`. Módulos que
 * ainda não existem (Medicina, Psicologia, TerapiaOcupacional — lotes 2 e 3) ficam sem fonte: a
 * seção é texto livre e passa a receber os dados quando a classe do módulo for registrada.
 */
class FontesDaSecao
{
    public function temFonte(string $profissao): bool
    {
        return $this->fonte($profissao) !== null;
    }

    /** @return array{titulo: string, referencia: string, itens: list<array{rotulo: string, valor: string}>}|null */
    public function resumo(string $profissao, int $businessId, int $pacienteId): ?array
    {
        $fonte = $this->fonte($profissao);
        if ($fonte === null) {
            return null;
        }
        try {
            return $fonte->resumo($businessId, $pacienteId);
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    private function fonte(string $profissao): ?FonteDaSecao
    {
        $classe = Secao::config($profissao)['fonte'] ?? null;
        if (! is_string($classe) || ! class_exists($classe)) {
            return null;
        }
        $obj = app($classe);

        return $obj instanceof FonteDaSecao && (! method_exists($obj, 'disponivel') || $obj->disponivel()) ? $obj : null;
    }
}

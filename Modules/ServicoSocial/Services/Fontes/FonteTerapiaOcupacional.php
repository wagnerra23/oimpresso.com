<?php

namespace Modules\ServicoSocial\Services\Fontes;

use Modules\ServicoSocial\Contracts\FonteDaSecao;
use Modules\TerapiaOcupacional\Services\SecaoFuncionalDoLaudo;
use Modules\TerapiaOcupacional\Services\TerapiaOcupacionalAcesso;

/**
 * Seção da terapia ocupacional lida do Modules/TerapiaOcupacional pelo serviço do dono (ADR 0461 D5 ·
 * US-SS-003 · US-TO-011). Traz a evidência funcional — autocuidado, trabalho e locomoção — com a série
 * histórica dos instrumentos (WHODAS 2.0, Barthel, Lawton) e os códigos CIF. Nunca a tabela `to_*`.
 *
 * Empresa sem o pacote da TO → null: a seção fica em texto livre do profissional.
 */
class FonteTerapiaOcupacional implements FonteDaSecao
{
    public function disponivel(): bool
    {
        return class_exists(SecaoFuncionalDoLaudo::class);
    }

    public function resumo(int $businessId, int $pacienteId): ?array
    {
        if (! $this->disponivel() || ! app(TerapiaOcupacionalAcesso::class)->pacoteAtivo($businessId)) {
            return null;
        }
        $secao = app(SecaoFuncionalDoLaudo::class)->resumo($businessId, $pacienteId);
        if ($secao === null) {
            return null;
        }

        return [
            'titulo' => $secao['titulo'],
            'referencia' => $secao['referencia'],
            'itens' => array_merge($secao['itens'], [['rotulo' => 'Aviso', 'valor' => $secao['aviso']]]),
        ];
    }
}
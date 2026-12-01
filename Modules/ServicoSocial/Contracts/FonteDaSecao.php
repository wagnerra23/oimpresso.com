<?php

namespace Modules\ServicoSocial\Contracts;

/**
 * Fonte dos dados de uma seção do laudo conjunto (US-SS-003). Cada módulo de profissão entrega a
 * sua implementação, lendo os próprios dados pelo próprio Model (ADR 0461 D5). Sem implementação,
 * a seção é texto livre do profissional.
 */
interface FonteDaSecao
{
    /**
     * Resumo para a seção, ou null quando o módulo não tem nada deste paciente.
     *
     * @return array{titulo: string, referencia: string, itens: list<array{rotulo: string, valor: string}>}|null
     */
    public function resumo(int $businessId, int $pacienteId): ?array;
}

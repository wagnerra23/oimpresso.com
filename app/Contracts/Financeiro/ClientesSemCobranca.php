<?php

declare(strict_types=1);

namespace App\Contracts\Financeiro;

/**
 * Cliente que a empresa decidiu NÃO cobrar agora (ex.: negociação aberta com o dono).
 *
 * A régua de cobrança do Financeiro pergunta antes de mandar mensagem ou criar tarefa. Quem sabe
 * a resposta é a regra do dono "não cobrar este cliente" (Forja · motor, `forja_motor_regras_cliente`),
 * que implementa e registra no provider dele. O Financeiro não importa classe da Forja.
 *
 * Sem a Forja vale {@see Nulo\CobraTodosOsClientes}: ninguém fica de fora.
 * Tier 0 (ADR 0093): `businessId` vem do chamador e entra em toda consulta.
 */
interface ClientesSemCobranca
{
    public function naoCobrar(int $businessId, int $contatoId): bool;
}

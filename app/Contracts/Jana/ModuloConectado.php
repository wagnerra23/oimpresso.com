<?php

declare(strict_types=1);

namespace App\Contracts\Jana;

use Illuminate\Contracts\Auth\Access\Authorizable;

/**
 * Um módulo se apresenta à Jana, o módulo central, e entrega as configurações dele para ela gerenciar
 * (ADR 0501). Passo a passo: `memory/requisitos/Jana/RUNBOOK-conectar-modulo.md`.
 *
 * Uma classe por módulo, marcada com {@see self::TAG} no ServiceProvider do próprio módulo. O módulo
 * depende só de `app/Contracts`, nunca de `Modules\Jana`; desligado, ele some da Jana sozinho.
 *
 * A Jana mostra, confere e registra; quem guarda é o módulo, no mesmo lugar que a tela dele usa. Assim
 * as duas telas nunca discordam.
 *
 * O que toda implementação garante:
 *  - SÓ A EMPRESA PEDIDA: `$businessId` entra em toda leitura e escrita (Tier 0, ADR 0093). Nada de
 *    sessão nem `auth()`: a Jana também chama fora da web.
 *  - A MESMA PERMISSÃO da tela de configurações do módulo, nunca mais frouxa.
 *  - Salvar um ajuste não mexe nos outros.
 */
interface ModuloConectado
{
    public const TAG = 'jana.modulo-conectado';

    /** Nome da pasta em `Modules/`. Ex.: `Manufacturing`. */
    public function modulo(): string;

    /** Como a pessoa conhece o módulo. Ex.: `Fabricação`. */
    public function nome(): string;

    /** A empresa tem o módulo e esta pessoa pode configurá-lo? */
    public function podeConfigurar(Authorizable $usuario, int $businessId): bool;

    /** @return list<Ajuste> com o valor de agora */
    public function ajustes(int $businessId): array;

    /** `$valor` já chega conferido por {@see Ajuste::conferir()}. */
    public function salvar(int $businessId, string $chave, bool|int|string $valor): void;

    /** Endereço da tela completa de configurações, quando há o que não cabe em ajuste simples. */
    public function telaCompleta(): ?string;
}

<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\EmailEAgenda;

/**
 * O provedor recusou o token (revogado, senha trocada, consentimento tirado): só o dono resolve,
 * conectando de novo. Falha passageira (rede, 5xx, tempo esgotado) NÃO é isto: tenta na próxima rodada.
 */
final class TokenRecusado extends \RuntimeException {}

<?php

declare(strict_types=1);

namespace Modules\LinhaCuidado\Services\Evolucao;

use RuntimeException;

/** Publicação no plano recusada (sem consentimento, autor fora da equipe, texto vazio). */
final class PublicacaoRecusada extends RuntimeException {}

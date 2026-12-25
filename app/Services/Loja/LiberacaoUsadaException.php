<?php

declare(strict_types=1);

namespace App\Services\Loja;

/** Duas vendas tentaram usar a mesma liberação. A mensagem vai para a pessoa. */
final class LiberacaoUsadaException extends \RuntimeException {}

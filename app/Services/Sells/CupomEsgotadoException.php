<?php

declare(strict_types=1);

namespace App\Services\Sells;

/** O último uso do cupom foi gasto por outra venda enquanto esta era gravada. A mensagem vai para a pessoa. */
final class CupomEsgotadoException extends \RuntimeException {}

<?php

declare(strict_types=1);

namespace App\Exceptions;

use Exception;

/**
 * A edição da venda muda ou tira um item cuja OS já começou a ser feita (UC-V467). Nada é gravado: trocar a medida
 * na venda com a peça na máquina deixaria a produção fazendo uma coisa e a venda cobrando outra.
 */
class ProducaoJaComecou extends Exception
{
}

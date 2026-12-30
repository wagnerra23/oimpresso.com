<?php

declare(strict_types=1);

namespace App\Exceptions;

use Exception;

/**
 * Outra pessoa gravou a mesma venda entre a leitura e a trava desta gravação (UC-VNUM-04). Nada foi
 * gravado. Não se repete sozinho: quem está na tela decidiu olhando a situação de antes.
 */
class VendaMudou extends Exception
{
    public function __construct()
    {
        parent::__construct('Outra pessoa acabou de gravar esta venda, e a sua alteração não foi feita. Abra de novo e confira.');
    }
}

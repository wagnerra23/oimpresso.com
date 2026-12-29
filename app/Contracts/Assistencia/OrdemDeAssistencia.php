<?php

declare(strict_types=1);

namespace App\Contracts\Assistencia;

/**
 * A OS de assistência vista pelo núcleo: o que a reserva e a baixa de peças precisam saber dela.
 *
 * O módulo Repair implementa (`JobSheet`) e registra no próprio ServiceProvider; a seta fica módulo → núcleo
 * (DependencyDirectionTest). Sem o módulo não há OS: quem precisa do tipo pergunta antes com `app()->bound()`.
 *
 * @phpstan-require-extends \Illuminate\Database\Eloquent\Model
 */
interface OrdemDeAssistencia
{
    /**
     * O que a venda desta OS leva e de que local baixa. Não grava nada.
     *
     * @return array{servico:float, pecas:list<array{product_id:int,variation_id:int,nome:string,tipo:string,quantidade:float,preco:float,total:float}>, total_pecas:float, total:float, local_id:?int}
     */
    public function contaDaVenda(): array;
}

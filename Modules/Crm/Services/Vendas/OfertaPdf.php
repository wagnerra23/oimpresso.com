<?php

declare(strict_types=1);

namespace Modules\Crm\Services\Vendas;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;

/** PDF da proposta: o mesmo conteúdo da página do cliente, nunca custo nem limite de desconto. */
final class OfertaPdf
{
    /** @param array<string, mixed> $documento */
    public static function gerar(array $documento): \Symfony\Component\HttpFoundation\Response
    {
        return Pdf::loadView('crm::vendas.proposta', ['p' => $documento, 'gerado_em' => Carbon::now()->format('d/m/Y H:i')])->setPaper('a4')->stream("proposta-{$documento['numero']}-v{$documento['versao']}.pdf");
    }
}

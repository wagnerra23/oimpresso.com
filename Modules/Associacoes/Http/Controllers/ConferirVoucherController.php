<?php

declare(strict_types=1);

namespace Modules\Associacoes\Http\Controllers;

use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Modules\Associacoes\Services\VouchersDosParceiros;

/**
 * Conferência do voucher de parceiro pelo QR (US-ASSOC-048). Pública: o parceiro que confere não tem
 * login. Mesmo desenho da conferência da carteirinha: throttle na rota, `noindex`, `no-store`, só as
 * iniciais e o número da carteirinha. Código que não existe ou associado desligado: 404 "não confere".
 */
class ConferirVoucherController extends Controller
{
    private const VIEW = __DIR__.'/../../Resources/views/conferir-voucher.blade.php';

    public function __construct(private readonly VouchersDosParceiros $vouchers) {}

    public function show(string $codigo): Response
    {
        $v = $this->vouchers->conferir($codigo);

        return response(view()->file(self::VIEW, ['v' => $v])->render(), $v === null ? 404 : 200)
            ->header('Cache-Control', 'no-store, private')->header('X-Robots-Tag', 'noindex');
    }
}

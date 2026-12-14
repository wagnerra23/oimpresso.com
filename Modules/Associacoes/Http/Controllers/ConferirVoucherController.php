<?php

declare(strict_types=1);

namespace Modules\Associacoes\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use InvalidArgumentException;
use Illuminate\Routing\Controller;
use Modules\Associacoes\Services\VouchersDosParceiros;

/**
 * Conferência do voucher de parceiro pelo QR (US-ASSOC-048). Pública: o parceiro que confere não tem
 * login. Mesmo desenho da conferência da carteirinha: throttle na rota, `noindex`, `no-store`, só as
 * iniciais e o número da carteirinha. Código que não existe ou associado desligado: 404 "não confere".
 *
 * O parceiro marca o voucher como usado na mesma página (US-ASSOC-049), digitando o código de uso de
 * 6 números que só o associado tem. Sem login do parceiro: a prova de que o associado está ali é o
 * código. Errado → 422 com a frase; certo → "Uso registrado" e o voucher não vale mais.
 */
class ConferirVoucherController extends Controller
{
    private const VIEW = __DIR__.'/../../Resources/views/conferir-voucher.blade.php';

    public function __construct(private readonly VouchersDosParceiros $vouchers) {}

    public function show(string $codigo): Response
    {
        return $this->pagina($codigo);
    }

    public function usar(Request $request, string $codigo): Response
    {
        $confirmacao = (string) $request->input('codigo_uso', '');
        try {
            $this->vouchers->marcarUsado($codigo, $confirmacao);
        } catch (InvalidArgumentException $e) {
            return $this->pagina($codigo, ['erro' => $e->getMessage()], 422);
        }

        return $this->pagina($codigo, ['sucesso' => 'Uso registrado. Este voucher não vale mais.']);
    }

    /** @param array<string, string> $recado */
    private function pagina(string $codigo, array $recado = [], ?int $status = null): Response
    {
        $v = $this->vouchers->conferir($codigo);

        return response(view()->file(self::VIEW, ['v' => $v, 'codigo' => $codigo] + $recado + ['erro' => null, 'sucesso' => null])->render(), $v === null ? 404 : ($status ?? 200))
            ->header('Cache-Control', 'no-store, private')->header('X-Robots-Tag', 'noindex');
    }
}

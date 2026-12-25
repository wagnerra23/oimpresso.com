<?php

declare(strict_types=1);

namespace Modules\Fiscal\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Fiscal\Services\RoteiroDeTeste;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Modules\NfeBrasil\Support\NotaDeTeste;

/** POST /fiscal/acoes/teste/{passo}: um passo do roteiro na homologação da SEFAZ. Nunca vai à produção. */
class NotasDeTesteController extends Controller
{
    public function __invoke(Request $request, RoteiroDeTeste $roteiro, string $passo): JsonResponse
    {
        abort_unless(self::pode(), 403, 'Exige fiscal.config.ambiente');
        $biz = (int) $request->session()->get('user.business_id');
        abort_unless($biz > 0 && FuncoesDoFiscal::ligada($biz, 'notas_de_teste') && isset(RoteiroDeTeste::PASSOS[$passo]), 404);

        $r = $roteiro->rodar($biz, $passo);
        activity('fiscal.config')->causedBy($request->user())
            ->withProperties(['business_id' => $biz, 'passo' => $passo, 'ok' => $r['ok']])->log('nota_de_teste.passo');

        return response()->json($r);
    }

    /** @return array{serie:string,passos:list<array<string,mixed>>}|null null = desligada ou sem permissão */
    public static function payload(int $businessId): ?array
    {
        if (! self::pode() || ! FuncoesDoFiscal::ligada($businessId, 'notas_de_teste')) {
            return null;
        }
        $feitos = RoteiroDeTeste::resultados($businessId);

        return ['serie' => NotaDeTeste::SERIE, 'passos' => array_map(
            fn (string $chave, string $texto) => ['chave' => $chave, 'texto' => $texto, 'resultado' => $feitos[$chave] ?? null],
            array_keys(RoteiroDeTeste::PASSOS),
            RoteiroDeTeste::PASSOS,
        )];
    }

    private static function pode(): bool
    {
        $u = auth()->user();

        return $u !== null && ($u->can('superadmin') || $u->can('fiscal.config.ambiente'));
    }
}

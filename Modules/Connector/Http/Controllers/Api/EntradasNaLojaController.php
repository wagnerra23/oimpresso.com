<?php

declare(strict_types=1);

namespace Modules\Connector\Http\Controllers\Api;

use App\Services\Loja\EntradasNaLoja;
use App\Services\Loja\LojaDoUsuario;
use App\Services\Loja\RegrasDaLoja;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * @group Entradas na loja
 * @authenticated
 *
 * O contador de pessoas manda as entradas (UC-VLOJ-571). As leituras da mesma hora no mesmo envio se somam; mandar a hora de
 * novo troca o número dela, então o contador deve mandar a hora inteira.
 *
 * @bodyParam location_id int required A loja.
 * @bodyParam leituras array required Lista de {"quando": "2026-12-24 14:15", "entradas": 7}, no horário da loja.
 */
class EntradasNaLojaController extends ApiController
{
    public function store(Request $request, EntradasNaLoja $entradas, LojaDoUsuario $lojas, RegrasDaLoja $regras): JsonResponse
    {
        $usuario = $request->user();
        abort_unless((bool) $usuario?->can('sell.create'), 403);
        // A empresa vem do dono do token, nunca do corpo.
        $biz = (int) $usuario->business_id;
        abort_unless($regras->ligada($biz, EntradasNaLoja::CHAVE), 404);
        $d = $request->validate(['location_id' => ['required', Rule::in(array_keys($lojas->lojas($biz)))], 'leituras' => ['required', 'array', 'min:1', 'max:2000'],
            'leituras.*.quando' => ['required', 'date_format:Y-m-d H:i', 'before_or_equal:now'], 'leituras.*.entradas' => ['required', 'integer', 'min:0', 'max:100000']]);
        $leituras = array_values(array_map(fn (array $l) => ['quando' => Carbon::parse($l['quando'])->format('Y-m-d H:i'), 'entradas' => (int) $l['entradas']], $d['leituras']));

        return response()->json(['horas' => $entradas->gravar($biz, (int) $d['location_id'], EntradasNaLoja::porHora($leituras), 'contador', (int) $usuario->id)]);
    }
}

<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\ComunicacaoVisual\Http\Controllers\Concerns\ExigeRecurso;
use Modules\ComunicacaoVisual\Services\MetroDaBobina;
use Modules\ComunicacaoVisual\Services\NumerosDaProducao;
use Modules\ComunicacaoVisual\Services\ReservaDeMaterialDaOs;

/**
 * O material da OS, cada ação com a sua função ligada:
 *   POST /comunicacao-visual/api/os/{os}/reservar-material · POST …/passar-a-vez      reserva_material (US-COMVIS-085)
 *   POST …/os/{os}/metro-da-bobina · POST …/metro-da-bobina/{id}/desfazer            metro_da_bobina  (US-COMVIS-086)
 * Confirmar o metro é de quem aponta a impressão; o resto pede `comvis.os.update_status`. Outra empresa = 404.
 */
class MaterialDaOsController extends Controller
{
    use ExigeRecurso;

    private const MUDAR = ['comvis.os.update_status'];

    public function reservar(int $os, ReservaDeMaterialDaOs $reserva): JsonResponse
    {
        $biz = $this->entrar(ReservaDeMaterialDaOs::FUNCAO, self::MUDAR);

        return $this->tentar(function () use ($biz, $os, $reserva) {
            $reserva->reservar($biz, $os);

            return ['reserva' => $reserva->situacao($biz, $os)];
        });
    }

    public function passarAVez(int $os, ReservaDeMaterialDaOs $reserva): JsonResponse
    {
        $biz = $this->entrar(ReservaDeMaterialDaOs::FUNCAO, self::MUDAR);

        return $this->tentar(function () use ($biz, $os, $reserva) {
            $reserva->passarAVez($biz, $os, (int) auth()->id());

            return ['reserva' => $reserva->situacao($biz, $os)];
        });
    }

    public function metro(Request $request, int $os, MetroDaBobina $bobina): JsonResponse
    {
        $biz = $this->entrar(MetroDaBobina::FUNCAO, [...self::MUDAR, 'comvis.apontamento.create']);
        $d = $request->validate([
            'material_id' => ['required', 'integer', 'min:1'],
            'metros' => ['required', 'numeric', 'gt:0', 'max:99999'],
            'perdidos' => ['nullable', 'numeric', 'gte:0', 'max:99999'],
            'motivo' => ['nullable', Rule::in(NumerosDaProducao::MOTIVOS), Rule::requiredIf(fn () => (float) $request->input('perdidos') > 0)],
            'lote' => ['nullable', 'string', 'max:60'],
            'sobra' => ['nullable', 'numeric', 'gte:0', 'max:99999'],
            'guardar_sobra' => ['nullable', 'boolean'],
            'onde' => ['nullable', 'string', 'max:40'],
            'so_esta' => ['nullable', 'boolean'],
            'falta_imprimir' => ['nullable', 'boolean'],
            'chave' => ['required', 'uuid'],
        ], ['metros.required' => 'Informe quantos metros saíram da bobina.', 'metros.gt' => 'Informe quantos metros saíram da bobina.', 'motivo.required' => 'Diga por que se perdeu material.'],
            ['metros' => 'metros', 'perdidos' => 'metros perdidos', 'sobra' => 'sobra da bobina', 'motivo' => 'motivo da perda']);

        return $this->tentar(function () use ($biz, $os, $d, $bobina) {
            return ['id' => $bobina->registrar($biz, $os, ['material_id' => (int) $d['material_id'], 'metros' => $d['metros'], 'perdidos' => $d['perdidos'] ?? null, 'motivo' => $d['motivo'] ?? null, 'lote' => $d['lote'] ?? null,
                'sobra' => $d['sobra'] ?? null, 'guardar_sobra' => (bool) ($d['guardar_sobra'] ?? false), 'onde' => $d['onde'] ?? null, 'so_esta' => (bool) ($d['so_esta'] ?? false),
                'falta_imprimir' => (bool) ($d['falta_imprimir'] ?? false), 'chave' => (string) $d['chave']], (int) auth()->id())];
        }, 201);
    }

    public function desfazerMetro(int $id, MetroDaBobina $bobina): JsonResponse
    {
        $biz = $this->entrar(MetroDaBobina::FUNCAO, self::MUDAR);

        return $this->tentar(function () use ($biz, $id, $bobina) {
            $bobina->desfazer($biz, $id, (int) auth()->id());

            return ['id' => $id];
        });
    }
}

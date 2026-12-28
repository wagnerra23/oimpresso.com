<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Observers;

use Illuminate\Validation\ValidationException;
use Modules\OficinaAuto\Entities\Vehicle;
use Modules\OficinaAuto\Services\Recursos\AvisosDaAbertura;
use Modules\OficinaAuto\Services\Recursos\RecursosDaOficina;

/** Função `controle`: placa antiga e placa Mercosul do mesmo carro não viram dois cadastros. */
class VehicleObserver
{
    public function saving(Vehicle $v): void
    {
        // `saving` roda antes do `creating` que preenche a empresa: no cadastro novo ela vem da sessão.
        $biz = (int) ($v->business_id ?? session('user.business_id') ?? session('business.id') ?? 0);
        if (! $v->isDirty('plate') || ! app(RecursosDaOficina::class)->ligado($biz, 'controle')) {
            return;
        }
        $outro = app(AvisosDaAbertura::class)->mesmoCarroNoOutroPadrao($biz, (string) $v->plate, $v->exists ? (int) $v->id : null);
        if ($outro !== null) {
            throw ValidationException::withMessages(['plate' => 'Este carro já está cadastrado com a placa '.Vehicle::query()->where('business_id', $biz)->whereKey($outro)->value('plate').'. Troque a placa no cadastro dele.']);
        }
    }
}

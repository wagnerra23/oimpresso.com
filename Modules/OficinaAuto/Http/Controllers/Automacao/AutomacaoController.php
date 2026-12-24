<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Http\Controllers\Automacao;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\OficinaAuto\Http\Controllers\Recursos\RecursoController;
use Modules\OficinaAuto\Services\Automacao\HorariosDaOficina;
use Modules\OficinaAuto\Services\Automacao\MensagensProntas;
use Modules\OficinaAuto\Services\Automacao\PrevisaoDeManutencao;
use Modules\OficinaAuto\Services\Automacao\VigiaDaOficina;
use Modules\OficinaAuto\Services\Recursos\AcompanhamentoDaOs;
use Modules\OficinaAuto\Services\Recursos\ValoresDaOs;

/** Função `automacao`: listas prontas do dia. Nada aqui envia mensagem nem usa IA. */
class AutomacaoController extends RecursoController
{
    public function dia(VigiaDaOficina $vigia): JsonResponse
    {
        $this->exigir('service_order.view');

        return response()->json(['partes' => $vigia->dia($this->empresa())]);
    }

    public function mensagens(MensagensProntas $mensagens): JsonResponse
    {
        $this->exigir('service_order.update');

        return response()->json(['mensagens' => $mensagens->hoje($this->empresa())]);
    }

    public function resolverMensagem(Request $r, MensagensProntas $mensagens): JsonResponse
    {
        $this->exigir('service_order.update');
        $d = $r->validate(['chave' => ['required', 'string', 'max:190'], 'usada' => ['required', 'boolean']]);
        $mensagens->resolver($this->empresa(), $d['chave'], (bool) $d['usada']);

        return $this->ok($d['usada'] ? 'Marcada como enviada por você.' : 'Mensagem dispensada.');
    }

    public function foraDoNormal(VigiaDaOficina $vigia, ValoresDaOs $valores): JsonResponse
    {
        $this->exigir('service_order.view');

        return response()->json(['avisos' => $vigia->foraDoNormal($this->empresa(), $valores->podeVer())]);
    }

    public function repetidos(VigiaDaOficina $vigia): JsonResponse
    {
        $this->exigir('service_order.view');

        return response()->json($vigia->defeitosQueVoltam($this->empresa()));
    }

    public function previsoes(Request $r, PrevisaoDeManutencao $previsao): JsonResponse
    {
        $this->exigir('vehicle.view');

        return response()->json(['previsoes' => $previsao->proximas($this->empresa(), (int) ($r->validate(['dias' => ['nullable', 'integer', 'between:1,365']])['dias'] ?? 60))]);
    }

    public function planoDoAno(int $veiculo, PrevisaoDeManutencao $previsao, ValoresDaOs $valores): JsonResponse
    {
        $this->exigir('vehicle.view');

        return response()->json($valores->filtrar(['meses' => $previsao->doAno($this->empresa(), $veiculo)]));
    }

    public function horarios(Request $r, HorariosDaOficina $horarios): JsonResponse
    {
        $this->exigir('service_order.view');
        $d = $r->validate(['minutos' => ['nullable', 'integer', 'between:15,600'], 'de' => ['nullable', 'date_format:Y-m-d']]);

        return response()->json(['horarios' => $horarios->livres($this->empresa(), (int) ($d['minutos'] ?? 60), $d['de'] ?? null)]);
    }

    public function pedidos(HorariosDaOficina $horarios, AcompanhamentoDaOs $links): JsonResponse
    {
        $this->exigir('service_order.view');

        return response()->json(['pedidos' => $horarios->pedidos($this->empresa()), 'link' => $links->linkDeHorario($this->empresa())]);
    }

    public function aceitar(Request $r, int $pedido, HorariosDaOficina $horarios): JsonResponse
    {
        $this->exigir('service_order.create');

        $d = $r->validate(['inicio' => ['required', 'date_format:Y-m-d\TH:i'], 'box_label' => ['nullable', 'string', 'max:50'], 'mecanico_id' => ['nullable', 'integer']]);

        return $this->ok('Horário marcado. Confirme com o cliente.', ['agendamento' => $horarios->aceitar($this->empresa(), $pedido, $d['inicio'], (int) auth()->id(), array_diff_key($d, ['inicio' => 1]))]);
    }

    public function recusar(int $pedido, HorariosDaOficina $horarios): JsonResponse
    {
        $this->exigir('service_order.create');
        $horarios->recusar($this->empresa(), $pedido);

        return $this->ok('Pedido recusado. Avise o cliente.');
    }
}

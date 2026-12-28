<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * D8 Security Wave 15 — FormRequest extraído de ServiceOrderController::update.
 *
 * Update permite completed_at + delivered_at (não permitidos no store — só aparecem
 * após fluxo de produção/entrega). business_id NUNCA vem do request (ADR 0093).
 *
 * @see Modules\OficinaAuto\Http\Controllers\ServiceOrderController::update
 */
class UpdateServiceOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        return $user->can('superadmin') || $user->can('oficinaauto.service_order.update');
    }

    public function rules(): array
    {
        return [
            // exists ESCOPADO por business (Tier 0 ADR 0093): o `exists:vehicles,id` cru
            // aceitava veículo de outra empresa, e a página pública de aprovação mostrava a placa.
            'vehicle_id'          => [
                'required',
                'integer',
                Rule::exists('vehicles', 'id')->where(
                    fn ($query) => $query->where(
                        'business_id',
                        (int) (session('user.business_id') ?? session('business.id') ?? 0)
                    )
                ),
            ],
            // Cliente (UC-OED-19): a OS pode nascer sem ele, e sem ele concluir não cobra ninguém.
            // exists ESCOPADO por business (Tier 0 ADR 0093). Depois de faturada a OS fica com o
            // cliente da venda: trocar só aqui deixaria a OS e a cobrança em nomes diferentes.
            'contact_id'          => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('contacts', 'id')->where(
                    fn ($query) => $query->where(
                        'business_id',
                        (int) (session('user.business_id') ?? session('business.id') ?? 0)
                    )
                ),
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $order = $this->route('order');
                    if ($order instanceof \Modules\OficinaAuto\Entities\ServiceOrder
                        && $order->transaction_id !== null
                        && (int) $value !== (int) $order->contact_id) {
                        $fail('A OS já gerou a cobrança: o cliente não muda por aqui.');
                    }
                },
            ],
            // transaction_id fora de propósito: o vínculo com a venda é escrito pelo sistema
            // (ServiceOrderObserver ao concluir, CriarOsPorVendaService ao abrir da venda).
            'mileage_at_service'  => ['nullable', 'integer', 'min:0'],
            // Check-in de entrada (US-OFICINA-038/039) — delta protótipo Cowork Nova OS
            'fuel_level_at_entry' => ['nullable', 'integer', 'min:0', 'max:100'],
            'entry_damages'       => ['nullable', 'array'],
            'entry_damages.*'     => ['string', 'max:80'],
            // Gap D1 (2026-12-07): "Concluída" sai do fluxo de etapas, não do select. Concluir
            // gera a venda derivada e baixa o estoque (ServiceOrderObserver); numa OS que está no
            // pipeline FSM isso só acontece pela ação "Concluir serviço" (ConcluirOsOficina). O
            // select aceita manter "concluida" numa OS já concluída (salvar o resto do form) e
            // segue aceitando-a em OS FORA do pipeline (current_stage_id nulo), que não têm etapa
            // por onde passar.
            'status'              => ['required', 'string', 'max:30', function (string $attribute, mixed $value, \Closure $fail): void {
                if ($value !== 'concluida') {
                    return;
                }
                $order = $this->route('order');
                if (! $order instanceof \Modules\OficinaAuto\Entities\ServiceOrder) {
                    return;
                }
                if ($order->status === 'concluida') {
                    return;
                }
                if ($order->getAttribute('current_stage_id') === null) {
                    // Fora do fluxo o select conclui, mas não sem cliente ([W] 2026-12-21): vale o que
                    // está sendo salvo agora, na mesma ordem de quem gera a venda (OS, depois veículo).
                    $previa = $order->replicate(['vehicle_id', 'contact_id'])->unsetRelation('vehicle');
                    $previa->status = $order->status;
                    $previa->contact_id = $this->has('contact_id') ? $this->input('contact_id') : $order->contact_id;
                    $previa->vehicle_id = (int) $this->input('vehicle_id');
                    if (\Modules\OficinaAuto\SideEffects\ConcluirOsOficina::faltaCliente($previa)) {
                        $fail('Informe o cliente para concluir: sem ele a OS não gera cobrança.');
                    }

                    return;
                }
                $fail('Conclua a OS pelo fluxo: botão "Concluir serviço" na etapa Em execução. É ele que gera a venda e baixa o estoque.');
            }],
            'entered_at'          => ['nullable', 'date'],
            'expected_completion' => ['nullable', 'date'],
            'completed_at'        => ['nullable', 'date'],
            'delivered_at'        => ['nullable', 'date'],
            'notes'               => ['nullable', 'string'],
            // Quem faz e onde. Só gente da própria empresa (Tier 0 ADR 0093); login de cliente não é mecânico.
            'assigned_user_id'    => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('users', 'id')->where(
                    fn ($query) => $query->where('user_type', 'user')->where(
                        'business_id',
                        (int) (session('user.business_id') ?? session('business.id') ?? 0)
                    )
                ),
            ],
            'box_label'           => ['sometimes', 'nullable', 'string', 'max:50'],
        ];
    }

    /** Função `controle`: km menor que o da última visita só passa com confirmação. */
    public function withValidator(\Illuminate\Validation\Validator $validator): void
    {
        $validator->after(function ($v): void {
            $biz = (int) (session('user.business_id') ?? session('business.id') ?? 0);
            $km = $this->input('mileage_at_service');
            if ($km === null || $km === '' || $this->boolean('km_confirmado') || $v->errors()->isNotEmpty()
                || ! app(\Modules\OficinaAuto\Services\Recursos\RecursosDaOficina::class)->ligado($biz, 'controle')) {
                return;
            }
            $avisos = app(\Modules\OficinaAuto\Services\Recursos\AvisosDaAbertura::class);
            $ultimo = $avisos->ultimoKm($biz, (int) $this->input('vehicle_id'), $this->route('order')?->id);
            if ($ultimo !== null && (int) $km < $ultimo) {
                $v->errors()->add('mileage_at_service', $avisos::textoKm((int) $km, $ultimo));
            }
        });
    }

    public function messages(): array
    {
        return [
            'vehicle_id.required' => 'Selecione o veículo da OS.',
            'vehicle_id.exists'   => 'Veículo informado não existe ou não pertence ao seu negócio.',
            'contact_id.exists'   => 'Cliente informado não existe ou não pertence ao seu negócio.',
            'assigned_user_id.exists' => 'Mecânico informado não existe ou não pertence ao seu negócio.',
            'box_label.max'       => 'O nome do box vai até 50 letras.',
            'status.required'     => 'Informe o status atual da OS.',
        ];
    }
}

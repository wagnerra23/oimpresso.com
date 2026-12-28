<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * D8 Security Wave 15 — FormRequest extraído de ServiceOrderController::store.
 *
 * Substitui $request->validate inline pra elevar D8 Security (governance v3 rubrica).
 * Preserva validações originais (vehicle_id exists, status string livre V0).
 *
 * Multi-tenant Tier 0 (ADR 0093): business_id derivado da sessão pelo Model creating()
 * hook — request nunca pode injetar (proteção mass-assignment cross-tenant).
 *
 * FSM canônica chega em US-OFICINA-003 — quando entregar, status pode virar enum strict.
 *
 * @see Modules\OficinaAuto\Http\Controllers\ServiceOrderController::store
 * @see memory/requisitos/OficinaAuto/SPEC.md US-OFICINA-001
 */
class StoreServiceOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        return $user->can('superadmin') || $user->can('oficinaauto.service_order.create');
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
            // Cliente (dono do caminhão 3º) — sweep ADR 0265, combobox no Create.
            // exists ESCOPADO por business (Tier 0 ADR 0093): impede vincular contact
            // de outro tenant. nullable preserva OS sem cliente (manutenção interna).
            'contact_id'          => [
                'nullable',
                'integer',
                Rule::exists('contacts', 'id')->where(
                    fn ($query) => $query->where(
                        'business_id',
                        (int) (session('user.business_id') ?? session('business.id') ?? 0)
                    )
                ),
            ],
            // Tipo de OS — nullable preserva forms antigos (DB default 'manutencao').
            // 'mecanica' = fluxo real reparo caminhão (ADR 0194 · oficina_mecanica_os).
            // 'locacao' ERRADICADO (ADR 0265) — não aceito mais (bate com o enum estreitado).
            'order_type'          => ['nullable', 'string', 'in:manutencao,mecanica'],
            // transaction_id fora de propósito: o vínculo com a venda é escrito pelo sistema
            // (ServiceOrderObserver ao concluir, CriarOsPorVendaService ao abrir da venda).
            'mileage_at_service'  => ['nullable', 'integer', 'min:0'],
            // Check-in de entrada (US-OFICINA-038/039) — delta protótipo Cowork Nova OS
            'fuel_level_at_entry' => ['nullable', 'integer', 'min:0', 'max:100'],
            'entry_damages'       => ['nullable', 'array'],
            'entry_damages.*'     => ['string', 'max:80'],
            'status'              => ['required', 'string', 'max:30'],
            'entered_at'          => ['nullable', 'date'],
            'expected_completion' => ['nullable', 'date'],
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
            // "Chegou, abrir OS" da Agenda. Empresa, veículo e situação: AgendaDaOficina::atender.
            'agendamento_id'      => ['nullable', 'integer'],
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
            'assigned_user_id.exists' => 'Mecânico informado não existe ou não pertence ao seu negócio.',
            'box_label.max'       => 'O nome do box vai até 50 letras.',
            'status.required'     => 'Informe o status inicial da OS.',
        ];
    }
}

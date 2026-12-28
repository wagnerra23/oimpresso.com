<?php

namespace Modules\Ponto\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IntercorrenciaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            // ADR 0093 (Tier 0): o `exists` só vale contra o empregador da sessão. Sem o
            // `where`, um POST montado com o id de colaborador de outra empresa passava
            // e gravava intercorrência da empresa A no colaborador da B (UC-INTCRE-06).
            'colaborador_config_id' => [
                'required',
                Rule::exists('ponto_colaborador_config', 'id')
                    ->where('business_id', $this->businessIdDaSessao())
                    ->whereNull('deleted_at'),
            ],
            'tipo'                  => 'required|in:CONSULTA_MEDICA,ATESTADO_MEDICO,REUNIAO_EXTERNA,VISITA_CLIENTE,HORA_EXTRA_AUTORIZADA,ESQUECIMENTO_MARCACAO,PROBLEMA_EQUIPAMENTO,OUTRO',
            'data'                  => 'required|date|before_or_equal:today',
            'dia_todo'              => 'boolean',
            'intervalo_inicio'      => 'nullable|required_unless:dia_todo,true|date_format:H:i',
            'intervalo_fim'         => 'nullable|required_unless:dia_todo,true|date_format:H:i|after:intervalo_inicio',
            'justificativa'         => 'required|string|min:10|max:2000',
            'anexo'                 => 'nullable|file|mimes:pdf,jpg,png|max:5120',
            'prioridade'            => 'nullable|in:NORMAL,URGENTE',
            'impacta_apuracao'      => 'boolean',
            'descontar_banco_horas' => 'boolean',
        ];
    }

    /** Empresa da sessão; nunca do corpo da requisição (anti-tampering, ADR 0093). */
    private function businessIdDaSessao(): int
    {
        return (int) (session('business.id') ?: optional($this->user())->business_id);
    }

    public function messages(): array
    {
        return [
            'justificativa.min' => 'A justificativa deve ter pelo menos 10 caracteres.',
            'intervalo_fim.after' => 'O horário final deve ser posterior ao inicial.',
        ];
    }
}

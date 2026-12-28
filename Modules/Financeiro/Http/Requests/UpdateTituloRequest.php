<?php

namespace Modules\Financeiro\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Financeiro\Models\Categoria;
use Modules\Financeiro\Models\ContaBancaria;
use Modules\Financeiro\Models\PlanoConta;
use Modules\Financeiro\Models\Titulo;

/**
 * Validação do Edit Sheet de título financeiro (Onda Edit 2026-05-18).
 *
 * Campos sempre editáveis (R-FIN-008): cliente_descricao, observacoes,
 * categoria_id, vencimento — não afetam contabilidade.
 *
 * Campos com guard de imutabilidade (ADR fin-tech/0002): valor_total só pode
 * ser editado se status='aberto' OR 'parcial' (sem baixa registrada). Pós-baixa
 * (status='quitado' OR 'cancelado'), valor é READ-ONLY pra preservar histórico
 * contábil/fiscal.
 *
 * Campos NUNCA editáveis (anti-corrupção): tipo, origem, origem_id, status,
 * emissao, competencia_mes, business_id. Alterar requer cancelar+criar novo
 * (workflow append-only).
 */
class UpdateTituloRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Permission gate já aplicada no Controller::__construct via
        // can:financeiro.dashboard.view. Re-check explícito (defesa em profundidade).
        return $this->user()?->can('financeiro.dashboard.view') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('valor_total')) {
            $this->merge(['valor_total' => ValorDigitado::ler($this->input('valor_total'))]);
        }
    }

    public function rules(): array
    {
        $businessId = (int) session('user.business_id');

        return [
            'cliente_descricao' => ['nullable', 'string', 'max:255'],
            'observacoes' => ['nullable', 'string', 'max:2000'],
            'categoria_id' => [
                'nullable', 'integer',
                Rule::exists((new Categoria)->getTable(), 'id')
                    ->where('business_id', $businessId)
                    ->whereNull('deleted_at'),
            ],
            'plano_conta_id' => [
                'nullable', 'integer',
                Rule::exists((new PlanoConta)->getTable(), 'id')
                    ->where('business_id', $businessId)
                    ->where('ativo', true)
                    ->where('aceita_lancamento', true)
                    ->whereNull('deleted_at'),
            ],
            'vencimento' => ['required', 'date'],
            'valor_total' => ['sometimes', 'numeric', 'decimal:0,2', 'min:0.01', 'max:9999999999.99'],
            'forma_pagamento' => ['nullable', Rule::in(Titulo::FORMAS_PAGAMENTO)],
            'conta_bancaria_id' => [
                'nullable', 'integer',
                Rule::exists((new ContaBancaria)->getTable(), 'id')->where('business_id', $businessId),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'categoria_id.exists' => 'Categoria não pertence a este negócio.',
            'plano_conta_id.exists' => 'Plano de contas inválido (inexistente, inativo ou sintético).',
            'vencimento.required' => 'Vencimento obrigatório.',
            'valor_total.numeric' => ValorDigitado::MENSAGEM,
            'valor_total.decimal' => ValorDigitado::MENSAGEM,
            'valor_total.min' => 'Valor deve ser positivo.',
            'forma_pagamento.in' => 'Forma de pagamento inválida.',
        ];
    }

    /**
     * Guard de imutabilidade: bloqueia valor_total se status quitado/cancelado.
     * Chamado pelo Controller após validação básica passar.
     */
    public function assertValorMutavel(Titulo $titulo): void
    {
        if (! $this->has('valor_total')) {
            return;
        }
        if (in_array($titulo->status, ['quitado', 'cancelado'], true)) {
            abort(422, "Valor de título {$titulo->status} é imutável (preserva histórico contábil).");
        }
    }

    /**
     * Conta paga ou cancelada: vencimento e conta bancária ficam como estão. Mudar o vencimento levava o recebido para outro mês, até
     * com o mês fechado. Mandar o mesmo valor é aceito: a ficha manda todos os campos ao trocar a categoria.
     */
    public function assertPrazoEContaMutaveis(Titulo $titulo): void
    {
        if (! in_array($titulo->status, ['quitado', 'cancelado'], true)) {
            return;
        }
        $recusas = array_filter([
            'vencimento' => $this->date('vencimento')?->toDateString() !== $titulo->vencimento?->toDateString()
                ? 'Esta conta já foi paga ou cancelada: o vencimento não muda.' : null,
            'conta_bancaria_id' => $this->has('conta_bancaria_id') && (int) $this->input('conta_bancaria_id') !== (int) $titulo->getAttribute('conta_bancaria_id')
                ? 'Esta conta já foi paga ou cancelada: a conta bancária não muda.' : null,
        ]);
        if ($recusas !== []) {
            throw ValidationException::withMessages($recusas);
        }
    }

    /**
     * Defesa em profundidade: garante que `plano_conta_id` é coerente com `titulo.tipo`.
     * Plano de Contas BR (DCASP) tem natureza fixa por código:
     *   - receber → só plano tipo IN (receita, ativo)
     *   - pagar   → só plano tipo IN (despesa, custo, passivo)
     * Patrimônio fica de fora — não é título corrente, é encerramento exercício.
     *
     * Frontend já filtra o combobox, mas back-end re-valida (anti tampering).
     */
    public function assertPlanoCoerente(Titulo $titulo): void
    {
        if (! $this->filled('plano_conta_id')) {
            return;
        }

        $plano = PlanoConta::query()
            ->where('business_id', $titulo->business_id)
            ->find($this->input('plano_conta_id'));

        if (! $plano) {
            return; // exists rule já tratou — defesa redundante
        }

        $permitidos = $titulo->tipo === 'receber'
            ? ['receita', 'ativo']
            : ['despesa', 'custo', 'passivo'];

        if (! in_array($plano->tipo, $permitidos, true)) {
            // PR D — G12 audit log violação coerência. Se taxa > 0.1% sinaliza
            // bug UI (frontend filter quebrado) OU tentativa tampering.
            Log::warning('financeiro.plano_coerencia.violada', [
                'route'        => 'update',
                'business_id'  => $titulo->business_id,
                'titulo_id'    => $titulo->id,
                'tipo_titulo'  => $titulo->tipo,
                'plano_id'     => $plano->id,
                'plano_codigo' => $plano->codigo,
                'plano_tipo'   => $plano->tipo,
                'user_id'      => $this->user()?->id,
                'ip'           => $this->ip(),
            ]);
            abort(422, "Plano de contas '{$plano->codigo} {$plano->nome}' (tipo {$plano->tipo}) é incompatível com título tipo '{$titulo->tipo}'.");
        }
    }
}

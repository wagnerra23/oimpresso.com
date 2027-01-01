<?php

declare(strict_types=1);

namespace App\Http\Requests\Cliente;

use App\Rules\BR\CpfCnpj;
use App\Rules\SenhaNova;
use App\Services\Acesso\RegrasDaEmpresa;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validação canon BR pra criação de cliente/fornecedor.
 *
 * Slice 7 — wira App\Rules\BR\CpfCnpj automaticamente em
 * App\Http\Controllers\ContactController@store(StoreContactRequest $request).
 *
 * Antes deste FormRequest:
 *   - `$request->only(['cpf_cnpj', 'indicador_ie', 'regime', ...])` aceitava qualquer string.
 *   - A Rule existia mas era zero-usada (investigação 2026-05-21).
 *
 * Depois:
 *   - cpf_cnpj passa por mod-11 SEFAZ (Eduardokum\LaravelBoleto\Util vendored).
 *   - indicador_ie só aceita 1 (contribuinte) / 2 (isento) / 9 (não contribuinte) per layout SEFAZ.
 *   - regime restrito a simples/presumido/real/mei.
 *
 * Authorize delega às permissions Spatie existentes — manter compat com
 * legacy abort(403) no controller (defensividade dupla).
 *
 * LGPD (ADR 0127): mensagens NÃO ecoam o valor recebido — só descrevem o gabarito.
 *
 * Refs:
 *   - memory/sessions/2026-05-21-investigar-campos-br-cliente.md
 *   - ADR 0093 (multi-tenant Tier 0)
 *   - ADR 0127 (LGPD redact em logs)
 */
class StoreContactRequest extends FormRequest
{
    use EstadoEmSigla;

    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        return $user->can('supplier.create')
            || $user->can('customer.create')
            || $user->can('customer.view_own')
            || $user->can('supplier.view_own');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            // Campos BR canon (Slice 1 migration 2026_05_21_140000).
            'cpf_cnpj' => ['nullable', new CpfCnpj],
            'rg' => ['nullable', 'string', 'max:20'],
            'inscricao_estadual' => ['nullable', 'string', 'max:30'],
            'inscricao_municipal' => ['nullable', 'string', 'max:30'],
            'indicador_ie' => ['nullable', 'integer', 'in:1,2,9'],
            'nome_fantasia' => ['nullable', 'string', 'max:150'],
            'consumidor_final' => ['nullable', 'boolean'],
            'contribuinte' => ['nullable', 'boolean'],
            'regime' => ['nullable', 'string', 'in:simples,presumido,real,mei'],
            'suframa' => ['nullable', 'string', 'max:20'],

            // ADR 0188 + ADR 0246 — flags multi-papel aditivas. Cadastro inicial
            // pode incluir 1 ou mais flags (UI default pre-seleciona conforme aba).
            // CPF/CNPJ permanece nullable (linha 58) → "Outros" funciona sem documento.
            'is_customer' => ['nullable', 'boolean'],
            'is_supplier' => ['nullable', 'boolean'],
            'is_employee' => ['nullable', 'boolean'],
            'is_representative' => ['nullable', 'boolean'],
            'is_other' => ['nullable', 'boolean'],

            // Campos UPOS upstream — manter compat com $request->only() do controller.
            // Validação suave (nullable) — sem regressão pra fluxos legacy.
            'type' => ['nullable', 'string', 'in:customer,supplier,both,lead'],
            'tax_number' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:120'],
            'mobile' => ['nullable', 'string', 'max:50', ...$this->semRepetir()],
            'landline' => ['nullable', 'string', 'max:50'],
            'alternate_number' => ['nullable', 'string', 'max:50'],
            'first_name' => ['nullable', 'string', 'max:255'],
            'middle_name' => ['nullable', 'string', 'max:255'],
            'last_name' => ['nullable', 'string', 'max:255'],
            'supplier_business_name' => ['nullable', 'string', 'max:255'],
            'prefix' => ['nullable', 'string', 'max:20'],
            'address_line_1' => ['nullable', 'string', 'max:255'],
            'address_line_2' => ['nullable', 'string', 'max:255'],
            'neighborhood' => ['nullable', 'string', 'max:120'],
            'city' => ['nullable', 'string', 'max:255'],
            'state' => ['nullable', 'string', 'max:255', $this->regraDoEstado()],
            'country' => ['nullable', 'string', 'max:255'],
            'zip_code' => ['nullable', 'string', 'max:20'],
            'contact_id' => ['nullable', 'string', 'max:255'],
            'customer_group_id' => ['nullable', 'integer'],
            'shipping_address' => ['nullable', 'string'],
            'position' => ['nullable', 'string', 'max:255'],
            'dob' => ['nullable', 'string', 'max:32'],
            'pay_term_number' => ['nullable', 'integer'],
            'pay_term_type' => ['nullable', 'string', 'in:days,months'],
            ...$this->senhasDasPessoasDeContato(),
        ];
    }

    /**
     * Empresa que ligou "Não repetir contato" (Vendas): o cadastro completo e o rápido, de qualquer tela,
     * seguem a mesma regra do lead. Fornecedor fica de fora. Desligado, nada muda.
     *
     * @return array<int, mixed>
     */
    private function semRepetir(): array
    {
        $biz = $this->hasSession() ? (int) $this->session()->get('user.business_id') : 0;
        if ($biz <= 0 || $this->input('type') === 'supplier' || ! class_exists(\Modules\Crm\Rules\ContatoNaoRepetido::class)
            || ! app(\Modules\Crm\Services\Vendas\RecursosDeVendas::class)->ligado($biz, 'contato_sem_repetir')) {
            return [];
        }

        return ['required_without_all:email,landline,alternate_number', new \Modules\Crm\Rules\ContatoNaoRepetido($this)];
    }

    /** @return array<string, array<int, mixed>> só para a pessoa de contato que vai entrar no portal */
    private function senhasDasPessoasDeContato(): array
    {
        $regras = [];
        if (! app(RegrasDaEmpresa::class)->vale('senha_em_todo_cadastro', (int) $this->session()->get('user.business_id'))) {
            return $regras;
        }
        foreach ((array) $this->input('contact_persons', []) as $i => $pessoa) {
            if (is_array($pessoa) && ! empty($pessoa['first_name']) && ! empty($pessoa['allow_login'])) {
                $regras["contact_persons.{$i}.password"] = ['bail', 'required', 'string', 'max:255',
                    new SenhaNova($pessoa['username'] ?? null, $pessoa['email'] ?? null, (int) $this->session()->get('user.business_id'))];
            }
        }

        return $regras;
    }

    /**
     * Mensagens custom — sem echo do valor recebido (LGPD ADR 0127).
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'mobile.required_without_all' => 'Informe um telefone ou um e-mail.',
            'cpf_cnpj' => 'O CPF/CNPJ informado não é válido (verificação mod-11 SEFAZ).',
            'indicador_ie.in' => 'Indicador IE deve ser 1 (contribuinte), 2 (isento) ou 9 (não contribuinte).',
            'regime.in' => 'Regime tributário deve ser: simples, presumido, real ou mei.',
            'email.email' => 'Informe um e-mail válido.',
            'type.in' => 'Tipo de contato deve ser: customer, supplier, both ou lead.',
        ];
    }
}

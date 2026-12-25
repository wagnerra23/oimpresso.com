<?php

declare(strict_types=1);

namespace Modules\Connector\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Connector\Entities\WebhookDestino;
use Modules\Connector\Services\WebhookSaida\DisparadorWebhookSaida;
use Modules\Connector\Services\WebhookSaida\UrlDestinoRecusada;
use Modules\Connector\Services\WebhookSaida\ValidadorUrlDestino;

/**
 * Cadastro de destino de webhook (US-CONN-021). Só superadmin, fora da demonstração.
 *
 * `empresa_id` é a empresa que estava na tela. Serve só para comparar: quem grava é a empresa da
 * sessão. Se a sessão trocou de empresa em outra aba, o cadastro é recusado em vez de cair na errada.
 */
class StoreWebhookDestinoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return config('app.env') !== 'demo' && (bool) $this->user()?->can('superadmin');
    }

    public function empresaDaSessao(): int
    {
        return (int) $this->session()->get('user.business_id');
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'empresa_id' => ['bail', 'required', 'integer', function (string $campo, mixed $valor, Closure $falha) {
                if ($this->empresaDaSessao() === 0 || (int) $valor !== $this->empresaDaSessao()) {
                    $falha('A empresa ativa mudou desde que esta tela foi aberta. Recarregue a página e confira a empresa.');
                }
            }],
            'url' => ['bail', 'required', 'string', 'max:500', function (string $campo, mixed $valor, Closure $falha) {
                try {
                    app(ValidadorUrlDestino::class)->validar((string) $valor);
                } catch (UrlDestinoRecusada $e) {
                    $falha($e->getMessage());

                    return;
                }
                if (WebhookDestino::query()->where('business_id', $this->empresaDaSessao())->where('ativo', true)->where('url', $valor)->exists()) {
                    $falha('Esse endereço já está cadastrado e ativo.');
                }
            }],
            // US-RB-076: contrato e fatura da mensalidade também viram aviso, para quem escolher.
            'eventos' => ['nullable', 'array'],
            'eventos.*' => ['string', Rule::in(DisparadorWebhookSaida::EVENTOS)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'empresa_id.required' => 'Não foi possível confirmar a empresa. Recarregue a página.',
            'empresa_id.integer' => 'Não foi possível confirmar a empresa. Recarregue a página.',
            'url.required' => 'Informe o endereço que recebe o aviso.',
            'eventos.*' => 'Escolha avisos da lista.',
            'url.max' => 'O endereço não pode ultrapassar 500 caracteres.',
        ];
    }
}

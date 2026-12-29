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
 * Cadastro de destino de webhook (US-CONN-021). A plataforma, ou o administrador da empresa
 * quando a plataforma liberou `avisos_proprios` para ela. Fora da demonstração.
 *
 * `empresa_id` é a empresa que estava na tela. Serve só para comparar: quem grava é a empresa da
 * sessão. Se a sessão trocou de empresa em outra aba, o cadastro é recusado em vez de cair na errada.
 */
class StoreWebhookDestinoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return config('app.env') !== 'demo' && WebhookDestino::podeGerir($this->user(), $this->empresaDaSessao());
    }

    public function empresaDaSessao(): int
    {
        return (int) $this->session()->get('user.business_id');
    }

    /** Sem escolha no pedido, só a venda: é o que a tela oferecia antes de existir outro aviso. @return list<string> */
    public function eventos(): array
    {
        return array_values(array_unique((array) ($this->validated('eventos') ?? [DisparadorWebhookSaida::VENDA_FINALIZADA])));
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
            'eventos' => ['sometimes', 'required', 'array', 'max:20'],
            'eventos.*' => ['string', Rule::in(DisparadorWebhookSaida::EVENTOS)],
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
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'empresa_id.required' => 'Não foi possível confirmar a empresa. Recarregue a página.',
            'empresa_id.integer' => 'Não foi possível confirmar a empresa. Recarregue a página.',
            'eventos.required' => 'Escolha pelo menos um aviso.',
            'eventos.*' => 'Esse aviso não existe nesta versão. Recarregue a página.',
            'url.required' => 'Informe o endereço que recebe o aviso.',
            'url.max' => 'O endereço não pode ultrapassar 500 caracteres.',
        ];
    }
}

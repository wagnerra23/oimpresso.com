<?php

declare(strict_types=1);

namespace Modules\Marketplaces\Services;

use Modules\Marketplaces\Entities\ContaVendedor;
use Modules\Marketplaces\Entities\Marketplace;

/**
 * Grava os tokens de uma conta de vendedor (US-MKT-003). Uma linha por (empresa, marketplace,
 * vendedor): reconectar a mesma conta atualiza, outra conta cria linha nova (ADR 0117).
 * `business_id` sempre vem de quem chama (sessão ou job), nunca do marketplace.
 *
 * Conectar (`gravarTokens`, chamado pelo callback OAuth) deixa na trilha `activity_log`
 * (`marketplaces.conta`, evento `conectada`) quem conectou, quando e a situação antes→depois.
 * A renovação do token não é conexão e não gera esse registro.
 */
class ContasVendedor
{
    /**
     * `refresh_token`/`expires_in` nulos = token sem vencimento (Nuvemshop, ADR 0443): a conta fica
     * sem data de vencimento e o tokenValido devolve o token direto, sem tentar renovar.
     *
     * @param  array{access_token: string, refresh_token: ?string, expires_in: ?int, user_id: string, scope: ?string}  $tokens
     */
    public function gravarTokens(int $businessId, int $marketplaceId, array $tokens): ContaVendedor
    {
        $antes = null;
        $conta = $this->salvarTokens($businessId, $marketplaceId, $tokens, $antes);

        activity('marketplaces.conta')
            ->performedOn($conta)
            ->causedBy(auth()->user())
            ->event('conectada')
            ->withProperties([
                'business_id' => $businessId,
                'marketplace_id' => $marketplaceId,
                'seller_id_external' => (string) $conta->seller_id_external,
                'old' => ['status' => $antes],
                'attributes' => ['status' => $conta->status],
            ])
            ->log($antes === null ? 'conta de marketplace conectada' : 'conta de marketplace reconectada');

        return $conta;
    }

    /**
     * @param  array{access_token: string, refresh_token: ?string, expires_in: ?int, user_id: string, scope: ?string}  $tokens
     * @param  ?string  $statusAntes  situação antes de gravar; null = conta nova
     */
    private function salvarTokens(int $businessId, int $marketplaceId, array $tokens, ?string &$statusAntes = null): ContaVendedor
    {
        if ($tokens['user_id'] === '') {
            throw new \RuntimeException('Resposta de token sem o id do vendedor.');
        }

        // SUPERADMIN: sessão pode ser de superadmin ou job sem sessão; a empresa vai explícita na consulta.
        $conta = ContaVendedor::withoutGlobalScopes()->firstOrNew([
            'business_id' => $businessId,
            'marketplace_id' => $marketplaceId,
            'seller_id_external' => $tokens['user_id'],
        ]);
        $statusAntes = $conta->exists ? (string) $conta->status : null;

        $conta->fill([
            'access_token' => $tokens['access_token'],
            'refresh_token' => $tokens['refresh_token'],
            'access_token_expires_at' => $tokens['expires_in'] === null ? null : now()->addSeconds($tokens['expires_in']),
            'oauth_state' => ['scope' => $tokens['scope']],
            'last_refresh_at' => now(),
            'status' => ContaVendedor::STATUS_ATIVA,
        ])->save();

        return $conta;
    }

    /**
     * Devolve um access token válido da conta, renovando antes se faltar menos de
     * $margemMinutos para vencer. Só o Mercado Livre renova (a Nuvemshop não tem refresh, ADR 0443).
     *
     * Só a recusa definitiva do ML (400/401 `invalid_grant`, ou conta ML sem refresh token) marca a
     * conta `token_expired`. Erro transitório (429, timeout, 5xx) mantém o status e sobe para quem
     * chamou: a rotina horária tenta de novo. O status de conta sem token de outro marketplace
     * (Nuvemshop revogada pelo `store/redact`) não é tocado.
     */
    public function tokenValido(ContaVendedor $conta, int $margemMinutos = 5): string
    {
        $vence = $conta->access_token_expires_at;
        // Token sem vencimento e sem refresh (Nuvemshop): vale até a loja remover o app.
        if ($conta->access_token && $vence === null && ! $conta->refresh_token) {
            return (string) $conta->access_token;
        }
        if ($conta->access_token && $vence !== null && $vence->greaterThan(now()->addMinutes($margemMinutos))) {
            return (string) $conta->access_token;
        }

        if ($conta->marketplace?->slug !== Marketplace::MERCADO_LIVRE) {
            throw new \RuntimeException('Conta sem token válido; só conectando de novo.');
        }
        if (! $conta->refresh_token) {
            $conta->forceFill(['status' => ContaVendedor::STATUS_TOKEN_EXPIRADO])->save();
            throw new MercadoLivre\RefreshRecusado('Conta do Mercado Livre sem refresh token.');
        }

        try {
            $tokens = app(MercadoLivre\MercadoLivreOAuth::class)->renovar((string) $conta->refresh_token);
        } catch (MercadoLivre\RefreshRecusado $e) {
            $conta->forceFill(['status' => ContaVendedor::STATUS_TOKEN_EXPIRADO])->save();
            throw $e;
        }

        $atualizada = $this->salvarTokens((int) $conta->business_id, (int) $conta->marketplace_id, array_merge($tokens, ['user_id' => (string) $conta->seller_id_external]));
        $conta->setRawAttributes($atualizada->getAttributes(), true);

        return (string) $atualizada->access_token;
    }
}

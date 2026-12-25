<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\ComunicacaoVisual\Entities\LinkDoCliente;

/**
 * Páginas abertas sem login (US-COMVIS-072): o cliente da rede, a loja, o terceirizado, a medição do mês e o portfólio.
 *
 * Só o sha256 do token fica no banco; a empresa e o registro vêm dele, nunca da URL. Gerar de novo para o mesmo registro
 * fecha o link anterior. Tier 0 (ADR 0093).
 */
final class LinksDoCliente
{
    public const TIPOS = ['campanha', 'loja', 'parceiro', 'medicao', 'portfolio'];

    public function gerar(int $businessId, string $tipo, int $refId, int $dias, ?int $userId): string
    {
        in_array($tipo, self::TIPOS, true) || throw new \LogicException("Tipo de link desconhecido: {$tipo}.");
        $this->fechar($businessId, $tipo, $refId);
        $token = Str::random(48);
        LinkDoCliente::create(['business_id' => $businessId, 'tipo' => $tipo, 'ref_id' => $refId, 'token_hash' => hash('sha256', $token), 'expira_em' => now()->addDays($dias), 'user_id' => $userId]);

        return url("/cv/{$token}");
    }

    /** O link aberto deixa de valer. */
    public function fechar(int $businessId, string $tipo, int $refId): void
    {
        $this->abertos($businessId, $tipo, $refId)->update(['expira_em' => now()]);
    }

    /** O que o link mostra mudou de dia: o que ainda abre continua abrindo até lá. */
    public function estender(int $businessId, string $tipo, int $refId, \Carbon\CarbonInterface $ate): void
    {
        $this->abertos($businessId, $tipo, $refId)->where('expira_em', '>', now())->where('expira_em', '<', $ate)->update(['expira_em' => $ate]);
    }

    /** @return \Illuminate\Database\Eloquent\Builder<LinkDoCliente> */
    private function abertos(int $businessId, string $tipo, int $refId): \Illuminate\Database\Eloquent\Builder
    {
        return LinkDoCliente::query()->where('comvis_links.business_id', $businessId)->where('tipo', $tipo)->where('ref_id', $refId)->whereNull('respondido_em');
    }

    /** Nulo = token que não existe ou venceu. */
    public function doToken(string $token, bool $travar = false): ?LinkDoCliente
    {
        // SUPERADMIN: withoutGlobalScopes pois a página é pública e a empresa vem do próprio token.
        $q = LinkDoCliente::query()->withoutGlobalScopes()->where('token_hash', hash('sha256', $token))->where(fn ($q) => $q->whereNull('expira_em')->orWhere('expira_em', '>', now()));

        return ($travar ? $q->lockForUpdate() : $q)->first();
    }

    public function responder(LinkDoCliente $link, string $nome, ?string $ip): void
    {
        $link->forceFill(['respondido_em' => now(), 'respondido_por' => mb_substr(trim($nome), 0, 120), 'ip' => $ip])->save();
    }

    public static function empresa(int $businessId): string
    {
        return (string) DB::table('business')->where('id', $businessId)->value('name');
    }
}

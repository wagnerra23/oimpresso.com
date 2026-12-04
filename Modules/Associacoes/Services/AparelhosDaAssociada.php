<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Entities\AparelhoDaAssociada;
use Modules\Associacoes\Entities\PortalAssociada;

/**
 * "Lembrar este aparelho" na área da associada (UC-AMB-20/21). Réplica do
 * `Modules\NucleoPaciente\Services\Portal\AparelhosDoPortal` (UC-FPP-22/23), com o mesmo prazo
 * (`associacoes.portal.lembrar_aparelho_dias`, 30 — igual ao do paciente). Não usa o do núcleo
 * porque aquele está preso a `fisio_portal_tokens` (linha de link do paciente, não da associada).
 *
 * O cookie (httpOnly, cifrado e assinado pelo EncryptCookies do grupo `web`) carrega um segredo
 * aleatório de 256 bits; o banco guarda só o sha256. Vale só para a MESMA linha de link que o
 * criou e só até `remembered_until`. O link precisa continuar vivo: quem chama resolve o token
 * antes (revogado, trocado, vencido, associada desligada ou pacote desligado = link inválido, e o
 * cookie nem é olhado). Revogar ou trocar o link também revoga os aparelhos dele.
 */
class AparelhosDaAssociada
{
    public function nomeCookie(PortalAssociada $linha): string
    {
        return 'assoc_aparelho_'.$linha->id;
    }

    public function dias(): int
    {
        return max(1, (int) config('associacoes.portal.lembrar_aparelho_dias', 30));
    }

    /** Sem a tabela (migration ainda não rodou), o portal segue só com o PIN na sessão. */
    public function disponivel(): bool
    {
        return Schema::hasTable('assoc_portal_devices');
    }

    /** Lembra este aparelho para a linha do link. Devolve o segredo em claro (vai SÓ no cookie). */
    public function lembrar(PortalAssociada $linha): string
    {
        $segredo = bin2hex(random_bytes(32));

        AparelhoDaAssociada::withoutGlobalScopes() // SUPERADMIN: rota pública; grava no business do PRÓPRIO link.
            ->create([
                'business_id' => (int) $linha->business_id,
                'token_id' => (int) $linha->id,
                'device_hash' => hash('sha256', $segredo),
                'remembered_until' => now()->addDays($this->dias()),
                'revoked_at' => null,
            ]);

        return $segredo;
    }

    /** O valor do cookie é de um aparelho lembrado, vivo, desta linha de link e deste business? */
    public function reconhece(PortalAssociada $linha, mixed $segredo): bool
    {
        if (! is_string($segredo) || preg_match('/^[a-f0-9]{64}$/', $segredo) !== 1 || ! $this->disponivel()) {
            return false;
        }

        return AparelhoDaAssociada::withoutGlobalScopes() // SUPERADMIN: rota pública; filtra pelo business e pela linha do link.
            ->where('business_id', (int) $linha->business_id)
            ->where('token_id', (int) $linha->id)
            ->where('device_hash', hash('sha256', $segredo))
            ->whereNull('revoked_at')
            ->where('remembered_until', '>', now())
            ->exists();
    }

    /** Revoga todos os aparelhos lembrados da associada (desligamento: o link já não abre). */
    public function revogarDaAssociada(int $biz, int $associadaId): int
    {
        $links = PortalAssociada::withoutGlobalScopes() // SUPERADMIN: links da PRÓPRIA associada, no business dela.
            ->where('business_id', $biz)
            ->where('associada_id', $associadaId)
            ->pluck('id')->map(fn ($id) => (int) $id)->all();

        return $this->revogarDosLinks($biz, $links);
    }

    /** Revoga os aparelhos das linhas de link dadas (link revogado ou trocado). */
    /** @param list<int> $tokenIds */
    public function revogarDosLinks(int $biz, array $tokenIds): int
    {
        if ($tokenIds === [] || ! $this->disponivel()) {
            return 0;
        }

        return AparelhoDaAssociada::withoutGlobalScopes() // SUPERADMIN: só aparelhos daquelas linhas, no mesmo business.
            ->where('business_id', $biz)
            ->whereIn('token_id', $tokenIds)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
    }
}

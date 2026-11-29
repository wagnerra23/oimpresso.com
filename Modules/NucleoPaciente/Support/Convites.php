<?php

namespace Modules\NucleoPaciente\Support;

use Illuminate\Support\Carbon;
use Modules\NucleoPaciente\Entities\Auditoria;
use Modules\NucleoPaciente\Entities\Convite;

/**
 * Código curto que o destino gera e o paciente leva à origem (ADR 0459 D2 · US-NP-004).
 *
 * Só o HMAC-SHA256 do código (chave da aplicação) vai ao banco: vazamento da tabela não permite
 * testar os 32^8 códigos sem a chave. O destino é o `business_id` da linha que o código encontra —
 * nunca um id vindo de formulário. Adulterado, vencido, usado e revogado devolvem o mesmo `null`.
 */
class Convites
{
    public const ALFABETO = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ'; // sem 0/O, 1/I/L

    public const TAMANHO = 8;

    /** @return array{0: Convite, 1: string} o convite e o código puro, mostrado uma vez só */
    public function gerar(int $businessId, ?int $userId): array
    {
        do {
            $codigo = '';
            for ($i = 0; $i < self::TAMANHO; $i++) {
                $codigo .= self::ALFABETO[random_int(0, strlen(self::ALFABETO) - 1)];
            }
            // SUPERADMIN: o hash é único entre empresas; a checagem de colisão precisa ver todas.
        } while (Convite::withoutGlobalScopes()->where('codigo_hash', self::hash($codigo))->exists());

        $convite = Convite::withoutGlobalScopes()->create([
            'business_id' => $businessId, 'codigo_hash' => self::hash($codigo), 'criado_por' => $userId,
            'expires_at' => Carbon::now()->addDays((int) config('nucleopaciente.convite_validade_dias', 7)),
        ]);
        $this->auditar($convite, 'convite_criado', 'usuario', $userId);

        return [$convite, $codigo];
    }

    /** Confere sem usar (a origem só confere que o convite existe e não foi usado — D3). */
    public function resolver(string $codigo): ?Convite
    {
        // SUPERADMIN: o código é a prova do destino; a busca por hash cruza empresas (ADR 0459 D3).
        $c = Convite::withoutGlobalScopes()->where('codigo_hash', self::hash($codigo))->first();

        return $c?->vigente() ? $c : null;
    }

    /** Uso único, atômico. Devolve a empresa de destino ou `null`. Chamado no envio (US-NP-007). */
    public function consumir(string $codigo): ?int
    {
        $c = $this->resolver($codigo);

        return $c === null ? null : $this->consumirConvite($c);
    }

    /** Mesmo uso único, pelo convite já resolvido (o job parte do `convite_id` do consentimento). */
    public function consumirConvite(Convite $c): ?int
    {
        // SUPERADMIN: grava o uso no convite do destino (ADR 0459 D3, ponto único de escrita cruzada).
        $ok = Convite::withoutGlobalScopes()->where('business_id', $c->business_id)->whereKey($c->id)->whereNull('usado_em')
            ->whereNull('revogado_em')->where('expires_at', '>', Carbon::now())->update(['usado_em' => Carbon::now()]) === 1;
        if (! $ok) {
            return null;
        }
        $this->auditar($c, 'convite_usado', 'sistema', null);

        return $c->business_id;
    }

    public function revogar(Convite $c, int $userId): bool
    {
        if ($c->usado_em !== null || $c->revogado_em !== null) {
            return false;
        }
        $c->forceFill(['revogado_em' => Carbon::now(), 'revogado_por' => $userId])->save(); // fora do $fillable de propósito: só este caminho grava
        $this->auditar($c, 'convite_revogado', 'usuario', $userId);

        return true;
    }

    public static function hash(string $codigo): string
    {
        $limpo = strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', $codigo));

        return hash_hmac('sha256', $limpo, (string) config('app.key'));
    }

    private function auditar(Convite $c, string $evento, string $ator, ?int $userId): void
    {
        // SUPERADMIN: grava na ponta dona do convite (destino), sem depender da sessão (envio roda em job).
        Auditoria::withoutGlobalScopes()->create(['business_id' => $c->business_id, 'evento' => $evento, 'ator' => $ator,
            'user_id' => $userId, 'referencia_tipo' => 'np_convites', 'referencia_id' => $c->id,
            'detalhes' => ['expires_at' => $c->expires_at->toIso8601String()]]);
    }
}

<?php

declare(strict_types=1);

namespace Modules\Connector\Services;

use App\Business;
use App\Support\Privacy\PiiRedactor;
use App\User;
use Illuminate\Support\Facades\DB;

/**
 * Quem pode gravar equipamento de um negócio pela API do desktop (Tier 0, ADR 0093).
 *
 * O desktop Delphi autentica com UM usuário central da WR e informa o cliente pelo CNPJ do corpo.
 * Medido em produção (licenca_log, 2026-04-23 a 2026-12-22): 27.411 chamadas de
 * processa-dados-cliente em 75 negócios, todas do usuário 1; nenhuma de oimpresso/registrar.
 * Por isso passa o dono do negócio OU um id de `connector.delphi_master_user_ids`.
 */
class DelphiVinculoService
{
    public function permite(?User $user, ?int $businessId): bool
    {
        if ($user === null) {
            return false;
        }

        $centrais = array_map('intval', (array) config('connector.delphi_master_user_ids', []));

        return in_array((int) $user->id, $centrais, true)
            || ($businessId !== null && (int) $user->business_id === $businessId);
    }

    /**
     * A máquina já era atendida pelo usuário central antes de a empresa existir no cadastro?
     *
     * Enquanto a data do desktop derrubava o cadastro, a chamada era respondida "liberado" e ficava em
     * `licenca_log` sem máquina e com o negócio do próprio usuário central (o CNPJ não era achado).
     * Contado em produção em 2026-12-28: 11 empresas, 17 máquinas. Empresa nova de verdade não tem
     * chamada anterior ao próprio cadastro, então a máquina dela segue nascendo bloqueada.
     *
     * O HD sozinho não identifica a máquina: um mesmo número apareceu em 45 empresas. Por isso a chamada
     * antiga também precisa ser da mesma razão social (o CNPJ é apagado do registro).
     */
    public function jaTrabalhavaSemCadastro(?User $user, Business $empresa, string $hd): bool
    {
        if ($user === null || $hd === '' || $empresa->created_at === null
            || (int) $user->business_id === (int) $empresa->id || ! $this->permite($user, null)) {
            return false;
        }

        $nome = self::nomeComparavel(app(PiiRedactor::class)->redact((string) $empresa->name));
        if ($nome === '') {
            return false;
        }

        // SUPERADMIN: as chamadas sem cadastro só existem no negócio do usuário central.
        $chamadas = DB::table('licenca_log')
            ->where('business_id', $user->business_id)
            ->where('user_id', $user->id)
            ->whereNull('licenca_id')
            ->where('source', 'delphi_middleware')
            ->where('endpoint', 'connector/api/processa-dados-cliente')
            ->where('http_status', 200)
            ->whereBetween('created_at', [$empresa->created_at->copy()->subDays(180), $empresa->created_at->copy()->subSecond()])
            ->where('metadata->hd', $hd)
            ->where('metadata->body_format', 'array_tabelas')
            ->orderByDesc('id')
            ->select('metadata')
            ->cursor();

        foreach ($chamadas as $chamada) {
            $corpo = (string) (json_decode((string) $chamada->metadata, true)['body_preview'] ?? '');
            // O corpo gravado é cortado em 4 mil caracteres, então nem sempre é um JSON inteiro.
            if (preg_match('/"RAZAOSOCIAL"\s*:\s*("(?:[^"\\\\]|\\\\.)*")/', $corpo, $achado) === 1
                && self::nomeComparavel((string) json_decode($achado[1])) === $nome) {
                return true;
            }
        }

        return false;
    }

    /** O registro guarda o nome já sem CPF e CNPJ (razão social de MEI); quem compara tira também. */
    private static function nomeComparavel(string $nome): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $nome)));
    }
}

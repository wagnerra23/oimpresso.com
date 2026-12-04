<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Services\Portal;

use Illuminate\Database\Eloquent\Builder;
use Modules\NucleoPaciente\Entities\ConsentimentoDoApp;
use Modules\NucleoPaciente\Entities\Paciente;

/**
 * Consentimentos do app do paciente (ADR 0485 D4 · ADR 0437 §7 · LGPD Art. 8º): cada finalidade é
 * separada e versionada, e só vale na versão vigente e sem revogação. A lista FECHADA de finalidades
 * e a versão vêm da config (`nucleopaciente.portal.consentimentos`, com reserva no antigo
 * `fisio.consent_versions`); a versão nunca vem do request.
 *
 * `teleatendimento` é a porta do app: sem ele nada clínico aparece. A pesquisa (um aceite por
 * estudo) continua do Fisio, que é quem tem estudo.
 *
 * Sem sessão de usuário (rota pública), toda consulta filtra o business do paciente (ADR 0093).
 */
class ConsentimentosDoApp
{
    public const TELEATENDIMENTO = 'teleatendimento';

    /** @return list<string> */
    public function finalidades(): array
    {
        return array_map('strval', array_keys($this->versoes()));
    }

    public function versaoVigente(string $finalidade): ?string
    {
        $v = $this->versoes()[$finalidade] ?? null;

        return is_string($v) && $v !== '' ? $v : null;
    }

    public function vigente(Paciente $paciente, string $finalidade): bool
    {
        $versao = $this->versaoVigente($finalidade);

        return $versao !== null && $this->ativos($paciente, $finalidade)->where('version', $versao)->exists();
    }

    /** @return array<string, bool> finalidade => vigente */
    public function situacao(Paciente $paciente): array
    {
        $out = [];
        foreach ($this->finalidades() as $f) {
            $out[$f] = $this->vigente($paciente, $f);
        }

        return $out;
    }

    /**
     * Aceite na versão vigente; já aceito nela devolve o existente (`criado = false`).
     *
     * @return array{consentimento: ConsentimentoDoApp, criado: bool}
     */
    public function conceder(Paciente $paciente, string $finalidade, ?string $ip, string $canal): array
    {
        $versao = (string) $this->versaoVigente($finalidade);
        $existente = $this->ativos($paciente, $finalidade)->where('version', $versao)->first();
        if ($existente !== null) {
            return ['consentimento' => $existente, 'criado' => false];
        }

        $novo = ConsentimentoDoApp::withoutGlobalScopes() // SUPERADMIN: grava no business do PRÓPRIO paciente (rota pública, sem sessão).
            ->create([
                'business_id' => (int) $paciente->business_id,
                'patient_id' => (int) $paciente->id,
                'purpose' => $finalidade,
                'version' => $versao,
                'granted_at' => now(),
                'revoked_at' => null,
                'ip' => $ip,
                'channel' => $canal,
            ]);

        return ['consentimento' => $novo, 'criado' => true];
    }

    /** Revoga todo aceite ativo da finalidade (qualquer versão). Devolve quantos revogou. */
    public function revogar(Paciente $paciente, string $finalidade): int
    {
        return $this->ativos($paciente, $finalidade)->update(['revoked_at' => now()]);
    }

    /** @return array<string, mixed> */
    private function versoes(): array
    {
        $proprias = config('nucleopaciente.portal.consentimentos');

        return is_array($proprias) && $proprias !== [] ? $proprias : (array) config('fisio.consent_versions', []);
    }

    /** @return Builder<ConsentimentoDoApp> */
    private function ativos(Paciente $paciente, string $finalidade): Builder
    {
        return ConsentimentoDoApp::withoutGlobalScopes() // SUPERADMIN: rota pública sem sessão; filtra pelo business do paciente.
            ->where('business_id', (int) $paciente->business_id)
            ->where('patient_id', (int) $paciente->id)
            ->where('purpose', $finalidade)
            ->whereNull('revoked_at');
    }
}

<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use DomainException;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Entities\Associada;
use Modules\NucleoPaciente\Entities\Paciente;
use Modules\NucleoPaciente\Entities\PortalToken;
use Modules\NucleoPaciente\Services\Portal\AcessoDoPortal;

/**
 * Link do app do paciente emitido para a associada (ADR 0488 D1 · US-NP-018 passo a): a associada vira
 * paciente do núcleo pela porta única (`Paciente::garantir`, uma ficha por contato e empresa, sem
 * duplicar) e recebe o link `/paciente/{token}` com PIN, pelo `AcessoDoPortal` do núcleo.
 *
 * É o único link que a associação entrega: o link antigo da área, com PIN próprio, saiu em 2026-12-05 ([W]).
 *
 * Um paciente tem um link vivo só (ADR 0485 D4): se a mesma pessoa já era paciente da Fisio na mesma
 * empresa, emitir aqui troca o link dela (e o PIN), como "Gerar outro" faz na Fisio.
 */
class LinkDoAppDaAssociada
{
    public function __construct(private readonly AcessoDoPortal $acesso) {}

    /**
     * @return array{link: string, token: string, pin: string, expires_at: \Illuminate\Support\Carbon}
     *
     * @throws DomainException associada desligada (ou paciente bloqueado) não recebe acesso
     */
    public function emitir(Associada $associada): array
    {
        if ($associada->situacao !== 'ativa') {
            throw new DomainException('Associada desligada não recebe acesso ao app.');
        }

        $paciente = Paciente::garantir((int) $associada->business_id, (int) $associada->contact_id);
        $r = $this->acesso->emitir($paciente);

        return [
            'link' => rtrim((string) config('associacoes.portal.url_base', url('/')), '/').'/paciente/'.$r['token'],
            'token' => $r['token'],
            'pin' => $r['pin'],
            'expires_at' => $r['expires_at'],
        ];
    }

    /** Revoga o link do app, se a associada já for paciente do núcleo. Não cria ficha. */
    public function revogar(Associada $associada): void
    {
        $paciente = Paciente::withoutGlobalScopes() // SUPERADMIN: empresa explícita da PRÓPRIA associada.
            ->where('business_id', (int) $associada->business_id)
            ->where('contact_id', (int) $associada->contact_id)
            ->first();
        if ($paciente !== null) {
            $this->acesso->revogar($paciente);
        }
    }

    /**
     * Até quando vale o link do app de cada contato, numa empresa (só links vivos). Duas consultas para a lista
     * inteira, pelos Models do dono (fronteira D5 · ADR 0485); nunca sai token nem PIN, o banco só tem os hashes.
     *
     * @param  list<int>  $contatos
     * @return array<int, string> contact_id => data de validade (Y-m-d H:i:s)
     */
    public function validoAte(int $biz, array $contatos): array
    {
        if ($contatos === [] || ! $this->temApp()) {
            return [];
        }
        $contatoDoPaciente = Paciente::withoutGlobalScopes() // SUPERADMIN: empresa explícita, contatos da lista dela.
            ->where('business_id', $biz)->whereIn('contact_id', $contatos)
            ->pluck('contact_id', 'id');
        if ($contatoDoPaciente->isEmpty()) {
            return [];
        }
        $ate = PortalToken::withoutGlobalScopes() // SUPERADMIN: empresa explícita, pacientes filtrados acima.
            ->where('business_id', $biz)->whereIn('patient_id', $contatoDoPaciente->keys()->all())
            ->whereNull('revoked_at')->where('expires_at', '>', now())
            ->groupBy('patient_id')->selectRaw('patient_id, MAX(expires_at) as ate')
            ->pluck('ate', 'patient_id');

        $r = [];
        foreach ($ate as $paciente => $data) {
            $r[(int) $contatoDoPaciente[$paciente]] = (string) $data;
        }

        return $r;
    }

    /** Alguma associada da empresa já recebeu o link do app (passo "portal" do primeiro uso). */
    public function algumEmitido(int $biz): bool
    {
        if (! $this->temApp()) {
            return false;
        }
        $pacientes = Paciente::withoutGlobalScopes() // SUPERADMIN: empresa explícita; só quem é associada nela.
            ->where('business_id', $biz)
            ->whereIn('contact_id', Associada::withoutGlobalScopes()->where('business_id', $biz)->select('contact_id')) // SUPERADMIN: idem.
            ->select('id');

        return PortalToken::withoutGlobalScopes() // SUPERADMIN: empresa explícita.
            ->where('business_id', $biz)->whereIn('patient_id', $pacientes)->exists();
    }

    /** O app do paciente (núcleo + Fisio) está instalado? Sem as tabelas, não há link do app para mostrar. */
    private function temApp(): bool
    {
        return Schema::hasTable('fisio_portal_tokens') && Schema::hasTable('np_pacientes');
    }
}

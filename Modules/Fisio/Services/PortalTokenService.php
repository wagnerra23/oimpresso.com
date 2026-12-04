<?php

declare(strict_types=1);

namespace Modules\Fisio\Services;

use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Entities\PortalToken;
use Modules\NucleoPaciente\Entities\Paciente;
use Modules\NucleoPaciente\Services\Portal\AcessoDoPortal;

/**
 * Link + PIN do app do paciente, visto pelo Fisio. O dono é o NucleoPaciente
 * (`Modules\NucleoPaciente\Services\Portal\AcessoDoPortal` · ADR 0485 D4), que guarda o token, o PIN e a
 * trava. Esta classe só traduz a ficha de fisioterapia (`Patient`) para o paciente do núcleo, que tem o
 * mesmo id (ADR 0466 item 3), e devolve a ficha para as telas do portal que ainda moram no Fisio.
 */
class PortalTokenService
{
    public const PIN_OK = AcessoDoPortal::PIN_OK;

    public const PIN_INVALIDO = AcessoDoPortal::PIN_INVALIDO;

    public const PIN_BLOQUEADO = AcessoDoPortal::PIN_BLOQUEADO;

    public function __construct(private readonly AcessoDoPortal $nucleo) {}

    /**
     * @return array{token: string, pin: string, expires_at: \Illuminate\Support\Carbon}
     *
     * @throws \DomainException paciente bloqueado não recebe acesso ao portal (UC-FPS-07)
     */
    public function emitir(Patient $ficha): array
    {
        if ($ficha->estaBloqueado()) {
            throw new \DomainException('Paciente bloqueado não recebe acesso ao portal.');
        }

        return $this->nucleo->emitir($this->pacienteDaFicha($ficha));
    }

    /** Ficha do paciente dono de um token válido, ou null (mesmo null para toda falha). */
    public function validar(string $token): ?Patient
    {
        $p = $this->resolver($token)?->getRelation('patient');

        return $p instanceof Patient ? $p : null;
    }

    /** Linha viva do token com a ficha do Fisio carregada (`patient`), ou null. */
    public function resolver(string $token): ?PortalToken
    {
        $linha = $this->nucleo->resolver($token);
        if ($linha === null) {
            return null;
        }
        $ficha = Patient::withoutGlobalScopes() // SUPERADMIN: rota pública; filtra pelo business do token.
            ->where('business_id', (int) $linha->business_id)
            ->whereKey((int) $linha->patient_id)
            ->whereNull('blocked_at')
            ->first();
        if ($ficha === null) {
            return null;
        }

        $fisio = (new PortalToken())->newFromBuilder($linha->getAttributes());
        $fisio->setRelation('patient', $ficha);
        $fisio->setRelation('paciente', $linha->getRelation('paciente'));

        return $fisio;
    }

    public function revogar(Patient $ficha): void
    {
        $this->nucleo->revogar($this->pacienteDaFicha($ficha));
    }

    /** @return array{resultado: string, tentativas_restantes: int} */
    public function conferirPin(PortalToken $linha, string $pin): array
    {
        return $this->nucleo->conferirPin($linha, $pin);
    }

    public function tentativasRestantes(PortalToken $linha): int
    {
        return $this->nucleo->tentativasRestantes($linha);
    }

    /** O paciente do núcleo desta ficha (mesmo id), criado se a ficha for anterior ao lote N2. */
    private function pacienteDaFicha(Patient $ficha): Paciente
    {
        $p = Paciente::withoutGlobalScopes() // SUPERADMIN: empresa da ficha, explícita.
            ->where('business_id', (int) $ficha->business_id)
            ->whereKey((int) $ficha->id)
            ->first();

        return $p ?? Paciente::garantir((int) $ficha->business_id, (int) $ficha->contact_id, [
            'situacao' => (string) ($ficha->status ?? 'ativo'),
            'blocked_at' => $ficha->blocked_at,
        ]);
    }
}

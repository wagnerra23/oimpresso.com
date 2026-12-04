<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use DomainException;
use Modules\Associacoes\Entities\Associada;
use Modules\NucleoPaciente\Entities\Paciente;
use Modules\NucleoPaciente\Services\Portal\AcessoDoPortal;

/**
 * Link do app do paciente emitido para a associada (ADR 0488 D1 · US-NP-018 passo a): a associada vira
 * paciente do núcleo pela porta única (`Paciente::garantir`, uma ficha por contato e empresa, sem
 * duplicar) e recebe o link `/paciente/{token}` com PIN, pelo `AcessoDoPortal` do núcleo.
 *
 * Nada aqui mexe no link antigo da área (`/associacoes/m/{token}`): quem já tem link e PIN continua
 * entrando por ele até o passo (c) levar o antigo ao novo. É assim que ninguém perde o acesso na troca.
 *
 * Um paciente tem um link vivo só (ADR 0485 D4): se a mesma pessoa já era paciente da Fisio na mesma
 * empresa, emitir aqui troca o link dela (e o PIN), como "Gerar outro" faz na Fisio.
 */
class LinkDoAppDaAssociada
{
    public function __construct(private readonly AcessoDoPortal $acesso) {}

    /**
     * @return array{link: string, pin: string, expires_at: \Illuminate\Support\Carbon}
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
}

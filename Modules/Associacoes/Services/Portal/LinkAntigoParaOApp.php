<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services\Portal;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\PortalAssociada;
use Modules\NucleoPaciente\Entities\Paciente;
use Modules\NucleoPaciente\Services\Portal\AcessoDoPortal;
use Modules\NucleoPaciente\Services\Portal\SessaoDoPortal;

/**
 * O link antigo da área leva ao app do paciente (ADR 0488 D3 · US-NP-018 passo c).
 *
 * `/associacoes/m/{token}` válido leva a `/paciente/{token novo}` da MESMA pessoa, com o MESMO PIN:
 *  - na primeira vez, a associada vira paciente do núcleo pela porta única (`Paciente::garantir`) e nasce o
 *    link do app com o hash do PIN do link antigo, as tentativas, a trava e a validade dele
 *    ({@see AcessoDoPortal::emitirDeLinkAntigo()}); o link novo fica guardado cifrado na linha do antigo,
 *    para o mesmo link antigo levar sempre ao mesmo novo;
 *  - se o PIN do link antigo já foi aceito nesta sessão (ou aparelho lembrado), o do app também vale;
 *  - se a pessoa já tem um link vivo do app que não nasceu daqui (o da clínica), nada muda: o link antigo
 *    continua abrindo a área. Trocar o vivo derrubaria o acesso dela pela clínica.
 * Link inválido nem chega aqui (continua "link inválido"). Desligado por `associacoes.portal.link_antigo_leva_ao_app`
 * (falso por padrão até [W] ligar): ligado, todo associado com link antigo passa a entrar pelo app.
 */
class LinkAntigoParaOApp
{
    public function __construct(
        private readonly AcessoDoPortal $acesso,
        private readonly SessaoDoPortal $sessao,
    ) {}

    public function ligado(): bool
    {
        return (bool) config('associacoes.portal.link_antigo_leva_ao_app', false);
    }

    /** Token do app para onde o link antigo leva, ou null (fica na área). */
    public function destino(Request $request, PortalAssociada $area, Associada $associada, bool $pinDaAreaAceito): ?string
    {
        if (! $this->ligado()) {
            return null;
        }
        $guardado = $this->guardado($area);
        if ($guardado !== null) {
            $linha = $this->acesso->resolver($guardado);
            $p = $linha?->relationLoaded('paciente') ? $linha->getRelation('paciente') : null;
            if ($linha !== null && $p instanceof Paciente && (int) $p->contact_id === (int) $associada->contact_id && (int) $p->business_id === (int) $associada->business_id) {
                if ($pinDaAreaAceito) {
                    $request->session()->put($this->sessao->chave($linha), true);
                }

                return $guardado;
            }

            // O link do app que nasceu daqui foi revogado ou trocado pela clínica: fica na área, sem emitir outro.
            return null;
        }

        $paciente = Paciente::garantir((int) $associada->business_id, (int) $associada->contact_id);
        $r = $this->acesso->emitirDeLinkAntigo($paciente, (string) $area->pin_hash, $area->expires_at, (int) $area->tentativas, $area->travado_ate);
        if ($r === null) {
            return null;
        }
        PortalAssociada::withoutGlobalScopes() // SUPERADMIN: a própria linha do link antigo, no business do token.
            ->where('business_id', (int) $area->business_id)->whereKey($area->id)
            ->update(['token_app_cifrado' => Crypt::encryptString($r['token'])]);
        if ($pinDaAreaAceito) {
            $request->session()->put($this->sessao->chave($r['linha']), true);
        }

        return $r['token'];
    }

    /**
     * A associação revogou ou trocou o link da área: o link do app que nasceu dele cai junto (senão o PIN
     * antigo continuaria abrindo o app). Revoga só links do app que nasceram de link antigo desta associada.
     */
    public function revogarNascidosDaArea(Associada $associada): void
    {
        $tem = PortalAssociada::withoutGlobalScopes() // SUPERADMIN: links da PRÓPRIA associada, no business dela.
            ->where('business_id', (int) $associada->business_id)->where('associada_id', (int) $associada->id)
            ->whereNotNull('token_app_cifrado')->exists();
        if (! $tem) {
            return;
        }
        $paciente = Paciente::withoutGlobalScopes() // SUPERADMIN: empresa explícita da PRÓPRIA associada.
            ->where('business_id', (int) $associada->business_id)->where('contact_id', (int) $associada->contact_id)->first();
        if ($paciente !== null) {
            $this->acesso->revogar($paciente);
        }
    }

    private function guardado(PortalAssociada $area): ?string
    {
        $cifrado = $area->getAttribute('token_app_cifrado');
        if (! is_string($cifrado) || $cifrado === '') {
            return null;
        }
        try {
            return Crypt::decryptString($cifrado);
        } catch (DecryptException) {
            return null;
        }
    }
}

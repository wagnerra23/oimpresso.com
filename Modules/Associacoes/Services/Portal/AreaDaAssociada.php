<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services\Portal;

use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\PortalAssociada;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\PortalAssociadaService;
use Modules\NucleoPaciente\Entities\Paciente;
use Modules\NucleoPaciente\Entities\PortalToken;
use Modules\NucleoPaciente\Services\Portal\AcessoDoPortal;
use Modules\NucleoPaciente\Services\Portal\SessaoDoPortal;

/**
 * Acesso à área da associada (ADR 0485 D4, etapa 4 · US-ASSOC-038): um link só para a pessoa.
 *
 * A associação passa a mandar o link do app do paciente (`/paciente/{token}`), emitido pelo dono do
 * acesso, o NucleoPaciente (ADR 0461 D5). A associada é a pessoa (`contact`) e ganha um paciente do
 * núcleo na empresa da associação (`Paciente::garantir`). No app, a área dela é um cartão
 * (CartaoDaAssociacao) que leva a `/associacoes/m/{token}` com o MESMO token.
 *
 * Os links antigos (`assoc_portal_tokens`, token com prefixo `associacoes-portal|`) seguem abrindo
 * até vencer ou ser revogados: nada é emitido mais por eles. Toda falha devolve null — quem chama
 * mostra o mesmo estado vazio.
 */
class AreaDaAssociada
{
    public function __construct(
        private readonly PortalAssociadaService $legado,
        private readonly AcessoDoPortal $nucleo,
        private readonly SessaoDoPortal $sessao,
        private readonly AssociacoesAcesso $acesso,
    ) {}

    /** Quem o token abre, ou null. Aceita o token do núcleo e o antigo da associação. */
    public function abrir(Request $request, string $token): ?AcessoDaArea
    {
        $antigo = $this->legado->resolver($token);
        if ($antigo !== null) {
            /** @var Associada $associada */
            $associada = $antigo->getRelation('associada');

            return new AcessoDaArea(
                associada: $associada,
                businessId: (int) $antigo->business_id,
                pinAceito: $this->legado->acessoLiberado($request, $antigo), // sessão ou aparelho lembrado (UC-AMB-20)
                doNucleo: false,
                linhaAntiga: $antigo,
            );
        }

        $linha = $this->nucleo->resolver($token);
        $paciente = $linha?->getRelation('paciente');
        if (! $linha instanceof PortalToken || ! $paciente instanceof Paciente) {
            return null;
        }
        $associada = $this->daPessoa((int) $paciente->business_id, (int) $paciente->contact_id);
        if ($associada === null) {
            return null;
        }

        return new AcessoDaArea(
            associada: $associada,
            businessId: (int) $paciente->business_id,
            pinAceito: $this->sessao->pinAceito($request, $linha),
            doNucleo: true,
            linhaAntiga: null,
        );
    }

    /** Associada ATIVA desta pessoa nesta empresa, com o pacote ligado; senão null. */
    public function daPessoa(int $businessId, int $contactId): ?Associada
    {
        if ($contactId <= 0 || ! $this->acesso->pacoteAtivo($businessId)) {
            return null;
        }

        return Associada::withoutGlobalScopes() // SUPERADMIN: rota pública; filtra pela empresa do paciente.
            ->where('business_id', $businessId)
            ->where('contact_id', $contactId)
            ->where('situacao', 'ativa')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Emite o link do app para a associada (revoga os anteriores, do núcleo e os antigos).
     * Token e PIN em claro só existem no retorno.
     *
     * @return array{token: string, pin: string, expires_at: Carbon, link: string}
     *
     * @throws DomainException associada desligada não recebe acesso
     */
    public function emitir(Associada $associada): array
    {
        if ($associada->situacao !== 'ativa') {
            throw new DomainException('Associada desligada não recebe acesso à área do app.');
        }
        $this->legado->revogar($associada);
        $r = $this->nucleo->emitir($this->paciente($associada));

        return $r + ['link' => $this->base().'/paciente/'.$r['token']];
    }

    /** Revoga os links vivos da associada (do núcleo e os antigos). Não apaga linha. Devolve quantos. */
    public function revogar(Associada $associada): int
    {
        $antigos = $this->legado->revogar($associada);
        $paciente = $this->pacienteSeHouver($associada);
        if ($paciente === null) {
            return $antigos;
        }
        $vivos = $this->tokensVivos((int) $associada->business_id, [(int) $paciente->id])->count();
        $this->nucleo->revogar($paciente);

        return $antigos + $vivos;
    }

    /**
     * Até quando vale o link vivo de cada associada (o maior, entre o do núcleo e o antigo).
     *
     * @param  list<int>  $associadaIds
     * @return array<int, string> associada_id => data/hora
     */
    public function ateQuando(int $businessId, array $associadaIds): array
    {
        if ($associadaIds === []) {
            return [];
        }
        $ate = PortalAssociada::withoutGlobalScopes() // SUPERADMIN: empresa explícita.
            ->where('business_id', $businessId)->whereIn('associada_id', $associadaIds)
            ->whereNull('revogado_em')->where('expires_at', '>', now())
            ->selectRaw('associada_id, MAX(expires_at) as ate')->groupBy('associada_id')
            ->pluck('ate', 'associada_id')->map(static fn ($v) => (string) $v)->all();

        // Pessoa da associada → paciente do núcleo na mesma empresa.
        $contatos = Associada::withoutGlobalScopes() // SUPERADMIN: empresa explícita.
            ->where('business_id', $businessId)->whereIn('id', $associadaIds)->pluck('contact_id', 'id');
        $pacientes = Paciente::withoutGlobalScopes() // SUPERADMIN: empresa explícita.
            ->where('business_id', $businessId)->whereIn('contact_id', $contatos->values()->all())->pluck('id', 'contact_id');
        if ($pacientes->isEmpty()) {
            return $ate;
        }
        $porPaciente = $this->tokensVivos($businessId, $pacientes->values()->map(static fn ($id) => (int) $id)->all())
            ->selectRaw('patient_id, MAX(expires_at) as ate')->groupBy('patient_id')->pluck('ate', 'patient_id');

        foreach ($contatos as $associadaId => $contato) {
            $pid = $pacientes[$contato] ?? null;
            $novo = $pid !== null ? ($porPaciente[$pid] ?? null) : null;
            if ($novo !== null && (string) $novo > (string) ($ate[$associadaId] ?? '')) {
                $ate[(int) $associadaId] = (string) $novo;
            }
        }

        return $ate;
    }

    /** A associada recebeu link (de qualquer tipo) nos últimos N minutos? Trava de reenvio. */
    public function emitidoHaPouco(Associada $associada, int $minutos): bool
    {
        $biz = (int) $associada->business_id;
        $antigo = PortalAssociada::withoutGlobalScopes() // SUPERADMIN: links da associada, na empresa dela.
            ->where('business_id', $biz)->where('associada_id', (int) $associada->id)
            ->whereNull('revogado_em')->where('expires_at', '>', now())
            ->where('created_at', '>=', now()->subMinutes($minutos))->exists();
        if ($antigo) {
            return true;
        }
        $paciente = $this->pacienteSeHouver($associada);

        return $paciente !== null && $this->tokensVivos($biz, [(int) $paciente->id])
            ->where('created_at', '>=', now()->subMinutes($minutos))->exists();
    }

    /** A empresa já deu acesso ao app a alguma associada (link de qualquer tipo, vivo ou não)? */
    public function algumaVez(int $businessId): bool
    {
        if (PortalAssociada::withoutGlobalScopes()->where('business_id', $businessId)->exists()) { // SUPERADMIN: empresa explícita.
            return true;
        }
        $contatos = Associada::withoutGlobalScopes()->where('business_id', $businessId)->select('contact_id'); // SUPERADMIN: empresa explícita.
        $pacientes = Paciente::withoutGlobalScopes()->where('business_id', $businessId)->whereIn('contact_id', $contatos)->select('id'); // SUPERADMIN: idem.

        return PortalToken::withoutGlobalScopes()->where('business_id', $businessId)->whereIn('patient_id', $pacientes)->exists(); // SUPERADMIN: idem.
    }

    public function base(): string
    {
        return rtrim((string) config('associacoes.portal.url_base', url('/')), '/');
    }

    private function paciente(Associada $associada): Paciente
    {
        return Paciente::garantir((int) $associada->business_id, (int) $associada->contact_id);
    }

    private function pacienteSeHouver(Associada $associada): ?Paciente
    {
        return Paciente::withoutGlobalScopes() // SUPERADMIN: empresa explícita.
            ->where('business_id', (int) $associada->business_id)
            ->where('contact_id', (int) $associada->contact_id)
            ->first();
    }

    /**
     * @param  list<int>  $pacienteIds
     * @return \Illuminate\Database\Eloquent\Builder<PortalToken>
     */
    private function tokensVivos(int $businessId, array $pacienteIds)
    {
        return PortalToken::withoutGlobalScopes() // SUPERADMIN: empresa explícita.
            ->where('business_id', $businessId)->whereIn('patient_id', $pacienteIds)
            ->whereNull('revoked_at')->where('expires_at', '>', now());
    }
}

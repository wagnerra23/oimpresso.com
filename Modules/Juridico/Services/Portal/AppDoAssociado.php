<?php

declare(strict_types=1);

namespace Modules\Juridico\Services\Portal;

use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Modules\Juridico\Entities\Advogado;
use Modules\Juridico\Entities\Autorizacao;
use Modules\Juridico\Services\JuridicoAcesso;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso;
use Modules\NucleoPaciente\Entities\Paciente;
use Modules\NucleoPaciente\Services\Portal\AcessoDoPortal;
use Modules\NucleoPaciente\Services\Portal\ConsentimentosDoApp;
use Modules\NucleoPaciente\Services\Portal\SessaoDoPortal;

/**
 * Portões da tela do Jurídico no app do paciente (US-JURIDICO-011): os MESMOS do app do núcleo, lidos pelos
 * serviços do dono, o NucleoPaciente (ADR 0485 D4 · ADR 0461 D5): link válido (o business vem assinado no token),
 * PIN aceito ou aparelho lembrado, e consentimento de teleatendimento vigente. Além deles, os do Juridico: pacotes
 * do Juridico e do LinhaCuidado ativos e a empresa fora do modo escritório (ADR 0468 D3). Nova escolha exige um
 * plano aberto do associado; revogar, nunca — o titular sempre consegue tirar o acesso que deu.
 *
 * Sem login e sem sessão de empresa: toda leitura filtra pelo business do token (ADR 0093). O associado só vê e
 * revoga as PRÓPRIAS autorizações (paciente do token).
 */
class AppDoAssociado
{
    public function __construct(
        private readonly AcessoDoPortal $tokens,
        private readonly SessaoDoPortal $sessao,
        private readonly ConsentimentosDoApp $consentimentos,
    ) {}

    /**
     * @return array{erro: string|null, paciente: Paciente|null, plano: Plano|null}
     *                                                                             erro: link_invalido | pin_pendente | consentimento_pendente | indisponivel
     */
    public function abrir(Request $request, string $token): array
    {
        $nada = ['paciente' => null, 'plano' => null];
        $linha = $this->tokens->resolver($token);
        if ($linha === null) {
            return ['erro' => 'link_invalido'] + $nada;
        }
        if (! $this->sessao->pinAceito($request, $linha)) {
            return ['erro' => 'pin_pendente'] + $nada;
        }
        $paciente = $linha->getRelation('paciente');
        if (! $paciente instanceof Paciente) {
            return ['erro' => 'link_invalido'] + $nada;
        }
        if (! $this->consentimentos->vigente($paciente, ConsentimentosDoApp::TELEATENDIMENTO)) {
            return ['erro' => 'consentimento_pendente'] + $nada;
        }
        if (! $this->disponivel((int) $paciente->business_id)) {
            return ['erro' => 'indisponivel'] + $nada;
        }

        // Sem plano aberto não há nova escolha, mas a revogação das próprias autorizações continua aberta.
        return ['erro' => null, 'paciente' => $paciente, 'plano' => $this->planoDoAssociado($paciente)];
    }

    /** O Juridico da associação está ligado na empresa (pacotes do Juridico e do LinhaCuidado, sem o modo escritório). */
    public function disponivel(int $biz): bool
    {
        $jur = app(JuridicoAcesso::class);

        return $jur->pacoteAtivo($biz) && app(LinhaCuidadoAcesso::class)->pacoteAtivo($biz) && ! $jur->escritorioAtivo($biz);
    }

    /** Plano aberto mais recente do associado, com o Juridico disponível; senão null. */
    public function planoDoAssociado(Paciente $paciente): ?Plano
    {
        $biz = (int) $paciente->business_id;
        if (! $this->disponivel($biz)) {
            return null;
        }
        // SUPERADMIN: app do paciente sem sessão — filtro explícito pelo business do token (ADR 0093).
        $query = Plano::withoutGlobalScopes();

        return $query->where($query->qualifyColumn('business_id'), $biz)
            ->where($query->qualifyColumn('paciente_id'), (int) $paciente->id)
            ->whereIn($query->qualifyColumn('situacao'), Plano::ABERTAS)
            ->orderByDesc($query->qualifyColumn('id'))
            ->first();
    }

    /**
     * Advogados ATIVOS da associação, em ordem alfabética, só id, nome e OAB. Nada de foto, nota, contagem de casos
     * ou qualquer outra métrica (Lei 8.906/94 art. 1º II, Provimento 205/2021).
     *
     * @return list<array{id: int, nome: string, oab: string}>
     */
    public function advogados(int $biz): array
    {
        // SUPERADMIN: app do paciente sem sessão — filtro explícito pelo business do token (ADR 0093).
        return Advogado::withoutGlobalScopes()->ativos()->where('business_id', $biz)->with('usuario')->get()
            ->map(fn (Advogado $a) => ['id' => (int) $a->id, 'nome' => $a->nome(), 'oab' => $a->oab()])
            ->sortBy('nome', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
    }

    /** Advogado ativo da associação, ou 404 (outra empresa, desligado ou inexistente). */
    public function advogadoOuFalha(int $biz, int $id): Advogado
    {
        // SUPERADMIN: idem — o business do token.
        return Advogado::withoutGlobalScopes()->ativos()->where('business_id', $biz)->findOrFail($id);
    }

    /**
     * Autorizações do PRÓPRIO associado (ativas e revogadas), mais recentes primeiro.
     *
     * @return Collection<int, Autorizacao>
     */
    public function autorizacoes(Paciente $paciente): Collection
    {
        // SUPERADMIN: idem — o business e o paciente do token.
        return Autorizacao::withoutGlobalScopes()->with('advogado.usuario')
            ->where('business_id', (int) $paciente->business_id)
            ->where('paciente_id', (int) $paciente->id)
            ->orderByDesc('id')->get();
    }

    /** Autorização do PRÓPRIO associado, ou 404 (de outro associado ou de outra empresa). */
    public function autorizacaoOuFalha(Paciente $paciente, int $id): Autorizacao
    {
        // SUPERADMIN: idem — o business e o paciente do token.
        return Autorizacao::withoutGlobalScopes()
            ->where('business_id', (int) $paciente->business_id)
            ->where('paciente_id', (int) $paciente->id)
            ->findOrFail($id);
    }
}

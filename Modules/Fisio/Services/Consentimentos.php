<?php

declare(strict_types=1);

namespace Modules\Fisio\Services;

use Modules\Fisio\Entities\Consent;
use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Entities\Study;
use Modules\NucleoPaciente\Entities\Paciente;
use Modules\NucleoPaciente\Services\Portal\ConsentimentosDoApp;

/**
 * Consentimentos do paciente, separados e versionados (LGPD; ADR 0437 §7; etapa 02 T-07b).
 *
 * Cada finalidade é independente: `teleatendimento` (tratamento à distância — sem ele o portal
 * não mostra o programa), `whatsapp` (lembretes e mensagens), `camera` (exercício acompanhado
 * pela câmera, F2), `imagem`, `marketing` e `treino_ia`. A lista FECHADA e a versão vigente
 * vêm de `config('fisio.consent_versions')`; a versão nunca vem do corpo do request.
 *
 * `pesquisa` é à parte (etapa 07 P-02): um consentimento POR ESTUDO, com `study_id` e a versão
 * do TCLE aprovada pelo CEP daquele estudo. Não está na lista da config, então as rotas
 * genéricas do portal não o concedem nem o revogam.
 *
 * Desde a ADR 0485 D4 (etapa 2) as finalidades do app são do NucleoPaciente
 * (`ConsentimentosDoApp`): estes métodos genéricos delegam para lá, sobre a mesma tabela. Fica aqui só
 * o que é do Fisio: a pesquisa, que existe por estudo.
 *
 * Consentimento só vale na versão vigente e sem `revoked_at`. Revogar preenche `revoked_at`;
 * a linha fica como prova (o model recusa DELETE). Sem sessão de usuário (portal público), as
 * consultas filtram o business do paciente explicitamente (ADR 0093).
 */
class Consentimentos
{
    public const TELEATENDIMENTO = 'teleatendimento';

    public const PESQUISA = 'pesquisa';

    /** Enviar foto de exame ou receita pelo portal (US-FISIO-063, parte 4). */
    public const DOCUMENTOS = 'documentos';

    /** @return list<string> finalidades aceitas (lista fechada da config) */
    public function finalidades(): array
    {
        return $this->nucleo()->finalidades();
    }

    public function versaoVigente(string $finalidade): ?string
    {
        return $this->nucleo()->versaoVigente($finalidade);
    }

    /** O paciente tem consentimento ativo na versão vigente desta finalidade? */
    public function vigente(Patient $paciente, string $finalidade): bool
    {
        return $this->nucleo()->vigente($this->doNucleo($paciente), $finalidade);
    }

    /** @return array<string, bool> finalidade => vigente */
    public function situacao(Patient $paciente): array
    {
        return $this->nucleo()->situacao($this->doNucleo($paciente));
    }

    /**
     * Registra o aceite na versão vigente. Já aceito na versão vigente: devolve o existente
     * (`criado = false`), sem linha nova.
     *
     * @return array{consentimento: Consent, criado: bool}
     */
    public function conceder(Patient $paciente, string $finalidade, ?string $ip, string $canal): array
    {
        $r = $this->nucleo()->conceder($this->doNucleo($paciente), $finalidade, $ip, $canal);

        return ['consentimento' => (new Consent())->newFromBuilder($r['consentimento']->getAttributes()), 'criado' => $r['criado']];
    }

    /** Revoga todo consentimento ativo da finalidade (qualquer versão). Devolve quantos revogou. */
    public function revogar(Patient $paciente, string $finalidade): int
    {
        return $this->nucleo()->revogar($this->doNucleo($paciente), $finalidade);
    }

    /**
     * Aceite do TCLE de um estudo, na versão aprovada pelo CEP. Estudo de outra empresa ou fora
     * de `ativo` é recusado: o paciente só participa de estudo da própria clínica.
     *
     * @return array{consentimento: Consent, criado: bool}
     */
    public function concederPesquisa(Patient $paciente, Study $estudo, ?string $ip, string $canal): array
    {
        if ((int) $estudo->business_id !== (int) $paciente->business_id) {
            throw new \InvalidArgumentException('estudo de outra empresa');
        }
        if ($estudo->status !== Study::STATUS_ATIVO) {
            throw new \InvalidArgumentException('estudo fora de andamento');
        }

        $versao = (string) $estudo->tcle_version;
        $existente = $this->ativosPesquisa($paciente, $estudo)->where('version', $versao)->first();
        if ($existente !== null) {
            return ['consentimento' => $existente, 'criado' => false];
        }

        $novo = Consent::withoutGlobalScopes() // SUPERADMIN: grava no business do PRÓPRIO paciente (sem sessão no portal).
            ->create([
                'business_id' => (int) $paciente->business_id,
                'patient_id' => (int) $paciente->id,
                'purpose' => self::PESQUISA,
                'study_id' => (int) $estudo->id,
                'version' => $versao,
                'granted_at' => now(),
                'revoked_at' => null,
                'ip' => $ip,
                'channel' => $canal,
            ]);

        return ['consentimento' => $novo, 'criado' => true];
    }

    /** O paciente aceitou o TCLE na versão vigente deste estudo, sem revogar? */
    public function pesquisaVigente(Patient $paciente, Study $estudo): bool
    {
        return (int) $estudo->business_id === (int) $paciente->business_id
            && $this->ativosPesquisa($paciente, $estudo)->where('version', (string) $estudo->tcle_version)->exists();
    }

    /** Revoga o consentimento de pesquisa deste estudo (qualquer versão). Devolve quantos revogou. */
    public function revogarPesquisa(Patient $paciente, Study $estudo): int
    {
        return $this->ativosPesquisa($paciente, $estudo)->update(['revoked_at' => now()]);
    }

    /**
     * Estudos com consentimento de pesquisa ativo do paciente, para a tela de Configurações do
     * portal (etapa 07 P-02): é dali que ele sai do estudo. Só estudo da empresa do paciente; o
     * aceite precisa estar na versão do TCLE vigente daquele estudo.
     *
     * @return list<array{study_id:int,titulo:string,versao:string,aceito_em:string,canal:string}>
     */
    public function estudos(Patient $paciente): array
    {
        $aceites = $this->ativos($paciente, self::PESQUISA)->whereNotNull('study_id')->orderBy('granted_at')->get();
        if ($aceites->isEmpty()) {
            return [];
        }
        $estudos = Study::withoutGlobalScopes() // SUPERADMIN: portal público sem sessão; filtra pelo business do paciente.
            ->where('business_id', (int) $paciente->business_id)
            ->whereIn('id', $aceites->pluck('study_id')->all())
            ->get()->keyBy('id');

        $out = [];
        foreach ($aceites as $c) {
            $estudo = $estudos->get((int) $c->study_id);
            if ($estudo === null || (string) $c->version !== (string) $estudo->tcle_version) {
                continue;
            }
            $out[] = [
                'study_id' => (int) $estudo->id,
                'titulo' => (string) $estudo->title,
                'versao' => (string) $c->version,
                'aceito_em' => $c->granted_at->format('Y-m-d'),
                'canal' => (string) $c->channel,
            ];
        }

        return $out;
    }

    /** @return \Illuminate\Database\Eloquent\Builder<Consent> */
    private function ativosPesquisa(Patient $paciente, Study $estudo)
    {
        return $this->ativos($paciente, self::PESQUISA)->where('study_id', (int) $estudo->id);
    }

    /** @return \Illuminate\Database\Eloquent\Builder<Consent> */
    private function ativos(Patient $paciente, string $finalidade)
    {
        return Consent::withoutGlobalScopes() // SUPERADMIN: portal público sem sessão; filtra pelo business do paciente.
            ->where('business_id', (int) $paciente->business_id)
            ->where('patient_id', (int) $paciente->id)
            ->where('purpose', $finalidade)
            ->whereNull('revoked_at');
    }

    private function nucleo(): ConsentimentosDoApp
    {
        return app(ConsentimentosDoApp::class);
    }

    /** O paciente do núcleo com o mesmo id da ficha (ADR 0466 item 3), sem ir ao banco. */
    private function doNucleo(Patient $paciente): Paciente
    {
        return (new Paciente())->newFromBuilder(['id' => (int) $paciente->id, 'business_id' => (int) $paciente->business_id]);
    }
}

<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Modules\NucleoPaciente\Contracts\AdaptadorFhir;
use Modules\NucleoPaciente\Entities\Auditoria;
use Modules\NucleoPaciente\Entities\Consentimento;
use Modules\NucleoPaciente\Entities\Convite;
use Modules\NucleoPaciente\Entities\Envio;
use Modules\NucleoPaciente\Entities\Recebimento;
use Modules\NucleoPaciente\Support\Convites;
use Modules\NucleoPaciente\Support\MontadorBundle;

/**
 * O ÚNICO ponto do sistema que escreve em duas empresas (ADR 0459 D3 · US-NP-007).
 *
 * Recebe só ids: a empresa de origem, o consentimento e as classes dos adaptadores do módulo dono do
 * dado (o núcleo não importa o Fisio — D1). Nada vem de sessão nem de requisição. O destino é SEMPRE o
 * `business_id` do convite que o consentimento aponta, nunca um id passado de fora.
 *
 * Dentro de uma transação, com o consentimento travado: relê o consentimento NA ORIGEM e o convite;
 * se revogado, vencido, já enviado (uma vez) ou com convite inválido, não envia nada e grava
 * `envio_bloqueado` na auditoria da origem. Senão gasta o convite (uso único, no primeiro envio),
 * monta o Bundle só com `Patient` + os tipos e o período do consentimento, e grava np_envios +
 * auditoria na origem e np_recebimentos (pendente) + auditoria no destino, com o mesmo sha256.
 * Aceitar ou recusar é a US-NP-008.
 */
class TransferenciaPorConsentimento implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    /** @param list<class-string<AdaptadorFhir>> $adaptadores */
    public function __construct(
        public readonly int $businessOrigemId,
        public readonly int $consentimentoId,
        public readonly array $adaptadores,
    ) {}

    public function handle(Convites $convites): void
    {
        DB::transaction(function () use ($convites) {
            // SUPERADMIN: transferência ordenada pelo titular (ADR 0457 D3, ADR 0459 D3) — job sem sessão; origem filtrada explicitamente.
            $c = Consentimento::withoutGlobalScopes()->where('business_id', $this->businessOrigemId)
                ->whereKey($this->consentimentoId)->lockForUpdate()->first();
            if ($c === null) {
                return; // não há esse consentimento nesta origem: nada sai e não há paciente a quem atribuir.
            }
            // SUPERADMIN: transferência ordenada pelo titular (ADR 0457 D3, ADR 0459 D3) — envios só da própria origem.
            $jaEnviou = Envio::withoutGlobalScopes()->where('business_id', $this->businessOrigemId)
                ->where('consentimento_id', $c->id)->exists();
            // SUPERADMIN: transferência ordenada pelo titular (ADR 0457 D3, ADR 0459 D3) — só confere o convite do destino, não lê mais nada de lá.
            $convite = Convite::withoutGlobalScopes()->where('business_id', $c->business_destino_id)
                ->whereKey($c->convite_id)->lockForUpdate()->first();

            $motivo = $this->motivoBloqueio($c, $convite, $jaEnviou);
            $bundle = $motivo === null ? $this->montar($c) : null;
            if ($motivo === null && ! in_array('Patient', MontadorBundle::tipos((array) $bundle), true)) {
                $motivo = 'paciente_indisponivel'; // D5: Patient vai sempre; sem ele o destino não confere a pessoa.
            }
            // Uso único: o primeiro envio gasta o convite, atômico, só depois de tudo conferido.
            if ($motivo === null && ! $jaEnviou && $convite !== null && $convites->consumirConvite($convite) === null) {
                $motivo = 'convite_invalido';
            }
            if ($motivo !== null || $convite === null || $bundle === null) {
                $this->bloquear($c, $motivo ?? 'convite_invalido');

                return;
            }
            $this->enviar($c, (int) $convite->business_id, (int) $convite->id, $bundle);
        });
    }

    private function motivoBloqueio(Consentimento $c, ?Convite $convite, bool $jaEnviou): ?string
    {
        if ($c->revoked_at !== null) {
            return 'revogado';
        }
        if ($c->validade === 'uma_vez' && $jaEnviou) {
            return 'ja_enviado';
        }
        if ($c->validade === 'continuo' && ($c->valido_ate === null || $c->valido_ate->lt(Carbon::today()))) {
            return 'vencido';
        }
        if ($convite === null || (int) $convite->business_id === (int) $c->business_id) {
            return 'convite_invalido';
        }
        // Primeiro envio: o convite precisa estar vigente (será gasto). Envios seguintes do contínuo:
        // o convite já foi gasto por este consentimento e não pode ter sido revogado.
        $valido = $jaEnviou ? ($convite->usado_em !== null && $convite->revogado_em === null) : $convite->vigente();

        return $valido ? null : 'convite_invalido';
    }

    /** @return array<string, mixed> Bundle só com Patient + os tipos e o período do consentimento */
    private function montar(Consentimento $c): array
    {
        $permitidos = ['Patient', ...$c->tipos];
        $adaptadores = array_values(array_filter($this->instanciarAdaptadores(), static fn (AdaptadorFhir $a) => in_array($a->tipoRecurso(), $permitidos, true)));

        return MontadorBundle::montar($adaptadores, (int) $c->business_id, (int) $c->paciente_id, $c->periodo_inicio, $c->periodo_fim);
    }

    /** @param array<string, mixed> $bundle */
    private function enviar(Consentimento $c, int $destino, int $conviteId, array $bundle): void
    {
        $tipos = MontadorBundle::tipos($bundle);
        $pacote = (string) json_encode($bundle, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $sha = hash('sha256', $pacote);
        $uuid = (string) Str::uuid();
        $recursos = array_map(static fn (array $e) => ['resourceType' => (string) $e['resource']['resourceType'], 'id' => (string) $e['resource']['id']], $bundle['entry']);

        // SUPERADMIN: transferência ordenada pelo titular (ADR 0457 D3, ADR 0459 D3) — escrita na origem.
        $envio = Envio::withoutGlobalScopes()->create(['business_id' => $c->business_id, 'envio_uuid' => $uuid, 'consentimento_id' => $c->id,
            'paciente_id' => $c->paciente_id, 'business_destino_id' => $destino, 'situacao' => 'enviado', 'tipos' => $tipos,
            'recursos' => $recursos, 'sha256' => $sha]);
        // SUPERADMIN: transferência ordenada pelo titular (ADR 0457 D3, ADR 0459 D3) — escrita no destino, pendente de aceite.
        $receb = Recebimento::withoutGlobalScopes()->create(['business_id' => $destino, 'envio_uuid' => $uuid, 'business_origem_id' => $c->business_id,
            'convite_id' => $conviteId, 'pacote' => $pacote, 'sha256' => $sha, 'tipos' => $tipos]);

        $detalhes = ['envio_uuid' => $uuid, 'tipos' => $tipos, 'recursos' => count($recursos), 'sha256' => $sha];
        // SUPERADMIN: transferência ordenada pelo titular (ADR 0457 D3, ADR 0459 D3) — auditoria nas duas pontas.
        Auditoria::withoutGlobalScopes()->create(['business_id' => $c->business_id, 'evento' => 'envio', 'ator' => 'sistema',
            'paciente_id' => $c->paciente_id, 'referencia_tipo' => 'np_envios', 'referencia_id' => $envio->id, 'detalhes' => $detalhes]);
        Auditoria::withoutGlobalScopes()->create(['business_id' => $destino, 'evento' => 'recebimento', 'ator' => 'sistema',
            'referencia_tipo' => 'np_recebimentos', 'referencia_id' => $receb->id, 'detalhes' => $detalhes]);
    }

    private function bloquear(Consentimento $c, string $motivo): void
    {
        // SUPERADMIN: transferência ordenada pelo titular (ADR 0457 D3, ADR 0459 D3) — só a origem registra; nada vai ao destino.
        Auditoria::withoutGlobalScopes()->create(['business_id' => $c->business_id, 'evento' => 'envio_bloqueado', 'ator' => 'sistema',
            'paciente_id' => $c->paciente_id, 'referencia_tipo' => 'np_consentimentos', 'referencia_id' => $c->id,
            'detalhes' => ['motivo' => $motivo]]);
    }

    /** @return list<AdaptadorFhir> */
    private function instanciarAdaptadores(): array
    {
        return array_map(static function (string $classe): AdaptadorFhir {
            $a = app($classe);
            if (! $a instanceof AdaptadorFhir) {
                throw new InvalidArgumentException("Classe {$classe} não implementa AdaptadorFhir.");
            }

            return $a;
        }, $this->adaptadores);
    }
}

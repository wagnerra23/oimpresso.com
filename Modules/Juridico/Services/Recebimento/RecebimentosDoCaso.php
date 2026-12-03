<?php

declare(strict_types=1);

namespace Modules\Juridico\Services\Recebimento;

use App\Utils\ModuleUtil;
use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Juridico\Entities\Acesso;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Services\RegistroDeAcesso;
use Modules\NucleoPaciente\Entities\Recebimento;
use Modules\NucleoPaciente\Http\Controllers\DataController as Nucleo;
use Modules\NucleoPaciente\Support\Convites;

/**
 * O vínculo caso ↔ convite ↔ recebimento do NucleoPaciente (US-JURIDICO-015 · ADR 0459 D2/D3).
 *
 * O convite é gerado pelo contrato público do NucleoPaciente (`Support\Convites`) a partir do caso; o vínculo com o
 * caso fica em jr_acessos (`caso_alterado`, evento `convite_gerado`, só ids). Chega o pacote, o recebimento traz o
 * `convite_id` — é assim que a tela sabe que aquele pacote é DESTE caso, sem casar por nome, CPF ou CNS. Tudo na
 * empresa do caso; nada de outra empresa é lido.
 */
class RecebimentosDoCaso
{
    public const EVENTO_CONVITE = 'convite_gerado';

    public function __construct(
        private readonly Convites $convites,
        private readonly RegistroDeAcesso $registro,
        private readonly MaterializadorDoRecebimento $materializador,
    ) {}

    /** O NucleoPaciente está contratado pela empresa (pacote do superadmin). */
    public function nucleoAtivo(int $biz): bool
    {
        return (bool) app(ModuleUtil::class)->hasThePermissionInSubscription($biz, Nucleo::PACOTE, 'superadmin_package');
    }

    public function podeConvidar(Authenticatable $user): bool
    {
        return $user->can(Nucleo::PERM_CONVITE);
    }

    public function podeDecidir(Authenticatable $user): bool
    {
        return $user->can(Nucleo::PERM_RECEBIMENTO);
    }

    /** @return array{id: int, codigo: string, expira_em: string} o código puro, mostrado uma vez só */
    public function gerarConvite(Caso $caso, Authenticatable $user): array
    {
        [$convite, $codigo] = $this->convites->gerar((int) $caso->business_id, (int) $user->getAuthIdentifier());
        $this->registro->doCaso($caso, $user, 'caso_alterado', ['evento' => self::EVENTO_CONVITE, 'convite_id' => (int) $convite->id]);

        return ['id' => (int) $convite->id, 'codigo' => $codigo, 'expira_em' => $convite->expires_at->toIso8601String()];
    }

    /** @return list<int> convites gerados a partir deste caso */
    public function convitesDoCaso(Caso $caso): array
    {
        return Acesso::query()->where('business_id', $caso->business_id)->where('caso_id', $caso->id)
            ->where('acao', 'caso_alterado')->where('detalhes->evento', self::EVENTO_CONVITE)->get(['detalhes'])
            ->map(fn (Acesso $a) => (int) ($a->detalhes['convite_id'] ?? 0))->filter()->unique()->values()->all();
    }

    /**
     * Caso do escritório de onde saiu o convite, na empresa dada. Usado pelo listener do aceite.
     */
    public function casoDoConvite(int $biz, int $conviteId): ?Caso
    {
        $casoId = Acesso::query()->where('business_id', $biz)->where('acao', 'caso_alterado')
            ->where('detalhes->evento', self::EVENTO_CONVITE)->where('detalhes->convite_id', $conviteId)
            ->orderByDesc('id')->value('caso_id');

        return $casoId === null ? null : Caso::query()->where('business_id', $biz)
            ->where('origem', Caso::ORIGEM_ESCRITORIO)->whereKey((int) $casoId)->first();
    }

    /**
     * Pacotes que chegaram pelos convites deste caso e ainda pedem decisão: pendentes (aceitar ou recusar) e aceitos no
     * NucleoPaciente que ainda não entraram no caso. Cada um com o resumo do conteúdo.
     *
     * @return list<array<string, mixed>>
     */
    public function pacotes(Caso $caso): array
    {
        $convites = $this->convitesDoCaso($caso);
        if ($convites === []) {
            return [];
        }
        $biz = (int) $caso->business_id;

        return Recebimento::query()->where('business_id', $biz)->whereIn('convite_id', $convites)
            ->whereIn('situacao', ['pendente', 'aceito'])->orderByDesc('created_at')->limit(20)->get()
            ->reject(fn (Recebimento $r) => $r->situacao === 'aceito' && $this->materializador->jaImportado($biz, (int) $r->id))
            ->map(function (Recebimento $r) use ($caso) {
                $bundle = (array) json_decode((string) $r->pacote, true);

                return [
                    'id' => (int) $r->id,
                    'situacao' => $r->situacao,
                    'de_outro_cliente' => $r->situacao === 'aceito' && (int) $r->paciente_id !== (int) $caso->contact_id,
                    'titular' => ResumoDoPacote::titular($bundle),
                    'recebido_em' => $r->created_at->toIso8601String(),
                    'resumo' => ResumoDoPacote::resumo($bundle),
                ];
            })->values()->all();
    }

    /** Pacote deste caso (pelo convite) ou null. */
    public function pacoteDoCaso(Caso $caso, int $recebimentoId): ?Recebimento
    {
        $convites = $this->convitesDoCaso($caso);

        return $convites === [] ? null : Recebimento::query()->where('business_id', $caso->business_id)
            ->whereIn('convite_id', $convites)->whereKey($recebimentoId)->first();
    }
}

<?php

namespace Modules\Juridico\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Juridico\Entities\Advogado;
use Modules\Juridico\Entities\Autorizacao;
use Modules\Juridico\Entities\Caso;
use Modules\LinhaCuidado\Entities\Plano;

/**
 * Consentimento do associado (US-JURIDICO-002 · LGPD art. 7º I, art. 8º §5º, art. 11 II a, art. 18 IX).
 *
 * Conceder: a equipe registra a escolha que o ASSOCIADO fez — o advogado, o que ele vê e como manifestou. O
 * sistema não sugere nem ordena advogados (Lei 8.906/94 art. 1º II, Provimento 205/2021). Nasce o caso.
 * Revogar: grava a data, quem e por quê; o acesso do advogado cai na próxima requisição. Nada se apaga.
 * Uma autorização ativa por plano e advogado: escolher de novo o mesmo advogado exige revogar antes.
 *
 * O próprio associado também escolhe e revoga no app (US-JURIDICO-011): mesmas regras, meio `app_do_associado`,
 * sem usuário da equipe (`registrada_por` e `revogada_por` vazios) e o registro de acesso marca `por: associado`.
 */
class Autorizacoes
{
    public function __construct(private readonly RegistroDeAcesso $registro) {}

    /**
     * @param  list<string>  $escopo
     */
    public function conceder(Plano $plano, Advogado $advogado, array $escopo, string $meio, string $tipoCaso, Authenticatable $user): Autorizacao
    {
        return $this->registrar($plano, $advogado, $escopo, $meio, $tipoCaso, $user);
    }

    /**
     * A escolha feita pelo próprio associado no app (US-JURIDICO-011). Ele mesmo confirma; não há usuário da equipe.
     *
     * @param  list<string>  $escopo
     */
    public function concederPeloAssociado(Plano $plano, Advogado $advogado, array $escopo, string $tipoCaso): Autorizacao
    {
        return $this->registrar($plano, $advogado, $escopo, Autorizacao::MEIO_APP, $tipoCaso, null);
    }

    /** @param  list<string>  $escopo */
    private function registrar(Plano $plano, Advogado $advogado, array $escopo, string $meio, string $tipoCaso, ?Authenticatable $user): Autorizacao
    {
        if ($advogado->situacao !== 'ativo' || (int) $advogado->business_id !== (int) $plano->business_id) {
            throw ValidationException::withMessages(['advogado_id' => 'Advogado indisponível nesta associação.']);
        }
        $jaAtiva = Autorizacao::query()->ativas()->where('plano_id', $plano->id)->where('advogado_id', $advogado->id)->exists();
        if ($jaAtiva) {
            throw ValidationException::withMessages(['advogado_id' => 'Este associado já autorizou este advogado. Para mudar o que ele vê, revogue e registre de novo.']);
        }

        return DB::transaction(function () use ($plano, $advogado, $escopo, $meio, $tipoCaso, $user) {
            $autorizacao = Autorizacao::query()->create([
                'business_id' => $plano->business_id,
                'plano_id' => $plano->id,
                'paciente_id' => $plano->paciente_id,
                'advogado_id' => $advogado->id,
                'escopo' => array_values(array_unique($escopo)),
                'finalidade' => (string) config('juridico.finalidade'),
                'meio' => $meio,
                'concedida_em' => now(),
                'registrada_por' => $user !== null ? (int) $user->getAuthIdentifier() : null,
            ]);
            Caso::query()->create([
                'business_id' => $plano->business_id,
                'autorizacao_id' => $autorizacao->id,
                'advogado_id' => $advogado->id,
                'plano_id' => $plano->id,
                'paciente_id' => $plano->paciente_id,
                'tipo' => $tipoCaso,
                'situacao' => 'novo',
            ]);
            $this->registro->daAutorizacao($autorizacao->fresh() ?? $autorizacao, $user, 'autorizacao_concedida', [
                'advogado_id' => $advogado->id, 'escopo' => $autorizacao->escopo, 'meio' => $meio,
            ] + ($user === null ? ['por' => 'associado'] : []));

            return $autorizacao;
        });
    }

    public function revogar(Autorizacao $autorizacao, Authenticatable $user, ?string $motivo): Autorizacao
    {
        return $this->encerrar($autorizacao, $user, $motivo);
    }

    /** O associado revoga no app (US-JURIDICO-011): o acesso do advogado cai na próxima requisição. */
    public function revogarPeloAssociado(Autorizacao $autorizacao, ?string $motivo): Autorizacao
    {
        return $this->encerrar($autorizacao, null, $motivo);
    }

    private function encerrar(Autorizacao $autorizacao, ?Authenticatable $user, ?string $motivo): Autorizacao
    {
        if (! $autorizacao->ativa()) {
            throw ValidationException::withMessages(['autorizacao' => 'Esta autorização já foi revogada.']);
        }
        $autorizacao->forceFill([
            'revogada_em' => now(),
            'revogada_por' => $user !== null ? (int) $user->getAuthIdentifier() : null,
            'motivo_revogacao' => $motivo !== null && trim($motivo) !== '' ? mb_substr(trim($motivo), 0, 255) : null,
        ])->save();
        $this->registro->daAutorizacao($autorizacao, $user, 'autorizacao_revogada', $user === null ? ['por' => 'associado'] : null);

        return $autorizacao;
    }
}

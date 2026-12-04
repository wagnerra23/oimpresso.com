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
 * Pedido de aviso: o associado pede (ou cancela) o aviso de prazo pelo WhatsApp; a equipe registra (US-JURIDICO-007).
 *
 * Pelo app (US-JURIDICO-011): o próprio associado concede e revoga, sem intermediário. A regra é a MESMA
 * ({@see validarEscolha}); muda só quem fica no registro: `meio = app` e `registrada_por` nulo na concessão,
 * `revogada_pelo_associado` na revogação, e `ator = associado` em `jr_acessos` (a equipe grava `ator = equipe`).
 */
class Autorizacoes
{
    public function __construct(private readonly RegistroDeAcesso $registro) {}

    /**
     * Registro pela equipe da escolha que o associado fez (US-JURIDICO-002).
     *
     * @param  list<string>  $escopo
     */
    public function conceder(Plano $plano, Advogado $advogado, array $escopo, string $meio, string $tipoCaso, Authenticatable $user): Autorizacao
    {
        $this->validarEscolha($plano, $advogado);

        return $this->gravar($plano, $advogado, $escopo, $meio, $tipoCaso, (int) $user->getAuthIdentifier(),
            fn (Autorizacao $a, array $d) => $this->registro->daAutorizacao($a, $user, 'autorizacao_concedida', $d + ['ator' => RegistroDeAcesso::ATOR_EQUIPE]));
    }

    /**
     * O próprio associado escolhe no app (US-JURIDICO-011). Quem chama garante que o plano é DELE.
     *
     * @param  list<string>  $escopo
     */
    public function concederPeloAssociado(Plano $plano, Advogado $advogado, array $escopo, string $tipoCaso): Autorizacao
    {
        $this->validarEscolha($plano, $advogado);

        return $this->gravar($plano, $advogado, $escopo, Autorizacao::MEIO_APP, $tipoCaso, null,
            fn (Autorizacao $a, array $d) => $this->registro->daAutorizacaoPeloAssociado($a, 'autorizacao_concedida', $d));
    }

    public function revogar(Autorizacao $autorizacao, Authenticatable $user, ?string $motivo): Autorizacao
    {
        $this->validarRevogacao($autorizacao);
        $autorizacao->forceFill([
            'revogada_em' => now(),
            'revogada_por' => (int) $user->getAuthIdentifier(),
            'motivo_revogacao' => $motivo !== null && trim($motivo) !== '' ? mb_substr(trim($motivo), 0, 255) : null,
        ])->save();
        $this->registro->daAutorizacao($autorizacao, $user, 'autorizacao_revogada', ['ator' => RegistroDeAcesso::ATOR_EQUIPE]);

        return $autorizacao;
    }

    /** O próprio associado revoga no app (US-JURIDICO-011). Quem chama garante que a autorização é DELE. */
    public function revogarPeloAssociado(Autorizacao $autorizacao): Autorizacao
    {
        $this->validarRevogacao($autorizacao);
        $autorizacao->forceFill([
            'revogada_em' => now(),
            'revogada_por' => null,
            'revogada_pelo_associado' => true,
        ])->save();
        $this->registro->daAutorizacaoPeloAssociado($autorizacao, 'autorizacao_revogada');

        return $autorizacao;
    }

    /** Regra única de concessão: advogado ativo da mesma empresa e uma autorização ativa por plano e advogado. */
    private function validarEscolha(Plano $plano, Advogado $advogado): void
    {
        if ($advogado->situacao !== 'ativo' || (int) $advogado->business_id !== (int) $plano->business_id) {
            throw ValidationException::withMessages(['advogado_id' => 'Advogado indisponível nesta associação.']);
        }
        $jaAtiva = Autorizacao::query()->ativas()
            ->where('business_id', (int) $plano->business_id)
            ->where('plano_id', $plano->id)->where('advogado_id', $advogado->id)->exists();
        if ($jaAtiva) {
            throw ValidationException::withMessages(['advogado_id' => 'Este associado já autorizou este advogado. Para mudar o que ele vê, revogue e registre de novo.']);
        }
    }

    private function validarRevogacao(Autorizacao $autorizacao): void
    {
        if (! $autorizacao->ativa()) {
            throw ValidationException::withMessages(['autorizacao' => 'Esta autorização já foi revogada.']);
        }
    }

    /**
     * @param  list<string>  $escopo
     * @param  callable(Autorizacao, array<string, mixed>): mixed  $registrar
     */
    private function gravar(Plano $plano, Advogado $advogado, array $escopo, string $meio, string $tipoCaso, ?int $registradaPor, callable $registrar): Autorizacao
    {
        return DB::transaction(function () use ($plano, $advogado, $escopo, $meio, $tipoCaso, $registradaPor, $registrar) {
            $autorizacao = Autorizacao::query()->create([
                'business_id' => $plano->business_id,
                'plano_id' => $plano->id,
                'paciente_id' => $plano->paciente_id,
                'advogado_id' => $advogado->id,
                'escopo' => array_values(array_unique($escopo)),
                'finalidade' => (string) config('juridico.finalidade'),
                'meio' => $meio,
                'concedida_em' => now(),
                'registrada_por' => $registradaPor,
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
            $registrar($autorizacao->fresh() ?? $autorizacao, ['advogado_id' => $advogado->id, 'escopo' => $autorizacao->escopo, 'meio' => $meio]);

            return $autorizacao;
        });
    }

    /**
     * O associado pediu (ou cancelou) o aviso de prazo pelo WhatsApp (US-JURIDICO-007). Só em autorização ativa;
     * fica no registro de acesso. Sem mudança, não grava nada.
     */
    public function pedidoDeAvisos(Autorizacao $autorizacao, bool $pediu, Authenticatable $user): Autorizacao
    {
        if (! $autorizacao->ativa()) {
            throw ValidationException::withMessages(['autorizacao' => 'Autorização revogada não muda: registre uma nova.']);
        }
        if ((bool) $autorizacao->avisos_whatsapp === $pediu) {
            return $autorizacao;
        }
        $autorizacao->forceFill(['avisos_whatsapp' => $pediu])->save();
        $this->registro->daAutorizacao($autorizacao, $user, $pediu ? 'avisos_whatsapp_pedidos' : 'avisos_whatsapp_cancelados', ['ator' => RegistroDeAcesso::ATOR_EQUIPE]);

        return $autorizacao;
    }
}

<?php

namespace Modules\DiagnosticoFibro\Services;

use App\Contracts\Prontuario\RecebeAvaliacaoAssinada;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\DiagnosticoFibro\Entities\Assinatura;
use Modules\DiagnosticoFibro\Entities\Avaliacao;
use Modules\DiagnosticoFibro\Entities\CrmDeclaracao;
use Modules\DiagnosticoFibro\Entities\Registro;

/**
 * Assinatura do médico e saída para o prontuário (US-DFIB-012 · ADR 0458 D2/D6).
 *
 * É o ÚNICO ponto em que o resultado sai do módulo: só depois de o médico que registrou a conclusão
 * assiná-la, e só para o prontuário (contrato `RecebeAvaliacaoAssinada`). Nada vai ao paciente: o
 * módulo não manda mensagem, não gera PDF e não tem tela pública (DfibAssinaturaTest prova).
 * O documento leva o aviso de apoio de software (US-DFIB-015) em campo próprio, separado do anexo.
 * Assinar não se desfaz (dfib_assinaturas só aceita inclusão).
 */
class DfibAssinatura
{
    public function assinar(Avaliacao $avaliacao, int $userId, string $nomeMedico, bool $confirmo): Assinatura
    {
        $biz = $avaliacao->business_id;
        $registro = Registro::query()->where('business_id', $biz)->where('avaliacao_id', $avaliacao->id)->first();
        $crm = CrmDeclaracao::query()->where('business_id', $biz)->where('user_id', $userId)->orderByDesc('id')->first();
        $erros = [];
        if ($registro === null) {
            $erros['assinatura'] = 'Registre a conclusão antes de assinar.';
        } elseif ((int) $registro->user_id !== $userId) {
            $erros['assinatura'] = 'Só o médico que registrou a conclusão pode assiná-la.';
        } elseif (Assinatura::query()->where('business_id', $biz)->where('avaliacao_id', $avaliacao->id)->exists()) {
            $erros['assinatura'] = 'Esta avaliação já foi assinada; a assinatura não se desfaz.';
        } elseif ($crm === null || $crm->situacao !== 'ativo') {
            $erros['assinatura'] = 'Assinar exige CRM ativo declarado nesta empresa.';
        }
        if (! $confirmo) {
            $erros['confirmo'] = 'Confirme que a decisão é sua e que o cálculo é apoio.';
        }
        if ($erros !== [] || $registro === null || $crm === null) {
            throw ValidationException::withMessages($erros);
        }

        return DB::transaction(function () use ($avaliacao, $registro, $crm, $userId, $nomeMedico, $biz) {
            $agora = now();
            $documento = [
                'avaliacao_id' => $avaliacao->id,
                'decisao' => $registro->decisao,
                'motivo' => $registro->motivo,
                'medico' => ['nome' => $nomeMedico, 'crm_numero' => $crm->crm_numero, 'crm_uf' => $crm->crm_uf],
                'assinado_em' => $agora->toIso8601String(),
                'frase_apoio' => (string) config('diagnosticofibro.frase_apoio'),
                // US-DFIB-015 (D12): o único texto que quem materializar algo ao paciente pode usar.
                'aviso_paciente' => (string) config('diagnosticofibro.aviso_paciente'),
                'anexo' => [
                    'versao_nucleo' => $registro->versao_nucleo,
                    'entrada_hash' => $registro->entrada_hash,
                    'itens' => $registro->itens,
                    'saida_nucleo' => $registro->saida_nucleo,
                    'diferenciais' => $registro->diferenciais,
                ],
            ];
            $entrega = $this->entregar($biz, $avaliacao->contact_id, $documento);

            return Assinatura::withoutGlobalScopes()->create([ // SUPERADMIN: business_id vem da avaliação já escopada.
                'business_id' => $biz, 'avaliacao_id' => $avaliacao->id, 'registro_id' => $registro->id, 'user_id' => $userId,
                'medico_nome' => mb_substr($nomeMedico, 0, 191), 'crm_numero' => $crm->crm_numero, 'crm_uf' => $crm->crm_uf,
                'crm_declaracao_id' => $crm->id, 'documento_hash' => hash('sha256', (string) json_encode($documento)),
                'prontuario_entregue' => $entrega['entregue'], 'prontuario_referencia' => $entrega['referencia'],
                'prontuario_motivo' => $entrega['motivo'],
            ]);
        });
    }

    /**
     * Entrega ao prontuário que estiver ligado. Sem paciente na avaliação ou sem prontuário ligado,
     * a assinatura vale e nada sai.
     *
     * @param  array<string, mixed>  $documento
     * @return array{entregue: bool, referencia: ?string, motivo: ?string}
     */
    private function entregar(int $biz, ?int $contactId, array $documento): array
    {
        if ($contactId === null) {
            return ['entregue' => false, 'referencia' => null, 'motivo' => 'sem_paciente'];
        }
        if (! app()->bound(RecebeAvaliacaoAssinada::class)) {
            return ['entregue' => false, 'referencia' => null, 'motivo' => 'sem_prontuario'];
        }
        $r = app(RecebeAvaliacaoAssinada::class)->receber($biz, $contactId, $documento);

        return [
            'entregue' => $r['entregue'],
            'referencia' => isset($r['referencia']) ? mb_substr((string) $r['referencia'], 0, 100) : null,
            'motivo' => isset($r['motivo']) ? mb_substr((string) $r['motivo'], 0, 60) : null,
        ];
    }
}

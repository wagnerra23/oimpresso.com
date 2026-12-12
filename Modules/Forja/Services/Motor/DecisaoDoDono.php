<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Jana\Entities\AcaoAprovacao;

/**
 * A decisão é do dono (ADR 0496 item 4): aprovar, parquear ou recusar com motivo.
 *
 * Aprovar grava um recibo no livro de aprovações da Jana (`jana_acao_aprovacoes`,
 * só-inserção) e NÃO envia nada: o envio ao cliente segue desligado até a ADR 0497
 * ser aceita. Só tarefa `proposta` da própria empresa pode ser decidida.
 */
final class DecisaoDoDono
{
    public const APROVAR = 'aprovar';
    public const PARQUEAR = 'parquear';
    public const RECUSAR = 'recusar';

    public function decidir(int $businessId, int $tarefaId, string $decisao, int $userId, ?string $motivo = null): Tarefa
    {
        if ($businessId <= 0 || $userId <= 0) {
            throw new \InvalidArgumentException('Empresa e usuário são obrigatórios.');
        }
        if (! in_array($decisao, [self::APROVAR, self::PARQUEAR, self::RECUSAR], true)) {
            throw new \InvalidArgumentException('Decisão inválida.');
        }
        $motivo = $motivo !== null ? trim($motivo) : null;
        if ($decisao === self::RECUSAR && ($motivo === null || mb_strlen($motivo) < 3)) {
            throw new \InvalidArgumentException('Recusar pede um motivo — é ele que ensina o motor.');
        }

        return DB::transaction(function () use ($businessId, $tarefaId, $decisao, $userId, $motivo): Tarefa {
            /** @var Tarefa $tarefa */
            $tarefa = Tarefa::query()
                ->where('business_id', $businessId)
                ->whereKey($tarefaId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($tarefa->status !== Tarefa::PROPOSTA) {
                throw new \DomainException('Esta tarefa já foi decidida ou expirou.');
            }

            $agora = Carbon::now();
            $dados = [
                'status'       => match ($decisao) {
                    self::APROVAR  => Tarefa::APROVADA,
                    self::PARQUEAR => Tarefa::PARQUEADA,
                    self::RECUSAR  => Tarefa::RECUSADA,
                },
                'decidida_em'  => $agora,
                'decidida_por' => $userId,
                'motivo'       => $motivo !== '' ? $motivo : null,
            ];

            if ($decisao === self::APROVAR && Schema::hasTable('jana_acao_aprovacoes')) {
                $recibo = AcaoAprovacao::query()->create([
                    'business_id' => $businessId,
                    'user_id'     => $userId,
                    'acao_key'    => 'forja_motor.'.$tarefa->acao_tipo,
                    'status'      => 'aprovada',
                    'previa'      => $tarefa->titulo,
                    'contexto'    => ['tarefa_id' => $tarefa->id, 'chave' => $tarefa->chave, 'rs_em_jogo' => $tarefa->rs_em_jogo, 'envio' => 'desligado (ADR 0497 proposta)'],
                    'aprovada_em' => $agora,
                ]);
                $dados['aprovacao_id'] = $recibo->id;
            }

            $tarefa->update($dados);

            return $tarefa->refresh();
        });
    }
}

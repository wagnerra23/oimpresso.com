<?php

declare(strict_types=1);

namespace Modules\Forja\Console\Commands\Motor;

use App\Tenancy\ContextoEmpresa;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Acoes\ExecutorDeAcoes;
use Throwable;

/**
 * Executa as tarefas que o dono aprovou e ainda não rodaram (ADR 0496 item 4).
 *
 * Por empresa, com a empresa no contexto (ADR 0453) e try/catch por tarefa: falha de uma não para
 * as outras. O envio ao cliente segue a ADR 0497 (proposta) e está DESLIGADO por duas chaves:
 * com elas desligadas, a mensagem fica preparada na tarefa e nada sai. Rascunho de compra é
 * registro interno e roda depois da aprovação.
 */
class MotorExecutarCommand extends Command
{
    protected $signature = 'forja:motor:executar {--business=all : id da empresa ou "all"}';

    protected $description = 'Executa as tarefas aprovadas pelo dono e ainda não executadas. Envio ao cliente desligado por padrão (ADR 0497).';

    public function handle(ExecutorDeAcoes $executor, ContextoEmpresa $contexto): int
    {
        $opcao = (string) $this->option('business');
        if ($opcao === 'all') {
            $empresas = DB::table('business')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
        } elseif (ctype_digit($opcao) && (int) $opcao > 0) {
            $empresas = [(int) $opcao];
        } else {
            $this->error('--business precisa ser um id ou "all".');

            return self::FAILURE;
        }

        $falhas = 0;
        foreach ($empresas as $biz) {
            $contagem = $contexto->comEmpresa($biz, function () use ($biz, $executor, &$falhas): array {
                $contagem = [];
                $tarefas = Tarefa::query()
                    ->where('business_id', $biz)
                    ->where('status', Tarefa::APROVADA)
                    ->where('grupo', Tarefa::GRUPO_TRATADO)
                    ->whereNull('executada_em')
                    ->whereIn('acao_tipo', ExecutorDeAcoes::tipos())
                    ->orderBy('id')
                    ->get();
                foreach ($tarefas as $t) {
                    try {
                        $r = $executor->executar($biz, $t, (int) ($t->decidida_por ?? 0));
                        $status = (string) ($r['status'] ?? '?');
                        $contagem[$status] = ($contagem[$status] ?? 0) + 1;
                    } catch (Throwable $e) {
                        $falhas++;
                        $contagem['erro'] = ($contagem['erro'] ?? 0) + 1;
                        Log::error('forja.motor.executar.falhou', ['business_id' => $biz, 'tarefa_id' => $t->id, 'erro' => $e->getMessage()]);
                    }
                }

                return $contagem;
            });

            $texto = $contagem === [] ? 'nada a executar' : implode(', ', array_map(fn ($k, $v) => "{$k}: {$v}", array_keys($contagem), $contagem));
            $this->line("empresa {$biz}: {$texto}.");
        }

        return $falhas > 0 ? self::FAILURE : self::SUCCESS;
    }
}

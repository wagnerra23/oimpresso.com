<?php

declare(strict_types=1);

namespace Modules\Forja\Console\Commands\Motor;

use App\Tenancy\ContextoEmpresa;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Acoes\ExecutorDeAcoes;
use Modules\Forja\Services\Motor\DecisaoDoDono;
use Modules\Forja\Services\Motor\RegraDeEnvioDoDono;
use Throwable;

/**
 * Executa as tarefas que o dono aprovou e ainda não rodaram (ADR 0496 item 4).
 *
 * Por empresa, com a empresa no contexto (ADR 0453) e try/catch por tarefa: falha de uma não para
 * as outras. Antes, o degrau "faz e me avisa" do dono (onda B; nasceu como a regra de envio da
 * ADR 0498), nos tipos em que ele o ligou, aprova as propostas que cabem nas travas; o resto
 * continua esperando o dono. Aprovação ainda na janela de desfazer (`desfazer_ate` no futuro)
 * fica para a rodada seguinte: é esta rodada de 15 em 15 minutos que executa depois da janela. O envio ao cliente
 * segue a ADR 0497 (aceita): só sai com a chave geral e a chave da empresa ligadas, ação na lista
 * e o texto exato aprovado; com uma trava fechada, a mensagem fica preparada na tarefa e nada
 * sai. Rascunho de compra é registro interno e roda depois da aprovação.
 */
class MotorExecutarCommand extends Command
{
    protected $signature = 'forja:motor:executar {--business=all : id da empresa ou "all"}';

    protected $description = 'Executa as tarefas aprovadas pelo dono (ou pelo degrau "faz e me avisa" dele) e ainda não executadas. Envio ao cliente só com a chave da empresa ligada (ADR 0497/0498).';

    public function handle(ExecutorDeAcoes $executor, ContextoEmpresa $contexto, RegraDeEnvioDoDono $regraDeEnvio): int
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
            $contagem = $contexto->comEmpresa($biz, function () use ($biz, $executor, $regraDeEnvio, &$falhas): array {
                $contagem = [];
                try {
                    $pelaRegra = $regraDeEnvio->aplicar($biz);
                    if ($pelaRegra['aprovadas'] !== []) {
                        $contagem['aprovadas_pelo_degrau'] = count($pelaRegra['aprovadas']);
                    }
                } catch (Throwable $e) {
                    $falhas++;
                    Log::error('forja.motor.executar.regra_falhou', ['business_id' => $biz, 'erro' => $e->getMessage()]);
                }
                $tarefas = Tarefa::query()
                    ->where('business_id', $biz)
                    ->where('status', Tarefa::APROVADA)
                    ->where('grupo', Tarefa::GRUPO_TRATADO)
                    ->whereNull('executada_em')
                    ->whereIn('acao_tipo', ExecutorDeAcoes::tipos())
                    ->when(DecisaoDoDono::janelaInstalada(), fn ($q) => $q->where(fn ($w) => $w->whereNull('desfazer_ate')->orWhere('desfazer_ate', '<=', now())))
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

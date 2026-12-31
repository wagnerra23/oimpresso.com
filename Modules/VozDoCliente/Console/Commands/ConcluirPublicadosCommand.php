<?php

declare(strict_types=1);

namespace Modules\VozDoCliente\Console\Commands;

use Illuminate\Console\Command;
use Modules\Jana\Entities\Mcp\McpTask;
use Modules\Jana\Services\TaskRegistry\CorrecaoNoAr;
use Modules\VozDoCliente\Entities\Sinal;
use Modules\VozDoCliente\Services\TriarChamado;
use Throwable;

/**
 * Conclui o chamado aprovado quando a correção dele entra no ar, e só então avisa quem relatou.
 * Rodar de novo não avisa duas vezes: o chamado concluído sai da lista.
 */
class ConcluirPublicadosCommand extends Command
{
    protected $signature = 'chamados:concluir-publicados';

    protected $description = 'Conclui e responde os chamados aprovados cuja correção já está no ar';

    public function handle(CorrecaoNoAr $correcao, TriarChamado $triagem): int
    {
        // SUPERADMIN: rotina da plataforma, sem sessão; junta os chamados aprovados de todas as empresas.
        $esperando = Sinal::withoutGlobalScope('business_id')->where('status', Sinal::STATUS_TRIADO)
            ->whereNotNull('triado_para_us')->pluck('triado_para_us');
        $prontas = McpTask::whereIn('task_id', $esperando)->where('status', 'done')->get()
            ->filter(fn (McpTask $t): bool => CorrecaoNoAr::prDe($t) !== null);
        if ($prontas->isEmpty()) {
            $this->line('Nenhum chamado aprovado espera entrar no ar.');

            return self::SUCCESS;
        }

        try {
            $noAr = $correcao->prs();
        } catch (Throwable $e) {
            report($e);
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $feitos = $falhas = 0;
        foreach ($prontas as $tarefa) {
            if (! isset($noAr[CorrecaoNoAr::prDe($tarefa)])) {
                continue;
            }
            try {
                $feitos += (int) $triagem->concluirPublicado((string) $tarefa->task_id);
            } catch (Throwable $e) {
                // Um chamado com problema não segura a resposta dos outros.
                report($e);
                $falhas++;
            }
        }
        $this->line("Concluídos: {$feitos}. Ainda fora do ar: " . ($prontas->count() - $feitos - $falhas) . ". Com erro: {$falhas}.");

        return $falhas > 0 ? self::FAILURE : self::SUCCESS;
    }
}

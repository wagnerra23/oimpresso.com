<?php

namespace Modules\Juridico\Console;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Modules\Jana\Services\TaskRegistry\HitlEscalationService;
use Modules\Juridico\Services\Calculo\Tabelas;
use Modules\Juridico\Services\Calculo\VencimentoDosDados;

/**
 * Vigia diário dos dados oficiais do cálculo previdenciário (US-JURIDICO-009): índice do MPS, teto, salário mínimo
 * e tábua do IBGE. Quando algo vence ou está para vencer, abre/atualiza UMA pendência no canal que o brief lê
 * (HitlEscalationService, task_id HITL-JURIDICO-CALCULO-DADOS) — o mesmo transporte dos outros sentinelas.
 *
 * Não altera dado nenhum: a correção é transcrever o dado novo (tarefa mensal do dia 16 abre o PR).
 * Sai 1 quando há dado vencido (visível no log do schedule), 0 caso contrário.
 */
class VerificarDadosDoCalculoCommand extends Command
{
    protected $signature = 'juridico:calculo-dados {--data= : data de referência AAAA-MM-DD (padrão: hoje)} {--sem-alerta : só imprime, não escala}';

    protected $description = 'Confere se os dados oficiais do cálculo previdenciário (índice, teto, mínimo, tábua) estão em dia';

    public function handle(): int
    {
        $tz = new DateTimeZone('America/Sao_Paulo');
        $hoje = $this->option('data') ? new DateTimeImmutable((string) $this->option('data'), $tz) : new DateTimeImmutable('today', $tz);

        $itens = (new VencimentoDosDados(new Tabelas()))->verificar($hoje);
        $this->table(['dado', 'cobertura', 'situação'], array_map(fn ($i) => [$i['dado'], $i['coberto_ate'], $i['situacao']], $itens));
        $pior = VencimentoDosDados::pior($itens);

        if ($pior !== VencimentoDosDados::OK && ! $this->option('sem-alerta') && (bool) config('juridico.calculo.ligado', false)) {
            $this->escalar($itens, $pior, $hoje);
        }

        return $pior === VencimentoDosDados::VENCIDO ? self::FAILURE : self::SUCCESS;
    }

    /** @param list<array{dado: string, coberto_ate: string, situacao: string, como_resolver: string}> $itens */
    private function escalar(array $itens, string $pior, DateTimeImmutable $hoje): void
    {
        $abertos = array_values(array_filter($itens, fn ($i) => $i['situacao'] !== VencimentoDosDados::OK));
        $linhas = array_map(fn ($i) => "- [{$i['situacao']}] {$i['dado']} ({$i['coberto_ate']}): {$i['como_resolver']}", $abertos);
        $titulo = $pior === VencimentoDosDados::VENCIDO
            ? 'Cálculo previdenciário: dado oficial vencido — '.implode(', ', array_column($abertos, 'dado'))
            : 'Cálculo previdenciário: dado oficial vence em breve — '.implode(', ', array_column($abertos, 'dado'));
        $descricao = "Conferido em {$hoje->format('Y-m-d')} por juridico:calculo-dados.\n\n".implode("\n", $linhas)
            ."\n\nArquivos em Modules/Juridico/Database/Data/calculo/. Fontes e conferência em memory/requisitos/Juridico/CALCULO-FONTES.md.";

        if (! class_exists(HitlEscalationService::class)) {
            Log::channel('single')->warning('juridico.calculo.dados_sem_escalonamento', ['titulo' => $titulo]);

            return;
        }
        try {
            app(HitlEscalationService::class)->escalar(
                chave: 'JURIDICO-CALCULO-DADOS',
                titulo: $titulo,
                descricao: $descricao,
                modulo: 'Juridico',
                prioridade: $pior === VencimentoDosDados::VENCIDO ? 'p1' : 'p2',
                origem: 'juridico:calculo-dados',
            );
        } catch (\Throwable $e) {
            Log::channel('single')->error('juridico.calculo.dados_nao_escalado', ['erro' => $e->getMessage()]);
        }
    }
}

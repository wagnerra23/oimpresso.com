<?php

declare(strict_types=1);

namespace Modules\Forja\Console\Commands\Motor;

use App\Tenancy\ContextoEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Forja\Services\Motor\CicloDoMotor;
use Throwable;

/**
 * Ciclo diário do motor de decisão (ADR 0496). Agendado 05:30 BRT em live.
 * Com `--eventos`, roda só as ações de prazo curto (`projectmgmt.motor.acoes_eventos`),
 * a cada 15 min das 07h às 20h: não expira nem mede (isso é do ciclo diário).
 * Cada empresa roda isolada: com a empresa dela no contexto (ADR 0453) e num
 * try/catch próprio — falha de uma não para as outras.
 */
class MotorCicloCommand extends Command
{
    protected $signature = 'forja:motor:ciclo {--business=all : id da empresa ou "all"} {--data= : AAAA-MM-DD (padrão: hoje em America/Sao_Paulo)} {--eventos : só as ações de prazo curto (ciclo de eventos)}';

    protected $description = 'Roda o ciclo do motor de decisão: mede resultados, lê sinais e propõe tarefas ao dono. Não envia nada.';

    public function handle(CicloDoMotor $ciclo, ContextoEmpresa $contexto): int
    {
        $data = $this->option('data');
        $hoje = $data ? CarbonImmutable::parse((string) $data, 'America/Sao_Paulo') : CarbonImmutable::now('America/Sao_Paulo');

        $opcao = (string) $this->option('business');
        if ($opcao === 'all') {
            $empresas = DB::table('business')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
        } elseif (ctype_digit($opcao) && (int) $opcao > 0) {
            $empresas = [(int) $opcao];
        } else {
            $this->error('--business precisa ser um id ou "all".');

            return self::FAILURE;
        }

        $soAcoes = null;
        if ((bool) $this->option('eventos')) {
            $soAcoes = array_values(array_filter((array) config('projectmgmt.motor.acoes_eventos', []), 'is_string'));
            if ($soAcoes === []) {
                $this->line('ciclo de eventos sem ações configuradas (projectmgmt.motor.acoes_eventos): nada a fazer.');

                return self::SUCCESS;
            }
        }

        $falhas = 0;
        foreach ($empresas as $biz) {
            try {
                $r = $contexto->comEmpresa($biz, fn () => $ciclo->rodar($biz, $hoje, $soAcoes));
                if (! $r['ligado']) {
                    $this->line("empresa {$biz}: motor desligado.");

                    continue;
                }
                $porObjetivo = [];
                foreach ((array) $r['por_objetivo'] as $objetivo => $n) {
                    $porObjetivo[] = "{$objetivo} {$n}";
                }
                $this->line(sprintf(
                    'empresa %d%s: %d proposta(s) [%s], %d bloqueada(s) por OS atrasada, %d já aberta(s), %d derrubada(s) por conflito, %d medida(s), %d expirada(s).',
                    $biz,
                    $soAcoes !== null ? ' (eventos)' : '',
                    $r['criadas'],
                    $porObjetivo === [] ? 'nenhum objetivo' : implode(', ', $porObjetivo),
                    $r['bloqueadas'],
                    $r['ja_abertas'],
                    $r['conflitos'],
                    $r['medidas'],
                    $r['expiradas'],
                ));
            } catch (Throwable $e) {
                $falhas++;
                Log::error('forja.motor.ciclo.falhou', ['business_id' => $biz, 'erro' => $e->getMessage()]);
                $this->error("empresa {$biz}: falhou ({$e->getMessage()}).");
            }
        }

        return $falhas > 0 && $falhas === count($empresas) ? self::FAILURE : self::SUCCESS;
    }
}

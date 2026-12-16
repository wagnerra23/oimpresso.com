<?php

declare(strict_types=1);

namespace Modules\Forja\Console\Commands\Motor;

use App\Tenancy\ContextoEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Forja\Services\Motor\ResumoDaManha;
use Throwable;

/**
 * Resumo da manhã do motor de decisão (ADR 0496). Agendado 06:00 BRT em live,
 * depois do ciclo das 05:30. Cada empresa roda isolada: com a empresa dela no
 * contexto (ADR 0453) e num try/catch próprio — falha de uma não para as outras.
 * Aviso só dentro do sistema; nada vai por WhatsApp ou e-mail (ADR 0497).
 */
class MotorResumoCommand extends Command
{
    protected $signature = 'forja:motor:resumo {--business=all : id da empresa ou "all"} {--data= : AAAA-MM-DD (padrão: hoje em America/Sao_Paulo)}';

    protected $description = 'Monta o resumo da manhã do motor (3 decisões do topo + números do caixa) e avisa o dono dentro do sistema. Não envia nada.';

    public function handle(ResumoDaManha $resumos, ContextoEmpresa $contexto): int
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

        $falhas = 0;
        foreach ($empresas as $biz) {
            try {
                $r = $contexto->comEmpresa($biz, fn () => $resumos->montar($biz, $hoje));
                if ($r === null) {
                    $this->line("empresa {$biz}: motor desligado.");

                    continue;
                }
                $this->line(sprintf('empresa %d: resumo de %s com %d decisão(ões), redigido por %s.', $biz, $hoje->toDateString(), count((array) $r->tarefas), $r->redigido_por));
            } catch (Throwable $e) {
                $falhas++;
                Log::error('forja.motor.resumo.falhou', ['business_id' => $biz, 'erro' => $e->getMessage()]);
                $this->error("empresa {$biz}: falhou ({$e->getMessage()}).");
            }
        }

        return $falhas > 0 && $falhas === count($empresas) ? self::FAILURE : self::SUCCESS;
    }
}

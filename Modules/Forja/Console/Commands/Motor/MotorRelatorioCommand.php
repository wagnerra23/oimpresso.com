<?php

declare(strict_types=1);

namespace Modules\Forja\Console\Commands\Motor;

use App\Tenancy\ContextoEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Forja\Services\Motor\RelatorioMensal;
use Throwable;

/**
 * Relatório mensal tratado × controle do motor (ADR 0496 item 5). Sugestão de agenda:
 * dia 1 às 07:00 BRT, para o mês anterior. Cada empresa roda isolada: com a empresa
 * dela no contexto e num try/catch próprio — falha de uma não para as outras.
 * Só grava o relatório na tela do dono; não envia nada a ninguém.
 */
class MotorRelatorioCommand extends Command
{
    protected $signature = 'forja:motor:relatorio {--business=all : id da empresa ou "all"} {--mes= : AAAA-MM (padrão: mês anterior em America/Sao_Paulo)}';

    protected $description = 'Monta o relatório mensal do motor: casos tratados contra o grupo de controle, por tipo de ação. Não envia nada.';

    public function handle(RelatorioMensal $relatorios, ContextoEmpresa $contexto): int
    {
        $opcaoMes = (string) $this->option('mes');
        if ($opcaoMes !== '' && ! preg_match('/^\d{4}-\d{2}$/', $opcaoMes)) {
            $this->error('--mes precisa ser AAAA-MM.');

            return self::FAILURE;
        }
        $mes = $opcaoMes !== ''
            ? CarbonImmutable::parse($opcaoMes.'-01', 'America/Sao_Paulo')
            : CarbonImmutable::now('America/Sao_Paulo')->startOfMonth()->subMonth();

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
                $r = $contexto->comEmpresa($biz, fn () => $relatorios->gerar($biz, $mes));
                $this->line(sprintf('empresa %d: relatório de %s com %d tipo(s) de ação.', $biz, $mes->format('Y-m'), count((array) ($r->dados['linhas'] ?? []))));
            } catch (Throwable $e) {
                $falhas++;
                Log::error('forja.motor.relatorio.falhou', ['business_id' => $biz, 'erro' => $e->getMessage()]);
                $this->error("empresa {$biz}: falhou ({$e->getMessage()}).");
            }
        }

        return $falhas > 0 && $falhas === count($empresas) ? self::FAILURE : self::SUCCESS;
    }
}

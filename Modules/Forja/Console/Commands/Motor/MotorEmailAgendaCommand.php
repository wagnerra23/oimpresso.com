<?php

declare(strict_types=1);

namespace Modules\Forja\Console\Commands\Motor;

use App\Tenancy\ContextoEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Modules\Forja\Services\Motor\EmailEAgenda\LeituraDoEmailEAgenda;
use Throwable;

/**
 * O gerente lê o e-mail e a agenda do dono (onda C, US-FORJA-018): de 15 em 15 min, só o que mudou
 * desde a última vez, só nas empresas em que o dono conectou. Só leitura: nada é enviado, nenhum
 * evento é criado ou mudado. Cada empresa roda isolada, com a empresa dela no contexto (ADR 0453).
 */
class MotorEmailAgendaCommand extends Command
{
    protected $signature = 'forja:motor:email-agenda {--business=all : id da empresa ou "all"}';

    protected $description = 'Gerente do motor: lê (só lê) o e-mail e a agenda que o dono conectou, para os cartões, o resumo e os avisos.';

    public function handle(LeituraDoEmailEAgenda $leitura, ContextoEmpresa $contexto): int
    {
        $agora = CarbonImmutable::now();
        $opcao = (string) $this->option('business');
        if ($opcao === 'all') {
            $empresas = LeituraDoEmailEAgenda::empresasConectadas();
        } elseif (ctype_digit($opcao) && (int) $opcao > 0) {
            $empresas = [(int) $opcao];
        } else {
            $this->error('--business precisa ser um id ou "all".');

            return self::FAILURE;
        }

        $falhas = 0;
        foreach ($empresas as $biz) {
            try {
                $r = $contexto->comEmpresa($biz, fn () => $leitura->rodar($biz, $agora));
                $contas = implode(', ', array_map(static fn ($p, $s) => $p.' '.$s, array_keys($r['contas'] ?? []), $r['contas'] ?? []));
                $this->line(sprintf('empresa %d: %s, %d mensagem(ns), %d compromisso(s)%s', $biz, $r['status'], $r['mensagens'] ?? 0, $r['compromissos'] ?? 0, $contas !== '' ? ' ('.$contas.')' : ''));
            } catch (Throwable $e) {
                $falhas++;
                Log::error('forja.motor.email_agenda.empresa_falhou', ['business_id' => $biz, 'erro' => $e->getMessage()]);
                $this->error("empresa {$biz}: falhou ({$e->getMessage()}).");
            }
        }

        return $falhas > 0 && $falhas === count($empresas) ? self::FAILURE : self::SUCCESS;
    }
}

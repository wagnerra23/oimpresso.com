<?php

declare(strict_types=1);

namespace Modules\Forja\Console\Commands\Motor;

use App\Tenancy\ContextoEmpresa;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Forja\Services\Motor\LeitorDeRespostas;
use Throwable;

/**
 * Lê e classifica por regra as respostas dos clientes às mensagens do motor (ADR 0496 item 3,
 * ADR 0497 item 5). Cada empresa isolada, com a empresa no contexto e try/catch próprio.
 * Não responde a ninguém e só escreve em `forja_motor_tarefas`.
 */
class MotorRespostasCommand extends Command
{
    protected $signature = 'forja:motor:respostas {--business=all : id da empresa ou "all"}';

    protected $description = 'Classifica as respostas dos clientes às mensagens do motor e cria tarefa para o dono quando o cliente contesta ou quer falar. Não responde nada.';

    public function handle(LeitorDeRespostas $leitor, ContextoEmpresa $contexto): int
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
            try {
                $r = $contexto->comEmpresa($biz, fn () => $leitor->ler($biz));
                $this->line(sprintf('empresa %d: %d mensagem(ns) lida(s), %d tarefa(s) para o dono.', $biz, $r['mensagens'], $r['criadas']));
            } catch (Throwable $e) {
                $falhas++;
                Log::error('forja.motor.respostas.falhou', ['business_id' => $biz, 'erro' => $e->getMessage()]);
                $this->error("empresa {$biz}: falhou ({$e->getMessage()}).");
            }
        }

        return $falhas > 0 && $falhas === count($empresas) ? self::FAILURE : self::SUCCESS;
    }
}

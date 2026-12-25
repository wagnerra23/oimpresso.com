<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Apaga o histórico de entradas e as conexões antigas pelo prazo de `acesso.guardar_entradas_dias`. */
final class AcessoLimparHistoricoCommand extends Command
{
    protected $signature = 'acesso:limpar-historico {--simular : Só conta}';

    protected $description = 'Apaga entradas e conexões mais antigas que o prazo de guarda';

    public function handle(): int
    {
        $limite = now()->subDays(max(30, (int) config('acesso.guardar_entradas_dias')));
        // SUPERADMIN: o prazo de guarda é da plataforma e vale para todas as empresas.
        foreach (['acesso_entradas' => 'created_at', 'acesso_aparelhos' => 'visto_em', 'acesso_leituras' => 'created_at', 'acesso_uso' => 'dia'] as $tabela => $quando) {
            $n = DB::table($tabela)->where($quando, '<', $limite)->count();
            if (! $this->option('simular')) {
                while (DB::table($tabela)->where($quando, '<', $limite)->limit(5000)->delete() > 0) {
                    // em lotes, para não travar a tabela
                }
            }
            $this->line("{$tabela}: {$n}");
        }

        // Chave de repetição da API: passado um mês ninguém repete a mesma chamada. As do aplicativo das lojas ficam.
        $chaves = fn () => DB::table('app_idempotencia')->where('rota', 'like', 'api.%')->where('created_at', '<', now()->subDays(30));
        $this->line('app_idempotencia: '.$chaves()->count());
        while (! $this->option('simular') && $chaves()->limit(5000)->delete() > 0) {
            // em lotes, para não travar a tabela
        }

        // O que era o lançamento apagado só serve enquanto dá para trazer de volta.
        $apagados = fn () => DB::table('acesso_apagados')->where('created_at', '<', now()->subDays(\App\Services\Acesso\Excluidos::DIAS));
        $this->line('acesso_apagados: '.$apagados()->count());
        while (! $this->option('simular') && $apagados()->limit(1000)->delete() > 0) {
            // em lotes, para não travar a tabela
        }

        $this->line('cópias vencidas: '.app(\App\Services\Acesso\CopiaDosDados::class)->limpar((bool) $this->option('simular')));

        return self::SUCCESS;
    }
}

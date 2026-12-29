<?php

declare(strict_types=1);

namespace App\Console\Commands\Estoque;

use App\Business;
use App\Services\Relatorios\CustoDoMaterialDaOs;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use App\Utils\TransactionUtil;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Antes e depois do lucro bruto com o material das OS como custo (US-PCP-035). Só lê, nunca grava. Valores saem só no terminal.
 *
 *   php artisan relatorios:custo-da-os-no-lucro --de=2026-10 --ate=2026-12              # todas as ativas com consumo de OS
 *   php artisan relatorios:custo-da-os-no-lucro --empresa=98 --de=2026-12
 *
 * Desligar numa empresa: `php artisan suprimentos:regras 98 --desligar=material_da_os_no_lucro`, ou a tela Regras por empresa.
 */
final class CustoDaOsNoLucroCommand extends Command
{
    protected $signature = 'relatorios:custo-da-os-no-lucro
        {--empresa= : ID da empresa; vazio = todas as ativas que têm consumo de OS no período}
        {--de= : primeiro mês, AAAA-MM}
        {--ate= : último mês, AAAA-MM (padrão: o mesmo de --de)}';

    protected $description = 'Mostra o lucro bruto antes e depois de contar o material das OS como custo. Só lê.';

    public function handle(CustoDoMaterialDaOs $material, RegrasDeSuprimentos $regras, TransactionUtil $util): int
    {
        $de = (string) $this->option('de');
        $ate = (string) ($this->option('ate') ?: $de);
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $de) || ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ate) || $ate < $de) {
            $this->error('--de e --ate no formato AAAA-MM, com --ate igual ou depois de --de.');

            return self::FAILURE;
        }
        $pedida = $this->option('empresa');
        // SUPERADMIN: comando da plataforma, uma empresa de cada vez.
        $empresas = Business::query()->when($pedida !== null, fn ($q) => $q->whereKey((int) $pedida), fn ($q) => $q->where('is_active', 1))->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($empresas === []) {
            $this->error("Empresa {$pedida} não existe.");

            return self::FAILURE;
        }
        $n = fn (float $v): string => number_format($v, 2, ',', '.');
        $linhas = [];
        $naoFecha = 0;
        foreach ($empresas as $empresa) {
            for ($mes = Carbon::parse($de.'-01'); $mes->format('Y-m') <= $ate; $mes->addMonthNoOverflow()) {
                [$ini, $fim] = [$mes->copy()->startOfMonth()->toDateString(), $mes->copy()->endOfMonth()->toDateString()];
                $gravado = $material->gravadoNasSaidas($empresa, $ini, $fim);
                if ($gravado['saidas'] === 0) {
                    continue;
                }
                $custo = $material->doPeriodo($empresa, $ini, $fim);
                $ligada = $regras->ligada($empresa, CustoDoMaterialDaOs::REGRA);
                $agora = (float) $util->getGrossProfit($empresa, $ini, $fim, null, null, 'all');
                $sem = $ligada ? $agora + $custo : $agora;
                $diferenca = round($custo - $gravado['custo'], 2);
                $naoFecha += abs($diferenca) >= 0.01 ? 1 : 0;
                $linhas[] = [$empresa, $mes->format('Y-m'), $gravado['saidas'], $n($custo), $n($sem), $n($sem - $custo), $ligada ? 'ligada' : 'desligada', $n($diferenca)];
            }
        }
        $this->table(['empresa', 'mês', 'saídas de OS', 'material', 'lucro bruto sem ele', 'com ele', 'regra', 'lote − gravado'], $linhas);
        $this->line($linhas === [] ? 'Nenhuma empresa tem consumo de OS neste período: nada muda.' : ($naoFecha === 0 ? 'As duas contas do material batem em todas as linhas.'
            : "Em {$naoFecha} linha(s) o custo do lote hoje é diferente do gravado na saída: o preço da compra mudou depois, ou o que saiu sem lote ganhou um."));

        return self::SUCCESS;
    }
}

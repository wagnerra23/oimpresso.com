<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Console\Commands;

use Illuminate\Console\Command;
use Modules\RecurringBilling\Services\FuncoesDaMensalidade;

/**
 * US-RB-072 — mostra, liga e desliga as funções do contrato da mensalidade de UMA empresa. Sem `--ligar` nem
 * `--desligar`, só mostra. Ligar é decisão do dono; nada é ligado por padrão.
 *
 *   php artisan rb:funcoes --business=N
 *   php artisan rb:funcoes --business=N --ligar=proporcional,itens --parametro=dias_para_bloquear:10
 */
final class FuncoesCommand extends Command
{
    protected $signature = 'rb:funcoes {--business= : a empresa} {--ligar= : nomes separados por vírgula} {--desligar=} {--parametro=* : nome:valor}';

    protected $description = 'Mostra, liga e desliga as funções do contrato da mensalidade de uma empresa';

    public function handle(FuncoesDaMensalidade $funcoes): int
    {
        $biz = (int) $this->option('business');
        if ($biz <= 0) {
            $this->error('Informe --business.');

            return self::FAILURE;
        }
        $nomes = fn (string $o) => array_filter(array_map('trim', explode(',', (string) $this->option($o))));
        $mudar = array_fill_keys($nomes('ligar'), true) + array_fill_keys($nomes('desligar'), false);
        $parametros = [];
        foreach ((array) $this->option('parametro') as $p) {
            [$k, $v] = array_pad(explode(':', (string) $p, 2), 2, null);
            if (! is_numeric($v)) {
                $this->error("Parâmetro sem número: {$p}");

                return self::FAILURE;
            }
            $parametros[$k] = (float) $v;
        }
        try {
            if ($mudar !== [] || $parametros !== []) {
                $funcoes->definir($biz, $mudar, $parametros);
            }
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->table(['Função', 'Situação', 'O que muda'], array_map(fn ($f, $on) => [$f, $on ? 'ligada' : 'desligada', FuncoesDaMensalidade::CATALOGO[$f]],
            array_keys($t = $funcoes->todas($biz)), $t));
        $this->table(['Parâmetro', 'Valor'], array_map(fn ($p) => [$p, $funcoes->parametro($biz, $p)], array_keys(FuncoesDaMensalidade::PADROES)));

        return self::SUCCESS;
    }
}

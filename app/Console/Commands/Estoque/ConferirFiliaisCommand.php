<?php

declare(strict_types=1);

namespace App\Console\Commands\Estoque;

use App\Services\Estoque\AvisoDaConferencia;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * `php artisan estoque:conferir-filiais`: conta, por empresa, o que está gravado em filial, com contato ou com
 * produto de outra empresa (US-ESTOQUE-006).
 *
 * Só lê. Mostra o código da empresa e quantidades, sem nome, documento nem valor. Percorre todas as empresas
 * de propósito (é conferência da plataforma, rodada no servidor), por isso não há `business_id` de sessão.
 * Sai com 0 quando não há nada fora do lugar e com 1 quando há. Com `--avisar` (US-ESTOQUE-097), avisa a equipe da
 * plataforma e sai com 0 nos dois casos: para o agendador, sair com 1 é rotina que falhou.
 */
final class ConferirFiliaisCommand extends Command
{
    protected $signature = 'estoque:conferir-filiais {--business= : confere uma empresa só} {--avisar : avisa a equipe da plataforma}';

    protected $description = 'Conta, por empresa, saldo e documentos gravados em filial, contato ou produto de outra empresa (só leitura)';

    /** Documentos que mexem no estoque ou o preveem. */
    private const TIPOS = [
        'purchase', 'purchase_order', 'purchase_requisition', 'purchase_return', 'opening_stock', 'stock_adjustment',
        'sell_transfer', 'purchase_transfer', 'production_purchase', 'production_sell',
    ];

    public function handle(AvisoDaConferencia $aviso): int
    {
        $linhas = $paraAvisar = [];
        foreach ($this->conferencias() as $nome => $consulta) {
            foreach ($consulta->get() as $r) {
                $linhas[] = [(int) $r->empresa, $nome, (string) ($r->tipo ?? '-'), (int) $r->quantos];
                $paraAvisar[(int) $r->empresa][$nome.(isset($r->tipo) ? " ({$r->tipo})" : '')] = ['total' => (int) $r->quantos];
            }
        }
        if ($this->option('avisar')) {
            // Dado de uma empresa apontando para outra: mesma gravidade que a conferência do dinheiro dá.
            $aviso->avisar('filiais', 'registro de outra empresa', 'estoque:conferir-filiais', $paraAvisar, 'critical');
        }
        if ($linhas === []) {
            $this->info('Nada fora do lugar: todo saldo e documento está em filial, contato e produto da própria empresa.');

            return self::SUCCESS;
        }
        sort($linhas);
        $this->table(['Empresa', 'O que', 'Tipo', 'Quantos'], $linhas);
        $this->warn(count(array_unique(array_column($linhas, 0))).' empresa(s) com registro fora do lugar. Nada foi alterado.');

        return $this->option('avisar') ? self::SUCCESS : self::FAILURE;
    }

    /** @return array<string, Builder> cada consulta devolve empresa, tipo e quantos */
    private function conferencias(): array
    {
        $empresa = $this->option('business');
        $so = fn (Builder $q, string $coluna): Builder => $q
            ->when($empresa !== null, fn (Builder $q) => $q->where($coluna, (int) $empresa))
            ->groupBy('empresa', 'tipo');
        $documentos = fn (): Builder => DB::table('transactions as t')->whereIn('t.type', self::TIPOS)
            ->selectRaw('t.business_id as empresa, t.type as tipo');

        return [
            'saldo em filial de outra empresa' => $so(
                DB::table('variation_location_details as v')
                    ->join('products as p', 'p.id', '=', 'v.product_id')
                    ->join('business_locations as l', 'l.id', '=', 'v.location_id')
                    ->whereColumn('l.business_id', '<>', 'p.business_id')->where('v.qty_available', '<>', 0)
                    ->selectRaw("p.business_id as empresa, 'saldo' as tipo, count(*) as quantos"),
                'p.business_id'
            ),
            'documento em filial de outra empresa' => $so(
                $documentos()->join('business_locations as l', 'l.id', '=', 't.location_id')
                    ->whereColumn('l.business_id', '<>', 't.business_id')->selectRaw('count(*) as quantos'),
                't.business_id'
            ),
            'documento com contato de outra empresa' => $so(
                $documentos()->join('contacts as c', 'c.id', '=', 't.contact_id')
                    ->whereColumn('c.business_id', '<>', 't.business_id')->selectRaw('count(*) as quantos'),
                't.business_id'
            ),
            'documento com produto de outra empresa' => $so(
                $documentos()->join('purchase_lines as i', 'i.transaction_id', '=', 't.id')
                    ->join('products as p', 'p.id', '=', 'i.product_id')
                    ->whereColumn('p.business_id', '<>', 't.business_id')->selectRaw('count(distinct t.id) as quantos'),
                't.business_id'
            ),
        ];
    }
}

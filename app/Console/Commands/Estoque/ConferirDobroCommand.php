<?php

declare(strict_types=1);

namespace App\Console\Commands\Estoque;

use App\Transaction;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * `php artisan estoque:conferir-dobro`: conta, por empresa, os documentos com sinal de terem mexido no estoque duas vezes
 * (US-ESTOQUE-013, UC-EST-71), de antes de o segundo pedido passar a esperar o primeiro.
 *
 * Só lê: corrigir saldo gravado é outra decisão. Percorre todas as empresas de propósito e mostra só código, quantidade e
 * datas; com `--business` mostra também os números dos documentos, para conferir um a um.
 */
final class ConferirDobroCommand extends Command
{
    protected $signature = 'estoque:conferir-dobro {--business= : confere uma empresa só, com os documentos} {--desde= : só a partir desta data (AAAA-MM-DD)}';

    protected $description = 'Conta documentos que podem ter mexido no estoque duas vezes (só leitura)';

    /** Dois registros iguais a até este tanto de segundos um do outro são o mesmo gesto. */
    private const SEGUNDOS = 120;

    public function handle(): int
    {
        $empresa = $this->option('business') === null ? null : (int) $this->option('business');
        $desde = $this->option('desde');
        $achados = [];
        foreach ($this->sinais() as $sinal => [$consulta, $quando]) {
            $consulta->when($empresa !== null, fn ($q) => $q->where('empresa.id', $empresa))->when($desde !== null, fn ($q) => $q->where($quando, '>=', (string) $desde));
            $casos = DB::query()->fromSub($consulta, 'c')->orderBy('empresa')->orderBy('documento')->get();
            foreach ($casos->groupBy('empresa') as $codigo => $doGrupo) {
                $achados[] = [$codigo, $sinal, $doGrupo->count(), substr((string) $doGrupo->min('quando'), 0, 10), substr((string) $doGrupo->max('quando'), 0, 10),
                    ...($empresa === null ? [] : [$doGrupo->pluck('documento')->implode(', ')])];
            }
        }
        if ($achados === []) {
            $this->info('Nenhum documento com sinal de estoque em dobro.');

            return self::SUCCESS;
        }
        sort($achados);
        $this->table(['Empresa', 'Sinal', 'Documentos', 'Primeiro', 'Último', ...($empresa === null ? [] : ['Números internos'])], $achados);
        $this->warn('Nada foi alterado. É sinal, não prova: confira o saldo do produto antes de corrigir.');

        return self::FAILURE;
    }

    /** @return array<string, array{0: Builder, 1: string}> sinal => [consulta com empresa, documento e quando; coluna da data] */
    private function sinais(): array
    {
        $devolucoes = DB::table('transactions as a')->join('business as empresa', 'empresa.id', '=', 'a.business_id')
            ->join('transactions as b', fn ($j) => $j->on('b.return_parent_id', '=', 'a.return_parent_id')->on('b.business_id', '=', 'a.business_id')->on('b.type', '=', 'a.type')
                ->on('b.final_total', '=', 'a.final_total')->on('b.id', '>', 'a.id'))
            ->whereIn('a.type', ['purchase_return', 'sell_return'])->whereNotNull('a.return_parent_id')
            ->whereRaw('TIMESTAMPDIFF(SECOND, a.created_at, b.created_at) <= '.self::SEGUNDOS)
            ->groupBy('empresa.id', 'a.return_parent_id')->selectRaw('empresa.id as empresa, a.return_parent_id as documento, MIN(a.created_at) as quando');

        $excluidos = DB::table('activity_log as a')->join('business as empresa', 'empresa.id', '=', 'a.business_id')
            ->where('a.subject_type', Transaction::class)->where('a.event', 'deleted')
            ->groupBy('empresa.id', 'a.subject_id')->havingRaw('COUNT(*) > 1')->selectRaw('empresa.id as empresa, a.subject_id as documento, MIN(a.created_at) as quando');

        $lotes = DB::table('transaction_sell_lines_purchase_lines as m')->join('transaction_sell_lines as l', 'l.id', '=', 'm.sell_line_id')
            ->join('transactions as t', 't.id', '=', 'l.transaction_id')->join('business as empresa', 'empresa.id', '=', 't.business_id')
            ->where('t.type', 'production_sell')->groupBy('empresa.id', 't.id', 'l.id', 'l.quantity', 't.updated_at')->havingRaw('SUM(m.quantity) > l.quantity * 1.5')
            ->selectRaw('empresa.id as empresa, t.id as documento, t.updated_at as quando');

        $pedidos = DB::table('purchase_lines as p')->join('transactions as t', 't.id', '=', 'p.transaction_id')->join('business as empresa', 'empresa.id', '=', 't.business_id')
            ->leftJoin('purchase_lines as e', 'e.purchase_order_line_id', '=', 'p.id')->where('t.type', 'purchase_order')
            ->groupBy('empresa.id', 't.id', 'p.id', 'p.po_quantity_purchased', 't.updated_at')->havingRaw('ABS(p.po_quantity_purchased - COALESCE(SUM(e.quantity), 0)) > 0.001')
            ->selectRaw('empresa.id as empresa, t.id as documento, t.updated_at as quando');

        return [
            'Excluído duas vezes' => [$excluidos, 'a.created_at'],
            'Devolução gravada duas vezes' => [$devolucoes, 'a.created_at'],
            'Ordem que gastou o insumo em dobro' => [$lotes, 't.updated_at'],
            'Pedido com recebido diferente das entradas' => [$pedidos, 't.updated_at'],
        ];
    }
}

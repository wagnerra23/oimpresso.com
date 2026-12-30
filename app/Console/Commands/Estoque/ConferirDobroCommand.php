<?php

declare(strict_types=1);

namespace App\Console\Commands\Estoque;

use App\Services\Estoque\AvisoDaConferencia;
use App\Services\Estoque\MovimentosDoEstoque;
use App\Services\Loja\EstoqueEmTransito;
use App\Transaction;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * `php artisan estoque:conferir-dobro`: conta, por empresa, os documentos com sinal de terem mexido no estoque duas vezes
 * (US-ESTOQUE-013, UC-EST-71), de antes de o segundo pedido passar a esperar o primeiro.
 *
 * Só lê: corrigir saldo gravado é outra decisão. Percorre todas as empresas de propósito e mostra só código, quantidade e
 * datas; com `--business` mostra também os números dos documentos, para conferir um a um.
 *
 * Com `--avisar` (US-ESTOQUE-097) olha só os últimos dias, avisa a equipe da plataforma e sai com 0 mesmo quando acha algo:
 * para o agendador, sair com 1 é rotina que falhou.
 */
final class ConferirDobroCommand extends Command
{
    protected $signature = 'estoque:conferir-dobro {--business= : confere uma empresa só, com os documentos} {--desde= : só a partir desta data (AAAA-MM-DD)} {--avisar : avisa a equipe da plataforma; sem --desde, olha os últimos dias (estoque.conferencia_diaria.dias)}';

    protected $description = 'Conta documentos que podem ter mexido no estoque duas vezes (só leitura)';

    /** Dois registros iguais a até este tanto de segundos um do outro são o mesmo gesto. */
    private const SEGUNDOS = 120;

    public function __construct(private readonly MovimentosDoEstoque $movimentos, private readonly AvisoDaConferencia $aviso)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $empresa = $this->option('business') === null ? null : (int) $this->option('business');
        $avisar = (bool) $this->option('avisar');
        $desde = $this->option('desde') ?? ($avisar ? now()->subDays((int) config('estoque.conferencia_diaria.dias', 2))->toDateString() : null);
        $achados = $paraAvisar = [];
        foreach ($this->sinais() as $sinal => [$consulta, $quando]) {
            $consulta->when($empresa !== null, fn ($q) => $q->where('empresa.id', $empresa))->when($desde !== null, fn ($q) => $q->where($quando, '>=', (string) $desde));
            $casos = DB::query()->fromSub($consulta, 'c')->orderBy('empresa')->orderBy('documento')->get();
            foreach ($casos->groupBy('empresa') as $codigo => $doGrupo) {
                $paraAvisar[(int) $codigo][$sinal] = ['total' => $doGrupo->count(), 'registros' => $doGrupo->pluck('documento')->take(-5)->values()->all()];
                $achados[] = [$codigo, $sinal, $doGrupo->count(), substr((string) $doGrupo->min('quando'), 0, 10), substr((string) $doGrupo->max('quando'), 0, 10),
                    ...($empresa === null ? [] : [$doGrupo->pluck('documento')->implode(', ')])];
            }
        }
        // Devolução ou ordem gravada em dobro pode não deixar marca no documento: só o saldo do produto conta (UC-EST-71).
        foreach ($this->saldos($empresa, $desde) as $codigo => $doGrupo) {
            $paraAvisar[$codigo]['Produto com saldo diferente dos documentos'] = ['total' => $doGrupo->count(), 'registros' => $doGrupo->pluck('sub_sku')->take(-5)->values()->all()];
            $achados[] = [$codigo, 'Produto com saldo diferente dos documentos', $doGrupo->count(), substr((string) $doGrupo->min('ultimo'), 0, 10), substr((string) $doGrupo->max('ultimo'), 0, 10),
                ...($empresa === null ? [] : [$doGrupo->map(fn ($s) => "{$s->sub_sku} ({$s->filial}): ".(float) $s->saldo.' no saldo, '.(float) $s->pelos_documentos.' pelos documentos')->implode('; ')])];
        }
        if ($avisar) {
            $this->aviso->avisar('dobro', 'movimento em dobro', 'estoque:conferir-dobro', $paraAvisar);
        }
        if ($achados === []) {
            $this->info('Nenhum documento com sinal de estoque em dobro, e o saldo de cada produto bate com os documentos.');

            return self::SUCCESS;
        }
        sort($achados);
        $this->table(['Empresa', 'Sinal', 'Documentos', 'Primeiro', 'Último', ...($empresa === null ? [] : ['Números internos'])], $achados);
        $this->warn('Nada foi alterado. É sinal, não prova: confira o saldo do produto antes de corrigir.');
        $this->line('Saldo diferente dos documentos também aparece onde o saldo foi acertado à mão ou veio de importação.');

        return $avisar ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Saldo gravado contra a soma dos documentos, por produto e filial, uma empresa de cada vez. Fica fora o que está em
     * transferência a caminho, que já saiu do saldo e ainda não é documento final.
     *
     * @return array<int, Collection<int, \stdClass>>
     */
    private function saldos(?int $empresa, ?string $desde): array
    {
        $achados = [];
        foreach (DB::table('business')->when($empresa !== null, fn ($q) => $q->where('id', $empresa))->orderBy('id')->pluck('id') as $id) {
            $documentos = $this->movimentos->consulta((int) $id)->groupBy('variation_id', 'location_id')
                ->selectRaw('variation_id, location_id, SUM(qtd) as pelos_documentos, MAX(dia) as ultimo');
            $aCaminho = DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.business_id', $id)
                ->where('t.type', 'sell_transfer')->where('t.sub_status', EstoqueEmTransito::MARCA)->whereColumn('l.variation_id', 'd.variation_id')->whereColumn('t.location_id', 'd.location_id');
            $casos = DB::query()->fromSub($documentos, 'd')->join('variations as v', 'v.id', '=', 'd.variation_id')->join('products as p', 'p.id', '=', 'v.product_id')
                ->join('business_locations as f', 'f.id', '=', 'd.location_id')
                ->leftJoinSub(DB::table('variation_location_details')->groupBy('variation_id', 'location_id')->selectRaw('variation_id, location_id, SUM(qty_available) as saldo'), 's',
                    fn ($j) => $j->on('s.variation_id', '=', 'd.variation_id')->on('s.location_id', '=', 'd.location_id'))
                ->where('p.business_id', $id)->where('p.enable_stock', 1)->whereNull('v.deleted_at')->whereNotExists($aCaminho)
                ->whereRaw('ABS(COALESCE(s.saldo, 0) - d.pelos_documentos) > 0.001')->when($desde !== null, fn ($q) => $q->where('d.ultimo', '>=', substr((string) $desde, 0, 10)))
                ->orderBy('v.sub_sku')->selectRaw('v.sub_sku, f.name as filial, COALESCE(s.saldo, 0) as saldo, d.pelos_documentos, d.ultimo')->get();
            if ($casos->isNotEmpty()) {
                $achados[(int) $id] = $casos;
            }
        }

        return $achados;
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

<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Sells\CamposNaoEnviados;
use App\Transaction;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * UC-SEDIT-26 · conta, por empresa, as vendas que usam cada campo que a tela Editar venda não mostrava, e as que foram
 * editadas desde que ela passou a salvar (só leitura).
 *
 * A tela salva desde 02/10/2026 (antes o botão respondia erro) e abre também pelo link direto desde 17/12/2026. O conserto
 * é o UC-SEDIT-24. O que se perdeu antes dele não dá para apontar venda a venda: o histórico guarda que a venda foi
 * editada, não os campos. Empresa com campo em uso e vendas editadas no período é onde vale olhar.
 *
 * Não grava nada e não tem modo de correção. Saem só a empresa e as contagens: nenhuma venda, cliente ou valor.
 *
 *   php artisan sells:campos-da-edicao
 *   php artisan sells:campos-da-edicao --business=98 --desde=2026-10-02 --json
 */
class SellsCamposDaEdicaoCommand extends Command
{
    protected $signature = 'sells:campos-da-edicao
        {--business=* : Limita a estes business_id (padrão: todas as empresas)}
        {--desde=2026-10-02 : Conta as vendas editadas a partir deste dia}
        {--json : Saída em JSON}';

    protected $description = 'Conta as vendas que usam os campos que a edição apagava, por empresa (só leitura).';

    public function handle(): int
    {
        $desde = (string) $this->option('desde');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde) !== 1) {
            $this->error('Use --desde=AAAA-MM-DD.');

            return self::INVALID;
        }
        $empresas = array_values(array_filter(array_map('intval', (array) $this->option('business'))));
        $colunas = array_values(array_intersect(CamposNaoEnviados::foraDaTelaReact(), Schema::getColumnListing('transactions')));
        // Vazio, zero e o valor de nascença contam como "não usa".
        $usa = fn (string $c) => match ($c) {
            'exchange_rate', 'recur_interval' => "t.{$c} is not null and t.{$c} not in (0, 1)",
            default => "t.{$c} is not null and cast(t.{$c} as char) not in ('', '[]', '{}', 'null') and cast(t.{$c} as char) not regexp '^0+(\\\\.0+)?$'",
        };

        // SUPERADMIN: medida da plataforma, de todas as empresas; cada linha sai com a empresa.
        $vendas = fn () => DB::table('transactions as t')->where('t.type', 'sell')
            ->when($empresas !== [], fn ($q) => $q->whereIn('t.business_id', $empresas))->groupBy('t.business_id');
        $porVenda = $vendas()->selectRaw('t.business_id as empresa, count(*) as vendas, '
            .implode(', ', array_map(fn (string $c) => "sum(case when {$usa($c)} then 1 else 0 end) as {$c}", $colunas)))->get()->keyBy('empresa');
        $porItem = $vendas()->join('transaction_sell_lines as l', 'l.transaction_id', '=', 't.id')->whereNull('l.parent_sell_line_id')
            ->selectRaw("t.business_id as empresa, count(distinct case when l.sell_line_note is not null and l.sell_line_note != '' then t.id end) as item_observacao,
                count(distinct case when l.res_service_staff_id is not null then t.id end) as item_atendente,
                count(distinct case when coalesce(l.secondary_unit_quantity, 0) != 0 then t.id end) as item_segunda_unidade,
                count(distinct case when exists (select 1 from sell_line_warranties g where g.sell_line_id = l.id) then t.id end) as item_garantia")
            ->get()->keyBy('empresa');
        $editadas = $vendas()->join('activity_log as a', fn ($j) => $j->on('a.subject_id', '=', 't.id')
            ->where('a.subject_type', (new Transaction)->getMorphClass())->where('a.description', 'edited'))
            ->where('a.created_at', '>=', $desde.' 00:00:00')
            ->selectRaw('t.business_id as empresa, count(distinct t.id) as n')->pluck('n', 'empresa');

        $linhas = $porVenda->map(function ($v, $empresa) use ($colunas, $porItem, $editadas): array {
            $campos = collect($colunas)->mapWithKeys(fn (string $c) => [$c => (int) $v->{$c}])
                ->merge(collect((array) ($porItem[$empresa] ?? []))->except('empresa')->map(fn ($n) => (int) $n))
                ->filter()->sortDesc()->all();

            return ['empresa' => (int) $empresa, 'vendas' => (int) $v->vendas, 'editadas_desde' => (int) ($editadas[$empresa] ?? 0), 'campos' => $campos];
        })->sortBy('empresa')->values();

        if ($this->option('json')) {
            $this->line((string) json_encode(['desde' => $desde, 'empresas' => $linhas->all()], JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        }
        $this->info("Vendas editadas desde {$desde}, por qualquer tela, e quantas vendas usam cada campo:");
        $this->table(['Empresa', 'Vendas', 'Editadas', 'Campos em uso'], $linhas->map(fn (array $l) => [$l['empresa'], $l['vendas'], $l['editadas_desde'],
            $l['campos'] === [] ? 'nenhum' : implode(', ', array_map(fn ($c, $n) => "{$c}: {$n}", array_keys($l['campos']), $l['campos']))])->all());

        return self::SUCCESS;
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Suprimentos;

use App\Transaction;
use DomainException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A peça com número de série aplicada na OS da assistência (US-ESTOQUE-060, regra `serie_na_ordem`).
 *
 * `estoque_series.job_sheet_id` diz qual OS usa a peça e `sell_line_id`, qual item de venda a levou. A venda da OS liga as
 * duas; desfeita, a peça continua com a OS, porque está no aparelho. Só fica livre ao sair da OS, ou com a OS cancelada ou
 * excluída. Não mexe em saldo nem em lote.
 *
 * TRAVA: a OS antes da peça, a mesma ordem de {@see \App\Services\Sells\ReservaDaOsNaVenda}.
 * Tier 0 (ADR 0093): a empresa é sempre explícita.
 */
final class SeriesDaOs
{
    public const REGRA = 'serie_na_ordem';

    public function __construct(private readonly RegrasDeSuprimentos $regras) {}

    /** Depende de Números de série: sem ela não há peça registrada. */
    public function ligada(int $empresa): bool
    {
        return $this->regras->ligada($empresa, self::REGRA) && $this->regras->ligada($empresa, 'numero_de_serie');
    }

    /** A OS que está com a peça, ou nulo. @param \stdClass $peca linha de `estoque_series` */
    public function dona(int $empresa, \stdClass $peca): ?\stdClass
    {
        $os = (int) ($peca->job_sheet_id ?? 0);

        return $os === 0 || ! $this->ligada($empresa) ? null
            : $this->os($empresa, $os)->first(['id', 'job_sheet_no']);
    }

    /** Guarda a peça bipada na OS. Se a OS já tem venda, a peça sai vendida nela. */
    public function guardar(int $empresa, int $osId, string $numero): \stdClass
    {
        return DB::transaction(function () use ($empresa, $osId, $numero): \stdClass {
            $os = $this->os($empresa, $osId)->lockForUpdate()->first(['job_sheet_no', 'parts', 'current_stage_id']) ?? throw new DomainException('Esta OS não existe mais. Atualize a tela.');
            if ($os->current_stage_id !== null && DB::table('sale_process_stages')->where('id', $os->current_stage_id)->value('key') === 'cancelado') {
                throw new DomainException("A OS {$os->job_sheet_no} está cancelada.");
            }
            $quantidades = PecasDaOs::quantidades($os->parts);
            // Dois produtos da mesma OS podem ter o mesmo número: vale a peça livre.
            $peca = $this->pecas($empresa)->where('numero', $numero)->whereIn('variation_id', array_keys($quantidades))
                ->orderByRaw('(job_sheet_id is not null) + (sell_line_id is not null) + (desmontagem_id is not null)')->orderBy('id')->lockForUpdate()->first();
            if ($peca === null) {
                throw new DomainException($this->pecas($empresa)->where('numero', $numero)->exists()
                    ? "A peça {$numero} não está lançada na OS {$os->job_sheet_no}. Lance a peça na OS primeiro."
                    : "O número {$numero} não está em Números de série. Registre a peça primeiro.");
            }
            $this->exigirLivre($empresa, $peca, $osId);
            $ja = $this->pecas($empresa)->where('variation_id', $peca->variation_id)
                ->where(fn (Builder $q) => $q->where('job_sheet_id', $osId)->orWhereIn('sell_line_id', $this->itensDasVendas($empresa, $osId)->select('l.id')))->count();
            $cabem = (int) floor($quantidades[(int) $peca->variation_id] + 0.00005);
            if ($ja >= $cabem) {
                throw new DomainException("A OS {$os->job_sheet_no} usa {$cabem} desta peça, e ".($cabem === 1 ? 'ela já tem número.' : 'todas já têm número.'));
            }
            $this->pecas($empresa)->where('id', $peca->id)->update(['job_sheet_id' => $osId, 'os_em' => now(), 'updated_at' => now()]);
            foreach ($this->itensDasVendas($empresa, $osId)->distinct()->pluck('t.id') as $venda) {
                $this->ligarNaVenda($empresa, $osId, (int) $venda);
            }

            return $peca;
        });
    }

    /** Tira da OS a peça que não foi usada. A que a venda levou só sai pela venda ou por "Voltou" em Números de série. */
    public function tirar(int $empresa, int $pecaId): string
    {
        $peca = $this->pecas($empresa)->where('id', $pecaId)->lockForUpdate()->first();
        if ($peca === null || $peca->job_sheet_id === null) {
            throw new DomainException('Esta peça já não está em uma OS. Atualize a tela.');
        }
        if ($peca->sell_line_id !== null) {
            throw new DomainException('A venda da OS já levou esta peça. Se ela voltou, marque "Voltou" em Números de série.');
        }
        $this->pecas($empresa)->where('id', $pecaId)->update(['job_sheet_id' => null, 'os_em' => null, 'updated_at' => now()]);

        return (string) $peca->numero;
    }

    /** A venda final da OS leva as peças da OS. Repetir não muda nada, e o que não couber nela continua só na OS. */
    public function vender(Transaction $venda): void
    {
        $osId = (int) $venda->getAttribute('repair_job_sheet_id');
        if ($osId > 0 && $venda->type === 'sell' && (string) $venda->getAttribute('status') === 'final' && $this->ligada((int) $venda->business_id)) {
            DB::transaction(fn () => $this->ligarNaVenda((int) $venda->business_id, $osId, (int) $venda->id));
        }
    }

    /**
     * Mudaram as peças da OS: o número que não cabe mais fica livre, o último guardado primeiro.
     *
     * @param  array<int, float>  $quantidades  variação => quanto a OS usa agora
     * @return list<string> os números que saíram
     */
    public function acertar(int $empresa, int $osId, array $quantidades): array
    {
        if (! $this->ligada($empresa)) {
            return [];
        }
        $sairam = [];
        foreach ($this->pecas($empresa)->where('job_sheet_id', $osId)->orderBy('os_em')->orderBy('id')->lockForUpdate()->get()->groupBy('variation_id') as $variacao => $pecas) {
            $sobra = $pecas->count() - (int) floor(($quantidades[(int) $variacao] ?? 0.0) + 0.00005);
            foreach ($pecas->whereNull('sell_line_id')->reverse()->take(max(0, $sobra)) as $peca) {
                $sairam[(int) $peca->id] = (string) $peca->numero;
            }
        }
        if ($sairam !== []) {
            $this->pecas($empresa)->whereIn('id', array_keys($sairam))->update(['job_sheet_id' => null, 'os_em' => null, 'updated_at' => now()]);
        }

        return array_values($sairam);
    }

    /**
     * OS cancelada ou excluída não segura peça, com a regra ligada ou não. A vendida segue vendida: o caminho até a OS
     * continua pela venda, e se ela for desfeita a peça fica livre.
     */
    public function soltar(int $empresa, int $osId): void
    {
        if (Schema::hasTable('estoque_series') && Schema::hasColumn('estoque_series', 'job_sheet_id')) {
            $this->pecas($empresa)->where('job_sheet_id', $osId)->update(['job_sheet_id' => null, 'os_em' => null, 'updated_at' => now()]);
        }
    }

    /** Os números de cada peça da OS, para a folha e a impressão. @return array<int, list<string>> variação => números */
    public function numeros(int $empresa, int $osId): array
    {
        if ($osId === 0 || ! $this->ligada($empresa)) {
            return [];
        }

        return $this->pecas($empresa)->where(fn (Builder $q) => $q->where('job_sheet_id', $osId)->orWhereIn('sell_line_id', $this->itensDasVendas($empresa, $osId)->select('l.id')))
            ->orderBy('id')->get(['variation_id', 'numero'])->groupBy('variation_id')
            ->map(fn ($g) => array_values($g->map(fn ($s) => (string) $s->numero)->all()))->all();
    }

    /** Quanto desta peça a OS usa. */
    public function quantidade(int $empresa, int $osId, int $variacao): float
    {
        return PecasDaOs::quantidades($this->os($empresa, $osId)->value('parts'))[$variacao] ?? 0.0;
    }

    private function exigirLivre(int $empresa, \stdClass $peca, int $osId): void
    {
        if ($peca->desmontagem_id !== null) {
            throw new DomainException("O número {$peca->numero} é de um aparelho que foi desmontado.");
        }
        if ((int) $peca->job_sheet_id === $osId) {
            throw new DomainException("A peça {$peca->numero} já está nesta OS.");
        }
        if ($peca->job_sheet_id !== null) {
            $outra = $this->os($empresa, (int) $peca->job_sheet_id)->value('job_sheet_no');
            throw new DomainException("A peça {$peca->numero} já foi usada na OS {$outra}.");
        }
        if ($peca->sell_line_id !== null) {
            $venda = DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.business_id', $empresa)->where('l.id', $peca->sell_line_id)->value('t.invoice_no');
            throw new DomainException("A peça {$peca->numero} já foi vendida na venda {$venda}.");
        }
    }

    private function ligarNaVenda(int $empresa, int $osId, int $vendaId): void
    {
        $pecas = $this->pecas($empresa)->where('job_sheet_id', $osId)->whereNull('sell_line_id')->orderBy('id')->lockForUpdate()->get();
        if ($pecas->isEmpty()) {
            return;
        }
        $itens = $this->itensDasVendas($empresa, $osId)->where('t.id', $vendaId)->whereIn('l.variation_id', $pecas->pluck('variation_id')->unique())
            ->orderBy('l.id')->get(['l.id', 'l.variation_id', 'l.quantity', 'l.quantity_returned', 'l.sell_line_note']);
        foreach ($pecas as $peca) {
            foreach ($itens->where('variation_id', $peca->variation_id) as $item) {
                if ($this->pecas($empresa)->where('sell_line_id', $item->id)->count() >= (int) floor($item->quantity - (float) $item->quantity_returned + 0.00005)) {
                    continue;
                }
                $this->pecas($empresa)->where('id', $peca->id)->update(['sell_line_id' => $item->id, 'updated_at' => now()]);
                // O número vai para a observação do item, de onde sai no recibo e onde a edição da venda o confere.
                $item->sell_line_note = SeriesDaVenda::textoDoItem(['imei_number' => (string) $peca->numero], $item->sell_line_note)['sell_line_note'];
                DB::table('transaction_sell_lines')->where('id', $item->id)->update(['sell_line_note' => $item->sell_line_note]);
                break;
            }
        }
    }

    /** Os itens das vendas que valem desta OS. */
    private function itensDasVendas(int $empresa, int $osId): Builder
    {
        return DB::table('transactions as t')->join('transaction_sell_lines as l', 'l.transaction_id', '=', 't.id')->where('t.business_id', $empresa)
            ->where('t.repair_job_sheet_id', $osId)->where('t.type', 'sell')->where('t.status', 'final')->whereNull('l.parent_sell_line_id');
    }

    private function os(int $empresa, int $osId): Builder
    {
        return DB::table('repair_job_sheets')->where('business_id', $empresa)->where('id', $osId);
    }

    private function pecas(int $empresa): Builder
    {
        return DB::table('estoque_series')->where('business_id', $empresa);
    }
}

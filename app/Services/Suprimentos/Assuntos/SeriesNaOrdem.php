<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use App\Services\Suprimentos\SeriesDaOs;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** O técnico bipa a peça ao aplicar; quando o cliente volta, o atendente confere se é a mesma (US-ESTOQUE-060). */
final class SeriesNaOrdem extends Assunto
{
    public function __construct(private readonly SeriesDaOs $series) {}

    public function regra(): string
    {
        return SeriesDaOs::REGRA;
    }

    public function ligado(int $empresa, array $ligadas): bool
    {
        return parent::ligado($empresa, $ligadas) && (bool) ($ligadas['numero_de_serie'] ?? false);
    }

    public function titulo(): string
    {
        return 'Peças usadas na OS';
    }

    public function explica(): string
    {
        return 'Qual peça foi para qual OS. Busque pelo número para conferir se a peça do cliente é a que foi aplicada.';
    }

    public function permissaoDeVer(): string
    {
        return 'job_sheet.edit';
    }

    public function permissaoDeMudar(): string
    {
        return 'job_sheet.edit';
    }

    public function botao(): string
    {
        return 'Bipar peça';
    }

    public function campos(Contexto $c): array
    {
        return ['os' => ['rotulo' => 'Número da OS', 'tipo' => 'texto', 'ajuda' => 'A peça já precisa estar lançada na OS.'],
            'numero' => ['rotulo' => 'Número de série da peça', 'tipo' => 'texto', 'ajuda' => 'O leitor de código de barras preenche sozinho.']];
    }

    public function colunas(): array
    {
        return ['numero' => ['Número', 'texto'], 'produto' => ['Peça', 'texto'], 'os' => ['OS', 'texto'], 'cliente' => ['Cliente', 'texto'], 'quando' => ['Aplicada em', 'data'], 'venda' => ['Venda', 'texto'], 'situacao' => ['Situação', 'selo']];
    }

    public function acoes(Contexto $c): array
    {
        return ['tirar' => ['rotulo' => 'Tirar da OS', 'confirma' => 'A peça volta a ficar livre para outra OS ou venda. A quantidade na OS não muda.']];
    }

    public function numeros(Contexto $c): array
    {
        $pecas = DB::table('estoque_series')->where('business_id', $c->empresa)->when($c->filiais !== null, fn ($q) => $q->whereIn('location_id', $c->filiais))->whereNull('sell_line_id')->whereNull('desmontagem_id')
            ->selectRaw('SUM(job_sheet_id IS NULL) as livres, SUM(job_sheet_id IS NOT NULL) as nas_os')->first();

        return [['rotulo' => 'Peças livres com número', 'valor' => (int) ($pecas->livres ?? 0), 'tipo' => 'qtd'], ['rotulo' => 'Em OS, antes da venda', 'valor' => (int) ($pecas->nas_os ?? 0), 'tipo' => 'qtd']];
    }

    public function linhas(Contexto $c): iterable
    {
        $busca = addcslashes($c->busca, '%_\\');

        // A OS vem da peça; na OS cancelada depois da venda, vem da venda.
        return $this->ordens($c, Listas::comProduto(DB::table('estoque_series as s'), $c->empresa, 's.variation_id')->leftJoin('transaction_sell_lines as sl', 'sl.id', '=', 's.sell_line_id')
            ->leftJoin('transactions as ve', 've.id', '=', 'sl.transaction_id')->join('repair_job_sheets as j', 'j.id', '=', DB::raw('COALESCE(s.job_sheet_id, ve.repair_job_sheet_id)'))
            ->leftJoin('contacts as k', 'k.id', '=', 'j.contact_id')->where('s.business_id', $c->empresa))
            ->when($busca !== '', fn ($q) => $q->where(fn ($w) => $w->where('s.numero', 'like', "%$busca%")->orWhere('p.name', 'like', "%$busca%")->orWhere('j.job_sheet_no', 'like', "%$busca%")->orWhere('k.name', 'like', "%$busca%")->orWhere('ve.invoice_no', $c->busca)))
            ->orderByRaw('COALESCE(s.os_em, ve.transaction_date) desc')->orderByDesc('s.id')->limit(2000)
            ->selectRaw('s.id, s.numero, s.sell_line_id, s.job_sheet_id, COALESCE(s.os_em, ve.transaction_date) as quando, j.job_sheet_no, k.name as cliente, ve.invoice_no, '.Listas::produto().' as produto')->get()
            ->map(fn ($s) => ['id' => $s->id, 'numero' => $s->numero, 'produto' => $s->produto, 'os' => $s->job_sheet_no, 'cliente' => (string) $s->cliente, 'quando' => $s->quando, 'venda' => $s->sell_line_id === null ? 'ainda não' : (string) $s->invoice_no,
                'situacao' => $s->sell_line_id === null ? ['Na OS', 'warning'] : ['Vendida', 'success'], 'acoes' => $s->sell_line_id === null ? ['tirar'] : []]);
    }

    public function gravar(Contexto $c, array $d): string
    {
        $os = $this->ordens($c, DB::table('repair_job_sheets as j'))->where('j.job_sheet_no', $d['os'])->orderByDesc('j.id')->value('j.id') ?? $this->recusar("Não achei a OS {$d['os']}. Confira o número.");
        $peca = $this->series->guardar($c->empresa, (int) $os, $d['numero']);

        return "A peça {$peca->numero} ficou guardada na OS {$d['os']}.";
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        $peca = DB::table('estoque_series')->where('business_id', $c->empresa)->where('id', (int) $id)->first(['id', 'job_sheet_id']);
        if ($peca === null || ! $this->ordens($c, DB::table('repair_job_sheets as j'))->where('j.id', $peca->job_sheet_id)->exists()) {
            $this->recusar('Esta peça já não está em uma OS. Atualize a tela.');
        }

        return 'A peça '.$this->series->tirar($c->empresa, (int) $peca->id).' saiu da OS e está livre.';
    }

    /** Só as OS desta empresa que a pessoa pode ver, como na lista de OS: sem `view_all`, as que abriu ou de que é o técnico. */
    private function ordens(Contexto $c, Builder $q): Builder
    {
        $todas = $c->usuario->can('superadmin') || $c->usuario->can('job_sheet.view_all');

        return $q->where('j.business_id', $c->empresa)->when($c->filiais !== null, fn ($x) => $x->where(fn ($w) => $w->whereNull('j.location_id')->orWhereIn('j.location_id', $c->filiais)))
            ->when(! $todas, fn ($x) => $x->where(fn ($w) => $w->where('j.service_staff', $c->usuario->id)->orWhere('j.created_by', $c->usuario->id)));
    }
}

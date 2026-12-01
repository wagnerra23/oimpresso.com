<?php

declare(strict_types=1);

namespace Modules\Captacao\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Modules\Captacao\Entities\Comprovante;
use Modules\Captacao\Entities\Projeto;

/**
 * PDFs da prestação de contas (US-CAPT-004 · MROSC art. 66): relatório de execução do objeto e
 * relatório de execução financeira, de um projeto.
 *
 * O HTML é montado aqui (sem Blade: o módulo nasce Inertia) com todo texto escapado, e o dompdf
 * gera o PDF na hora. Os números vêm do {@see PrestacaoDeContas} — a mesma conta da tela — e são
 * formatados em pt-BR só no momento de gerar. Sem dado pessoal: fornecedor é texto e CNPJ.
 */
final class RelatorioPrestacaoPdf
{
    public function __construct(private PrestacaoDeContas $prestacao) {}

    public function objeto(Projeto $p): Response
    {
        return $this->pdf($this->htmlObjeto($p), 'relatorio-execucao-objeto-'.$p->id.'.pdf');
    }

    public function financeiro(Projeto $p): Response
    {
        return $this->pdf($this->htmlFinanceiro($p), 'relatorio-execucao-financeira-'.$p->id.'.pdf');
    }

    public function htmlObjeto(Projeto $p): string
    {
        $d = $this->prestacao->objeto($p);
        $linhas = '';
        foreach ($d['metas'] as $m) {
            $linhas .= '<tr><td class="n">'.$m['numero'].'</td><td><b>'.$this->e($m['descricao']).'</b>'
                .($m['meta'] ? '<br><span class="mut">Meta: '.$this->e($m['meta']).'</span>' : '').'</td>'
                .'<td>'.($m['resultado'] ? nl2br($this->e($m['resultado'])) : '<span class="pend">Resultado ainda não registrado</span>').'</td>'
                .'<td class="n">'.$m['despesas'].'</td></tr>';
        }
        if ($linhas === '') {
            $linhas = '<tr><td colspan="4" class="mut">O projeto ainda não tem plano de trabalho.</td></tr>';
        }

        $corpo = $this->cabecalho('Relatório de execução do objeto', $p)
            .'<h2>Objetivo</h2><p>'.($d['projeto']['objetivo'] ? nl2br($this->e($d['projeto']['objetivo'])) : '<span class="mut">Não informado.</span>').'</p>'
            .'<h2>Metas do plano de trabalho e resultados alcançados</h2>'
            .'<table><thead><tr><th class="n">Item</th><th>Meta</th><th>Resultado alcançado</th><th class="n">Despesas</th></tr></thead><tbody>'.$linhas.'</tbody></table>'
            .($d['sem_resultado'] > 0 ? '<p class="pend">'.$d['sem_resultado'].' meta(s) sem resultado registrado.</p>' : '');

        return $this->documento('Relatório de execução do objeto', $corpo);
    }

    public function htmlFinanceiro(Projeto $p): string
    {
        $f = $this->prestacao->financeiro($p);
        $itens = '';
        foreach ($f['itens'] as $i) {
            $itens .= '<tr><td class="n">'.$i['numero'].'</td><td>'.$this->e($i['descricao']).'</td><td class="v">'.$this->moeda($i['previsto']).'</td>'
                .'<td class="v">'.$this->moeda($i['executado']).'</td><td class="v">'.$this->moeda($i['saldo']).'</td></tr>';
        }
        if ($f['sem_item']['quantas'] > 0) {
            $itens .= '<tr><td class="n">—</td><td class="pend">Despesas sem item do plano</td><td class="v">—</td><td class="v">'.$this->moeda($f['sem_item']['executado']).'</td><td class="v">—</td></tr>';
        }

        $despesas = '';
        $lista = Comprovante::query()->where('business_id', (int) $p->business_id)->where('projeto_id', (int) $p->id)->whereNull('removido_em')
            ->orderBy('pago_em')->orderBy('id')->with('planoItem')->get();
        foreach ($lista as $c) {
            $despesas .= '<tr><td>'.$this->data($c->pago_em).'</td><td>'.($c->planoItem ? (int) $c->planoItem->numero : '—').'</td>'
                .'<td>'.$this->e($c->descricao).'<br><span class="mut">'.$this->e((string) $c->fornecedor).($c->fornecedor_cnpj ? ' · CNPJ '.$this->e($c->fornecedor_cnpj) : '').'</span></td>'
                .'<td>'.$this->e((string) ($c->numero_nota ?: '—')).'</td><td>'.($c->arquivo_id ? 'anexado' : '<span class="pend">falta</span>').'</td>'
                .'<td class="v">'.$this->moeda((float) $c->valor).'</td></tr>';
        }
        if ($despesas === '') {
            $despesas = '<tr><td colspan="6" class="mut">Nenhuma despesa lançada.</td></tr>';
        }

        $corpo = $this->cabecalho('Relatório de execução financeira', $p)
            .'<table class="resumo"><tr><td>Recebido em dinheiro</td><td class="v">'.$this->moeda($f['recebido']).'</td></tr>'
            .'<tr><td>Previsto no plano de trabalho</td><td class="v">'.$this->moeda($f['previsto']).'</td></tr>'
            .'<tr><td>Executado (despesas)</td><td class="v">'.$this->moeda($f['executado']).'</td></tr>'
            .'<tr><td><b>Saldo (recebido menos executado)</b></td><td class="v"><b>'.$this->moeda($f['saldo']).'</b></td></tr></table>'
            .'<h2>Execução por item do plano de trabalho</h2>'
            .'<table><thead><tr><th class="n">Item</th><th>Descrição</th><th class="v">Previsto</th><th class="v">Executado</th><th class="v">Saldo</th></tr></thead><tbody>'.$itens.'</tbody></table>'
            .'<h2>Relação de pagamentos</h2>'
            .'<table><thead><tr><th>Pago em</th><th>Item</th><th>Despesa e fornecedor</th><th>Nota</th><th>Comprovante</th><th class="v">Valor</th></tr></thead><tbody>'.$despesas.'</tbody></table>'
            .($f['incompletas'] > 0 ? '<p class="pend">'.$f['incompletas'].' despesa(s) sem nota, comprovante ou item do plano.</p>' : '');

        return $this->documento('Relatório de execução financeira', $corpo);
    }

    private function cabecalho(string $titulo, Projeto $p): string
    {
        $periodo = ($p->execucao_inicio || $p->execucao_fim)
            ? $this->data($p->execucao_inicio).' a '.$this->data($p->execucao_fim) : 'não informado';

        return '<h1>'.$this->e($titulo).'</h1>'
            .'<table class="id"><tr><td>Projeto</td><td><b>'.$this->e($p->titulo).'</b></td></tr>'
            .'<tr><td>Proponente</td><td>'.$this->e($p->proponente_nome).($p->proponente_cnpj ? ' · CNPJ '.$this->e($p->proponente_cnpj) : '').'</td></tr>'
            .'<tr><td>Período de execução</td><td>'.$periodo.'</td></tr>'
            .'<tr><td>Gerado em</td><td>'.Carbon::now()->format('d/m/Y H:i').'</td></tr></table>';
    }

    private function documento(string $titulo, string $corpo): string
    {
        return '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><title>'.$this->e($titulo).'</title><style>'
            .'body{font-family:DejaVu Sans,sans-serif;font-size:10.5pt;color:#1f2933}'
            .'h1{font-size:15pt;margin:0 0 8px}h2{font-size:11.5pt;margin:16px 0 6px}'
            .'table{width:100%;border-collapse:collapse;margin-top:4px}th,td{border:1px solid #cbd2d9;padding:4px 6px;vertical-align:top}'
            .'th{background:#f0f4f8;text-align:left}td.n,th.n{text-align:center;width:40px}td.v,th.v{text-align:right;white-space:nowrap}'
            .'table.id td,table.resumo td{border:none;padding:2px 6px}.mut{color:#616e7c;font-size:9pt}.pend{color:#b44d12}'
            .'</style></head><body>'.$corpo.'</body></html>';
    }

    private function pdf(string $html, string $nome): Response
    {
        $conteudo = Pdf::loadHTML($html)->setPaper('a4', 'portrait')->output();

        return response($conteudo, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$nome.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Moeda formatada na hora de gerar o PDF (pt-BR), nunca guardada como texto. */
    private function moeda(float $v): string
    {
        return 'R$ '.number_format($v, 2, ',', '.');
    }

    private function data(?Carbon $d): string
    {
        return $d?->format('d/m/Y') ?? '—';
    }

    private function e(?string $s): string
    {
        return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
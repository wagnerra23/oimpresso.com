<?php

namespace Modules\DiagnosticoFibro\Services;

/**
 * Ficha técnica para o comitê de IA da clínica (ADR 0458 D12 · Resolução CFM 2.454/2026 · US-DFIB-016):
 * finalidade, versão do núcleo, modo, limites e dados de entrada. Cada texto vem de uma fonte única —
 * uso pretendido e dados da config, limites do JSON do componente regulado (via config), versão da
 * constante do adaptador — e esta classe só monta o documento. HTML sem Blade (o módulo nasce sem Blade);
 * o controller converte em PDF.
 */
class DfibFichaTecnica
{
    public function __construct(private readonly DfibModos $modos) {}

    /** @return array{empresa: string, emitida_em: string, uso_pretendido: string, frase_apoio: string, versao: string, modo: string, limites: list<string>, itens: int, dados_entrada: list<string>} */
    public function dados(int $biz, string $empresa): array
    {
        return [
            'empresa' => $empresa,
            'emitida_em' => now()->format('d/m/Y H:i'),
            'uso_pretendido' => (string) config('diagnosticofibro.uso_pretendido'),
            'frase_apoio' => (string) config('diagnosticofibro.frase_apoio'),
            'versao' => DfibConfirmacao::VERSAO_NUCLEO,
            'modo' => $this->modos->modoEfetivo($biz),
            'limites' => array_values(array_map('strval', (array) config('diagnosticofibro.limites_criterio'))),
            'itens' => DfibConfirmacao::ITENS,
            'dados_entrada' => array_values(array_map('strval', (array) config('diagnosticofibro.dados_entrada'))),
        ];
    }

    /** @param  array{empresa: string, emitida_em: string, uso_pretendido: string, frase_apoio: string, versao: string, modo: string, limites: list<string>, itens: int, dados_entrada: list<string>}  $d */
    public function html(array $d): string
    {
        $lista = static fn (array $itens) => '<ul>'.implode('', array_map(static fn (string $i) => '<li>'.e($i).'</li>', $itens)).'</ul>';
        $modo = match ($d['modo']) {
            DfibModos::PESQUISA => 'pesquisa ('.e((string) config('diagnosticofibro.faixa_pesquisa')).')',
            DfibModos::PRODUCAO => 'produção',
            default => e($d['modo']),
        };

        return '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="utf-8"><title>Ficha técnica</title>'
            .'<style>body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#111}h1{font-size:16px}h2{font-size:13px;margin-top:14px}li{margin-bottom:3px}</style></head><body>'
            .'<h1>Ficha técnica — apoio à verificação dos critérios do ACR 2016</h1>'
            .'<p>Empresa: '.e($d['empresa']).' · emitida em '.e($d['emitida_em']).'. Documento para o comitê de IA e a avaliação de risco da instituição (Resolução CFM 2.454/2026).</p>'
            .'<h2>Finalidade (uso pretendido)</h2><p data-dfib-ficha="uso">'.e($d['uso_pretendido']).'</p>'
            .'<p>'.e($d['frase_apoio']).'</p>'
            .'<h2>Versão e modo</h2><p data-dfib-ficha="versao">Versão do núcleo de cálculo: '.e($d['versao']).'</p>'
            .'<p data-dfib-ficha="modo">Modo vigente nesta empresa: '.$modo.'</p>'
            .'<h2>Limites do critério</h2><div data-dfib-ficha="limites">'.$lista($d['limites']).'</div>'
            .'<h2>Dados de entrada ('.$d['itens'].' itens)</h2><div data-dfib-ficha="dados">'.$lista($d['dados_entrada']).'</div>'
            .'</body></html>';
    }
}

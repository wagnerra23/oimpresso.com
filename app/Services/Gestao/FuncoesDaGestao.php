<?php

declare(strict_types=1);

namespace App\Services\Gestao;

use App\Business;
use Illuminate\Support\Facades\DB;

/**
 * Funções da gestão que cada empresa liga. Todas nascem desligadas. Ficam em
 * `business.common_settings.gestao`; a tela é /gestao/funcoes.
 *
 * Tier 0 (ADR 0093): lê pelo `business_id` recebido, não pela sessão.
 */
final class FuncoesDaGestao
{
    /** chave => [rótulo, o que muda ao ligar] */
    public const FUNCOES = [
        'comissao' => ['Comissão do mês', 'Lista cada venda da comissão, fecha o mês e gera a conta a pagar.'],
        'comissao_por_regra' => ['Comissão por produto, categoria e faixa', 'As regras cadastradas passam a valer na comissão do mês. O relatório antigo não muda.'],
        'metas' => ['Metas', 'Metas da empresa, da loja, do setor e da pessoa, com quanto falta e o ritmo do mês.'],
        'pessoas' => ['Ficha das pessoas', 'Setores com responsável, documentos com vencimento, treinamentos, avaliações, entrada e saída.'],
        'folha' => ['Resumo para o contador', 'Horas, faltas, férias, comissão e verbas do mês por pessoa, numa planilha.'],
        'lucro_cliente' => ['Lucro por cliente', 'Receita menos custo do que foi vendido, horas de trabalho e custos diretos.'],
        'painel' => ['Painel do dono', 'O que espera você, o ritmo do mês e os avisos de número fora do normal.'],
        'dados' => ['Dados para planilha e BI', 'Cria acessos só de leitura, com validade, para a sua ferramenta buscar vendas, lucro por cliente e metas.'],
    ];

    /** @return array<string, bool> */
    public function todas(int $businessId): array
    {
        $s = json_decode((string) DB::table('business')->where('id', $businessId)->value('common_settings'), true);
        $g = is_array($s) && is_array($s['gestao'] ?? null) ? $s['gestao'] : [];

        return array_map(fn ($chave) => (bool) ($g[$chave] ?? false), array_combine(array_keys(self::FUNCOES), array_keys(self::FUNCOES)));
    }

    public function ligada(int $businessId, string $funcao): bool
    {
        return $this->todas($businessId)[$funcao] ?? false;
    }

    /** @param array<string, bool> $mudancas */
    public function mudar(int $businessId, array $mudancas): void
    {
        DB::transaction(function () use ($businessId, $mudancas) {
            $empresa = Business::whereKey($businessId)->lockForUpdate()->firstOrFail();
            $s = (array) $empresa->common_settings;
            $s['gestao'] = array_map('boolval', array_intersect_key($mudancas, self::FUNCOES)) + (array) ($s['gestao'] ?? []);
            $empresa->common_settings = $s;
            $empresa->save();
        });
    }
}

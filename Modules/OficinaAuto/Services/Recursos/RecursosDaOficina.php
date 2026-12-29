<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services\Recursos;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Chaves das funções novas da oficina, por empresa, em `business.common_settings`. Tudo nasce desligado:
 * a oficina que não ligar nada segue exatamente como antes. Ligar é decisão do dono (tela ou comando).
 */
final class RecursosDaOficina
{
    public const CHAVE = 'oficina_recursos';

    /** chave => o que muda para quem usa */
    public const RECURSOS = [
        'controle' => 'Cancelar, reabrir e excluir OS com a cobrança e o estoque certos; aviso de placa e km',
        'venda' => 'A venda da OS leva as peças, uma a uma, com a unidade certa',
        'orcamento' => 'Serviço pronto, aprovação de parte do orçamento, recusados, desconto e aprovação no balcão',
        'pecas' => 'Peça reservada, encomendada, do cliente, casco, terceiro, margem e lucro da OS',
        'casco_fornecedor' => 'Casco devolvido ao fornecedor: o que ele ainda deve, o que pagou e o que recusou (precisa da função de peças)',
        'entrega' => 'Quem deixa e retira, pagamento antes de entregar, qualidade, teste de rua, dano e carro parado',
        'garantia' => 'Prazo de garantia por item e retorno ligado à OS original',
        'equipe' => 'Mecânico por serviço, tempo, comissão, lotação, escala e agenda por box',
        'cobranca' => 'Seguradora com franquia e cobrança por etapa',
        'frota' => 'Contrato, limite de aprovação, plano de manutenção, custo por carro e fatura do mês',
        'unidades' => 'OS por unidade e comparação entre elas',
        'acompanhamento' => 'Link para o cliente acompanhar a OS',
        'automacao' => 'Mensagens prontas do dia, avisos do que fugiu do normal, horários livres e pedido de horário pelo link',
        'ia' => 'Assistente da OS: ditado, texto para o cliente, sugestão de serviço, foto e perguntas (gasta o limite de IA da empresa)',
    ];

    public const AJUSTES = [
        'desconto_max_pct' => 10.0,
        'consumo_pct' => 0.0,
        'consumo_teto' => 0.0,
        'comissao_pct' => 0.0,
        'taxa_cartao_pct' => 0.0,
        'custo_hora' => 0.0,
        'garantia_dias' => 90,
        'dias_parado' => 5,
        'tolerancia_tempo_pct' => 20,
        'exige_pagamento' => true,
        'exige_qualidade' => false,
        'pesquisa' => false,
        'boxes' => [],
        'margens' => [['ate' => 50.0, 'pct' => 100.0], ['ate' => 300.0, 'pct' => 60.0], ['ate' => null, 'pct' => 40.0]],
    ];

    /** @var array<int,array<string,mixed>> uma leitura por empresa por requisição (o provider registra como `scoped`) */
    private array $lido = [];

    public function ligado(int $businessId, string $recurso): bool
    {
        return in_array($recurso, $this->ligados($businessId), true);
    }

    /** @return list<string> */
    public function ligados(int $businessId): array
    {
        return array_values(array_intersect(array_keys(self::RECURSOS), (array) ($this->ler($businessId)['ligados'] ?? [])));
    }

    /** @param list<string> $recursos */
    public function definir(int $businessId, array $recursos): void
    {
        $estranhos = array_diff($recursos, array_keys(self::RECURSOS));
        if ($estranhos !== []) {
            throw new InvalidArgumentException('Função desconhecida: '.implode(', ', $estranhos));
        }
        $this->gravar($businessId, ['ligados' => array_values(array_unique($recursos))]);
    }

    public function ajuste(int $businessId, string $chave): mixed
    {
        return $this->ajustes($businessId)[$chave];
    }

    /** @return array<string,mixed> */
    public function ajustes(int $businessId): array
    {
        return array_intersect_key((array) ($this->ler($businessId)['ajustes'] ?? []), self::AJUSTES) + self::AJUSTES;
    }

    /** @param array<string,mixed> $valores */
    public function ajustar(int $businessId, array $valores): void
    {
        $this->gravar($businessId, ['ajustes' => array_intersect_key($valores, self::AJUSTES) + (array) ($this->ler($businessId)['ajustes'] ?? [])]);
    }

    private function gravar(int $businessId, array $novo): void
    {
        DB::transaction(function () use ($businessId, $novo) {
            $tudo = json_decode((string) DB::table('business')->where('id', $businessId)->lockForUpdate()->value('common_settings'), true);
            $tudo = is_array($tudo) ? $tudo : [];
            $tudo[self::CHAVE] = $novo + (array) ($tudo[self::CHAVE] ?? []);
            DB::table('business')->where('id', $businessId)->update(['common_settings' => json_encode($tudo)]);
        });
        unset($this->lido[$businessId]);
    }

    private function ler(int $businessId): array
    {
        return $this->lido[$businessId] ??= $this->buscar($businessId);
    }

    private function buscar(int $businessId): array
    {
        $tudo = json_decode((string) DB::table('business')->where('id', $businessId)->value('common_settings'), true);

        return is_array($tudo) ? (array) ($tudo[self::CHAVE] ?? []) : [];
    }
}

<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\Orcamento;
use Modules\ComunicacaoVisual\Entities\OrcamentoItem;
use Modules\ComunicacaoVisual\Entities\Visita;
use Modules\ComunicacaoVisual\Entities\VisitaMedida;

/**
 * As medidas da visita entram no orçamento sem digitar de novo (US-COMVIS-063).
 *
 *  sem orçamento      cria um rascunho com uma peça por medida, ao preço de hoje do material
 *  orçamento aberto   troca a medida das peças conferidas (o preço por m² combinado não muda), acrescenta as peças novas
 *                     e fecha o link que o cliente tinha: ele precisa aceitar de novo
 *  orçamento aceito   abre outra versão (VersoesDoOrcamento::mudar): a OS só muda quando o cliente aceitar
 *
 * A taxa de visita já paga vira desconto uma vez só, e nunca passa do total: se a medida muda depois, o abatimento é refeito
 * sobre o total novo. Quem tirou a taxa do desconto à mão não a vê voltar.
 * REGRA MESTRE de valor: todo número sai do OrcamentoCalculator; aqui só entram medidas. Tier 0 (ADR 0093).
 */
final class VisitaViraOrcamento
{
    public function __construct(
        private readonly OrcamentoCalculator $calculadora,
        private readonly OrcamentoGravador $gravador,
        private readonly VersoesDoOrcamento $versoes,
        private readonly AceiteDoOrcamento $aceite,
    ) {}

    /** O que muda no valor, sem gravar. @return array{antes: string|null, depois: string, taxa_abatida: string, situacao: 'novo'|'aberto'|'aceito', pecas: list<array<string, mixed>>} */
    public function previa(int $businessId, Visita $v): array
    {
        [$orc, $payload, $taxa] = $this->preparar($businessId, $v);
        $calc = $this->calcular($businessId, $payload);

        return ['antes' => $orc === null ? null : (string) $orc->total, 'depois' => number_format((float) $calc['total'], 2, '.', ''), 'taxa_abatida' => number_format($taxa, 2, '.', ''),
            'situacao' => $orc === null ? 'novo' : ($orc->status === 'aprovado' ? 'aceito' : 'aberto'),
            'pecas' => array_map(fn ($i) => ['descricao' => $i['descricao'], 'largura_m' => $i['largura_m'], 'altura_m' => $i['altura_m'], 'quantidade' => $i['quantidade'], 'subtotal' => $i['subtotal']], $calc['itens'])];
    }

    /** @throws \DomainException visita não concluída, peça sem preço, orçamento que não pode mudar */
    public function aplicar(int $businessId, int $visitaId): Orcamento
    {
        return DB::transaction(function () use ($businessId, $visitaId) {
            $v = Visita::query()->where('comvis_visitas.business_id', $businessId)->whereKey($visitaId)->lockForUpdate()->firstOrFail();
            if ($v->status !== 'feita') {
                throw new \DomainException('Conclua a visita antes de levar as medidas para o orçamento.');
            }
            [$orc, $payload, $taxa] = $this->preparar($businessId, $v);
            $calc = $this->calcular($businessId, $payload);

            if ($orc === null) {
                $orc = $this->gravador->gravar($businessId, $calc);
            } elseif ($orc->status === 'aprovado') {
                $osId = (int) DB::table('comvis_os')->where('business_id', $businessId)->where('orcamento_id', $orc->id)->whereNull('deleted_at')->value('id');
                $nova = $osId > 0 ? $this->versoes->mudar($businessId, $osId) : throw new \DomainException("O orçamento {$orc->numero} já foi aceito e não tem OS para mudar.");
                $orc = $this->gravador->regravar($businessId, $nova, $calc);
                $this->aceite->fecharLinksAbertos($businessId, (int) $orc->id);
            } elseif (in_array($orc->status, AceiteDoOrcamento::ABERTOS, true)) {
                $orc = $this->gravador->regravar($businessId, $orc, $calc);
                $this->aceite->fecharLinksAbertos($businessId, (int) $orc->id);
            } else {
                throw new \DomainException("O orçamento {$orc->numero} está {$orc->status} e não recebe medida nova.");
            }
            $this->religarPecas($businessId, $v, $orc);
            $v->fill(['orcamento_id' => $orc->id] + ($v->taxa_paga_em === null ? [] : ['taxa_abatida_em' => $v->taxa_abatida_em ?? now(), 'taxa_abatida' => $taxa]))->save();

            return $orc;
        });
    }

    /** @return array{0: Orcamento|null, 1: array<string, mixed>, 2: float} orçamento atual, entrada da calculadora e taxa que fica abatida */
    private function preparar(int $businessId, Visita $v): array
    {
        /** @var Collection<int, VisitaMedida> $medidas */
        $medidas = VisitaMedida::query()->where('comvis_visita_medidas.business_id', $businessId)->where('visita_id', $v->id)->whereNull('substituida_por')->orderBy('id')->get();
        if ($medidas->isEmpty()) {
            throw new \DomainException('A visita não tem medida.');
        }
        $orc = $v->orcamento_id === null ? null : Orcamento::query()->where('comvis_orcamentos.business_id', $businessId)->whereKey($v->orcamento_id)->lockForUpdate()->firstOrFail();
        $porPeca = $medidas->whereNotNull('orcamento_item_id')->keyBy('orcamento_item_id');
        $itens = [];
        if ($orc !== null) {
            foreach (OrcamentoItem::query()->where('comvis_orcamento_itens.business_id', $businessId)->where('orcamento_id', $orc->id)->orderBy('ordem')->orderBy('id')->get() as $i) {
                $m = $porPeca->get($i->id);
                $itens[] = ['material_id' => $i->material_id, 'descricao' => (string) $i->descricao, 'preco_unitario_m2' => (float) $i->preco_unitario_m2, 'observacoes' => $i->observacoes,
                    'largura_m' => (float) ($m->largura_m ?? $i->largura_m), 'altura_m' => (float) ($m->altura_m ?? $i->altura_m), 'quantidade' => (int) ($m->quantidade ?? $i->quantidade),
                    'posto_id' => $i->posto_id, 'horas_maquina' => $i->horas_maquina_previstas, 'acabamentos' => VersoesDoOrcamento::acabamentosNaMedida($i, (float) ($m->largura_m ?? $i->largura_m), (float) ($m->altura_m ?? $i->altura_m), (int) ($m->quantidade ?? $i->quantidade)),
                    'regras' => VersoesDoOrcamento::regrasEscolhidas($i), 'regra_peca_id' => $i->regra_peca_id, 'material_do_cliente' => (bool) $i->material_do_cliente,
                    'medida_estimada' => $i->medida_estimada && $m === null];
            }
        }
        foreach ($medidas->whereNull('orcamento_item_id') as $m) {
            $preco = $m->material_id === null ? null : DB::table('comvis_materiais')->where('business_id', $businessId)->where('id', $m->material_id)->whereNull('deleted_at')->value('preco_venda_m2');
            if ((float) $preco <= 0) {
                throw new \DomainException("Escolha o material de \"{$m->descricao}\", com preço no cadastro, para levar ao orçamento.");
            }
            $itens[] = ['material_id' => $m->material_id, 'descricao' => $m->descricao, 'largura_m' => (float) $m->largura_m, 'altura_m' => (float) $m->altura_m,
                'quantidade' => $m->quantidade, 'preco_unitario_m2' => (float) $preco, 'observacoes' => $m->observacoes, 'acabamentos' => []];
        }
        $dia = fn ($d) => $d === null ? null : \Illuminate\Support\Carbon::parse($d)->toDateString();
        $payload = ['itens' => $itens, 'contato_id' => $orc->contato_id ?? $v->contato_id, 'vendedor_id' => $orc?->vendedor_id, 'data_emissao' => $dia($orc?->data_emissao) ?? now()->toDateString(),
            'data_validade' => $dia($orc?->data_validade), 'data_prazo' => $dia($orc?->data_prazo), 'observacoes' => $orc?->observacoes, 'desconto' => (float) ($orc->desconto ?? 0), 'extras' => (float) ($orc->extras ?? 0),
            'custo_instalacao' => (float) ($orc->custo_instalacao ?? 0), 'custo_entrega' => (float) ($orc->custo_entrega ?? 0),
            'regra_urgencia_id' => $orc?->regra_urgencia_id, 'instalacao' => $orc?->instalacao_json['entrada'] ?? null, 'por_conta_cliente' => $orc?->por_conta_cliente];
        // O desconto gravado pode já trazer a taxa: ela sai da conta, o total é refeito e só então ela volta, até onde cabe.
        $abatida = $v->taxa_abatida_em === null ? 0.0 : (float) ($v->taxa_abatida ?? 0);
        $tiradaAMao = $abatida > 0 && $payload['desconto'] < $abatida;
        if (! $tiradaAMao) {
            $payload['desconto'] = round($payload['desconto'] - $abatida, 2);
        }
        // Desconto maior que as medidas novas é recusado pela calculadora, com o motivo.
        $total = (float) $this->calcular($businessId, $payload)['total'];
        $taxa = $v->taxa_paga_em === null || $tiradaAMao ? 0.0 : min((float) $v->taxa, $total);
        $payload['desconto'] = round($payload['desconto'] + $taxa, 2);

        return [$orc, $payload, $taxa];
    }

    /** @param array<string, mixed> $payload @return array<string, mixed> */
    private function calcular(int $businessId, array $payload): array
    {
        try {
            return $this->calculadora->calcular($payload, $businessId);
        } catch (\InvalidArgumentException $e) {
            throw new \DomainException('Não deu para calcular: '.$e->getMessage());
        }
    }

    /** Regravar troca os ids das peças: as medidas passam a apontar para as novas, na mesma ordem. */
    private function religarPecas(int $businessId, Visita $v, Orcamento $orc): void
    {
        $medidas = VisitaMedida::query()->where('comvis_visita_medidas.business_id', $businessId)->where('visita_id', $v->id)->whereNull('substituida_por')->orderBy('id')->get();
        $ids = OrcamentoItem::query()->where('comvis_orcamento_itens.business_id', $businessId)->where('orcamento_id', $orc->id)->orderBy('ordem')->orderBy('id')->get(['id', 'descricao', 'largura_m', 'altura_m', 'quantidade'])->all();
        foreach ($medidas as $m) {
            foreach ($ids as $k => $i) {
                if ((float) $i->largura_m === (float) $m->largura_m && (float) $i->altura_m === (float) $m->altura_m && (int) $i->quantidade === (int) $m->quantidade) {
                    $m->forceFill(['orcamento_item_id' => $i->id])->save();
                    unset($ids[$k]);
                    break;
                }
            }
        }
    }
}

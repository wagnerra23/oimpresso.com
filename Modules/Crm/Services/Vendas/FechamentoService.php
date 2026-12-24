<?php

declare(strict_types=1);

namespace Modules\Crm\Services\Vendas;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Crm\Entities\Deal;

/**
 * Do ganho ao contrato, à implantação e à mensalidade (US-CRM-107).
 *
 * Contrato = retrato do que o cliente aceitou, com valor, início e quem aceitou. A mensalidade nasce só
 * quando alguém pede, com a data da primeira cobrança escolhida: fechar a venda não cobra ninguém.
 * O PDF assinado (gov.br ou certificado) é conferido e guardado em AssinaturaDoContrato.
 */
final class FechamentoService
{
    public function __construct(private readonly RecursosDeVendas $recursos, private readonly ImplantacaoService $implantacao) {}

    /** Ganho só com cliente e com proposta aceita ou valor confirmado. */
    public function conferir(int $businessId, Deal $deal): void
    {
        if (empty($deal->contact_id)) {
            throw new \DomainException('Escolha o cliente antes de marcar como ganho.');
        }
        if ($this->aceita($businessId, (int) $deal->id) === null && ! ($deal->getAttribute('valor_confirmado') && (float) $deal->valor_estimado > 0)) {
            throw new \DomainException('Para ganhar, a proposta precisa estar aceita ou o valor confirmado.');
        }
    }

    public function fechar(int $businessId, Deal $deal, string $prometido, int $userId): int
    {
        $existe = DB::table('crm_fechamentos')->where('business_id', $businessId)->where('deal_id', $deal->id)->value('id');
        if ($existe !== null) {
            return (int) $existe;
        }
        $o = $this->aceita($businessId, (int) $deal->id);
        $itens = [];
        $mensal = 0.0;
        $unico = round((float) $deal->valor_estimado, 2);
        if ($o !== null) {
            $r = (array) json_decode((string) $o->retrato, true);
            $op = collect($r['proposta']['opcoes'] ?? [])->firstWhere('opcao', $r['opcao'] ?? 1);
            $itens = $op['itens'] ?? [];
            $mensal = round((float) ($op['mensal'] ?? 0), 2);
            $unico = round((float) ($op['unico'] ?? 0), 2);
        }
        // Aditivo: negócio do funil de quem já é cliente, ligado ao contrato que ele já tem.
        $doCliente = DB::table('crm_funis')->where('business_id', $businessId)->where('id', $deal->getAttribute('funil_id'))->value('uso') === 'cliente';
        $base = $doCliente ? DB::table('crm_fechamentos')->where('business_id', $businessId)->where('contact_id', $deal->contact_id)->whereNull('aditivo_de_id')->orderByDesc('id')->value('id') : null;
        $id = (int) DB::table('crm_fechamentos')->insertGetId([
            'business_id' => $businessId, 'deal_id' => $deal->id, 'contact_id' => $deal->contact_id, 'oferta_id' => $o->id ?? null, 'aditivo_de_id' => $base, 'itens' => json_encode($itens, JSON_UNESCAPED_UNICODE),
            'valor_mensal' => $mensal, 'valor_unico' => $unico, 'horas_vendidas' => (int) array_sum(array_map(fn ($i) => (int) round(((float) ($i['horas'] ?? 0)) * (float) $i['quantidade']), $itens)),
            'aceito_por' => $o->decidida_por ?? null, 'aceito_em' => $o->decidida_em ?? null, 'prometido' => trim($prometido) !== '' ? mb_substr(trim($prometido), 0, 5000) : null,
            'created_by' => $userId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        HistoriaDoNegocio::anotar($businessId, (int) $deal->id, 'contrato', $base !== null ? 'Aditivo do contrato criado' : 'Contrato criado', ['contrato_id' => $id], $userId);
        if ($base === null && $this->recursos->ligado($businessId, 'implantacao')) {
            $q = (array) $deal->getAttribute('qualificacao');
            $this->implantacao->criar($businessId, ['contact_id' => (int) $deal->contact_id, 'deal_id' => (int) $deal->id, 'fechamento_id' => $id, 'titulo' => (string) $deal->titulo, 'ramo' => (string) ($q['ramo'] ?? 'geral'),
                'inicio' => today()->toDateString(), 'responsavel_id' => (int) $deal->owner_user_id, 'prometido' => $prometido], $userId);
        }

        return $id;
    }

    /** Reabrir o ganho desfaz o contrato, menos quando já há mensalidade ou implantação andando. */
    public function desfazer(int $businessId, int $dealId): void
    {
        $f = DB::table('crm_fechamentos')->where('business_id', $businessId)->where('deal_id', $dealId)->lockForUpdate()->first();
        if ($f === null) {
            return;
        }
        if ($f->assinatura_id !== null) {
            throw new \DomainException('Este contrato já tem mensalidade. Cancele a mensalidade antes de reabrir.');
        }
        if ($f->assinado_em !== null) {
            throw new \DomainException('Este contrato já está assinado. Faça um aditivo ou cancele o contrato com o cliente antes de reabrir.');
        }
        $feitas = DB::table('crm_implantacoes as i')->join('crm_implantacao_tarefas as t', 't.implantacao_id', '=', 'i.id')->where('i.business_id', $businessId)->where('i.fechamento_id', $f->id)->whereNotNull('t.feita_em')->count();
        if ($feitas > 0) {
            throw new \DomainException('A implantação já começou. Cancele a implantação antes de reabrir.');
        }
        DB::table('crm_implantacoes')->where('business_id', $businessId)->where('fechamento_id', $f->id)->delete();
        DB::table('crm_fechamentos')->where('id', $f->id)->delete();
    }

    /**
     * Mensalidade com o valor aceito. A primeira cobrança é a data escolhida; antes dela nada é gerado.
     *
     * @return array{assinatura_id: int, primeira_cobranca: string, valor: float}
     */
    public function mensalidade(int $businessId, int $id, Carbon $primeira, int $userId): array
    {
        if (! class_exists(\Modules\RecurringBilling\Models\Subscription::class)) {
            throw new \DomainException('O módulo de cobrança recorrente não está instalado.');
        }

        return DB::transaction(function () use ($businessId, $id, $primeira, $userId) {
            $f = DB::table('crm_fechamentos')->where('business_id', $businessId)->where('id', $id)->lockForUpdate()->first();
            abort_if($f === null, 404);
            if ($f->assinatura_id !== null) {
                throw new \DomainException('Este contrato já tem mensalidade.');
            }
            if ($f->aditivo_de_id !== null) {
                throw new \DomainException('Aditivo soma na mensalidade do contrato principal. Use “Atualizar a mensalidade”.');
            }
            if ((float) $f->valor_mensal <= 0) {
                throw new \DomainException('Este contrato não tem mensalidade.');
            }
            if ($primeira->copy()->startOfDay()->lt(today())) {
                throw new \DomainException('A primeira cobrança não pode ser no passado.');
            }
            // Sem plano de propósito (UC-RBSUB-05): com plano, a fatura sai pelo valor do plano e não pelo que o cliente aceitou.
            $a = \Modules\RecurringBilling\Models\Subscription::create([
                'business_id' => $businessId, 'plan_id' => null, 'contact_id' => (int) $f->contact_id, 'status' => 'active', 'start_date' => $primeira->toDateString(),
                'next_due_date' => $primeira->toDateString(), 'billing_anchor_date' => $primeira->toDateString(), 'payment_method' => 'boleto',
                'metadata' => ['valor' => number_format((float) $f->valor_mensal, 2, '.', ''), 'ciclo' => 'mensal', 'contrato_crm_id' => $id],
            ]);
            DB::table('crm_fechamentos')->where('id', $id)->update(['assinatura_id' => $a->id, 'inicio' => $primeira->toDateString(), 'updated_at' => now()]);
            HistoriaDoNegocio::anotar($businessId, (int) $f->deal_id, 'contrato', 'Mensalidade criada, primeira cobrança em '.$primeira->format('d/m/Y'), ['assinatura_id' => (int) $a->id], $userId);

            return ['assinatura_id' => (int) $a->id, 'primeira_cobranca' => $primeira->toDateString(), 'valor' => round((float) $f->valor_mensal, 2)];
        });
    }

    /**
     * Contrato com os aditivos somados e quanto a mensalidade cobra hoje.
     *
     * @return array<string, mixed>|null
     */
    public function contrato(int $businessId, int $dealId): ?array
    {
        $f = DB::table('crm_fechamentos')->where('business_id', $businessId)->where('deal_id', $dealId)->first();
        if ($f === null) {
            return null;
        }
        $principal = $f->aditivo_de_id !== null ? DB::table('crm_fechamentos')->where('business_id', $businessId)->where('id', $f->aditivo_de_id)->first() : $f;
        $aditivos = DB::table('crm_fechamentos')->where('business_id', $businessId)->where('aditivo_de_id', $principal->id)->orderBy('id')->get();
        $total = round((float) $principal->valor_mensal + (float) $aditivos->sum('valor_mensal'), 2);
        $a = $principal->assinatura_id !== null ? \Modules\RecurringBilling\Models\Subscription::query()->withoutGlobalScopes()->where('business_id', $businessId)->find($principal->assinatura_id) : null;
        $cobra = $a === null ? null : \Modules\RecurringBilling\Services\InvoiceGeneratorService::efetivo($a)[0];

        return ['id' => (int) $f->id, 'principal_id' => (int) $principal->id, 'aditivo' => $f->aditivo_de_id !== null, 'itens' => json_decode($f->itens, true) ?: [], 'valor_mensal' => (float) $f->valor_mensal, 'valor_unico' => (float) $f->valor_unico,
            'mensal_com_aditivos' => $total, 'aditivos' => $aditivos->map(fn ($x) => ['id' => (int) $x->id, 'mensal' => (float) $x->valor_mensal, 'em' => Carbon::parse($x->created_at)->format('d/m/Y')])->all(),
            'aceito_por' => $f->aceito_por, 'aceito_em' => $f->aceito_em ? Carbon::parse($f->aceito_em)->format('d/m/Y H:i') : null, 'inicio' => $principal->inicio ? Carbon::parse($principal->inicio)->format('d/m/Y') : null, 'prometido' => $f->prometido,
            'assinatura_id' => $principal->assinatura_id !== null ? (int) $principal->assinatura_id : null, 'cobra_hoje' => $cobra, 'assinado' => $f->assinado_em !== null ? ['em' => Carbon::parse($f->assinado_em)->format('d/m/Y H:i'), 'por' => json_decode((string) $f->assinantes, true) ?: []] : null, 'mensalidade_diferente' => $cobra !== null && abs($cobra - $total) >= 0.01];
    }

    /** O aditivo entra na mensalidade: o valor novo vale da próxima cobrança em diante; fatura já gerada não muda. */
    public function atualizarMensalidade(int $businessId, int $dealId, float $valorVisto, int $userId): float
    {
        return DB::transaction(function () use ($businessId, $dealId, $valorVisto, $userId) {
            $c = $this->contrato($businessId, $dealId);
            abort_if($c === null, 404);
            if ($c['assinatura_id'] === null) {
                throw new \DomainException('O contrato ainda não tem mensalidade.');
            }
            if (abs($c['mensal_com_aditivos'] - $valorVisto) >= 0.01) {
                throw new \DomainException('O valor mudou. Atualize a tela e confira.');
            }
            $a = \Modules\RecurringBilling\Models\Subscription::query()->withoutGlobalScopes()->where('business_id', $businessId)->lockForUpdate()->findOrFail($c['assinatura_id']);
            $a->metadata = array_merge((array) $a->metadata, ['valor' => number_format($c['mensal_com_aditivos'], 2, '.', '')]);
            $a->save();
            HistoriaDoNegocio::anotar($businessId, $dealId, 'contrato', 'Mensalidade atualizada com o aditivo', ['de' => $c['cobra_hoje'], 'para' => $c['mensal_com_aditivos']], $userId);

            return $c['mensal_com_aditivos'];
        });
    }

    private function aceita(int $businessId, int $dealId): ?object
    {
        return DB::table('crm_ofertas')->where('business_id', $businessId)->where('deal_id', $dealId)->where('situacao', 'aceita')->orderByDesc('id')->first();
    }
}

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
        $p = $this->previa($businessId, (int) $deal->id, $deal->contact_id !== null ? (int) $deal->contact_id : null, (float) $deal->valor_estimado, (bool) $deal->getAttribute('valor_confirmado'));
        if ($p['falta'] !== null) {
            throw new \DomainException($p['falta']);
        }
    }

    /**
     * O contrato que nasce se o negócio for ganho agora, ou o que falta para ganhar.
     *
     * Proposta em aberto impede o ganho pelo valor confirmado: o valor é um número só, e a mensalidade da
     * proposta sumiria do contrato sem ninguém ver.
     *
     * @return array{falta: string|null, mensal: float, unico: float, pela_proposta: bool}
     */
    public function previa(int $businessId, int $dealId, ?int $contactId, float $valor, bool $confirmado): array
    {
        $o = PropostasAceitas::do($businessId, $dealId);
        $aberta = $o === null && $this->recursos->ligado($businessId, 'proposta_com_itens')
            ? DB::table('crm_ofertas')->where('business_id', $businessId)->where('deal_id', $dealId)->whereIn('situacao', ['rascunho', 'aprovacao', 'liberada', 'enviada'])->orderByDesc('id')->value('numero') : null;
        $falta = match (true) {
            empty($contactId) => 'Escolha o cliente antes de marcar como ganho.',
            $o !== null => null,
            $aberta !== null => "O cliente ainda não aceitou a proposta {$aberta}. Registre o aceite nela, ou cancele a proposta e confirme o valor em Dados.",
            ! $confirmado || $valor <= 0 => 'Para ganhar, registre o aceite de uma proposta ou confirme o valor em Dados, no botão Editar.',
            default => null,
        };

        return ['falta' => $falta, 'mensal' => (float) ($o['mensal'] ?? 0), 'unico' => (float) ($o['unico'] ?? round($valor, 2)), 'pela_proposta' => $o !== null];
    }

    public function fechar(int $businessId, Deal $deal, string $prometido, int $userId): int
    {
        $existe = DB::table('crm_fechamentos')->where('business_id', $businessId)->where('deal_id', $deal->id)->value('id');
        if ($existe !== null) {
            return (int) $existe;
        }
        $o = PropostasAceitas::do($businessId, (int) $deal->id);
        $itens = $o['itens'] ?? [];
        $mensal = $o['mensal'] ?? 0.0;
        $unico = $o['unico'] ?? round((float) $deal->valor_estimado, 2);
        // Aditivo: negócio do funil de quem já é cliente, ligado ao contrato que ele já tem.
        $doCliente = DB::table('crm_funis')->where('business_id', $businessId)->where('id', $deal->getAttribute('funil_id'))->value('uso') === 'cliente';
        $base = $doCliente ? DB::table('crm_fechamentos')->where('business_id', $businessId)->where('contact_id', $deal->contact_id)->whereNull('aditivo_de_id')->orderByDesc('id')->value('id') : null;
        $id = (int) DB::table('crm_fechamentos')->insertGetId([
            'business_id' => $businessId, 'deal_id' => $deal->id, 'contact_id' => $deal->contact_id, 'oferta_id' => $o['ultima_id'] ?? null, 'aditivo_de_id' => $base, 'itens' => json_encode($itens, JSON_UNESCAPED_UNICODE),
            'valor_mensal' => $mensal, 'valor_unico' => $unico, 'horas_vendidas' => (int) array_sum(array_map(fn ($i) => (int) round(((float) ($i['horas'] ?? 0)) * (float) $i['quantidade']), $itens)),
            'aceito_por' => ($o['por'] ?? '') ?: null, 'aceito_em' => $o['em'] ?? null, 'prometido' => trim($prometido) !== '' ? mb_substr(trim($prometido), 0, 5000) : null,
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

    /** Reabrir o ganho desfaz o contrato. Mensalidade e implantação que já começaram precisam ser canceladas antes; as canceladas ficam guardadas. */
    public function desfazer(int $businessId, int $dealId, int $userId): void
    {
        $f = DB::table('crm_fechamentos')->where('business_id', $businessId)->where('deal_id', $dealId)->lockForUpdate()->first();
        if ($f === null) {
            return;
        }
        if ($f->assinatura_id !== null && ! $this->cancelada($businessId, (int) $f->assinatura_id)) {
            throw new \DomainException('Este contrato já tem mensalidade. Cancele a mensalidade antes de reabrir.');
        }
        if ($f->assinado_em !== null) {
            throw new \DomainException('Este contrato já está assinado e não se desfaz. O que mudar entra como acréscimo.');
        }
        if (DB::table('crm_fechamentos')->where('business_id', $businessId)->where('aditivo_de_id', $f->id)->exists()) {
            throw new \DomainException('Este contrato tem acréscimo. Reabra o negócio do acréscimo antes.');
        }
        $i = DB::table('crm_implantacoes')->where('business_id', $businessId)->where('fechamento_id', $f->id)->first(['id', 'situacao']);
        if ($i !== null && $i->situacao === 'concluida') {
            throw new \DomainException('A implantação já foi concluída. O que mudar entra como acréscimo.');
        }
        if ($i !== null && $i->situacao !== 'cancelada') {
            if (DB::table('crm_implantacao_tarefas')->where('implantacao_id', $i->id)->whereNotNull('feita_em')->exists()) {
                throw new \DomainException('A implantação já começou. Cancele a implantação antes de reabrir.');
            }
            DB::table('crm_implantacoes')->where('id', $i->id)->delete();
        } elseif ($i !== null) { // a cancelada fica como registro do que foi feito, solta deste contrato
            DB::table('crm_implantacoes')->where('id', $i->id)->update(['fechamento_id' => null, 'updated_at' => now()]);
        }
        HistoriaDoNegocio::anotar($businessId, $dealId, 'contrato', 'Contrato desfeito', ['contrato_id' => (int) $f->id, 'mensal' => (float) $f->valor_mensal, 'unico' => (float) $f->valor_unico, 'assinatura_id' => $f->assinatura_id], $userId);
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
            if ($f->assinatura_id !== null && ! $this->cancelada($businessId, (int) $f->assinatura_id)) {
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
        // SUPERADMIN: empresa explícita na consulta; também roda na agenda ou pelo link do cliente, sem sessão.
        $a = $principal->assinatura_id !== null ? \Modules\RecurringBilling\Models\Subscription::query()->withoutGlobalScopes()->where('business_id', $businessId)->find($principal->assinatura_id) : null;
        $cancelada = $a !== null && $a->status === 'canceled';
        $cobra = $a === null || $cancelada ? null : \Modules\RecurringBilling\Services\InvoiceGeneratorService::efetivo($a)[0];

        return ['id' => (int) $f->id, 'principal_id' => (int) $principal->id, 'aditivo' => $f->aditivo_de_id !== null, 'itens' => json_decode($f->itens, true) ?: [], 'valor_mensal' => (float) $f->valor_mensal, 'valor_unico' => (float) $f->valor_unico,
            'mensal_com_aditivos' => $total, 'aditivos' => $aditivos->map(fn ($x) => ['id' => (int) $x->id, 'mensal' => (float) $x->valor_mensal, 'em' => Carbon::parse($x->created_at)->format('d/m/Y')])->all(),
            'aceito_por' => $f->aceito_por, 'aceito_em' => $f->aceito_em ? Carbon::parse($f->aceito_em)->format('d/m/Y H:i') : null, 'inicio' => $principal->inicio ? Carbon::parse($principal->inicio)->format('d/m/Y') : null, 'prometido' => $f->prometido,
            'assinatura_id' => $principal->assinatura_id !== null ? (int) $principal->assinatura_id : null, 'cobra_hoje' => $cobra, 'mensalidade_cancelada_em' => $cancelada ? ($a->canceled_at !== null ? Carbon::parse($a->canceled_at)->format('d/m/Y') : 'data não gravada') : null, 'assinado' => $f->assinado_em !== null ? ['em' => Carbon::parse($f->assinado_em)->format('d/m/Y H:i'), 'por' => json_decode((string) $f->assinantes, true) ?: []] : null, 'mensalidade_diferente' => $cobra !== null && abs($cobra - $total) >= 0.01];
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
            if ($c['mensalidade_cancelada_em'] !== null) {
                throw new \DomainException('A mensalidade foi cancelada. Crie outra para voltar a cobrar.');
            }
            if (abs($c['mensal_com_aditivos'] - $valorVisto) >= 0.01) {
                throw new \DomainException('O valor mudou. Atualize a tela e confira.');
            }
            // SUPERADMIN: empresa explícita na consulta; também roda na agenda ou pelo link do cliente, sem sessão.
            $a = \Modules\RecurringBilling\Models\Subscription::query()->withoutGlobalScopes()->where('business_id', $businessId)->lockForUpdate()->findOrFail($c['assinatura_id']);
            $a->metadata = array_merge((array) $a->metadata, ['valor' => number_format($c['mensal_com_aditivos'], 2, '.', '')]);
            $a->save();
            HistoriaDoNegocio::anotar($businessId, $dealId, 'contrato', 'Mensalidade atualizada com o aditivo', ['de' => $c['cobra_hoje'], 'para' => $c['mensal_com_aditivos']], $userId);

            return $c['mensal_com_aditivos'];
        });
    }

    private function cancelada(int $businessId, int $assinaturaId): bool
    {
        return ! DB::table('rb_subscriptions')->where('business_id', $businessId)->where('id', $assinaturaId)->whereNull('deleted_at')->where('status', '!=', 'canceled')->exists();
    }
}

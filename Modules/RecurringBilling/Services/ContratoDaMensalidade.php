<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Services;

use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\RecurringBilling\Models\Cupom;
use Modules\RecurringBilling\Models\Lancamento;
use Modules\RecurringBilling\Models\Plan;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Models\SubscriptionEvent;
use Modules\RecurringBilling\Support\CicloDaAssinatura;

/**
 * US-RB-072 — o que se faz com um contrato vivo: lançar item, desconto ou crédito, trocar no meio do ciclo, mudar o
 * dia, marcar o fim e reabrir. Nada aqui muda fatura que já saiu: tudo vale da próxima em diante.
 *
 * Cada ação exige a função ligada na empresa (`FuncoesDaMensalidade`) e recusa com `DomainException`, em português,
 * para a tela mostrar. Tier 0: o contrato é buscado pela empresa recebida, com trava.
 */
final class ContratoDaMensalidade
{
    public const TIPOS = ['item', 'unico', 'desconto', 'credito'];

    public function __construct(private readonly FuncoesDaMensalidade $funcoes, private readonly ValorDaFatura $valores) {}

    /**
     * @param  array{tipo: string, descricao: string, valor_centavos?: int|null, percentual?: float|null, vezes?: int|null, a_partir_de?: string|null, origem?: string|null}  $dados
     */
    public function lancar(int $businessId, int $subId, array $dados, ?int $usuario = null): Lancamento
    {
        $this->exigir($businessId, 'itens');
        if (! in_array($dados['tipo'], self::TIPOS, true)) {
            throw new DomainException('Tipo de lançamento desconhecido.');
        }
        $centavos = (int) ($dados['valor_centavos'] ?? 0);
        $percentual = $dados['percentual'] ?? null;
        if ($percentual !== null && ($dados['tipo'] !== 'desconto' || $percentual <= 0 || $percentual > 100)) {
            throw new DomainException('O percentual é só do desconto, entre 0,01 e 100.');
        }
        if ($percentual === null && $centavos <= 0) {
            throw new DomainException('Informe um valor maior que zero.');
        }

        return DB::transaction(function () use ($businessId, $subId, $dados, $centavos, $percentual, $usuario): Lancamento {
            $sub = $this->travar($businessId, $subId);
            $origem = $dados['origem'] ?? null;
            if ($origem !== null && ($ja = Lancamento::query()->where('business_id', $businessId)->where('origem', $origem)->first()) !== null) {
                return $ja;
            }
            $espera = $dados['tipo'] === 'desconto' && $this->passaDoLimite($businessId, $sub, $centavos, $percentual);
            $l = Lancamento::create([
                'business_id' => $businessId, 'subscription_id' => $sub->id, 'tipo' => $dados['tipo'], 'descricao' => trim($dados['descricao']),
                'valor_centavos' => $centavos, 'percentual' => $percentual, 'vezes' => $dados['tipo'] === 'unico' ? 1 : ($dados['vezes'] ?? null),
                'a_partir_de' => $dados['a_partir_de'] ?? null, 'origem' => $origem, 'created_by' => $usuario, 'aguarda_aprovacao' => $espera,
            ]);
            $this->registrar($sub, sprintf('Lançado: %s, %s%s.%s', $l->descricao, self::ROTULO[$l->tipo],
                $percentual !== null ? ' de '.self::numero((float) $percentual).'%' : ' de '.self::reais($centavos),
                $espera ? ' Espera a aprovação de outra pessoa.' : ''), SubscriptionEvent::KIND_PLAN, $usuario);

            return $l;
        });
    }

    private const ROTULO = ['item' => 'todo mês', 'unico' => 'uma vez', 'desconto' => 'desconto', 'credito' => 'crédito'];

    public function aprovar(int $businessId, int $lancamentoId, int $usuario): Lancamento
    {
        return DB::transaction(function () use ($businessId, $lancamentoId, $usuario): Lancamento {
            $l = $this->lancamento($businessId, $lancamentoId);
            if (! $l->aguarda_aprovacao) {
                throw new DomainException('Este desconto não espera aprovação.');
            }
            if ((int) $l->created_by === $usuario) {
                throw new DomainException('Quem deu o desconto não aprova: outra pessoa precisa aprovar.');
            }
            $l->update(['aguarda_aprovacao' => false, 'aprovado_por' => $usuario]);
            $this->registrar($this->travar($businessId, (int) $l->subscription_id), "Aprovado: {$l->descricao}.", SubscriptionEvent::KIND_PLAN, $usuario);

            return $l;
        });
    }

    /** Para de valer da próxima fatura em diante; o que já foi cobrado fica. */
    public function encerrarLancamento(int $businessId, int $lancamentoId, ?int $usuario = null): void
    {
        DB::transaction(function () use ($businessId, $lancamentoId, $usuario): void {
            $l = $this->lancamento($businessId, $lancamentoId);
            if ($l->encerrado_em !== null) {
                return;
            }
            $l->update(['encerrado_em' => now()]);
            $this->registrar($this->travar($businessId, (int) $l->subscription_id), "Encerrado: {$l->descricao}.", SubscriptionEvent::KIND_PLAN, $usuario);
        });
    }

    public function aplicarCupom(int $businessId, int $subId, string $codigo, ?int $usuario = null): Lancamento
    {
        $this->exigir($businessId, 'cupom');

        return DB::transaction(function () use ($businessId, $subId, $codigo, $usuario): Lancamento {
            $c = Cupom::query()->where('business_id', $businessId)->where('codigo', mb_strtoupper(trim($codigo)))->lockForUpdate()->first();
            if ($c === null) {
                throw new DomainException('Cupom não encontrado.');
            }
            if ($c->valido_ate !== null && $c->valido_ate->lt(Carbon::today())) {
                throw new DomainException('Cupom vencido em '.$c->valido_ate->format('d/m/Y').'.');
            }
            $origem = "cupom:{$c->id}:{$subId}";
            if (Lancamento::query()->where('business_id', $businessId)->where('origem', $origem)->exists()) {
                throw new DomainException('Este contrato já usou esse cupom.');
            }
            if ($c->limite !== null && $c->usados >= $c->limite) {
                throw new DomainException('O cupom já foi usado o máximo de vezes.');
            }
            $c->increment('usados');

            return $this->lancar($businessId, $subId, ['tipo' => 'desconto', 'descricao' => "Cupom {$c->codigo}", 'valor_centavos' => $c->valor_centavos,
                'percentual' => $c->percentual === null ? null : (float) $c->percentual, 'vezes' => $c->vezes, 'origem' => $origem], $usuario);
        });
    }

    /**
     * O uso do mês que passou da franquia do plano (`metadata.franquia` e `metadata.preco_excedente_centavos`).
     * Lançar o mesmo mês de novo não cobra duas vezes.
     */
    public function registrarUso(int $businessId, int $subId, string $mes, int $quantidade, ?int $usuario = null): ?Lancamento
    {
        $sub = $this->achar($businessId, $subId);
        $regra = (array) ($sub->plan?->getAttribute('metadata') ?? []);
        if (! is_int($regra['franquia'] ?? null) || ! is_int($regra['preco_excedente_centavos'] ?? null)) {
            throw new DomainException('O plano não tem franquia de uso.');
        }
        $passou = $quantidade - $regra['franquia'];

        return $passou <= 0 ? null : $this->lancar($businessId, $subId, ['tipo' => 'unico', 'origem' => "uso:{$subId}:{$mes}",
            'descricao' => "Uso acima do limite em {$mes}: {$passou}", 'valor_centavos' => $passou * $regra['preco_excedente_centavos']], $usuario);
    }

    /**
     * Trocar plano, valor ou licenças. Mostra a mensalidade antes e depois e, com `proporcional` ligada, quanto se
     * cobra ou credita pelos dias que faltam do ciclo já faturado.
     *
     * @param  array{plan_id?: int|null, valor_centavos?: int|null, licencas?: int|null}  $novo
     * @return array{antes: int, depois: int, dias_restantes: int, dias_do_ciclo: int, acerto: int, proxima_fatura: string}
     */
    public function simularTroca(int $businessId, int $subId, array $novo, ?Carbon $hoje = null): array
    {
        $sub = $this->achar($businessId, $subId);
        $hoje = ($hoje ?? Carbon::today())->copy()->startOfDay();
        $antes = $this->mensalidade($sub);
        $depois = $this->mensalidade($this->comTroca($sub->replicate()->setRelations($sub->getRelations())->forceFill(['id' => $sub->id]), $novo));
        $fim = Carbon::parse($sub->next_due_date)->startOfDay();
        $dias = CicloDaAssinatura::dias($sub);
        $inicio = $dias !== null ? $fim->copy()->subDays($dias) : $fim->copy()->subMonthsNoOverflow(CicloDaAssinatura::meses(CicloDaAssinatura::de($sub)));
        $total = (int) $inicio->diffInDays($fim);
        // Só o ciclo que já foi faturado tem acerto: contrato que ainda não teve fatura troca sem conta nenhuma.
        $faturado = DB::table('rb_invoices')->where('business_id', $businessId)->where('subscription_id', $subId)
            ->whereIn('status', ['open', 'paid', 'overdue'])->whereNull('deleted_at')->whereDate('vencimento', '>=', $inicio->toDateString())->exists();
        $restantes = $faturado && $sub->status === 'active' ? max(0, min($total, (int) $hoje->diffInDays($fim, false))) : 0;
        $acerto = $total > 0 && $this->funcoes->ligada($businessId, 'proporcional') ? (int) round(($depois - $antes) * $restantes / $total) : 0;

        return ['antes' => $antes, 'depois' => $depois, 'dias_restantes' => $restantes, 'dias_do_ciclo' => $total, 'acerto' => $acerto,
            'proxima_fatura' => $fim->toDateString()];
    }

    /** @param  array{plan_id?: int|null, valor_centavos?: int|null, licencas?: int|null}  $novo */
    public function trocar(int $businessId, int $subId, array $novo, ?int $usuario = null, ?Carbon $hoje = null): array
    {
        $this->exigir($businessId, 'proporcional');

        return DB::transaction(function () use ($businessId, $subId, $novo, $usuario, $hoje): array {
            $sub = $this->travar($businessId, $subId);
            if (! in_array($sub->status, ['active', 'trialing', 'paused', 'past_due'], true)) {
                throw new DomainException('Contrato cancelado não troca de plano. Reabra o contrato primeiro.');
            }
            $r = $this->simularTroca($businessId, $subId, $novo, $hoje);
            $this->comTroca($sub, $novo)->save();
            $dia = ($hoje ?? Carbon::today())->toDateString();
            if ($r['acerto'] !== 0) {
                Lancamento::create(['business_id' => $businessId, 'subscription_id' => $subId, 'tipo' => $r['acerto'] > 0 ? 'unico' : 'credito',
                    'descricao' => sprintf('%s da troca em %s, %d de %d dias', $r['acerto'] > 0 ? 'Diferença' : 'Crédito', Carbon::parse($dia)->format('d/m/Y'),
                        $r['dias_restantes'], $r['dias_do_ciclo']),
                    'valor_centavos' => abs($r['acerto']), 'vezes' => $r['acerto'] > 0 ? 1 : null, 'created_by' => $usuario]);
            }
            $this->registrar($sub, sprintf('Troca: mensalidade de %s para %s. %s', self::reais($r['antes']), self::reais($r['depois']),
                $r['acerto'] === 0 ? 'Vale da próxima fatura.' : ($r['acerto'] > 0 ? 'Cobra ' : 'Credita ').self::reais(abs($r['acerto'])).' na próxima fatura.'),
                SubscriptionEvent::KIND_PLAN, $usuario);

            return $r;
        });
    }

    /**
     * Trocar o dia de vencimento. A próxima cobrança vai para o novo dia, sem pular mês: se o dia já passou neste mês,
     * vai para o seguinte. Com `proporcional`, os dias a mais são cobrados e os a menos creditados.
     *
     * @return array{de: string, para: string, dias: int, acerto: int}
     */
    public function simularDia(int $businessId, int $subId, int $dia, ?Carbon $hoje = null): array
    {
        if ($dia < 1 || $dia > 31) {
            throw new DomainException('O dia vai de 1 a 31.');
        }
        $sub = $this->achar($businessId, $subId);
        if (CicloDaAssinatura::dias($sub) !== null) {
            throw new DomainException('Este plano cobra a cada tantos dias: não tem dia fixo no mês.');
        }
        $atual = Carbon::parse($sub->next_due_date)->startOfDay();
        $hoje = ($hoje ?? Carbon::today())->copy()->startOfDay();
        $novo = $atual->copy()->day(min($dia, $atual->daysInMonth));
        if ($novo->lt($hoje)) {
            $novo = CicloDaAssinatura::avancar($novo, 1, $dia);
        }
        $dias = (int) $atual->diffInDays($novo, false);
        $porDia = $this->mensalidade($sub) / (30 * CicloDaAssinatura::meses(CicloDaAssinatura::de($sub)));

        return ['de' => $atual->toDateString(), 'para' => $novo->toDateString(), 'dias' => $dias,
            'acerto' => $this->funcoes->ligada($businessId, 'proporcional') ? (int) round($porDia * $dias) : 0];
    }

    /** @return array{de: string, para: string, dias: int, acerto: int} */
    public function mudarDia(int $businessId, int $subId, int $dia, ?int $usuario = null, ?Carbon $hoje = null): array
    {
        $this->exigir($businessId, 'proporcional');

        return DB::transaction(function () use ($businessId, $subId, $dia, $usuario, $hoje): array {
            $sub = $this->travar($businessId, $subId);
            $r = $this->simularDia($businessId, $subId, $dia, $hoje);
            // A âncora guarda o dia pedido, para o 31 voltar a 31 depois de um mês curto.
            $ancora = Carbon::parse($r['para'])->startOfMonth();
            while ($ancora->daysInMonth < $dia) {
                $ancora->subMonthNoOverflow();
            }
            $sub->update(['next_due_date' => $r['para'], 'billing_anchor_date' => $ancora->day($dia)->toDateString()]);
            if ($r['acerto'] !== 0) {
                Lancamento::create(['business_id' => $businessId, 'subscription_id' => $subId, 'tipo' => $r['acerto'] > 0 ? 'unico' : 'credito',
                    'descricao' => sprintf('Mudança do vencimento para o dia %d: %d dias a %s', $dia, abs($r['dias']), $r['dias'] > 0 ? 'mais' : 'menos'),
                    'valor_centavos' => abs($r['acerto']), 'vezes' => $r['acerto'] > 0 ? 1 : null, 'created_by' => $usuario]);
            }
            $this->registrar($sub, sprintf('Vencimento passou para o dia %d. Próxima cobrança: %s.', $dia, Carbon::parse($r['para'])->format('d/m/Y')),
                SubscriptionEvent::KIND_STATUS, $usuario);

            return $r;
        });
    }

    /**
     * Início e fim, renovação, fidelidade, reajuste, pagador, matriz, vendedor, revenda, pedido, atendimento.
     *
     * @param  array<string, mixed>  $dados  só as chaves de `CAMPOS`
     */
    public function combinar(int $businessId, int $subId, array $dados, ?int $usuario = null): Subscription
    {
        $this->exigir($businessId, 'vigencia');
        $dados = array_intersect_key($dados, array_flip(self::CAMPOS));

        return DB::transaction(function () use ($businessId, $subId, $dados, $usuario): Subscription {
            $sub = $this->travar($businessId, $subId);
            foreach (['pagador_contact_id', 'revenda_contact_id'] as $campo) {
                if (! empty($dados[$campo]) && ! DB::table('contacts')->where('business_id', $businessId)->where('id', $dados[$campo])->whereNull('deleted_at')->exists()) {
                    throw new DomainException('Cliente não encontrado nesta empresa.');
                }
            }
            if (! empty($dados['vendedor_id']) && ! DB::table('users')->where('business_id', $businessId)->where('id', $dados['vendedor_id'])->exists()) {
                throw new DomainException('Vendedor não encontrado nesta empresa.');
            }
            if (! empty($dados['contrato_principal_id'])) {
                $principal = $this->achar($businessId, (int) $dados['contrato_principal_id']);
                if ($principal->id === $sub->id || $principal->contrato_principal_id !== null
                    || Subscription::query()->where('business_id', $businessId)->where('contrato_principal_id', $sub->id)->exists()) {
                    throw new DomainException('O contrato principal não pode ser ele mesmo nem depender de outro.');
                }
            }
            $sub->fill($dados);
            $mudou = array_keys($sub->getDirty());
            $sub->save();
            if ($mudou !== []) {
                $this->registrar($sub, 'Contrato atualizado: '.implode(', ', array_map(fn ($c) => self::NOMES[$c] ?? $c, $mudou)).'.', SubscriptionEvent::KIND_STATUS, $usuario);
            }

            return $sub;
        });
    }

    public const CAMPOS = ['vigencia_fim', 'renovacao', 'vigencia_meses', 'fidelidade_ate', 'multa_fidelidade_percentual', 'preco_por_licenca_centavos',
        'reajuste_indice', 'reajuste_em', 'reajuste_percentual', 'reajuste_teto', 'pagador_contact_id', 'contrato_principal_id', 'pedido_do_cliente', 'vendedor_id', 'comissao_percentual',
        'revenda_contact_id', 'repasse_percentual', 'nivel_atendimento'];

    private const NOMES = ['vigencia_fim' => 'fim da vigência', 'renovacao' => 'renovação', 'vigencia_meses' => 'meses da renovação', 'fidelidade_ate' => 'fidelidade',
        'multa_fidelidade_percentual' => 'multa de fidelidade', 'preco_por_licenca_centavos' => 'preço por licença', 'reajuste_indice' => 'índice de reajuste',
        'reajuste_em' => 'data do reajuste', 'reajuste_percentual' => 'percentual do reajuste', 'reajuste_teto' => 'teto do reajuste', 'pagador_contact_id' => 'quem paga', 'contrato_principal_id' => 'contrato principal', 'pedido_do_cliente' => 'pedido do cliente',
        'vendedor_id' => 'vendedor', 'comissao_percentual' => 'comissão', 'revenda_contact_id' => 'revenda', 'repasse_percentual' => 'repasse', 'nivel_atendimento' => 'nível de atendimento'];

    /** Valor que muda numa data combinada: a rotina do dia aplica antes de gerar a fatura daquela data. */
    public function agendarValor(int $businessId, int $subId, string $aPartirDe, int $centavos, ?int $usuario = null): void
    {
        $this->exigir($businessId, 'vigencia');
        if ($centavos <= 0) {
            throw new DomainException('Informe um valor maior que zero.');
        }
        DB::transaction(function () use ($businessId, $subId, $aPartirDe, $centavos, $usuario): void {
            $sub = $this->travar($businessId, $subId);
            if ($sub->plan_id !== null && ! $this->usaValorDoContrato($businessId)) {
                throw new DomainException('A empresa cobra pelo preço do plano. Ligue "valor do contrato" para combinar valor por data.');
            }
            $meta = (array) $sub->metadata;
            $futuros = array_values(array_filter((array) ($meta['valores_futuros'] ?? []), fn ($v) => $v['a_partir_de'] !== $aPartirDe));
            $futuros[] = ['a_partir_de' => $aPartirDe, 'valor_centavos' => $centavos];
            usort($futuros, fn ($a, $b) => $a['a_partir_de'] <=> $b['a_partir_de']);
            $sub->update(['metadata' => ['valores_futuros' => $futuros] + $meta]);
            $this->registrar($sub, sprintf('Combinado: %s a partir de %s.', self::reais($centavos), Carbon::parse($aPartirDe)->format('d/m/Y')), SubscriptionEvent::KIND_PLAN, $usuario);
        });
    }

    /** Cancela na data em que o período já cobrado acaba. Até lá o contrato segue valendo e não gera fatura nova. */
    public function cancelarNoFim(int $businessId, int $subId, string $motivo, ?int $usuario = null): string
    {
        $this->exigir($businessId, 'vigencia');

        return DB::transaction(function () use ($businessId, $subId, $motivo, $usuario): string {
            $sub = $this->travar($businessId, $subId);
            if ($sub->status === 'canceled') {
                throw new DomainException('O contrato já está cancelado.');
            }
            $fim = Carbon::parse($sub->next_due_date)->toDateString();
            $sub->update(['cancelar_em' => $fim, 'churn_reason' => $motivo]);
            $this->registrar($sub, 'Cancela em '.Carbon::parse($fim)->format('d/m/Y').', no fim do período já cobrado.', SubscriptionEvent::KIND_STATUS, $usuario);

            return $fim;
        });
    }

    public function desistirDoCancelamento(int $businessId, int $subId, ?int $usuario = null): void
    {
        DB::transaction(function () use ($businessId, $subId, $usuario): void {
            $sub = $this->travar($businessId, $subId);
            if ($sub->cancelar_em === null || $sub->status === 'canceled') {
                throw new DomainException('Não há cancelamento marcado.');
            }
            $sub->update(['cancelar_em' => null, 'churn_reason' => null]);
            $this->registrar($sub, 'Cancelamento marcado foi desfeito.', SubscriptionEvent::KIND_STATUS, $usuario);
        });
    }

    /** O cliente voltou: o mesmo contrato, com o histórico, cobrando da data informada. Os meses fora não são cobrados. */
    public function reabrir(int $businessId, int $subId, string $proximaCobranca, ?int $usuario = null): Subscription
    {
        $this->exigir($businessId, 'vigencia');
        if (Carbon::parse($proximaCobranca)->lt(Carbon::today())) {
            throw new DomainException('A próxima cobrança não pode ser no passado.');
        }

        return DB::transaction(function () use ($businessId, $subId, $proximaCobranca, $usuario): Subscription {
            $sub = $this->travar($businessId, $subId);
            if ($sub->status !== 'canceled') {
                throw new DomainException('Só contrato cancelado pode ser reaberto.');
            }
            $sub->update(['status' => 'active', 'canceled_at' => null, 'churn_reason' => null, 'cancelar_em' => null, 'vigencia_fim' => null,
                'next_due_date' => $proximaCobranca, 'billing_anchor_date' => $proximaCobranca]);
            $this->registrar($sub, 'Contrato reaberto. Próxima cobrança em '.Carbon::parse($proximaCobranca)->format('d/m/Y').'.', SubscriptionEvent::KIND_STATUS, $usuario);

            return $sub;
        });
    }

    /** Quanto o cliente deve se sair antes do fim da fidelidade: % das mensalidades que faltam. 0 = sem multa. */
    public function multaDeFidelidade(int $businessId, int $subId, ?Carbon $saida = null): int
    {
        $sub = $this->achar($businessId, $subId);
        $saida = ($saida ?? Carbon::today())->copy()->startOfDay();
        if ($sub->fidelidade_ate === null || $sub->multa_fidelidade_percentual === null || $sub->fidelidade_ate->lte($saida)) {
            return 0;
        }
        $meses = (int) ceil($saida->diffInMonths($sub->fidelidade_ate));
        $mensal = CicloDaAssinatura::porMes($sub, $this->mensalidade($sub));

        return (int) round($mensal * $meses * (float) $sub->multa_fidelidade_percentual / 100);
    }

    /** A oferta feita para o cliente não sair, com o resultado. Aceita e com percentual, já vira desconto. */
    public function ofertaParaFicar(int $businessId, int $subId, string $oferta, bool $aceita, ?float $percentual = null, ?int $vezes = null, ?int $usuario = null): void
    {
        DB::transaction(function () use ($businessId, $subId, $oferta, $aceita, $percentual, $vezes, $usuario): void {
            $sub = $this->travar($businessId, $subId);
            $meta = (array) $sub->metadata;
            $meta['ofertas'][] = ['em' => now()->toDateString(), 'oferta' => $oferta, 'aceita' => $aceita, 'por' => $usuario];
            $sub->update(['metadata' => $meta]);
            if ($aceita && $percentual !== null) {
                $this->lancar($businessId, $subId, ['tipo' => 'desconto', 'descricao' => $oferta, 'percentual' => $percentual, 'vezes' => $vezes], $usuario);
            }
            $this->registrar($sub, sprintf('Oferta para ficar: %s. %s.', $oferta, $aceita ? 'Aceita' : 'Recusada'), SubscriptionEvent::KIND_NOTE, $usuario);
        });
    }

    /** A mensalidade que a próxima fatura vai cobrar, em centavos, antes de item, desconto e crédito. */
    public function mensalidade(Subscription $sub): int
    {
        $porLicenca = $this->valores->porLicenca($sub);
        if ($porLicenca !== null) {
            return $porLicenca;
        }
        $valor = $sub->plan === null || $this->usaValorDoContrato((int) $sub->business_id)
            ? InvoiceGeneratorService::efetivo($sub)[0]
            : (float) $sub->plan->getAttribute('valor');

        return (int) round($valor * 100);
    }

    public function usaValorDoContrato(int $businessId): bool
    {
        return (bool) config('fiscal.fatura_usa_valor_da_assinatura', false) || $this->funcoes->ligada($businessId, 'valor_do_contrato');
    }

    /** @param  array{plan_id?: int|null, valor_centavos?: int|null, licencas?: int|null}  $novo */
    private function comTroca(Subscription $sub, array $novo): Subscription
    {
        $meta = (array) $sub->metadata;
        if (! empty($novo['plan_id'])) {
            $plano = Plan::query()->where('business_id', $sub->business_id)->where('ativo', true)->find((int) $novo['plan_id']);
            if ($plano === null) {
                throw new DomainException('Plano não encontrado ou desativado.');
            }
            if (CicloDaAssinatura::doPlano($plano->ciclo) !== CicloDaAssinatura::doPlano(CicloDaAssinatura::de($sub)) || $plano->ciclo === 'custom') {
                throw new DomainException('O plano novo cobra em outro prazo. Troque o ciclo na edição da assinatura: vale da próxima fatura.');
            }
            $sub->plan_id = $plano->id;
            $sub->setRelation('plan', $plano);
            $meta['valor'] = (string) $plano->valor;
        }
        if (isset($novo['valor_centavos'])) {
            if ($novo['valor_centavos'] <= 0) {
                throw new DomainException('Informe um valor maior que zero.');
            }
            if ($sub->plan_id !== null && ! $this->usaValorDoContrato((int) $sub->business_id)) {
                throw new DomainException('A empresa cobra pelo preço do plano. Troque o plano ou ligue "valor do contrato".');
            }
            $meta['valor'] = number_format($novo['valor_centavos'] / 100, 2, '.', '');
        }
        if (array_key_exists('licencas', $novo) && $novo['licencas'] !== null) {
            $sub->licencas_contratadas = (int) $novo['licencas'];
        }
        $sub->metadata = $meta;

        return $sub;
    }

    private function passaDoLimite(int $businessId, Subscription $sub, int $centavos, ?float $percentual): bool
    {
        if (! $this->funcoes->ligada($businessId, 'segunda_aprovacao')) {
            return false;
        }
        $mensalidade = $this->mensalidade($sub);
        $parte = $percentual ?? ($mensalidade > 0 ? $centavos * 100 / $mensalidade : 100);

        return $parte > $this->funcoes->parametro($businessId, 'desconto_sem_aprovacao');
    }

    private function exigir(int $businessId, string $funcao): void
    {
        if (! $this->funcoes->ligada($businessId, $funcao)) {
            throw new DomainException('Função desligada nesta empresa: '.rtrim(FuncoesDaMensalidade::CATALOGO[$funcao], '.').'.');
        }
    }

    private function achar(int $businessId, int $subId): Subscription
    {
        return Subscription::query()->where('business_id', $businessId)->with('plan')->find($subId)
            ?? throw new DomainException('Contrato não encontrado.');
    }

    private function travar(int $businessId, int $subId): Subscription
    {
        // Com trava: dois cliques não lançam o acerto duas vezes.
        return Subscription::query()->where('business_id', $businessId)->with('plan')->lockForUpdate()->find($subId)
            ?? throw new DomainException('Contrato não encontrado.');
    }

    private function lancamento(int $businessId, int $id): Lancamento
    {
        return Lancamento::query()->where('business_id', $businessId)->lockForUpdate()->find($id) ?? throw new DomainException('Lançamento não encontrado.');
    }

    private function registrar(Subscription $sub, string $texto, string $tipo, ?int $usuario): void
    {
        SubscriptionEvent::create(['business_id' => $sub->business_id, 'subscription_id' => $sub->id, 'kind' => $tipo,
            'by_actor' => $usuario === null ? 'sistema' : (string) (DB::table('users')->where('id', $usuario)->value('first_name') ?? 'sistema'), 'body' => $texto, 'occurred_at' => now()]);
    }

    public static function reais(int $centavos): string
    {
        return 'R$ '.number_format($centavos / 100, 2, ',', '.');
    }

    private static function numero(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, ',', '.'), '0'), ',');
    }
}

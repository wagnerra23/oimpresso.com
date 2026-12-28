<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Services;

use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\RecurringBilling\Models\Cupom;
use Modules\RecurringBilling\Models\Invoice;
use Modules\RecurringBilling\Models\Lancamento;
use Modules\RecurringBilling\Models\Plan;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Models\SubscriptionEvent;
use Modules\RecurringBilling\Support\CicloDaAssinatura;
use Modules\RecurringBilling\Support\DiaDoVencimento;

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

    public function __construct(private readonly FuncoesDaMensalidade $funcoes, private readonly ValorDaFatura $valores, private readonly FaturaEmAberto $faturas) {}

    /**
     * @param  array{tipo: string, descricao: string, valor_centavos?: int|null, percentual?: float|null, vezes?: int|null, a_partir_de?: string|null, origem?: string|null, envio?: string|null}  $dados
     *         envio: a chave que a tela cria ao abrir o formulário. O mesmo envio lança uma vez só, ainda que o pedido chegue repetido.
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
            $envio = $dados['envio'] ?? null;
            $origem = $dados['origem'] ?? ($envio === null ? null : "envio:{$subId}:".sha1((string) $envio));
            // Pedido sem chave (programa que chama direto): igual ao de instantes atrás é o mesmo pedido chegando de novo.
            $ja = Lancamento::query()->where('business_id', $businessId)->when($origem !== null, fn ($q) => $q->where('origem', $origem),
                fn ($q) => $q->where('subscription_id', $sub->id)->whereNull('origem')->whereNull('encerrado_em')->where('created_at', '>=', now()->subMinutes(2))->where('tipo', $dados['tipo'])
                    ->where('descricao', trim($dados['descricao']))->where('valor_centavos', $centavos)->where('percentual', $percentual)->where('a_partir_de', $dados['a_partir_de'] ?? null)
                    ->where('created_by', $usuario))->first();
            if ($ja !== null) {
                return $ja;
            }
            if (in_array($dados['tipo'], ['unico', 'credito'], true)) {
                self::semSaidaMarcada($sub);
            }
            $espera = in_array($dados['tipo'], ['desconto', 'credito'], true) && $this->passaDoLimite($businessId, $sub, $centavos, $percentual);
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
                throw new DomainException('Este lançamento não espera aprovação.');
            }
            if ((int) $l->created_by === $usuario) {
                throw new DomainException('Quem deu o abatimento não aprova: outra pessoa precisa aprovar.');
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
        // No dia do cliente: quem vence no 31 e está em 28/02 teve o ciclo começando em 31/01, e não em 28/01.
        $inicio = $dias !== null ? $fim->copy()->subDays($dias) : CicloDaAssinatura::avancar($fim, -CicloDaAssinatura::meses(CicloDaAssinatura::cobrado($sub)), DiaDoVencimento::de($sub));
        $total = (int) $inicio->diffInDays($fim);
        // Só o ciclo que já foi faturado tem acerto: contrato que ainda não teve fatura troca sem conta nenhuma.
        $faturada = $this->ultimaFatura($sub, $inicio);
        $restantes = $faturada !== null && $sub->status === 'active' ? max(0, min($total, (int) $hoje->diffInDays($fim, false))) : 0;
        // A diferença é do que o cliente paga, com o desconto que estava na fatura do ciclo, e não do preço cheio.
        $diferenca = $faturada === null ? 0 : self::comODesconto($depois, $faturada) - self::comODesconto($antes, $faturada);
        $acerto = $total > 0 && $this->funcoes->ligada($businessId, 'proporcional') ? (int) round($diferenca * $restantes / $total) : 0;

        return ['antes' => $antes, 'depois' => $depois, 'dias_restantes' => $restantes, 'dias_do_ciclo' => $total, 'acerto' => $acerto,
            'proxima_fatura' => $fim->toDateString()];
    }

    /** A mensalidade mais recente que ainda vale do início do ciclo em diante. Parcela de acordo, multa e avulsa não são o ciclo. */
    private function ultimaFatura(Subscription $sub, Carbon $inicio): ?Invoice
    {
        return Invoice::query()->where('business_id', $sub->business_id)->where('subscription_id', $sub->id)->whereIn('status', ['open', 'paid', 'overdue'])
            ->whereDate('vencimento', '>=', $inicio->toDateString())->where(fn ($q) => $q->whereNull('metadata->tipo')->orWhereNotIn('metadata->tipo', ['acordo', 'multa', 'avulsa']))
            ->orderByDesc('vencimento')->orderByDesc('id')->first();
    }

    /** Quanto a mensalidade custaria nesta fatura: os itens e os descontos são os que saíram nela; o de % acompanha a mensalidade. */
    private static function comODesconto(int $mensalidade, Invoice $fatura): int
    {
        $linhas = collect((array) ($fatura->metadata['linhas'] ?? []))->filter(fn ($l) => (int) ($l['contrato'] ?? $fatura->subscription_id) === (int) $fatura->subscription_id);
        $percentuais = Lancamento::query()->where('business_id', $fatura->business_id)->whereIn('id', $linhas->where('tipo', 'desconto')->pluck('id')->filter()->all())
            ->whereNotNull('percentual')->pluck('percentual', 'id');
        $total = $mensalidade + (int) $linhas->whereIn('tipo', ['item', 'unico'])->sum('centavos');
        foreach ($linhas->where('tipo', 'desconto')->sortBy(fn ($l) => isset($percentuais[$l['id'] ?? 0]) ? 0 : 1) as $l) {
            $p = $percentuais[$l['id'] ?? 0] ?? null;
            $total -= min($total, $p !== null ? (int) round($mensalidade * (float) $p / 100) : abs((int) $l['centavos']));
        }

        return $total;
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
            self::semSaidaMarcada($sub);
            $r = $this->simularTroca($businessId, $subId, $novo, $hoje);
            if (isset($novo['valor_centavos'])) {
                $this->conferirBaixa($sub, $r['antes'], $r['depois']);
            }
            $this->comTroca($sub, $novo)->save();
            $dia = ($hoje ?? Carbon::today())->toDateString();
            if ($r['acerto'] !== 0) {
                Lancamento::create(['business_id' => $businessId, 'subscription_id' => $subId, 'tipo' => $r['acerto'] > 0 ? 'unico' : 'credito',
                    'descricao' => sprintf('%s da troca em %s, %d de %d dias', $r['acerto'] > 0 ? 'Diferença' : 'Crédito', Carbon::parse($dia)->format('d/m/Y'),
                        $r['dias_restantes'], $r['dias_do_ciclo']),
                    'valor_centavos' => abs($r['acerto']), 'vezes' => $r['acerto'] > 0 ? 1 : null, 'origem' => 'acerto:'.Str::uuid(), 'created_by' => $usuario]);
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
     * @return array{de: string, para: string, dias: int, acerto: int, desfaz?: int}  `desfaz`: o que as trocas de antes tinham lançado e deixa de valer
     */
    public function simularDia(int $businessId, int $subId, int $dia, ?Carbon $hoje = null): array
    {
        if ($dia < 1 || $dia > 31) {
            throw new DomainException('O dia vai de 1 a 31.');
        }
        $sub = $this->achar($businessId, $subId);
        self::semSaidaMarcada($sub);
        if (CicloDaAssinatura::dias($sub) !== null) {
            throw new DomainException('Este plano cobra a cada tantos dias: não tem dia fixo no mês.');
        }
        $atual = Carbon::parse($sub->next_due_date)->startOfDay();
        $hoje = ($hoje ?? Carbon::today())->copy()->startOfDay();
        // Em teste grátis, a primeira cobrança não vem antes do fim dele: o dia pedido vale no mês seguinte. Pausado no meio, volta ao teste.
        $noTeste = $sub->status === 'trialing' || ($sub->status === 'paused' && $this->funcoes->ligada($businessId, 'teste_gratis'));
        $piso = $noTeste && $sub->trial_ends_at?->gt($hoje) ? $sub->trial_ends_at->copy()->startOfDay() : $hoje;
        $meses = CicloDaAssinatura::meses(CicloDaAssinatura::cobrado($sub));
        $primeira = Carbon::parse($sub->metadata['primeira_combinada'] ?? $atual)->startOfDay();
        $limite = $primeira->copy()->addMonthNoOverflow();
        $comecouAqui = $sub->start_date->toDateString() >= (string) $sub->created_at?->toDateString()
            || CicloDaAssinatura::avancar(Carbon::parse($sub->start_date), $meses, $sub->start_date->day)->gte($primeira);
        $semFatura = $comecouAqui && ! Invoice::withTrashed()->where('business_id', $businessId)->where('subscription_id', $sub->id)->exists();
        $noDia = function (Carbon $base) use ($dia, $piso): Carbon {
            $d = $base->copy()->day(min($dia, $base->daysInMonth));

            return $d->lt($piso) ? CicloDaAssinatura::avancar($d, 1, $dia) : $d;
        };
        // Desfazer: antes da primeira fatura, o dia conta da data combinada no começo, não da que a última troca deixou. Ir e voltar não dá um mês de graça.
        // Só enquanto a data gravada for a que a própria troca gravou. O mês acertado sem fatura no contrato (cobrado na da matriz, coberto por desconto)
        // e a data mudada por outra tela já não são dela: aí o dia conta da gravada, senão cobraria o mês de novo.
        $novo = $noDia($semFatura ? self::antesDaTroca($sub, $atual) : $atual);
        $novo = $novo->lt($piso) ? $noDia($atual) : $novo;
        $dias = (int) $atual->diffInDays($novo, false);
        $cheia = $this->mensalidade($sub);
        $faturada = $this->ultimaFatura($sub, CicloDaAssinatura::avancar($atual, -$meses, DiaDoVencimento::de($sub)));
        // Com desconto na fatura, o dia custa o que o cliente paga por ele. Item e desconto em reais não são por dia.
        $porDia = ($faturada === null ? $cheia : $this->soComPercentual($cheia, $faturada)) / (30 * $meses);

        // Contrato novo que ainda não teve a primeira fatura: só muda a data. Nada foi pago, então não há dia a mais nem a menos.
        // Vale até um mês depois da primeira data combinada: empurrar todo mês não vira tempo de graça. O importado, que já pagava antes, acerta os dias.
        $antesDaPrimeira = $semFatura && $novo->lte($limite);
        // Voltou para dentro do que é só data: os dias que uma troca de antes tinha lançado não são mais devidos.
        $desfaz = $antesDaPrimeira ? (int) $this->acertosDoDia($sub)->get()->sum(fn (Lancamento $l) => $l->tipo === 'credito' ? -$l->valor_centavos : $l->valor_centavos) : 0;

        return ['de' => $atual->toDateString(), 'para' => $novo->toDateString(), 'dias' => $dias,
            'acerto' => ! $antesDaPrimeira && $this->funcoes->ligada($businessId, 'proporcional') ? (int) round($porDia * $dias) : 0] + ($desfaz !== 0 ? ['desfaz' => $desfaz] : []);
    }

    /** A data que valia antes das trocas de dia, se a gravada ainda for a da última delas; senão, a gravada. */
    private static function antesDaTroca(Subscription $sub, Carbon $atual): Carbon
    {
        $troca = (array) ($sub->metadata['troca_do_dia'] ?? []);

        return ($troca['para'] ?? null) === $atual->toDateString() ? Carbon::parse($troca['de'])->startOfDay() : $atual;
    }

    /**
     * Acertos ainda sem uso de quem nunca teve fatura: sem ciclo faturado, só a troca do dia lança algum.
     *
     * @return \Illuminate\Database\Eloquent\Builder<Lancamento>
     */
    private function acertosDoDia(Subscription $sub): \Illuminate\Database\Eloquent\Builder
    {
        return Lancamento::query()->where('business_id', $sub->business_id)->where('subscription_id', $sub->id)->where('origem', 'like', 'acerto:%')
            ->whereNull('encerrado_em')->where('usadas', 0)->where('consumido_centavos', 0);
    }

    private function soComPercentual(int $mensalidade, Invoice $fatura): int
    {
        $ids = collect((array) ($fatura->metadata['linhas'] ?? []))->where('tipo', 'desconto')->pluck('id')->filter()->all();
        $abate = Lancamento::query()->where('business_id', $fatura->business_id)->where('subscription_id', $fatura->subscription_id)->whereIn('id', $ids)->whereNotNull('percentual')
            ->get()->sum(fn (Lancamento $l) => (int) round($mensalidade * (float) $l->percentual / 100));

        return max(0, $mensalidade - (int) $abate);
    }

    /** @return array{de: string, para: string, dias: int, acerto: int, desfaz?: int} */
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
            $sub->update(['next_due_date' => $r['para'], 'billing_anchor_date' => $ancora->day($dia)->toDateString(), 'metadata' => ['dia_do_vencimento' => $dia, 'troca_do_dia' => ['de' => self::antesDaTroca($sub, Carbon::parse($r['de']))->toDateString(), 'para' => $r['para']], 'primeira_combinada' => $sub->metadata['primeira_combinada'] ?? $r['de']] + ContratosParados::liberar((array) $sub->metadata)]);
            if ($r['acerto'] !== 0) {
                Lancamento::create(['business_id' => $businessId, 'subscription_id' => $subId, 'tipo' => $r['acerto'] > 0 ? 'unico' : 'credito',
                    'descricao' => sprintf('Mudança do vencimento para o dia %d: %d dias a %s', $dia, abs($r['dias']), $r['dias'] > 0 ? 'mais' : 'menos'),
                    'valor_centavos' => abs($r['acerto']), 'vezes' => $r['acerto'] > 0 ? 1 : null, 'origem' => 'acerto:'.Str::uuid(), 'created_by' => $usuario]);
            }
            if (isset($r['desfaz'])) {
                $this->acertosDoDia($sub)->update(['encerrado_em' => now()]);
            }
            $this->registrar($sub, sprintf('Vencimento passou para o dia %d. Próxima cobrança: %s.%s', $dia, Carbon::parse($r['para'])->format('d/m/Y'),
                isset($r['desfaz']) ? ' O acerto de '.self::reais(abs($r['desfaz'])).' da troca anterior deixou de valer.' : ''),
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
            $antes = $this->mensalidade($sub);
            $sub->fill($dados);
            if ($sub->isDirty('preco_por_licenca_centavos')) {
                $this->conferirBaixa($sub, $antes, $this->mensalidade($sub));
            }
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

    /**
     * Valor que muda numa data combinada: a rotina do dia aplica antes de gerar a fatura daquela data. No contrato que
     * cobra por licença, o valor é o preço de cada licença.
     */
    public function agendarValor(int $businessId, int $subId, string $aPartirDe, int $centavos, ?int $usuario = null): string
    {
        $this->exigir($businessId, 'vigencia');
        if ($centavos <= 0) {
            throw new DomainException('Informe um valor maior que zero.');
        }
        return DB::transaction(function () use ($businessId, $subId, $aPartirDe, $centavos, $usuario): string {
            $sub = $this->travar($businessId, $subId);
            $porLicenca = $this->valores->porLicenca($sub) !== null;
            if (! $porLicenca && $sub->plan_id !== null && ! $this->funcoes->cobraPeloContrato($sub)) {
                throw new DomainException('A empresa cobra pelo preço do plano. Ligue "valor do contrato" para combinar valor por data.');
            }
            $this->conferirBaixa($sub, $this->mensalidade($sub), $porLicenca ? $centavos * (int) $sub->licencas_contratadas : $centavos);
            $meta = (array) $sub->metadata;
            $futuros = array_values(array_filter((array) ($meta['valores_futuros'] ?? []), fn ($v) => $v['a_partir_de'] !== $aPartirDe));
            $futuros[] = ['a_partir_de' => $aPartirDe, 'valor_centavos' => $centavos] + ($porLicenca ? ['por_licenca' => true] : []);
            usort($futuros, fn ($a, $b) => $a['a_partir_de'] <=> $b['a_partir_de']);
            $sub->update(['metadata' => ['valores_futuros' => $futuros] + $meta]);
            $texto = sprintf('Combinado: %s%s a partir de %s.', self::reais($centavos), $porLicenca ? ' por licença' : '', Carbon::parse($aPartirDe)->format('d/m/Y'));
            $this->registrar($sub, $texto, SubscriptionEvent::KIND_PLAN, $usuario);

            return $texto;
        });
    }

    /**
     * Cancela na data em que o período já cobrado acaba. Até lá o contrato segue valendo e não gera fatura nova. Com multa
     * de fidelidade, quem cancela diz se cobra: a fatura dela sai no dia em que o contrato encerra.
     */
    public function cancelarNoFim(int $businessId, int $subId, string $motivo, ?int $usuario = null, ?string $multa = null): string
    {
        $this->exigir($businessId, 'vigencia');

        return DB::transaction(function () use ($businessId, $subId, $motivo, $usuario, $multa): string {
            $sub = $this->travar($businessId, $subId);
            if ($sub->status === 'canceled') {
                throw new DomainException('O contrato já está cancelado.');
            }
            $fim = Carbon::parse($sub->next_due_date)->toDateString();
            $valor = $this->multaDecidida($businessId, $subId, $multa, Carbon::parse($fim));
            $sub->update(['cancelar_em' => $fim, 'churn_reason' => $motivo, 'metadata' => ($valor > 0 && $multa === 'cobrar' ? ['multa_na_saida' => true] : []) + (array) $sub->metadata]);
            $this->registrar($sub, 'Cancela em '.Carbon::parse($fim)->format('d/m/Y').', no fim do período já cobrado.'.self::fraseDaMulta($valor, $multa), SubscriptionEvent::KIND_STATUS, $usuario);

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
            $sub->update(['cancelar_em' => null, 'churn_reason' => null, 'metadata' => array_diff_key((array) $sub->metadata, ['multa_na_saida' => 1])]);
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
            // A saída fica guardada: o contrato volta, e os números do tempo em que o cliente esteve fora não mudam.
            // Desistiu no meio do teste grátis e voltou antes do fim: o teste continua de onde estava. Voltou depois: passa a pagar.
            $noTeste = $sub->desistiuNoTeste();
            $segue = $noTeste && $sub->trial_ends_at->gt(Carbon::today()) && $this->funcoes->ligada($businessId, 'teste_gratis');
            $primeira = $segue ? max($sub->trial_ends_at->toDateString(), Carbon::parse($proximaCobranca)->toDateString()) : $proximaCobranca;
            $sub->update(['status' => $segue ? 'trialing' : 'active', 'canceled_at' => null, 'churn_reason' => null, 'cancelar_em' => null, 'vigencia_fim' => null,
                'next_due_date' => $primeira, 'billing_anchor_date' => $primeira, 'metadata' => ContratosParados::liberar(array_diff_key(ClientesDaCarteira::guardarSaida($sub), ['troca_do_dia' => 0]))]
                + ($noTeste && ! $segue ? ['trial_ends_at' => Carbon::today()->toDateString()] : []));
            $this->registrar($sub, ($segue ? 'Contrato reaberto, ainda no teste grátis' : 'Contrato reaberto').'. Próxima cobrança em '.Carbon::parse($primeira)->format('d/m/Y').'.', SubscriptionEvent::KIND_STATUS, $usuario);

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

    /** A multa de quem sai agora. Havendo multa, exige a decisão de quem cancela: `cobrar` ou `dispensar`. */
    public function multaDecidida(int $businessId, int $subId, ?string $decisao, ?Carbon $saida = null): int
    {
        $multa = $this->funcoes->ligada($businessId, 'vigencia') ? $this->multaDeFidelidade($businessId, $subId, $saida) : 0;
        if ($multa > 0 && ! in_array($decisao, ['cobrar', 'dispensar'], true)) {
            throw new DomainException('Sair antes da fidelidade custa '.self::reais($multa).'. Diga se a multa é cobrada ou dispensada.');
        }

        return $multa;
    }

    /** A fatura da multa, com vencimento em dez dias. Uma por contrato e dia de saída. */
    public function cobrarMulta(int $businessId, Subscription $sub, int $centavos, ?Carbon $saida = null): Invoice
    {
        $saida ??= Carbon::today();
        $numero = sprintf('MF-%d-%s', $sub->id, $saida->format('Y-m-d'));

        return Invoice::query()->where('business_id', $businessId)->where('numero_documento', $numero)->first()
            ?? $this->faturas->avulsa($businessId, $sub, $numero, $centavos, $saida->copy()->addDays(10)->toDateString(), 'multa', 'Multa por sair antes da fidelidade');
    }

    /**
     * Encerra o contrato agora, com a decisão sobre a multa e sobre as faturas a vencer. É o mesmo caminho para a tela e para o
     * aplicativo: quem cancela por um não escapa da pergunta que o outro faz.
     *
     * @return array{multa: int, faturas: list<array<string, mixed>>, texto: string}
     */
    public function encerrarAgora(Subscription $sub, string $motivo, ?string $multa, bool $cancelarAVencer, AssinaturaCobrancaService $cobrancas, ?int $usuario = null, string $por = ''): array
    {
        $biz = (int) $sub->business_id;
        $valor = $this->multaDecidida($biz, (int) $sub->id, $multa);
        DB::transaction(function () use ($sub, $motivo, $valor, $multa, $usuario, $por, $biz): void {
            if ($this->travar($biz, (int) $sub->id)->status === 'canceled') {
                throw new DomainException('Assinatura já está cancelada.');
            }
            $sub->update(['status' => 'canceled', 'canceled_at' => now(), 'churn_reason' => $motivo]);
            $this->registrar($sub, "Cancelada{$por}: {$motivo}.".self::fraseDaMulta($valor, $multa), SubscriptionEvent::KIND_STATUS, $usuario);
        });
        // UC-RBSUB-24: a fatura que já saiu continuava cobrando sem ninguém saber. Fora da transação: fala com o banco.
        $faturas = $cobrancas->faturasDoContratoCancelado($biz, (int) $sub->id, $cancelarAVencer);
        if ($valor > 0 && $multa === 'cobrar') {
            $this->cobrarMulta($biz, $sub, $valor); // depois da lista: a multa não é uma das faturas a vencer
        }

        return ['multa' => $valor, 'faturas' => $faturas, 'texto' => AssinaturaCobrancaService::resumoDasFaturas($faturas).self::fraseDaMulta($valor, $multa)];
    }

    public static function fraseDaMulta(int $centavos, ?string $decisao): string
    {
        return $centavos === 0 ? '' : ($decisao === 'cobrar' ? ' Multa de fidelidade cobrada: ' : ' Multa de fidelidade dispensada: ').self::reais($centavos).'.';
    }

    /**
     * A oferta feita para o cliente não sair, com o resultado. Aceita e com percentual, já vira desconto. A mesma oferta no
     * mesmo dia é o mesmo pedido chegando de novo.
     */
    public function ofertaParaFicar(int $businessId, int $subId, string $oferta, bool $aceita, ?float $percentual = null, ?int $vezes = null, ?int $usuario = null): void
    {
        DB::transaction(function () use ($businessId, $subId, $oferta, $aceita, $percentual, $vezes, $usuario): void {
            $sub = $this->travar($businessId, $subId);
            $meta = (array) $sub->metadata;
            $esta = ['em' => now()->toDateString(), 'oferta' => $oferta, 'aceita' => $aceita, 'percentual' => $percentual, 'vezes' => $vezes];
            foreach ((array) ($meta['ofertas'] ?? []) as $o) {
                if (array_intersect_key($o, $esta) == $esta) {
                    return;
                }
            }
            $meta['ofertas'][] = $esta + ['por' => $usuario];
            $sub->update(['metadata' => $meta]);
            if ($aceita && $percentual !== null) {
                $this->lancar($businessId, $subId, ['tipo' => 'desconto', 'descricao' => $oferta, 'percentual' => $percentual, 'vezes' => $vezes,
                    'origem' => "oferta:{$subId}:".sha1(json_encode($esta))], $usuario);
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
        $valor = $sub->plan === null || $this->funcoes->cobraPeloContrato($sub)
            ? InvoiceGeneratorService::efetivo($sub)[0]
            : (float) $sub->plan->getAttribute('valor');

        return (int) round($valor * 100);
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
            unset($meta['valor_cheio']); // o preço de tabela do plano novo é o cheio daqui em diante
        }
        if (isset($novo['valor_centavos'])) {
            if ($novo['valor_centavos'] <= 0) {
                throw new DomainException('Informe um valor maior que zero.');
            }
            if ($sub->plan_id !== null && ! $this->funcoes->cobraPeloContrato($sub)) {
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

    /** Soma o que já foi abatido sem aprovação: dividir em cinco descontos pequenos não escapa do limite. */
    private function passaDoLimite(int $businessId, Subscription $sub, int $centavos, ?float $percentual): bool
    {
        if (! $this->funcoes->ligada($businessId, 'segunda_aprovacao')) {
            return false;
        }
        $mensalidade = $this->mensalidade($sub);
        $cheia = max($mensalidade, (int) ($sub->metadata['valor_cheio'] ?? 0));
        $em = fn (int $c, ?float $p) => $p !== null ? (int) round($cheia * $p / 100) : $c;
        $semAprovacao = Lancamento::query()->where('business_id', $businessId)->where('subscription_id', $sub->id)->whereIn('tipo', ['desconto', 'credito'])
            ->whereNotNull('created_by')->whereNull('aprovado_por')->whereNull('encerrado_em')->where('aguarda_aprovacao', false)
            // O crédito dos dias que sobram numa troca de plano é conta do sistema, não abatimento dado por alguém.
            ->where(fn ($q) => $q->whereNull('origem')->orWhere('origem', 'not like', 'acerto:%'))->get()
            ->sum(fn (Lancamento $l) => $l->tipo === 'credito' ? $l->valor_centavos - $l->consumido_centavos
                : ($l->vezes !== null && $l->usadas >= $l->vezes ? 0 : $em($l->valor_centavos, $l->percentual === null ? null : (float) $l->percentual)));
        $abatido = $cheia - $mensalidade + (int) $semAprovacao + $em($centavos, $percentual);

        return $cheia <= 0 || $abatido * 100 > $cheia * $this->funcoes->parametro($businessId, 'desconto_sem_aprovacao') + 0.001;
    }

    /**
     * Baixar o valor do contrato além do limite também é desconto. Aqui não há quem aprove no meio da troca, então recusa e
     * aponta o caminho que tem aprovação. Guarda o valor cheio, para baixar aos poucos contar do mesmo ponto.
     *
     * @param  float  $vezes  quando o prazo muda junto, quantos ciclos antigos cabem no novo: de mensal para anual, 12
     */
    public function conferirBaixa(Subscription $sub, int $antes, int $depois, float $vezes = 1): void
    {
        if (! $this->funcoes->ligada((int) $sub->business_id, 'segunda_aprovacao')) {
            return;
        }
        $antes = (int) round($antes * $vezes);
        if ($vezes !== 1.0 && isset($sub->metadata['valor_cheio'])) {
            $sub->metadata = ['valor_cheio' => (int) round((int) $sub->metadata['valor_cheio'] * $vezes)] + (array) $sub->metadata;
        }
        if ($depois >= $antes) {
            return;
        }
        $cheia = max($antes, (int) ($sub->metadata['valor_cheio'] ?? 0));
        if (($cheia - $depois) * 100 > $cheia * $this->funcoes->parametro((int) $sub->business_id, 'desconto_sem_aprovacao') + 0.001) {
            throw new DomainException('Baixar de '.self::reais($cheia).' para '.self::reais($depois).' passa do limite sem aprovação. '.($this->funcoes->ligada((int) $sub->business_id, 'itens')
                ? 'Lance como desconto: ele vale depois que outra pessoa aprovar.' : 'Ligue "Itens e descontos" em Contratos, aba Funções, e lance como desconto: ele vale depois que outra pessoa aprovar.'));
        }
        $sub->metadata = ['valor_cheio' => $cheia] + (array) $sub->metadata;
    }

    /**
     * Nascer abaixo do plano é desconto como outro qualquer: passa pelo mesmo limite sem aprovação. Noutro prazo, compara o preço
     * do plano trazido para ele: trimestral de um plano mensal vale três vezes o plano. "A cada tantos dias" cobra no prazo do plano.
     *
     * @return array<string, mixed>  o que o contrato novo guarda da conferência
     */
    public function conferirCriacao(int $businessId, ?Plan $plano, int $centavos, string $ciclo): array
    {
        if ($plano === null) {
            return [];
        }
        $rascunho = new Subscription(['business_id' => $businessId, 'plan_id' => $plano->id, 'metadata' => []]);
        $vezes = $plano->ciclo === 'custom' ? 1.0 : CicloDaAssinatura::meses($ciclo) / CicloDaAssinatura::meses((string) $plano->ciclo);
        $this->conferirBaixa($rascunho, (int) round((float) $plano->valor * 100), $centavos, $vezes);

        return (array) $rascunho->metadata;
    }

    /** Com a saída marcada não sai mais fatura: não haveria onde cobrar nem creditar a diferença. */
    private static function semSaidaMarcada(Subscription $sub): void
    {
        if ($sub->cancelar_em !== null && $sub->status !== 'canceled') {
            throw new DomainException('Este contrato já tem cancelamento marcado para '.$sub->cancelar_em->format('d/m/Y').'. Desfaça o cancelamento antes.');
        }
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
        SubscriptionEvent::anotar($sub, $texto, $tipo, $usuario);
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

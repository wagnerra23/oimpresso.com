<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Modules\Financeiro\Models\Concerns\BusinessScopeImpl;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Models\TituloBaixa;

/**
 * Agrupamento de parcelas do mesmo cliente (decisão do Luiz em 2026-12-09, PR #12132).
 *
 * A devolução não abate mais a parcela da venda: a nota de entrada gera uma parcela A PAGAR ao
 * cliente, e quem junta as duas é o Financeiro, aqui. Exemplo do Luiz:
 *
 *   parcela original a receber   +300,00
 *   produto devolvido (a pagar)   −50,00
 *   agrupamento G-0001           +250,00 a receber (parcela nova, data de hoje)
 *
 * - As parcelas de origem NÃO mudam de valor: cada uma recebe uma baixa de compensação (sem caixa)
 *   pelo aberto dela, com a data de hoje e a observação "Agrupada em G-0001". Ficam quitadas, e a
 *   composição guarda quanto de cada uma entrou no grupo.
 * - Saldo positivo → parcela nova a receber; negativo → a pagar; zero → nenhuma parcela nova.
 * - Desfazer estorna as baixas (append-only, `estorno_de_id`) e cancela a parcela nova; recusado se
 *   algo da parcela nova já foi recebido/pago.
 * - Mês fechado ou caixa fechado não são reabertos: tudo é lançado com a data de hoje.
 * - Parcela de origem com boleto emitido fica marcada "boleto a reemitir" (o boleto antigo não pode
 *   continuar pagável no banco); o cancelamento é um clique (ReemissaoBoletoDoTitulo).
 *
 * Tier 0 (ADR 0093): `business_id` explícito em toda leitura e escrita; um título de outra empresa
 * no pedido recusa o pedido inteiro.
 */
class AgrupamentoDeTitulos
{
    public const MEIO = 'compensacao';

    /** `origem_chave` da parcela nova: `agrupamento:{id}` (o DRE a deixa de fora). */
    public const PREFIXO_CHAVE = 'agrupamento:';

    /** Conta do acréscimo de uma renegociação (US-FIN-100): entra no grupo e some com ele. */
    public const CHAVE_DO_ACRESCIMO = 'renegociacao:';

    /** @return list<int> as parcelas 2 em diante da conta do grupo, quando a renegociação a dividiu (US-FIN-100) */
    public static function parcelas(int $businessId, int $tituloDoGrupo): array
    {
        return DB::table('fin_titulos')->where('business_id', $businessId)->where('titulo_pai_id', $tituloDoGrupo)->where('origem_chave', 'like', self::PREFIXO_CHAVE.'%:%')
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    private const EPS = 0.005;

    public function __construct(
        private LancamentoDeTitulo $lancamento,
        private TituloAutoService $titulos,
        private ReemissaoBoletoDoTitulo $boletos,
    ) {
    }

    public static function disponivel(): bool
    {
        return Schema::hasTable('fin_titulo_agrupamentos') && Schema::hasTable('fin_titulo_agrupamento_itens');
    }

    /** A parcela está dentro de um agrupamento vivo que gerou valor a receber: ainda não é dinheiro. */
    public static function deixouAReceber(int $businessId, int $tituloId): bool
    {
        return self::disponivel() && DB::table('fin_titulo_agrupamento_itens as i')
            ->join('fin_titulo_agrupamentos as g', 'g.id', '=', 'i.agrupamento_id')
            ->where('i.business_id', $businessId)->where('g.business_id', $businessId)
            ->where('i.titulo_id', $tituloId)->whereNull('i.estorno_baixa_id')
            ->whereNull('g.desfeito_em')->where('g.saldo', '>', self::EPS)
            ->exists();
    }

    /**
     * As parcelas a receber que o agrupamento desta `origem_chave` juntou.
     *
     * @return list<object{id: int, origem: ?string, origem_id: ?int, origem_chave: ?string}>
     */
    public static function parcelasDe(int $businessId, ?string $origemChave): array
    {
        if ($origemChave === null || ! str_starts_with($origemChave, self::PREFIXO_CHAVE) || ! self::disponivel()) {
            return [];
        }

        /** @var list<object{id: int, origem: ?string, origem_id: ?int, origem_chave: ?string}> */
        return DB::table('fin_titulo_agrupamento_itens as i')
            ->join('fin_titulos as t', 't.id', '=', 'i.titulo_id')
            ->where('i.business_id', $businessId)->where('t.business_id', $businessId)
            ->where('i.agrupamento_id', (int) substr($origemChave, strlen(self::PREFIXO_CHAVE)))
            ->where('i.tipo', 'receber')->whereNull('i.estorno_baixa_id')
            ->orderBy('i.id')->get(['t.id', 't.origem', 't.origem_id', 't.origem_chave'])->all();
    }

    /**
     * Agrupa as parcelas `$ids` (2 ou mais, do mesmo cliente, em aberto) numa parcela nova pelo saldo.
     *
     * @param  list<int>  $ids
     * @param  int  $minimo  1 só na renegociação, que troca uma conta por parcelas (US-FIN-100)
     * @return array{agrupamento_id:int, numero:string, saldo:float, titulo_id:int|null, titulo_numero:string|null}
     */
    public function agrupar(int $businessId, array $ids, int $userId, ?string $vencimento = null, int $minimo = 2): array
    {
        if (! self::disponivel()) {
            throw new \DomainException('O agrupamento de parcelas ainda não foi instalado (migração do Financeiro).');
        }
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (count($ids) < $minimo) {
            throw new InvalidArgumentException('Escolha duas parcelas ou mais para agrupar.');
        }
        if ($vencimento !== null && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $vencimento)) {
            throw new InvalidArgumentException('Vencimento inválido.');
        }

        $trava = app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class);
        $origens = $trava->origensDosTitulos($businessId, $ids);
        $grupo = DB::transaction(function () use ($trava, $origens, $businessId, $ids, $userId, $vencimento) {
            // A venda primeiro: se o cliente está pagando no cartão pelo link, espera, e a parcela já paga não entra no grupo.
            array_map(fn (int $conta) => $trava->travarConta($businessId, $conta), $origens);
            // SUPERADMIN: business_id explícito (rotina chamada também fora da sessão, nos testes)
            $titulos = Titulo::query()->withoutGlobalScope(BusinessScopeImpl::class)
                ->where('business_id', $businessId)
                ->whereIn('id', $ids)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            if ($titulos->count() !== count($ids)) {
                throw new InvalidArgumentException('Há parcelas que não são desta empresa.');
            }

            $clientes = $titulos->map(fn (Titulo $t) => $t->cliente_id === null ? null : (int) $t->cliente_id)->unique()->values();
            if ($clientes->count() !== 1 || $clientes->first() === null) {
                throw new InvalidArgumentException('Só dá para agrupar parcelas do mesmo cliente cadastrado.');
            }
            foreach ($titulos as $t) {
                if (in_array($t->status, ['cancelado', 'quitado'], true) || (float) $t->valor_aberto <= self::EPS) {
                    throw new InvalidArgumentException("A parcela {$t->numero} não está em aberto.");
                }
                // Agrupar quita a parcela: a que espera aprovação não some dentro do grupo.
                if ($t->bloqueioDePagamento() !== null) {
                    throw new InvalidArgumentException("A parcela {$t->numero} não está aprovada para pagamento.");
                }
            }

            $receber = round((float) $titulos->where('tipo', 'receber')->sum(fn (Titulo $t) => (float) $t->valor_aberto), 2);
            $pagar = round((float) $titulos->where('tipo', 'pagar')->sum(fn (Titulo $t) => (float) $t->valor_aberto), 2);
            $saldo = round($receber - $pagar, 2);
            $numero = $this->proximoNumero($businessId);
            $hoje = Carbon::now(config('app.timezone'))->toDateString();
            $composicao = $titulos->sortBy('id')->map(fn (Titulo $t) => sprintf(
                '%s %s%s',
                $t->numero,
                $t->tipo === 'receber' ? '+' : '−',
                number_format((float) $t->valor_aberto, 2, ',', '.')
            ))->implode('; ');

            $agrupamentoId = (int) DB::table('fin_titulo_agrupamentos')->insertGetId([
                'business_id' => $businessId,
                'numero' => $numero,
                'cliente_id' => $clientes->first(),
                'saldo' => $saldo,
                'titulo_id' => null,
                'criado_por' => $userId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($titulos->sortBy('id') as $t) {
                $valor = round((float) $t->valor_aberto, 2);
                // SUPERADMIN: INSERT com business_id explícito do título conferido acima
                $baixa = TituloBaixa::query()->withoutGlobalScope(BusinessScopeImpl::class)->create([
                    'business_id' => $businessId,
                    'titulo_id' => $t->id,
                    'conta_bancaria_id' => null,
                    'valor_baixa' => $valor,
                    'data_baixa' => $hoje,
                    'meio_pagamento' => self::MEIO,
                    'idempotency_key' => 'ag_'.$agrupamentoId.'_t'.$t->id,
                    'transaction_payment_id' => null,
                    'observacoes' => "Agrupada em {$numero} ({$composicao})",
                    'created_by' => $userId,
                ]);
                DB::table('fin_titulo_agrupamento_itens')->insert([
                    'business_id' => $businessId,
                    'agrupamento_id' => $agrupamentoId,
                    'titulo_id' => $t->id,
                    'tipo' => $t->tipo,
                    'valor' => $valor,
                    'baixa_id' => $baixa->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $this->titulos->recalcularTitulo($t);
                $this->boletos->marcarSePreciso($t);
            }

            $novo = null;
            if (abs($saldo) > self::EPS) {
                $tipo = $saldo > 0 ? 'receber' : 'pagar';
                $lado = $titulos->where('tipo', $tipo);
                $referencia = $lado->sortBy(fn (Titulo $t) => $t->vencimento->toDateString())->first();
                $venc = $vencimento ?? $referencia?->vencimento->toDateString() ?? $hoje;
                $novo = $this->lancamento->criar([
                    'business_id' => $businessId,
                    'tipo' => $tipo,
                    'cliente_id' => $clientes->first(),
                    'cliente_descricao' => $referencia?->cliente_descricao ?? $titulos->first()?->cliente_descricao,
                    'valor_total' => number_format(abs($saldo), 2, '.', ''),
                    'vencimento' => $venc,
                    'forma_pagamento' => $referencia?->forma_pagamento,
                    'plano_conta_id' => $referencia?->plano_conta_id,
                    'categoria_id' => $referencia?->categoria_id,
                    'origem' => 'manual',
                    'origem_chave' => self::PREFIXO_CHAVE.$agrupamentoId,
                    'observacoes' => "Agrupamento {$numero}: {$composicao}",
                    'metadata' => [
                        'descricao' => "Agrupamento {$numero}",
                        'agrupamento_id' => $agrupamentoId,
                    ],
                    'created_by' => $userId,
                    'updated_by' => $userId,
                ]);
                DB::table('fin_titulo_agrupamentos')
                    ->where('business_id', $businessId)
                    ->where('id', $agrupamentoId)
                    ->update(['titulo_id' => $novo->id, 'updated_at' => now()]);
            }

            return [
                'agrupamento_id' => $agrupamentoId,
                'numero' => $numero,
                'saldo' => $saldo,
                'titulo_id' => $novo === null ? null : (int) $novo->id,
                'titulo_numero' => $novo === null ? null : (string) $novo->numero,
            ];
        });
        $this->acertarContas($businessId, $grupo['agrupamento_id']);

        return $grupo;
    }

    /**
     * US-FIN-096: a venda, a compra ou a despesa de cada parcela do grupo mostra a situação certa depois de agrupar (o que
     * se compensou lá dentro está pago) e de desfazer (volta a dever). Só a situação, nenhum valor; fora da transação do
     * grupo, porque ali os títulos estão travados, e falha não desfaz o agrupamento.
     */
    private function acertarContas(int $businessId, int $agrupamentoId): void
    {
        $situacao = app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class);
        foreach (DB::table('fin_titulo_agrupamento_itens')->where('business_id', $businessId)->where('agrupamento_id', $agrupamentoId)->pluck('titulo_id') as $id) {
            try {
                $situacao->sincronizarDoTitulo($businessId, (int) $id);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    /**
     * Desfaz o agrupamento: estorna as baixas das parcelas de origem (que voltam ao aberto de antes)
     * e cancela a parcela nova. Recusado se algo da parcela nova já foi recebido ou pago.
     */
    public function desfazer(int $businessId, int $agrupamentoId, int $userId, string $motivo): void
    {
        if (! self::disponivel()) {
            throw new \DomainException('O agrupamento de parcelas ainda não foi instalado (migração do Financeiro).');
        }

        DB::transaction(function () use ($businessId, $agrupamentoId, $userId, $motivo) {
            $grupo = DB::table('fin_titulo_agrupamentos')
                ->where('business_id', $businessId)
                ->where('id', $agrupamentoId)
                ->lockForUpdate()
                ->first();
            if ($grupo === null) {
                throw new InvalidArgumentException('Agrupamento não encontrado.');
            }
            if ($grupo->desfeito_em !== null) {
                return;
            }

            if ($grupo->titulo_id !== null) {
                // SUPERADMIN: títulos do grupo pelo id e business_id explícitos. A renegociação tem vários
                // (entrada e parcelas, `agrupamento:{id}:…`); o agrupamento, um só.
                $novos = Titulo::query()->withoutGlobalScope(BusinessScopeImpl::class)
                    ->where('business_id', $businessId)
                    ->where(fn ($q) => $q->where('id', $grupo->titulo_id)->orWhere('origem_chave', 'like', self::PREFIXO_CHAVE.$agrupamentoId.':%'))
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();
                foreach ($novos as $novo) {
                    $pago = (float) DB::table('fin_titulo_baixas')
                        ->where('business_id', $businessId)
                        ->whereIn('titulo_id', [(int) $novo->id, ...self::parcelas($businessId, (int) $novo->id)])
                        ->sum('valor_baixa');
                    $outro = $this->doTitulo($businessId, (int) $novo->id);
                    if ($outro !== null && $outro['papel'] === 'origem') {
                        throw new \DomainException("A parcela {$novo->numero} do agrupamento {$grupo->numero} entrou no agrupamento {$outro['numero']}: desfaça esse antes.");
                    }
                    if ($pago > self::EPS) {
                        throw new \DomainException("A parcela {$novo->numero} do agrupamento {$grupo->numero} já teve recebimento: estorne a baixa dela antes de desfazer.");
                    }
                    $meta = (array) ($novo->metadata ?? []);
                    $meta['motivo_cancelamento'] = "Agrupamento {$grupo->numero} desfeito: {$motivo}";
                    $novo->fill(['status' => 'cancelado', 'metadata' => $meta, 'updated_by' => $userId])->save();
                }
            }

            $hoje = Carbon::now(config('app.timezone'))->toDateString();
            $itens = DB::table('fin_titulo_agrupamento_itens')
                ->where('business_id', $businessId)
                ->where('agrupamento_id', $agrupamentoId)
                ->orderBy('id')
                ->get();
            foreach ($itens as $item) {
                if ($item->baixa_id === null || $item->estorno_baixa_id !== null) {
                    continue;
                }
                // SUPERADMIN: baixa do item pelo id e business_id explícitos
                $baixa = TituloBaixa::query()->withoutGlobalScope(BusinessScopeImpl::class)
                    ->where('business_id', $businessId)
                    ->find($item->baixa_id);
                if ($baixa === null) {
                    continue;
                }
                // SUPERADMIN: INSERT do estorno com o business_id da baixa conferida
                $estorno = TituloBaixa::query()->withoutGlobalScope(BusinessScopeImpl::class)->create([
                    'business_id' => $businessId,
                    'titulo_id' => $baixa->titulo_id,
                    'conta_bancaria_id' => null,
                    'valor_baixa' => -1 * (float) $baixa->valor_baixa,
                    'data_baixa' => $hoje,
                    'meio_pagamento' => $baixa->meio_pagamento, // compensação ou, na renegociação, o desconto
                    'idempotency_key' => 'ag_est_'.$baixa->id,
                    'transaction_payment_id' => null,
                    'estorno_de_id' => $baixa->id,
                    'observacoes' => "Agrupamento {$grupo->numero} desfeito: {$motivo}",
                    'created_by' => $userId,
                ]);
                DB::table('fin_titulo_agrupamento_itens')
                    ->where('business_id', $businessId)
                    ->where('id', $item->id)
                    ->update(['estorno_baixa_id' => $estorno->id, 'updated_at' => now()]);
                // SUPERADMIN: título de origem pelo id e business_id explícitos
                $origem = Titulo::query()->withoutGlobalScope(BusinessScopeImpl::class)
                    ->where('business_id', $businessId)
                    ->find($item->titulo_id);
                if ($origem !== null) {
                    $this->titulos->recalcularTitulo($origem);
                    $this->boletos->marcarSePreciso($origem);
                    if (str_starts_with((string) $origem->origem_chave, self::CHAVE_DO_ACRESCIMO)) {
                        $origem->fill(['status' => 'cancelado', 'updated_by' => $userId])->save(); // o acréscimo só existia pela renegociação
                    }
                }
            }

            DB::table('fin_titulo_agrupamentos')
                ->where('business_id', $businessId)
                ->where('id', $agrupamentoId)
                ->update([
                    'desfeito_em' => now(),
                    'desfeito_por' => $userId,
                    'motivo_desfazer' => mb_substr($motivo, 0, 255),
                    'updated_at' => now(),
                ]);
        });
        $this->acertarContas($businessId, $agrupamentoId);
    }

    /**
     * As contas a receber que saíram dos agrupamentos ATIVOS destas parcelas, seguindo de grupo em grupo
     * (uma conta agrupada pode entrar em outro) e pelo restante do recebimento em parte. Só leitura.
     *
     * @param  list<int>  $tituloIds
     * @return \Illuminate\Support\Collection<int, Titulo>
     */
    public function contasQueSairamDe(int $businessId, array $tituloIds): \Illuminate\Support\Collection
    {
        $contas = collect();
        if (! self::disponivel()) {
            return $contas;
        }
        $vistos = $fronteira = $tituloIds;
        while ($fronteira !== []) {
            $novos = DB::table('fin_titulo_agrupamento_itens as i')
                ->join('fin_titulo_agrupamentos as g', fn ($j) => $j->on('g.id', '=', 'i.agrupamento_id')->on('g.business_id', '=', 'i.business_id'))
                ->where('i.business_id', $businessId)->whereIn('i.titulo_id', $fronteira)
                ->whereNull('i.estorno_baixa_id')->whereNull('g.desfeito_em')->whereNotNull('g.titulo_id')
                ->pluck('g.titulo_id')->all();
            // SUPERADMIN: títulos pelo id e business_id explícitos (rotina chamada também fora da sessão)
            $achados = Titulo::query()->withoutGlobalScope(BusinessScopeImpl::class)
                ->where('business_id', $businessId)->where('tipo', 'receber')->where('status', '<>', 'cancelado')
                ->where(fn ($q) => $q->whereIn('id', $novos)->orWhereIn('titulo_pai_id', $fronteira))
                ->whereNotIn('id', $vistos)->get();
            $contas = $contas->concat($achados);
            $fronteira = $achados->pluck('id')->map(fn ($id) => (int) $id)->all();
            $vistos = [...$vistos, ...$fronteira];
        }

        return $contas;
    }

    /**
     * O agrupamento ATIVO em que o título está (como origem ou como a parcela nova), com a
     * composição, para o drawer do Financeiro e para a gaveta da devolução. Null se não há.
     *
     * @return array{id:int, numero:string, saldo:float, papel:string, titulo_id:int|null, titulo_numero:string|null, itens:list<array{titulo_id:int, numero:string, tipo:string, valor:float}>}|null
     */
    public function doTitulo(int $businessId, int $tituloId): ?array
    {
        $porTitulo = $this->dosTitulos($businessId, [$tituloId]);

        return $porTitulo[$tituloId] ?? null;
    }

    /**
     * Mesmo que doTitulo(), para uma página inteira de títulos (3 consultas no total).
     *
     * @param  list<int>  $tituloIds
     * @return array<int, array{id:int, numero:string, saldo:float, papel:string, titulo_id:int|null, titulo_numero:string|null, itens:list<array{titulo_id:int, numero:string, tipo:string, valor:float}>}>
     */
    public function dosTitulos(int $businessId, array $tituloIds): array
    {
        if ($tituloIds === [] || ! self::disponivel()) {
            return [];
        }
        $comoOrigem = DB::table('fin_titulo_agrupamento_itens as i')
            ->join('fin_titulo_agrupamentos as g', function ($j) {
                $j->on('g.id', '=', 'i.agrupamento_id')->on('g.business_id', '=', 'i.business_id');
            })
            ->where('i.business_id', $businessId)
            ->whereIn('i.titulo_id', $tituloIds)
            ->whereNull('g.desfeito_em')
            ->pluck('g.id', 'i.titulo_id')
            ->all();
        $comoNovo = DB::table('fin_titulo_agrupamentos')
            ->where('business_id', $businessId)
            ->whereIn('titulo_id', $tituloIds)
            ->whereNull('desfeito_em')
            ->pluck('id', 'titulo_id')
            ->all() + $this->parcelasDeAcordo($businessId, $tituloIds);
        $grupoIds = array_values(array_unique(array_merge(array_values($comoOrigem), array_values($comoNovo))));
        if ($grupoIds === []) {
            return [];
        }

        $grupos = DB::table('fin_titulo_agrupamentos')
            ->where('business_id', $businessId)
            ->whereIn('id', $grupoIds)
            ->get()
            ->keyBy('id');
        $itens = DB::table('fin_titulo_agrupamento_itens as i')
            ->join('fin_titulos as t', function ($j) {
                $j->on('t.id', '=', 'i.titulo_id')->on('t.business_id', '=', 'i.business_id');
            })
            ->where('i.business_id', $businessId)
            ->whereIn('i.agrupamento_id', $grupoIds)
            ->orderBy('i.id')
            ->get(['i.agrupamento_id', 'i.titulo_id', 'i.tipo', 'i.valor', 't.numero'])
            ->groupBy('agrupamento_id');
        $numerosNovos = DB::table('fin_titulos')
            ->where('business_id', $businessId)
            ->whereIn('id', $grupos->pluck('titulo_id')->filter()->all())
            ->pluck('numero', 'id')
            ->all();

        $acordos = RenegociacaoDeTitulos::disponivel()
            ? DB::table('fin_titulo_renegociacoes')->where('business_id', $businessId)->whereIn('agrupamento_id', $grupoIds)->get()->keyBy('agrupamento_id')
            : collect();

        $forma = function (object $g, string $papel) use ($itens, $numerosNovos, $acordos): array {
            $r = $acordos->get($g->id);

            return ($r === null ? [] : ['acordo' => [
                'saldo_antigo' => round((float) $r->saldo_antigo, 2), 'acrescimo' => round((float) $r->acrescimo, 2),
                'desconto' => round((float) $r->desconto, 2), 'entrada' => round((float) $r->entrada, 2), 'parcelas' => (int) $r->parcelas,
            ]]) + [
                'id' => (int) $g->id,
                'numero' => (string) $g->numero,
                'saldo' => round((float) $g->saldo, 2),
                'papel' => $papel,
                'titulo_id' => $g->titulo_id === null ? null : (int) $g->titulo_id,
                'titulo_numero' => $g->titulo_id === null ? null : (string) ($numerosNovos[$g->titulo_id] ?? ''),
                // Na renegociação a mesma parcela tem a linha do desconto: aparece uma vez, com o valor inteiro.
                'itens' => collect($itens->get($g->id, []))->groupBy('titulo_id')->map(fn ($linhas) => [
                    'titulo_id' => (int) $linhas[0]->titulo_id,
                    'numero' => (string) $linhas[0]->numero,
                    'tipo' => $linhas[0]->tipo === 'pagar' ? 'pagar' : 'receber',
                    'valor' => round((float) $linhas->sum(fn ($i) => (float) $i->valor), 2),
                ])->values()->all(),
            ];
        };

        $saida = [];
        foreach ($comoOrigem as $tituloId => $grupoId) {
            $saida[(int) $tituloId] = $forma($grupos[$grupoId], 'origem');
        }
        foreach ($comoNovo as $tituloId => $grupoId) {
            // Parcela nova que já entrou em outro grupo: vale o grupo de agora, que é o que a pessoa pode desfazer.
            $saida[(int) $tituloId] ??= $forma($grupos[$grupoId], 'resultado');
        }

        return $saida;
    }

    /**
     * Parcelas novas de uma renegociação viva: a chave delas diz o grupo (`agrupamento:{id}:p2`).
     *
     * @param  list<int>  $tituloIds
     * @return array<int, int> título => grupo
     */
    private function parcelasDeAcordo(int $businessId, array $tituloIds): array
    {
        $grupoDe = DB::table('fin_titulos')->where('business_id', $businessId)->whereIn('id', $tituloIds)
            ->where('origem_chave', 'like', self::PREFIXO_CHAVE.'%:%')->pluck('origem_chave', 'id')
            ->map(fn ($chave) => (int) substr((string) $chave, strlen(self::PREFIXO_CHAVE)))->all();
        $vivos = $grupoDe === [] ? [] : DB::table('fin_titulo_agrupamentos')->where('business_id', $businessId)
            ->whereIn('id', array_unique(array_values($grupoDe)))->whereNull('desfeito_em')->pluck('id')->map(fn ($id) => (int) $id)->all();

        return array_filter($grupoDe, fn (int $g) => in_array($g, $vivos, true));
    }

    /** G-0001, G-0002… por empresa. Roda dentro da transação do agrupar() e do renegociar(). */
    public function proximoNumero(int $businessId): string
    {
        $ultimo = DB::table('fin_titulo_agrupamentos')
            ->where('business_id', $businessId)
            ->lockForUpdate()
            ->orderByDesc('id')
            ->value('numero');
        $n = $ultimo === null ? 0 : (int) preg_replace('/\D/', '', (string) $ultimo);

        return 'G-'.str_pad((string) ($n + 1), 4, '0', STR_PAD_LEFT);
    }
}

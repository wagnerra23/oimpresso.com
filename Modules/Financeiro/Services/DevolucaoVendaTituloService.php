<?php

namespace Modules\Financeiro\Services;

use App\Transaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Models\Concerns\BusinessScopeImpl;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Models\TituloBaixa;

/**
 * Devolução de venda (`transactions.type = sell_return`) abate os títulos a receber da venda.
 *
 * Regra decidida pelo [W] em 2026-11-03 ("Abater o título aberto"): a devolução dá baixa no
 * título da venda até o valor que ainda está em aberto. O que sobra é crédito do cliente e
 * continua onde o core já o guarda — no próprio `sell_return` em aberto (é o que o extrato do
 * cliente soma). Até aqui o Financeiro ignorava a devolução, e o título da venda devolvida
 * seguia aberto cobrando o valor inteiro (31 casos em produção, medido em 2026-11-03).
 *
 * - A baixa é `meio_pagamento = compensacao`, sem movimento de caixa: não entrou dinheiro.
 * - O que a devolução já pagou ao cliente (`transaction_payments` do sell_return) não abate:
 *   o dinheiro voltou, então o cliente segue devendo a venda.
 * - Append-only: mudar o valor da devolução estorna baixa e cria outra; excluir a devolução só
 *   estorna.
 * - Título cancelado (venda paga no caixa ou excluída) não recebe baixa.
 *
 * Onda 3 da Devolução V3.2 (2026-12-08):
 * - **Parcelas, da última para a primeira.** Os títulos da venda são o título da venda (e as
 *   parcelas dela, quando houver) mais os "restantes" de pagamento parcial (títulos filhos por
 *   `titulo_pai_id`). O abatimento vai do vencimento mais distante para o mais próximo.
 * - **Por diferença.** Quando o devido muda, só a diferença mexe nas baixas: aumento cria baixa
 *   nova nas parcelas ainda abertas; redução estorna as baixas mais novas primeiro. O que já
 *   estava certo não é estornado e recriado.
 * - **Em lote.** `emLote()` adia o abatimento enquanto a ocorrência de devolução grava o
 *   acumulado e o pagamento da escolha dela (crédito, parcela a pagar...). Sem isso o título
 *   recebia uma baixa e um estorno no mesmo segundo.
 * - **Boleto.** Parcela abatida com boleto emitido fica marcada "boleto a reemitir"
 *   (ReemissaoBoletoDoTitulo); a reemissão é um clique, porque o banco pode cobrar tarifa.
 *
 * Onda 4 · origem (revisão do Wagner no PR #12132, 2026-12-09):
 * - **A baixa diz de onde veio.** Dentro do lote, a ocorrência de devolução avisa quem ela é
 *   (`origem()`): as baixas criadas no fim do lote gravam `devolucao_ocorrencia_id` e a observação
 *   legível ("DV-0012 · abatimento 10% Banner · atraso (Comercial)"). A chave `dv_{id}` continua a
 *   mesma (é ela que agrupa as baixas da devolução da venda).
 * - **Estorno pela origem.** Ao cancelar uma ocorrência, a redução estorna primeiro as baixas DELA
 *   (as mais novas antes); a baixa recriada menor herda a origem da que foi estornada, e o estorno
 *   leva a mesma origem.
 * - Fora de um lote (tela antiga, observer direto) nada muda: origem NULL e o texto de sempre. As
 *   baixas antigas não são tocadas.
 *
 * Devolução sem escolha · regra do Luiz (2026-12-10, "seguir caminho do Luiz"):
 * - Devolução NOVA (gravada a partir de `financeiro.devolucao_a_pagar_desde`, e que nunca abateu)
 *   não abate mais a parcela da venda: o devido vira parcela A PAGAR ao cliente
 *   (DevolucaoSemEscolhaAPagar), a mesma regra da tela nova com "abater". Venda em aberto: o
 *   Financeiro agrupa (300,00 − 50,00 = 250,00). Venda quitada: o Financeiro paga ou compensa.
 * - Devolução ANTIGA (gravada antes, ou que já tem baixa de abatimento) segue abatendo, por
 *   diferença, exatamente como antes. Nada é reprocessado.
 */
class DevolucaoVendaTituloService
{
    public const MEIO = 'compensacao';

    /** Profundidade máxima da cadeia de "restantes" (título → restante → restante...). */
    private const NIVEIS_DE_RESTANTE = 12;

    private static int $lote = 0;

    /** @var array<int, Transaction> devoluções com abatimento adiado, pelo id */
    private static array $adiadas = [];

    /** @var array{ocorrencia_id:int, observacao:string}|null a ocorrência que está mexendo no lote */
    private static ?array $origem = null;

    private static ?bool $temColunaOrigem = null;

    public function __construct(
        private TituloAutoService $titulos,
        private ReemissaoBoletoDoTitulo $boletos,
    ) {
    }

    /**
     * `transactions.type = sell_return`. Lido por getAttribute: o PHPDoc do Transaction
     * estreita `type` a 'sell'|'purchase', e com `->type` o PHPStan dá a devolução como impossível.
     */
    public static function ehDevolucao(Transaction $tx): bool
    {
        return (string) $tx->getAttribute('type') === 'sell_return';
    }

    /**
     * Roda `$trabalho` com o abatimento adiado: o observer só anota as devoluções que mudaram e o
     * abatimento roda uma vez, no fim, com tudo já gravado. Exceção dentro do lote descarta o que
     * foi anotado (a transação do chamador desfaz o resto).
     *
     * @template T
     *
     * @param  callable(): T  $trabalho
     * @return T
     */
    public static function emLote(callable $trabalho): mixed
    {
        self::$lote++;
        try {
            $resultado = $trabalho();
        } catch (\Throwable $e) {
            self::$lote--;
            if (self::$lote === 0) {
                self::$adiadas = [];
                self::$origem = null;
            }
            throw $e;
        }
        self::$lote--;

        if (self::$lote === 0 && self::$adiadas !== []) {
            $adiadas = self::$adiadas;
            self::$adiadas = [];
            $servico = app(self::class);
            try {
                foreach ($adiadas as $id => $devolucao) {
                    // SUPERADMIN: fim do lote, sem session — a devolução pelo id e business_id anotados
                    $atual = Transaction::query()->withoutGlobalScopes()
                        ->where('business_id', $devolucao->business_id)
                        ->find($id);
                    $atual === null ? $servico->estornarSeExistir($devolucao) : $servico->sincronizar($atual);
                }
            } catch (\DomainException $e) {
                // Parcela a pagar já paga ou agrupada: quem pediu (cancelar, reembolsar) recebe a recusa.
                throw new \App\Exceptions\SellReturnExceedsSold($e->getMessage());
            } finally {
                self::$origem = null;
            }
        }
        if (self::$lote === 0) {
            self::$origem = null;
        }

        return $resultado;
    }

    /**
     * Dentro de um lote: as baixas (e estornos) do fim do lote vêm desta ocorrência de devolução.
     * Fora de um lote não faz nada (a baixa segue sem origem, como sempre).
     */
    public static function origem(int $ocorrenciaId, string $observacao): void
    {
        if (self::$lote === 0 || $ocorrenciaId <= 0) {
            return;
        }
        self::$origem = ['ocorrencia_id' => $ocorrenciaId, 'observacao' => mb_substr(trim($observacao), 0, 250)];
    }

    /** Dentro de um lote, anota a devolução e diz ao observer para não abater agora. */
    public static function adiar(Transaction $devolucao): bool
    {
        if (self::$lote === 0 || ! self::ehDevolucao($devolucao) || empty($devolucao->id)) {
            return false;
        }
        self::$adiadas[(int) $devolucao->id] = $devolucao;

        return true;
    }

    /**
     * Abate os títulos da venda pelo valor devido da devolução. Idempotente: com o valor certo
     * já abatido, não grava nada. Devolve a última baixa criada (ou a ativa mais nova).
     */
    public function sincronizar(Transaction $devolucao): ?TituloBaixa
    {
        if (! self::ehDevolucao($devolucao) || empty($devolucao->return_parent_id)) {
            return null;
        }

        if ($this->segueParcelaAPagar($devolucao)) {
            // Regra do Luiz (2026-12-10): não abate; o devido vira parcela a pagar ao cliente.
            // Tier 0: só com a venda na MESMA empresa da devolução (dado torto não gera parcela).
            $vendaDaEmpresa = DB::table('transactions')
                ->where('business_id', (int) $devolucao->business_id)
                ->where('id', (int) $devolucao->return_parent_id)
                ->where('type', 'sell')
                ->exists();
            if (! $vendaDaEmpresa) {
                return null;
            }

            return DB::transaction(function () use ($devolucao) {
                app(DevolucaoSemEscolhaAPagar::class)
                    ->sincronizar($devolucao, $this->devido($devolucao), self::$origem, $this->titulosDaVenda($devolucao, false));

                return null;
            });
        }

        return DB::transaction(function () use ($devolucao) {
            $titulos = $this->titulosDaVenda($devolucao, true);
            $vivos = $titulos->keyBy('id');
            $tocados = [];

            // Baixa ativa em título que deixou de valer (venda paga no caixa, excluída...): estorna.
            $ativas = $this->baixasAtivas($devolucao);
            foreach ($ativas as $b) {
                if (! $vivos->has((int) $b->titulo_id)) {
                    $this->estornar($b, $devolucao, 'título da venda cancelado');
                    $this->recalcular((int) $b->titulo_id);
                }
            }
            $ativas = $ativas->filter(fn (TituloBaixa $b) => $vivos->has((int) $b->titulo_id))->values();
            if ($titulos->isEmpty()) {
                return null;
            }

            $abatido = round((float) $ativas->sum(fn (TituloBaixa $b) => (float) $b->valor_baixa), 2);
            $alvo = $this->alvo($devolucao, $titulos, $abatido);
            $diferenca = round($alvo - $abatido, 2);
            if (abs($diferenca) < 0.005) {
                return $ativas->last();
            }

            $ultima = null;
            if ($diferenca > 0) {
                // Aumentou: baixa nova nas parcelas abertas, da última para a primeira.
                foreach ($titulos as $titulo) {
                    if ($diferenca < 0.005) {
                        break;
                    }
                    $aberto = $this->titulos->abertoPorBaixas((int) $titulo->id, (float) $titulo->valor_total);
                    $parte = round(min($diferenca, $aberto), 2);
                    if ($parte < 0.005) {
                        continue;
                    }
                    $ultima = $this->baixar($devolucao, $titulo, $parte);
                    $diferenca = round($diferenca - $parte, 2);
                    $tocados[(int) $titulo->id] = $titulo;
                }
            } else {
                // Diminuiu: estorna as baixas mais novas primeiro; a última estornada pode voltar
                // menor, com o que ainda vale.
                $tirar = -$diferenca;
                foreach ($this->ordemDeEstorno($ativas) as $b) {
                    if ($tirar < 0.005) {
                        break;
                    }
                    $titulo = $vivos->get((int) $b->titulo_id);
                    $this->estornar($b, $devolucao, 'devolução alterada');
                    $tocados[(int) $titulo->id] = $titulo;
                    $valor = (float) $b->valor_baixa;
                    if ($valor > $tirar + 0.005) {
                        // O que sobra da baixa estornada continua sendo da ocorrência dela.
                        $ultima = $this->baixar($devolucao, $titulo, round($valor - $tirar, 2), $b);
                        $tirar = 0.0;
                    } else {
                        $tirar = round($tirar - $valor, 2);
                    }
                }
            }

            foreach ($tocados as $titulo) {
                $this->titulos->recalcularTitulo($titulo->refresh());
                $this->boletos->marcarSePreciso($titulo);
            }

            return $ultima;
        });
    }

    /** Devolução excluída: estorna as baixas que ela fez. */
    public function estornarSeExistir(Transaction $devolucao): ?TituloBaixa
    {
        if (! self::ehDevolucao($devolucao)) {
            return null;
        }

        return DB::transaction(function () use ($devolucao) {
            $estorno = null;
            foreach ($this->baixasAtivas($devolucao) as $ativa) {
                $estorno = $this->estornar($ativa, $devolucao, 'devolução excluída');
                $this->recalcular((int) $ativa->titulo_id);
            }
            // Regra de 2026-12-10: a parcela a pagar ainda livre é cancelada junto.
            app(DevolucaoSemEscolhaAPagar::class)->cancelarTodos($devolucao, 'devolução excluída');

            return $estorno;
        });
    }

    /**
     * A devolução segue a regra de 2026-12-10 (parcela a pagar) ou abate como antes?
     *
     * - Ainda não gravada (prévia, id 0): regra nova a partir da data.
     * - Já abateu alguma vez (tem baixa de abatimento, mesmo estornada): abate como antes.
     * - Gravada antes de `financeiro.devolucao_a_pagar_desde`: abate como antes.
     * - Senão: regra nova.
     */
    public function segueParcelaAPagar(Transaction $devolucao): bool
    {
        if (empty($devolucao->id)) {
            // Ainda não gravada: será gravada agora.
            return Carbon::now(config('app.timezone'))->greaterThanOrEqualTo(self::aPagarDesde());
        }
        $businessId = (int) $devolucao->business_id;
        // SUPERADMIN: Observer sem session — baixas da devolução pelo business_id dela
        $jaAbateu = TituloBaixa::query()
            ->withoutGlobalScope(BusinessScopeImpl::class)
            ->where('business_id', $businessId)
            ->where('meio_pagamento', self::MEIO)
            ->where(fn ($q) => $this->dasChaves($q, $devolucao))
            ->exists();
        if ($jaAbateu) {
            return false;
        }

        $criada = $devolucao->getAttribute('created_at');
        if ($criada === null) {
            // Devolução montada em memória a partir do id (prévia): a data é a gravada.
            $criada = DB::table('transactions')->where('business_id', $businessId)->where('id', $devolucao->id)->value('created_at');
        }
        if ($criada === null) {
            return Carbon::now(config('app.timezone'))->greaterThanOrEqualTo(self::aPagarDesde());
        }

        return Carbon::parse($criada, config('app.timezone'))->greaterThanOrEqualTo(self::aPagarDesde());
    }

    /** Desde quando a devolução sem escolha vira parcela a pagar (config, padrão 2026-12-10). */
    public static function aPagarDesde(): Carbon
    {
        return Carbon::parse((string) config('financeiro.devolucao_a_pagar_desde', '2026-12-10'), config('app.timezone'))->startOfDay();
    }

    /**
     * O que desta devolução já está preso no Financeiro como parcela a pagar (paga ou agrupada):
     * a gaveta não reembolsa isso de novo.
     */
    public function aPagarTravado(Transaction $devolucao): float
    {
        return empty($devolucao->id) ? 0.0 : app(DevolucaoSemEscolhaAPagar::class)->travado($devolucao);
    }

    /**
     * Quanto a devolução abate no total: o devido dela (total − já pago ao cliente), limitado ao
     * aberto dos títulos da venda sem contar as baixas desta devolução.
     *
     * @param  Collection<int, Titulo>  $titulos
     */
    public function alvo(Transaction $devolucao, Collection $titulos, float $abatido): float
    {
        $disponivel = $abatido;
        foreach ($titulos as $titulo) {
            $disponivel += $this->titulos->abertoPorBaixas((int) $titulo->id, (float) $titulo->valor_total);
        }

        return round(max(0.0, min($this->devido($devolucao), $disponivel)), 2);
    }

    /** O que a devolução ainda deve ao cliente: total − pagamentos dela (dinheiro, vale, crédito...). */
    public function devido(Transaction $devolucao): float
    {
        // Pagamentos da devolução = dinheiro já devolvido ao cliente (transaction_id é da própria devolução).
        $pagoAoCliente = empty($devolucao->id) ? 0.0 : (float) DB::table('transaction_payments')
            ->where('transaction_id', $devolucao->id)
            ->sum('amount');

        return max(0.0, (float) $devolucao->final_total - $pagoAoCliente);
    }

    /**
     * Prévia do abatimento (só leitura): o que esta devolução, como está em memória, abateria e em
     * quais parcelas. Usada pela prévia financeira do registro e pela escolha "Abater".
     *
     * `regra`: 'abater' (devolução antiga, abate como antes) ou 'a_pagar' (regra de 2026-12-10: não
     * abate, e `a_pagar` é a parcela a pagar ao cliente que a gravação lança).
     *
     * @return array{tem_titulo:bool, em_aberto_na_venda:float, ja_abatido:float, abate:float, parcelas:list<array{titulo_id:int, numero:string, vencimento:string, valor:float, aberto:float, abate:float, depois:float, boleto:bool}>, regra:string, a_pagar:float}
     */
    public function previa(Transaction $devolucao): array
    {
        $titulos = $this->titulosDaVenda($devolucao, false);
        // Regra de 2026-12-10: devolução nova não abate; o devido vira parcela a pagar ao cliente.
        $aPagar = $this->segueParcelaAPagar($devolucao);
        $regra = $aPagar ? ['regra' => 'a_pagar', 'a_pagar' => round($this->devido($devolucao), 2)] : ['regra' => 'abater', 'a_pagar' => 0.0];
        if ($titulos->isEmpty()) {
            return ['tem_titulo' => false, 'em_aberto_na_venda' => 0.0, 'ja_abatido' => 0.0, 'abate' => 0.0, 'parcelas' => []] + $regra;
        }
        if ($aPagar) {
            $parcelas = [];
            $emAberto = 0.0;
            foreach ($titulos as $titulo) {
                $aberto = round((float) $titulo->valor_aberto, 2);
                $emAberto += $aberto;
                $parcelas[] = [
                    'titulo_id' => (int) $titulo->id,
                    'numero' => (string) $titulo->numero,
                    'vencimento' => $titulo->vencimento->toDateString(),
                    'valor' => round((float) $titulo->valor_total, 2),
                    'aberto' => $aberto,
                    'abate' => 0.0,
                    'depois' => $aberto,
                    'boleto' => $this->boletos->temBoletoPagavel($titulo),
                ];
            }

            return [
                'tem_titulo' => true,
                'em_aberto_na_venda' => round($emAberto, 2),
                'ja_abatido' => 0.0,
                'abate' => 0.0,
                'parcelas' => array_reverse($parcelas),
            ] + $regra;
        }

        $ativas = $this->baixasAtivas($devolucao);
        $jaPorTitulo = [];
        foreach ($ativas as $b) {
            $jaPorTitulo[(int) $b->titulo_id] = ($jaPorTitulo[(int) $b->titulo_id] ?? 0.0) + (float) $b->valor_baixa;
        }
        $jaAbatido = round(array_sum($jaPorTitulo), 2);
        $alvo = $this->alvo($devolucao, $titulos, $jaAbatido);

        // Simula a distribuição sem gravar, com o aberto de cada parcela antes desta devolução.
        $resto = $alvo;
        $parcelas = [];
        $emAberto = 0.0;
        foreach ($titulos as $titulo) {
            $semEsta = $this->titulos->abertoPorBaixas((int) $titulo->id, (float) $titulo->valor_total) + ($jaPorTitulo[(int) $titulo->id] ?? 0.0);
            $emAberto += $semEsta;
            $parte = round(min($resto, $semEsta), 2);
            $resto = round($resto - $parte, 2);
            $parcelas[] = [
                'titulo_id' => (int) $titulo->id,
                'numero' => (string) $titulo->numero,
                'vencimento' => $titulo->vencimento->toDateString(),
                'valor' => round((float) $titulo->valor_total, 2),
                'aberto' => round($semEsta, 2),
                'abate' => $parte,
                'depois' => round($semEsta - $parte, 2),
                'boleto' => $this->boletos->temBoletoPagavel($titulo),
            ];
        }

        // Na tela, da primeira para a última (como o protótipo lista as parcelas).
        return [
            'tem_titulo' => true,
            'em_aberto_na_venda' => round($emAberto, 2),
            'ja_abatido' => $jaAbatido,
            'abate' => $alvo,
            'parcelas' => array_reverse($parcelas),
        ] + $regra;
    }

    /** O título principal da venda (sem parcela). Mantido para o comando antigo e quem lê um só. */
    public function tituloDaVenda(Transaction $devolucao): ?Titulo
    {
        // SUPERADMIN: Observer sem session — título da venda pelo business_id da devolução
        return Titulo::query()
            ->withoutGlobalScope(BusinessScopeImpl::class)
            ->where('business_id', $devolucao->business_id)
            ->where('origem', 'venda')
            ->where('origem_id', $devolucao->return_parent_id)
            ->whereNull('parcela_numero')
            ->lockForUpdate()
            ->first();
    }

    /**
     * Os títulos a receber da venda que valem (não cancelados), da ÚLTIMA parcela para a
     * primeira (vencimento mais distante antes): os da venda (com ou sem número de parcela) e os
     * "restantes" de pagamento parcial, que descendem deles por `titulo_pai_id`.
     *
     * @return Collection<int, Titulo>
     */
    public function titulosDaVenda(Transaction $devolucao, bool $travar): Collection
    {
        $businessId = (int) $devolucao->business_id;
        // SUPERADMIN: Observer sem session — títulos da venda pelo business_id da devolução
        $base = Titulo::query()
            ->withoutGlobalScope(BusinessScopeImpl::class)
            ->where('business_id', $businessId)
            ->where('tipo', 'receber')
            ->where('origem', 'venda')
            ->where('origem_id', $devolucao->return_parent_id);
        $todos = ($travar ? $base->lockForUpdate() : $base)->get();

        $fronteira = $todos->pluck('id')->all();
        for ($nivel = 0; $nivel < self::NIVEIS_DE_RESTANTE && $fronteira !== []; $nivel++) {
            // SUPERADMIN: Observer sem session — restantes pelo business_id da devolução
            $filhos = Titulo::query()
                ->withoutGlobalScope(BusinessScopeImpl::class)
                ->where('business_id', $businessId)
                ->where('tipo', 'receber')
                ->whereIn('titulo_pai_id', $fronteira)
                ->whereNotIn('id', $todos->pluck('id')->all());
            $filhos = ($travar ? $filhos->lockForUpdate() : $filhos)->get();
            $todos = $todos->concat($filhos);
            $fronteira = $filhos->pluck('id')->all();
        }

        return $todos
            ->filter(fn (Titulo $t) => $t->status !== 'cancelado')
            ->sort(function (Titulo $a, Titulo $b) {
                $porVencimento = $b->vencimento->toDateString() <=> $a->vencimento->toDateString();

                return $porVencimento !== 0 ? $porVencimento : ((int) $b->id <=> (int) $a->id);
            })
            ->values();
    }

    /**
     * Baixas de abatimento desta devolução que valem (não estornadas), da mais antiga à mais nova.
     *
     * @return Collection<int, TituloBaixa>
     */
    public function baixasAtivas(Transaction $devolucao): Collection
    {
        $businessId = (int) $devolucao->business_id;

        // SUPERADMIN: Observer sem session — baixas da devolução pelo business_id dela
        return TituloBaixa::query()
            ->withoutGlobalScope(BusinessScopeImpl::class)
            ->where('business_id', $businessId)
            ->where('meio_pagamento', self::MEIO)
            ->where(fn ($q) => $this->dasChaves($q, $devolucao))
            ->whereNull('estorno_de_id')
            ->whereNotIn('id', function ($q) use ($businessId) {
                $q->select('estorno_de_id')
                    ->from('fin_titulo_baixas')
                    ->where('business_id', $businessId)
                    ->whereNotNull('estorno_de_id');
            })
            ->orderBy('id')
            ->get();
    }

    /** A baixa ativa mais nova desta devolução (compatibilidade com quem lia uma só). */
    public function baixaAtiva(Transaction $devolucao): ?TituloBaixa
    {
        return $this->baixasAtivas($devolucao)->last();
    }

    /**
     * @param  TituloBaixa|null  $herdaDe  baixa estornada cuja sobra esta recria: a origem é a dela
     */
    protected function baixar(Transaction $devolucao, Titulo $titulo, float $valor, ?TituloBaixa $herdaDe = null): TituloBaixa
    {
        if ($herdaDe !== null) {
            $ocorrenciaId = $herdaDe->getAttribute('devolucao_ocorrencia_id');
            $origem = $ocorrenciaId === null ? null : ['ocorrencia_id' => (int) $ocorrenciaId, 'observacao' => (string) $herdaDe->observacoes];
        } else {
            $origem = self::$origem;
        }
        $dados = [
            'business_id' => $devolucao->business_id,
            'titulo_id' => $titulo->id,
            'conta_bancaria_id' => null,
            'valor_baixa' => $valor,
            'data_baixa' => Carbon::parse($devolucao->transaction_date ?? now(), config('app.timezone'))->toDateString(),
            'meio_pagamento' => self::MEIO,
            'idempotency_key' => $this->chave($devolucao),
            'transaction_payment_id' => null,
            'observacoes' => $origem !== null
                ? $origem['observacao']
                : sprintf('Devolução %s abatida da venda', $devolucao->invoice_no ?: '#'.$devolucao->id),
            'created_by' => $devolucao->created_by ?? 1,
        ];
        if ($origem !== null && $this->temColunaOrigem()) {
            $dados['devolucao_ocorrencia_id'] = $origem['ocorrencia_id'];
        }

        // SUPERADMIN: Observer sem session — INSERT com business_id da devolução
        return TituloBaixa::query()
            ->withoutGlobalScope(BusinessScopeImpl::class)
            ->create($dados);
    }

    /**
     * Ordem do estorno na redução: as mais novas primeiro; com uma ocorrência no lote, as baixas
     * DELA antes das outras (cancelar a DV-0012 estorna o que a DV-0012 abateu).
     *
     * @param  Collection<int, TituloBaixa>  $ativas
     * @return Collection<int, TituloBaixa>
     */
    private function ordemDeEstorno(Collection $ativas): Collection
    {
        $ordem = $ativas->sortByDesc('id')->values();
        $origemId = self::$origem['ocorrencia_id'] ?? null;
        if ($origemId === null || ! $this->temColunaOrigem()) {
            return $ordem;
        }

        return $ordem->sortBy(fn (TituloBaixa $b) => (int) $b->getAttribute('devolucao_ocorrencia_id') === $origemId ? 0 : 1)->values();
    }

    private function temColunaOrigem(): bool
    {
        return self::$temColunaOrigem ??= \Illuminate\Support\Facades\Schema::hasColumn('fin_titulo_baixas', 'devolucao_ocorrencia_id');
    }

    protected function estornar(TituloBaixa $ativa, Transaction $devolucao, string $motivo): TituloBaixa
    {
        $dados = [
            'business_id' => $ativa->business_id,
            'titulo_id' => $ativa->titulo_id,
            'conta_bancaria_id' => null,
            'valor_baixa' => -1 * (float) $ativa->valor_baixa,
            'data_baixa' => Carbon::now(config('app.timezone'))->toDateString(),
            'meio_pagamento' => self::MEIO,
            'idempotency_key' => 'dv_est_'.$ativa->id,
            'transaction_payment_id' => null,
            'estorno_de_id' => $ativa->id,
            'observacoes' => 'Estorno de abatimento por devolução: '.(self::$origem['observacao'] ?? $motivo),
            'created_by' => $devolucao->created_by ?? 1,
        ];
        // O estorno é da mesma ocorrência da baixa estornada (a origem que ela tinha).
        if ($this->temColunaOrigem() && $ativa->getAttribute('devolucao_ocorrencia_id') !== null) {
            $dados['devolucao_ocorrencia_id'] = (int) $ativa->getAttribute('devolucao_ocorrencia_id');
        }

        // SUPERADMIN: Observer sem session — INSERT estorno com business_id da baixa original
        return TituloBaixa::query()
            ->withoutGlobalScope(BusinessScopeImpl::class)
            ->create($dados);
    }

    protected function recalcular(int $tituloId): void
    {
        // SUPERADMIN: Observer sem session — título pelo id da baixa (business preservado pela FK)
        $titulo = Titulo::query()->withoutGlobalScope(BusinessScopeImpl::class)->find($tituloId);
        if ($titulo) {
            $this->titulos->recalcularTitulo($titulo);
            $this->boletos->marcarSePreciso($titulo);
        }
    }

    /**
     * Chaves desta devolução: `dv_{id}` e `dv_{id}_vN` (uma por baixa). O `_` do LIKE é escapado
     * para `dv_1` não pegar as baixas da devolução 12.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<TituloBaixa>  $q
     */
    private function dasChaves($q, Transaction $devolucao): void
    {
        $base = 'dv_'.$devolucao->id;
        $q->where('idempotency_key', $base)
            ->orWhere('idempotency_key', 'like', str_replace('_', '\\_', $base).'\\_v%');
    }

    protected function chave(Transaction $devolucao): string
    {
        // SUPERADMIN: Observer sem session — versões anteriores pelo business_id da devolução
        $versoes = TituloBaixa::query()
            ->withoutGlobalScope(BusinessScopeImpl::class)
            ->where('business_id', $devolucao->business_id)
            ->where(fn ($q) => $this->dasChaves($q, $devolucao))
            ->count();

        return $versoes === 0 ? 'dv_'.$devolucao->id : 'dv_'.$devolucao->id.'_v'.($versoes + 1);
    }
}

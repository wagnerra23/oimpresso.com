<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Domain\Devolucao\Models\DevolucaoOcorrenciaItem;
use App\Domain\Fsm\Models\StockReservation;
use App\Services\Estoque\PecaReservada;
use App\Transaction;
use App\VariationLocationDetails;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A peça que está em outra loja (casos M04, M34 e G08; UC-VLOJ-408 a 419).
 *
 * Três origens, uma fila só na loja onde a peça está (separar → pronta → entregue):
 *  - venda (chave `peca_de_outra_loja`): vendida na A, sai da B. A baixa é na hora da venda: a B passa a peça para a A por
 *    transferência e a venda baixa da A, como sempre. O saldo da A não muda, o da B cai, e o faturamento é da A;
 *  - reserva (mesma chave): a B guarda até o prazo. Só segura o saldo livre; a baixa é da venda, quando a cliente levar;
 *  - site (chave `pedido_do_site_na_loja`): o pedido já é venda no local do canal. A loja escolhida segura a peça e, na
 *    entrega, passa a peça para o local do canal, que ficou devendo desde a venda.
 *
 * Tier 0: tudo pela empresa recebida; quem chama confere as lojas da pessoa.
 */
final class SeparacaoDaLoja
{
    public const CHAVE_LOJA = 'peca_de_outra_loja';

    public const CHAVE_SITE = 'pedido_do_site_na_loja';

    /** `transactions.origem` da venda aberta a partir de uma reserva. */
    public const ORIGEM = 'loja_separacao';

    private const ABERTAS = ['separar', 'pronta'];

    public function __construct(private readonly RegrasDaLoja $regras, private readonly SaldosDaRede $saldos, private readonly MovimentoEntreLojas $movimento, private readonly SaldoDoCanal $canal) {}

    public function ligada(int $biz): bool
    {
        return $this->regras->ligada($biz, self::CHAVE_LOJA);
    }

    /**
     * Onde a peça está, da loja com mais para a com menos: o saldo livre (sem o que já está reservado ou saindo).
     *
     * @return list<array{id: int, nome: string, livre: float}>
     */
    public function lojasCom(int $biz, int $variacao, ?int $menos = null): array
    {
        $lojas = $this->lojasDaEmpresa($biz);
        $rede = $this->saldos->ler($biz, array_keys($lojas), 1, fn ($q) => $q->where('v.id', $variacao));
        $tem = [];
        foreach ($rede[$variacao]['lojas'] ?? [] as $id => $x) {
            if ($id !== $menos && $x['livre'] > 0) {
                $tem[] = ['id' => $id, 'nome' => $lojas[$id], 'livre' => $x['livre']];
            }
        }
        usort($tem, fn ($a, $b) => [$b['livre'], $a['nome']] <=> [$a['livre'], $b['nome']]);

        return $tem;
    }

    /**
     * Chamada pela venda, antes de baixar o estoque e na mesma transação de banco. Desligada, ou sem peça de outra loja,
     * não faz nada.
     *
     * @param  array<int, array<string, mixed>>  $produtos  as linhas do pedido; `loja_saida_id` diz de onde sai
     * @param  callable(mixed): float  $numero  o mesmo `num_uf` da venda
     */
    public function naVenda(Transaction $venda, array $produtos, ?string $origem, ?string $modo, callable $numero, int $userId): void
    {
        $biz = (int) $venda->business_id;
        if (! $this->ligada($biz)) {
            return;
        }
        $loja = (int) $venda->location_id;
        $porLoja = [];
        foreach ($produtos as $p) {
            $sai = (int) ($p['loja_saida_id'] ?? 0);
            if ($sai > 0 && $sai !== $loja) {
                $q = $numero($p['quantity']) * (empty($p['base_unit_multiplier']) ? 1.0 : (float) $p['base_unit_multiplier']);
                $porLoja[$sai][(int) $p['variation_id']] = ($porLoja[$sai][(int) $p['variation_id']] ?? 0.0) + $q;
            }
        }
        $reserva = $this->reservaDaVenda($biz, $origem, $produtos, $numero);
        if ($reserva !== null) {
            $this->soltar((int) $reserva->id);
            $sai = (int) $reserva->loja_sai;
            if ($sai === $loja) {
                // A cliente veio buscar na loja que guardou: a venda baixa dali e a peça vai na mão.
                DB::table('loja_separacoes')->where('id', $reserva->id)->update(['transaction_id' => $venda->id, 'situacao' => 'entregue', 'entregue_por' => $userId,
                    'entregue_em' => now(), 'updated_at' => now()]);
            } else {
                foreach ($this->itens([(int) $reserva->id])[(int) $reserva->id] as $i) {
                    $porLoja[$sai][$i['variation_id']] = max($porLoja[$sai][$i['variation_id']] ?? 0.0, $i['quantidade']);
                }
                DB::table('loja_separacoes')->where('id', $reserva->id)->update(['situacao' => 'cancelada', 'transaction_id' => $venda->id, 'problema' => 'Virou venda', 'updated_at' => now()]);
            }
        }
        ksort($porLoja);
        foreach ($porLoja as $sai => $pecas) {
            $itens = $this->conferirLivre($biz, $sai, $pecas);
            $transferencia = $this->movimento->levar($biz, $sai, $loja, $itens, 'Peça vendida em outra loja, venda '.$venda->invoice_no, $userId);
            $this->criar($biz, ['origem' => 'venda', 'transaction_id' => $venda->id, 'loja_sai' => $sai, 'loja_vendeu' => $loja, 'contact_id' => $venda->contact_id,
                'modo' => $modo === 'entrega' ? 'entrega' : 'retirada', 'endereco' => $modo === 'entrega' ? $this->endereco($biz, $venda) : null,
                'created_by' => $userId], $itens, (int) $transferencia->id);
        }
    }

    /** Guarda a peça na loja onde ela está, até o prazo, em nome da cliente. */
    public function reservar(int $biz, int $lojaSai, int $lojaPediu, int $contato, int $variacao, float $quantidade, Carbon $prazo, string $modo, ?string $endereco, int $userId): int
    {
        return DB::transaction(function () use ($biz, $lojaSai, $lojaPediu, $contato, $variacao, $quantidade, $prazo, $modo, $endereco, $userId) {
            $itens = $this->conferirLivre($biz, $lojaSai, [$variacao => $quantidade]);

            return $this->criar($biz, ['origem' => 'reserva', 'loja_sai' => $lojaSai, 'loja_vendeu' => $lojaPediu, 'contact_id' => $contato, 'modo' => $modo,
                'endereco' => $modo === 'entrega' ? $endereco : null, 'prazo' => $prazo->toDateString(), 'created_by' => $userId], $itens, null, $prazo->copy()->endOfDay());
        });
    }

    /**
     * As filas das lojas da pessoa: o que ela tem de separar e o que ela vendeu e sai de outra.
     *
     * @param  list<int>  $lojas
     * @return list<array<string, mixed>>
     */
    public function fila(int $biz, array $lojas): array
    {
        $linhas = DB::table('loja_separacoes as s')->leftJoin('transactions as t', 't.id', '=', 's.transaction_id')
            ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 's.contact_id')->where('c.business_id', $biz))
            ->join('business_locations as ls', 'ls.id', '=', 's.loja_sai')->join('business_locations as lv', 'lv.id', '=', 's.loja_vendeu')
            ->where('s.business_id', $biz)->where(fn ($q) => $q->whereIn('s.loja_sai', $lojas)->orWhereIn('s.loja_vendeu', $lojas))
            ->where(fn ($q) => $q->whereIn('s.situacao', self::ABERTAS)->orWhere(fn ($w) => $w->where('s.situacao', 'entregue')->where('s.entregue_em', '>=', now()->subDays(7))))
            ->orderBy('s.id')->limit(300)
            ->get(['s.*', 't.invoice_no', 'c.name as cliente', 'c.mobile', 'ls.name as nome_sai', 'lv.name as nome_vendeu']);
        $itens = $this->itens($linhas->pluck('id')->map(fn ($i) => (int) $i)->all());
        $devolvidas = $this->devolvidas($linhas->whereIn('situacao', self::ABERTAS)->pluck('transaction_id')->filter()->map(fn ($i) => (int) $i)->all());
        $empresa = (string) DB::table('business')->where('id', $biz)->value('name');

        return $linhas->map(fn (object $s) => ['id' => (int) $s->id, 'origem' => (string) $s->origem, 'situacao' => (string) $s->situacao, 'modo' => (string) $s->modo,
            'venda' => $s->invoice_no, 'cliente' => $s->cliente, 'celular' => $s->mobile, 'endereco' => $s->endereco, 'loja_sai' => (string) $s->nome_sai,
            'loja_vendeu' => (string) $s->nome_vendeu, 'minha' => in_array((int) $s->loja_sai, $lojas, true), 'prazo' => $s->prazo,
            'vencida' => $s->origem === 'reserva' && $s->situacao !== 'entregue' && $s->prazo < Carbon::today()->toDateString(), 'problema' => $s->problema,
            'devolvida' => isset($devolvidas[(int) $s->transaction_id]), 'criada_em' => (string) $s->created_at, 'recebido_por' => $s->recebido_por,
            'contact_id' => $s->contact_id === null ? null : (int) $s->contact_id, 'itens' => $itens[(int) $s->id] ?? [],
            'aviso' => sprintf('Olá%s! %s na loja %s da %s.', $s->cliente === null ? '' : ', '.explode(' ', trim((string) $s->cliente))[0],
                $s->modo === 'entrega' ? 'Seu pedido está separado e vai sair para entrega' : 'Seu pedido já pode ser retirado', $s->nome_sai, $empresa)])->values()->all();
    }

    /** Achou e separou as peças. */
    public function pronta(int $biz, int $id, array $lojas, int $userId): void
    {
        $this->abrir($biz, $id, $lojas, function (object $s) use ($userId) {
            $this->gravar($s, ['situacao' => 'pronta', 'problema' => null, 'separada_por' => $userId, 'separada_em' => now()]);
        }, ['separar']);
    }

    /** Não achou a peça na loja: a loja que vendeu fica sabendo e escolhe outra. */
    public function naoAchou(int $biz, int $id, array $lojas, string $problema): void
    {
        $this->abrir($biz, $id, $lojas, fn (object $s) => $this->gravar($s, ['situacao' => 'separar', 'problema' => $problema]));
    }

    /** Entregue à cliente (ou à transportadora). No pedido do site é aqui que o saldo sai da loja. */
    public function entregar(int $biz, int $id, array $lojas, string $recebidoPor, int $userId): void
    {
        $this->abrir($biz, $id, $lojas, function (object $s) use ($biz, $recebidoPor, $userId) {
            if ($s->origem === 'reserva') {
                throw new LojaException('Esta peça está só reservada. Faça a venda para entregar.');
            }
            if ($s->origem === 'site') {
                $venda = DB::table('transactions')->where('business_id', $biz)->where('id', $s->transaction_id)->first(['status', 'invoice_no']);
                if ($venda === null || $venda->status !== 'final') {
                    throw new LojaException('O pedido deste cliente foi cancelado. Não entregue: devolva a peça à prateleira.');
                }
                $this->baixarNaLoja($s, 'Pedido do site entregue pela loja, venda '.$venda->invoice_no, $userId);
            }
            $this->gravar($s, ['situacao' => 'entregue', 'problema' => null, 'recebido_por' => $recebidoPor, 'entregue_por' => $userId, 'entregue_em' => now()]);
        }, ['pronta']);
    }

    /** Desiste da reserva, ou tira o pedido do site desta loja. A venda só se desfaz cancelando a venda. */
    public function cancelar(int $biz, int $id, array $lojas): void
    {
        $this->abrir($biz, $id, $lojas, function (object $s) {
            if ($s->origem === 'venda' && $this->devolvidas([(int) $s->transaction_id]) === []) {
                throw new LojaException('A peça já foi vendida. Para desfazer, cancele a venda; para sair de outro lugar, troque a loja.');
            }
            $this->soltar((int) $s->id);
            $volta = $s->origem === 'venda' ? $this->devolvidasNaLojaQueVendeu($s) : [];
            $this->gravar($s, ['situacao' => 'cancelada'] + ($volta === [] || $this->levarDeVolta($s, $volta, 'Devolvida antes da entrega') ? []
                : ['problema' => 'Devolvida, mas o saldo ficou na loja que vendeu: transfira a peça de volta']));
        }, self::ABERTAS, true);
    }

    /** A peça não estava lá: passa a sair de outra loja. O saldo da primeira volta (a contagem dela dirá se sumiu). */
    public function trocarLoja(int $biz, int $id, int $nova, array $lojas, int $userId): void
    {
        $this->abrir($biz, $id, $lojas, function (object $s) use ($biz, $nova, $userId) {
            if ($nova === (int) $s->loja_sai) {
                throw new LojaException('A peça já sai desta loja. Escolha outra.');
            }
            $pecas = [];
            foreach ($this->itens([(int) $s->id])[(int) $s->id] ?? [] as $i) {
                $pecas[$i['variation_id']] = ($pecas[$i['variation_id']] ?? 0.0) + $i['quantidade'];
            }
            if ($s->origem === 'venda') {
                $itens = $this->conferirLivre($biz, $nova, $pecas);
                // A primeira loja recebe de volta o que tinha passado para a venda; quem perde a peça é a nova.
                $this->movimento->levar($biz, $nova, (int) $s->loja_sai, $itens, 'Troca da loja que entrega a venda', $userId);
            } else {
                $this->soltar((int) $s->id);
                $itens = $this->conferirLivre($biz, $nova, $pecas);
                $this->segurar($s, $nova, $itens, $s->prazo === null ? null : Carbon::parse($s->prazo)->endOfDay());
            }
            $this->gravar($s, ['loja_sai' => $nova, 'situacao' => 'separar', 'problema' => null, 'separada_por' => null, 'separada_em' => null]);
        }, self::ABERTAS, true);
    }

    /**
     * Venda cancelada ou excluída antes da entrega: o saldo voltou para quem vendeu, mas a peça nunca saiu da outra loja.
     * Não segura o cancelamento: se o saldo não puder voltar, a separação fica com o aviso do que falta fazer.
     */
    public function vendaDesfeita(Transaction $venda): void
    {
        if (! Schema::hasTable('loja_separacoes')) {
            return;
        }
        $biz = (int) $venda->business_id;
        foreach (DB::table('loja_separacoes')->where('business_id', $biz)->where('transaction_id', $venda->id)->whereIn('situacao', self::ABERTAS)->get() as $s) {
            $this->soltar((int) $s->id);
            $itens = array_map(fn (array $i) => ['variation_id' => $i['variation_id'], 'quantidade' => $i['quantidade']], $this->itens([(int) $s->id])[(int) $s->id] ?? []);
            $voltou = $s->origem !== 'venda' || $this->levarDeVolta($s, $itens, 'Venda cancelada antes da entrega');
            $this->gravar($s, ['situacao' => 'cancelada', 'problema' => $voltou ? 'Venda cancelada' : 'Venda cancelada, mas o saldo ficou na loja que vendeu: transfira a peça de volta']);
        }
    }

    /** A peça nunca saiu da loja que separa: o saldo volta para ela. Falso = quem vendeu não tem mais o saldo. @param list<array{variation_id: int, quantidade: float}> $itens */
    private function levarDeVolta(object $s, array $itens, string $nota): bool
    {
        try {
            DB::transaction(fn () => $this->movimento->levar((int) $s->business_id, (int) $s->loja_vendeu, (int) $s->loja_sai, $itens, $nota, (int) (auth()->id() ?? $s->created_by)));

            return true;
        } catch (LojaException $e) {
            report($e);

            return false;
        }
    }

    /**
     * O que a devolução pôs no saldo da loja que vendeu (UC-VLOJ-538). O que ela mandou para outra loja, ou deu como perda,
     * já saiu dali.
     *
     * @return list<array{variation_id: int, quantidade: float}>
     */
    private function devolvidasNaLojaQueVendeu(object $s): array
    {
        $voltou = DB::table('devolucao_ocorrencia_itens as i')->join('devolucao_ocorrencias as o', 'o.id', '=', 'i.ocorrencia_id')->join('transaction_sell_lines as l', 'l.id', '=', 'i.transaction_sell_line_id')
            ->where('i.business_id', $s->business_id)->where('o.business_id', $s->business_id)->where('l.transaction_id', $s->transaction_id)->whereNotNull('o.efetivada_em')->whereNull('o.cancelada_em')
            ->where('i.resolucao', DevolucaoOcorrenciaItem::RESOLUCAO_DEVOLVER)->where(fn ($q) => $q->whereNull('i.destino_tipo')->orWhere('i.destino_tipo', DevolucaoOcorrenciaItem::DESTINO_ESTOQUE))
            ->where(fn ($q) => $q->whereNull('i.destino_location_id')->orWhere('i.destino_location_id', $s->loja_vendeu))
            ->groupBy('l.variation_id')->selectRaw('l.variation_id, SUM(i.quantidade) as q')->pluck('q', 'variation_id');
        $itens = [];
        foreach ($this->itens([(int) $s->id])[(int) $s->id] ?? [] as $i) {
            $q = min($i['quantidade'], (float) ($voltou[$i['variation_id']] ?? 0));
            if ($q > 0) {
                $itens[] = ['variation_id' => $i['variation_id'], 'quantidade' => $q];
            }
        }

        return $itens;
    }

    /** Venda com peça ainda não entregue por outra loja: mudar itens deixaria a separação mentindo. */
    public static function temAberta(int $biz, int $vendaId): bool
    {
        return Schema::hasTable('loja_separacoes')
            && DB::table('loja_separacoes')->where('business_id', $biz)->where('transaction_id', $vendaId)->whereIn('situacao', self::ABERTAS)->exists();
    }

    /**
     * @param  array<string, mixed>  $dados
     * @param  list<array{variation_id: int, quantidade: float}>  $itens
     */
    public function criar(int $biz, array $dados, array $itens, ?int $transferencia = null, ?Carbon $ate = null): int
    {
        $id = (int) DB::table('loja_separacoes')->insertGetId($dados + ['business_id' => $biz, 'situacao' => 'separar', 'created_at' => now(), 'updated_at' => now()]);
        $produtos = DB::table('variations')->whereIn('id', array_column($itens, 'variation_id'))->pluck('product_id', 'id');
        foreach ($itens as $i) {
            DB::table('loja_separacao_itens')->insert(['business_id' => $biz, 'separacao_id' => $id, 'product_id' => $produtos[$i['variation_id']],
                'variation_id' => $i['variation_id'], 'quantidade' => $i['quantidade'], 'transferencia_id' => $transferencia]);
        }
        // Sai do próprio local que vendeu: a venda já baixou dali, não há o que segurar.
        if ($dados['origem'] === 'reserva' || ($transferencia === null && (int) $dados['loja_sai'] !== (int) $dados['loja_vendeu'])) {
            $this->segurar((object) ($dados + ['id' => $id, 'business_id' => $biz, 'transaction_id' => null]), (int) $dados['loja_sai'], $itens, $ate);
        }

        return $id;
    }

    /**
     * Recusa o que a loja não tem livre: a última peça reservada para uma cliente não sai para outra.
     *
     * @param  array<int, float>  $pecas  variação => quantidade
     * @return list<array{variation_id: int, quantidade: float}>
     */
    public function conferirLivre(int $biz, int $loja, array $pecas): array
    {
        $naoVende = app(\App\Services\Suprimentos\LocalForaDaVenda::class)->recusa($biz, $loja); // US-ESTOQUE-020
        if ($naoVende !== null) {
            throw new LojaException($naoVende);
        }
        $lojas = $this->lojasDaEmpresa($biz);
        if (! isset($lojas[$loja])) {
            throw new LojaException('Escolha uma loja desta empresa.');
        }
        ksort($pecas);
        // Trava antes de ler: duas vendas ao mesmo tempo não levam a mesma última peça.
        VariationLocationDetails::query()->where('location_id', $loja)->whereIn('variation_id', array_keys($pecas))->orderBy('id')->lockForUpdate()->pluck('id');
        $rede = $this->saldos->ler($biz, [$loja], 1, fn ($q) => $q->whereIn('v.id', array_keys($pecas)));
        $itens = [];
        foreach ($pecas as $variacao => $q) {
            $x = $rede[$variacao] ?? null;
            if ($x === null || $q <= 0) {
                throw new LojaException('Esta peça não controla estoque ou não é desta empresa.');
            }
            if ($x['lojas'][$loja]['livre'] + 0.00001 < $q) {
                throw new LojaException(sprintf('%s: a loja %s tem %s livre e o pedido é de %s.', trim($x['nome'].' '.$x['grade']), $lojas[$loja],
                    MovimentoEntreLojas::qtd(max(0.0, $x['lojas'][$loja]['livre'])), MovimentoEntreLojas::qtd($q)));
            }
            $itens[] = ['variation_id' => (int) $variacao, 'quantidade' => $q];
        }

        return $itens;
    }

    /**
     * O caixa não vende a peça guardada para uma cliente, nem na empresa que vende sem estoque (UC-VLOJ-532). Trava e lê o
     * saldo das peças que têm reserva nesta loja, antes de a venda baixar. Chaves desligadas, ou nada guardado: vazio.
     * A mesma trava atende "Vender peça reservada" desligado (US-SELL-088). A reserva da própria venda, ou da OS que ela
     * fatura (`$os`), não conta.
     *
     * @param  list<int>  $variacoes
     * @param  array<int, float>  $jaLidos  saldo de quem baixou antes desta chamada ({@see antesDosInsumos})
     * @return array<int, array{loja: int, antes: float, guardado: float, naFila: bool}> por variação
     */
    public function guardadas(int $biz, int $loja, array $variacoes, int $venda, int $os = 0, array $jaLidos = []): array
    {
        if ($variacoes === [] || ! $this->seguraReservada($biz)) {
            return [];
        }
        $antes = $jaLidos + $this->saldosTravados($loja, $variacoes);
        // Leitura com trava: enxerga a reserva que outro caixa confirmou depois que esta venda começou.
        $guardado = app(PecaReservada::class)->deOutros($biz, $loja, $variacoes, $venda, $os)->sharedLock()->get(['variation_id', 'qty_reserved']);
        $naFila = $this->guardaParaCliente($biz);
        $saida = [];
        foreach ($guardado as $r) {
            $v = (int) $r->variation_id;
            $saida[$v] ??= ['loja' => $loja, 'antes' => $antes[$v] ?? 0.0, 'guardado' => 0.0, 'naFila' => $naFila];
            $saida[$v]['guardado'] = round($saida[$v]['guardado'] + (float) $r->qty_reserved, 4);
        }

        return $saida;
    }

    /** A venda que passa do disponível é recusada: pelas chaves da loja ou pela escolha da empresa na tela de configuração. */
    public function seguraReservada(int $biz): bool
    {
        return $this->guardaParaCliente($biz) || app(PecaReservada::class)->bloqueia($biz);
    }

    private function guardaParaCliente(int $biz): bool
    {
        return $this->ligada($biz) || $this->regras->ligada($biz, self::CHAVE_SITE);
    }

    /**
     * Saldo dos insumos de adicional antes de a gravação das linhas os baixar (UC-MODIF-16). Trava junto as peças do
     * pedido, para a ordem das travas ser uma só (UC-VLOJ-25).
     *
     * @param  list<int>  $insumos
     * @param  list<int>  $variacoes  as peças do pedido
     * @return array<int, float>
     */
    public function antesDosInsumos(int $biz, int $loja, array $insumos, array $variacoes): array
    {
        if ($insumos === [] || ! $this->seguraReservada($biz)) {
            return [];
        }
        $saldos = $this->saldosTravados($loja, array_values(array_unique(array_merge($variacoes, $insumos))));

        return array_intersect_key($saldos, array_flip($insumos)) + array_fill_keys($insumos, 0.0);
    }

    /** Depois da baixa: o que sobrou na loja tem de cobrir o que está guardado. @param array<int, array{loja: int, antes: float, guardado: float, naFila: bool}> $guardadas */
    public function conferirGuardadas(array $guardadas): void
    {
        foreach ($guardadas as $v => $g) {
            $agora = $this->saldosTravados($g['loja'], [$v])[$v] ?? 0.0;
            if ($agora < $g['antes'] && $agora + 0.00001 < $g['guardado']) {
                $peca = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('v.id', $v)->first(['p.name', 'p.type', 'v.name as grade']);
                $nome = trim(($peca->name ?? 'Peça').' '.(($peca->type ?? '') === 'variable' ? $peca->grade : ''));
                if (! $g['naFila']) {
                    throw new LojaException(sprintf('%s: com esta venda sobrariam %s no estoque desta filial, e a quantidade reservada para outra venda ou OS é %s. Esta empresa não vende peça reservada: diminua a quantidade ou libere a reserva.',
                        $nome, MovimentoEntreLojas::qtd($agora), MovimentoEntreLojas::qtd($g['guardado'])));
                }
                throw new LojaException(sprintf('%s: a loja tem %s e %s guardada para cliente (livre: %s). Veja em Separação.', $nome,
                    MovimentoEntreLojas::qtd($g['antes']), MovimentoEntreLojas::qtd($g['guardado']), MovimentoEntreLojas::qtd(max(0.0, $g['antes'] - $g['guardado']))));
            }
        }
    }

    /** @param  list<int>  $variacoes  @return array<int, float> */
    private function saldosTravados(int $loja, array $variacoes): array
    {
        $ids = DB::table('variation_location_details')->where('location_id', $loja)->whereIn('variation_id', $variacoes)->orderBy('id')->pluck('id');
        $saldos = [];
        foreach (DB::table('variation_location_details')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get(['variation_id', 'qty_available']) as $s) {
            $saldos[(int) $s->variation_id] = round(($saldos[(int) $s->variation_id] ?? 0.0) + (float) $s->qty_available, 4);
        }

        return $saldos;
    }

    /** @return array<int, string> */
    public function lojasDaEmpresa(int $biz): array
    {
        return DB::table('business_locations')->where('business_id', $biz)->where('is_active', 1)->whereNull('deleted_at')
            ->whereNotIn('id', app(\App\Services\Suprimentos\LocalForaDaVenda::class)->locais($biz))->orderBy('name')->pluck('name', 'id')
            ->map(fn ($n) => (string) $n)->all();
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, list<array{variation_id: int, product_id: int, produto: string, grade: string, sku: string, quantidade: float}>>
     */
    public function itens(array $ids): array
    {
        $saida = [];
        foreach (DB::table('loja_separacao_itens as i')->join('products as p', 'p.id', '=', 'i.product_id')->join('variations as v', 'v.id', '=', 'i.variation_id')
            ->whereIn('i.separacao_id', $ids)->orderBy('i.id')->get(['i.separacao_id', 'i.variation_id', 'i.product_id', 'i.quantidade', 'p.name', 'p.type', 'v.name as grade', 'v.sub_sku']) as $i) {
            $saida[(int) $i->separacao_id][] = ['variation_id' => (int) $i->variation_id, 'product_id' => (int) $i->product_id, 'produto' => (string) $i->name,
                'grade' => $i->type === 'variable' ? (string) $i->grade : '', 'sku' => (string) $i->sub_sku, 'quantidade' => (float) $i->quantidade];
        }

        return $saida;
    }

    /** Pedido do site: a reserva acaba e a peça passa para o local do canal, que ficou devendo na venda. */
    private function baixarNaLoja(object $s, string $nota, int $userId): void
    {
        if ((int) $s->loja_sai === (int) $s->loja_vendeu) {
            return;
        }
        $this->soltar((int) $s->id);
        $itens = array_map(fn (array $i) => ['variation_id' => $i['variation_id'], 'quantidade' => $i['quantidade']], $this->itens([(int) $s->id])[(int) $s->id] ?? []);
        $t = $this->movimento->levar((int) $s->business_id, (int) $s->loja_sai, (int) $s->loja_vendeu, $itens, $nota, $userId);
        DB::table('loja_separacao_itens')->where('separacao_id', $s->id)->update(['transferencia_id' => $t->id]);
    }

    /** @param  list<array{variation_id: int, quantidade: float}>  $itens */
    private function segurar(object $s, int $loja, array $itens, ?Carbon $ate): void
    {
        $produtos = DB::table('variations')->whereIn('id', array_column($itens, 'variation_id'))->pluck('product_id', 'id');
        foreach ($itens as $i) {
            $reserva = (int) DB::table('stock_reservations')->insertGetId(['business_id' => $s->business_id, 'transaction_id' => (int) ($s->transaction_id ?? 0),
                'product_id' => $produtos[$i['variation_id']], 'variation_id' => $i['variation_id'], 'location_id' => $loja, 'qty_reserved' => $i['quantidade'],
                'status' => StockReservation::STATUS_ACTIVE, 'expires_at' => $ate, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('loja_separacao_itens')->where('separacao_id', $s->id)->where('variation_id', $i['variation_id'])->update(['reserva_id' => $reserva]);
        }
        $this->canal->reservaMudou((int) $s->business_id, array_map('intval', array_values($produtos->all())));
    }

    private function soltar(int $id): void
    {
        $reservas = DB::table('loja_separacao_itens')->where('separacao_id', $id)->whereNotNull('reserva_id')->pluck('reserva_id');
        DB::table('stock_reservations')->whereIn('id', $reservas)->where('status', StockReservation::STATUS_ACTIVE)->update(['status' => StockReservation::STATUS_RELEASED, 'updated_at' => now()]);
        $itens = DB::table('loja_separacao_itens')->where('separacao_id', $id)->whereNotNull('reserva_id')->get(['business_id', 'product_id']);
        DB::table('loja_separacao_itens')->where('separacao_id', $id)->update(['reserva_id' => null]);
        if ($itens->isNotEmpty()) {
            $this->canal->reservaMudou((int) $itens[0]->business_id, $itens->pluck('product_id')->map(fn ($p) => (int) $p)->all());
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $produtos
     * @param  callable(mixed): float  $numero
     */
    private function reservaDaVenda(int $biz, ?string $origem, array $produtos, callable $numero): ?object
    {
        if ($origem === null || preg_match('/^'.self::ORIGEM.':(\d+)$/', $origem, $m) !== 1) {
            return null;
        }
        $s = DB::table('loja_separacoes')->where('business_id', $biz)->where('id', (int) $m[1])->where('origem', 'reserva')->lockForUpdate()->first();
        if ($s === null || ! in_array($s->situacao, self::ABERTAS, true)) {
            throw new LojaException('Esta reserva já foi vendida ou cancelada.');
        }
        // A venda tem de levar o que foi reservado; peça a mais entra pela loja da venda.
        $vendidas = [];
        foreach ($produtos as $p) {
            $vendidas[(int) $p['variation_id']] = ($vendidas[(int) $p['variation_id']] ?? 0.0) + $numero($p['quantity']);
        }
        foreach ($this->itens([(int) $s->id])[(int) $s->id] ?? [] as $i) {
            if (($vendidas[$i['variation_id']] ?? 0.0) + 0.00001 < $i['quantidade']) {
                throw new LojaException('A peça reservada não está inteira nesta venda. Para vender outra, cancele a reserva.');
            }
        }

        return $s;
    }

    private function endereco(int $biz, Transaction $venda): ?string
    {
        $daVenda = trim((string) $venda->getAttribute('shipping_address'));
        if ($daVenda !== '') {
            return mb_substr($daVenda, 0, 300);
        }
        $c = DB::table('contacts')->where('business_id', $biz)->where('id', $venda->contact_id)->first(['address_line_1', 'address_line_2', 'city', 'state', 'zip_code']);

        return $c === null ? null : (mb_substr(implode(', ', array_filter((array) $c, fn ($v) => trim((string) $v) !== '')), 0, 300) ?: null);
    }

    /**
     * Vendas que a cliente já devolveu inteiras: a peça não deve mais ser separada.
     *
     * @param  list<int>  $vendas
     * @return array<int, bool>
     */
    private function devolvidas(array $vendas): array
    {
        return DB::table('transaction_sell_lines')->whereIn('transaction_id', $vendas)->whereNull('parent_sell_line_id')->groupBy('transaction_id')
            ->havingRaw('SUM(quantity_returned) >= SUM(quantity)')->pluck('transaction_id')->mapWithKeys(fn ($id) => [(int) $id => true])->all();
    }

    /**
     * @param  list<int>  $lojas
     * @param  callable(object): void  $acao
     * @param  list<string>  $situacoes
     */
    private function abrir(int $biz, int $id, array $lojas, callable $acao, array $situacoes = self::ABERTAS, bool $quemVendeuPode = false): void
    {
        DB::transaction(function () use ($biz, $id, $lojas, $acao, $situacoes, $quemVendeuPode) {
            $s = DB::table('loja_separacoes')->where('business_id', $biz)->where('id', $id)->lockForUpdate()->first();
            abort_if($s === null || ! (in_array((int) $s->loja_sai, $lojas, true) || ($quemVendeuPode && in_array((int) $s->loja_vendeu, $lojas, true))), 404);
            abort_unless($this->regras->ligada($biz, $s->origem === 'site' ? self::CHAVE_SITE : self::CHAVE_LOJA), 404);
            if (! in_array($s->situacao, $situacoes, true)) {
                throw new LojaException($s->situacao === 'separar' ? 'Separe a peça antes de entregar.' : 'Alguém já mexeu nesta separação. Atualize a tela.');
            }
            $acao($s);
        });
    }

    /** @param  array<string, mixed>  $dados */
    private function gravar(object $s, array $dados): void
    {
        DB::table('loja_separacoes')->where('id', $s->id)->update($dados + ['updated_at' => now()]);
    }
}

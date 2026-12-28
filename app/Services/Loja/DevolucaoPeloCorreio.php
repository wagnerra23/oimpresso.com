<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\Domain\Devolucao\Services\AprovacaoDaDevolucao;
use App\Domain\Devolucao\Services\DescontoDaVendaNaDevolucao;
use App\Domain\Devolucao\Services\FinanceiroDaDevolucao;
use App\Domain\Devolucao\Services\InspecaoDaDevolucao;
use App\Domain\Devolucao\Services\OcorrenciaDevolucaoVenda;
use App\Domain\Devolucao\Services\PrazoDaTroca;
use App\Exceptions\SellReturnExceedsSold;
use App\Transaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Devolver pelo correio o que comprou no site (caso M35, chave `devolucao_pelo_correio`, UC-VLOJ-440 a 443).
 *
 * Autorizar cria a devolução de sempre em "aguardando": segura as peças da venda e não mexe em estoque nem em dinheiro. A
 * cliente recebe um código e um prazo para postar. Quando o pacote chega, a loja conta o que veio, e só aí a peça entra
 * no estoque da loja que recebeu e o valor é acertado. Veio menos que o combinado: vale o que chegou.
 *
 * O dinheiro no site ou no marketplace não é devolvido daqui: vira uma parcela a pagar no Financeiro e um aviso na tela até
 * alguém fazer o reembolso no canal.
 *
 * Tier 0: empresa sempre explícita; a venda é de loja da pessoa, e quem recebe é a loja dela.
 */
final class DevolucaoPeloCorreio
{
    public const CHAVE = 'devolucao_pelo_correio';

    private const ABERTAS = ['autorizada', 'postada'];

    public function __construct(
        private readonly PedidoDoSite $site,
        private readonly OcorrenciaDevolucaoVenda $ocorrencias,
        private readonly DescontoDaVendaNaDevolucao $desconto,
        private readonly FinanceiroDaDevolucao $financeiro,
        private readonly PrazoDaTroca $prazo,
    ) {}

    /**
     * A compra do site pelo número, com o que ainda pode voltar.
     *
     * @param  list<int>  $lojas
     * @return array{id: int, numero: string, data: string, cliente: ?string, pecas: list<array{linha: int, nome: string, podem_voltar: float}>}
     */
    public function achar(int $biz, string $numero, array $lojas): array
    {
        $v = $this->site->consulta($biz)->leftJoin('contacts as c', 'c.id', '=', 't.contact_id')->whereIn('t.location_id', $lojas)
            ->where(fn ($q) => $q->where('t.invoice_no', $numero)->when(ctype_digit($numero) && strlen($numero) < 10, fn ($w) => $w->orWhere('t.woocommerce_order_id', (int) $numero)))
            ->orderByDesc('t.id')->first(['t.id', 't.invoice_no', 't.transaction_date', 'c.name as cliente']);
        if ($v === null) {
            throw new LojaException('Nenhuma compra do site com este número. Compra feita no balcão se devolve na loja, em Devoluções.');
        }
        $saldos = $this->ocorrencias->saldoPorLinha($biz, (int) $v->id);

        return ['id' => (int) $v->id, 'numero' => (string) $v->invoice_no, 'data' => substr((string) $v->transaction_date, 0, 10), 'cliente' => $v->cliente,
            'pecas' => DB::table('transaction_sell_lines as l')->join('products as p', 'p.id', '=', 'l.product_id')->join('variations as x', 'x.id', '=', 'l.variation_id')
                ->where('l.transaction_id', $v->id)->whereNull('l.parent_sell_line_id')->orderBy('l.id')->get(['l.id', 'p.name', 'p.type', 'x.name as grade'])
                ->map(fn (object $l) => ['linha' => (int) $l->id, 'nome' => trim($l->name.' '.($l->type === 'variable' ? $l->grade : '')), 'podem_voltar' => (float) ($saldos[(int) $l->id]['saldo'] ?? 0)])->values()->all()];
    }

    /**
     * @param  array<int, float>  $pecas  linha da venda => quantidade
     * @param  list<int>  $lojas  as da pessoa
     * @return array{id: int, codigo: string}
     */
    public function autorizar(int $biz, int $vendaId, array $pecas, string $motivo, int $lojaRecebe, Carbon $postarAte, array $lojas, int $userId): array
    {
        return DB::transaction(function () use ($biz, $vendaId, $pecas, $motivo, $lojaRecebe, $postarAte, $lojas, $userId) {
            $venda = Transaction::query()->where('business_id', $biz)->whereIn('location_id', $lojas)->lockForUpdate()->findOrFail($vendaId);
            abort_unless($this->site->consulta($biz)->where('t.id', $vendaId)->exists(), 404);
            $itens = $this->itens($pecas, $motivo, $lojaRecebe);
            $this->prazo->conferir($biz, $venda, $itens);
            $o = $this->esperar($biz, $venda, $itens, $userId);
            do {
                $codigo = 'DC'.random_int(100000, 999999);
            } while (DB::table('loja_devolucoes_correio')->where('business_id', $biz)->where('codigo', $codigo)->exists());
            $id = (int) DB::table('loja_devolucoes_correio')->insertGetId(['business_id' => $biz, 'codigo' => $codigo, 'transaction_id' => $vendaId, 'ocorrencia_id' => $o->id,
                'loja_recebe' => $lojaRecebe, 'postar_ate' => $postarAte->toDateString(), 'situacao' => 'autorizada', 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]);

            return ['id' => $id, 'codigo' => $codigo];
        });
    }

    /** @param  list<int>  $lojas */
    public function postada(int $biz, int $id, string $rastreio, array $lojas): void
    {
        $this->abrir($biz, $id, $lojas, fn (object $d) => $this->gravar($d, ['situacao' => 'postada', 'rastreio' => $rastreio, 'postada_em' => $d->postada_em ?? now()]));
    }

    /**
     * O pacote chegou. Entra no estoque da loja que recebe o que veio de verdade.
     *
     * @param  array<int, float>  $chegou  linha da venda => quantidade contada
     * @param  string  $acerto  `vale` (crédito para a cliente) ou `reembolso` (devolver o dinheiro no canal)
     * @param  list<int>  $lojas
     */
    public function receber(int $biz, int $id, array $chegou, string $acerto, array $lojas, int $userId): void
    {
        $this->abrir($biz, $id, $lojas, function (object $d) use ($biz, $chegou, $acerto, $lojas, $userId) {
            abort_unless(in_array((int) $d->loja_recebe, $lojas, true), 404);
            $venda = Transaction::query()->where('business_id', $biz)->lockForUpdate()->findOrFail($d->transaction_id);
            $combinado = $this->combinado($biz, (int) $d->ocorrencia_id);
            $motivo = 'desistencia';
            $veio = [];
            foreach ($combinado as $c) {
                $q = $chegou[$c['linha']] ?? null;
                if ($q === null || $q < 0 || $q > $c['quantidade'] + 0.00001) {
                    throw new LojaException('Conte as peças do pacote: cada uma vai de zero ao que foi autorizado.');
                }
                $motivo = $c['motivo'] ?? $motivo;
                if ($q > 0) {
                    $veio[$c['linha']] = $q;
                }
            }
            if ($veio === []) {
                throw new LojaException('Nenhuma peça chegou. Se o pacote veio vazio, cancele a autorização.');
            }
            $ocorrencia = (int) $d->ocorrencia_id;
            if (array_filter($combinado, fn (array $c) => abs(($veio[$c['linha']] ?? 0.0) - $c['quantidade']) > 0.00001) !== []) {
                // Veio menos: a espera antiga solta as peças e outra vale pelo que chegou. A autorização já respeitou o prazo.
                $this->ocorrencias->cancelar($biz, $ocorrencia, 'Chegou menos do que o autorizado no '.$d->codigo);
                $ocorrencia = (int) $this->esperar($biz, $venda, $this->itens($veio, $motivo, (int) $d->loja_recebe), $userId)->id;
            }
            // SUPERADMIN: o serviço não depende da sessão; a empresa vem explícita no where.
        $o = DevolucaoOcorrencia::withoutGlobalScopes()->where('business_id', $biz)->findOrFail($ocorrencia);
            $this->financeiro->guardarEscolha($biz, $o, $acerto === 'vale' ? ['opcao' => DevolucaoOcorrencia::FIN_VALE]
                : ['opcao' => DevolucaoOcorrencia::FIN_PARCELA, 'forma' => 'pix', 'vencimento' => now()->addDays(7)->toDateString()]);
            app(AprovacaoDaDevolucao::class)->conferir($biz, $o->refresh());
            app(InspecaoDaDevolucao::class)->conferirCompleta($biz, $o);
            PrecoPagoDaLinha::peloValorPago(fn () => $this->ocorrencias->receber($biz, $ocorrencia));
            $this->gravar($d, ['situacao' => 'recebida', 'ocorrencia_id' => $ocorrencia, 'reembolso_pendente' => $acerto === 'reembolso']);
        });
    }

    /** Desistiu, ou passou do prazo: solta as peças da venda. @param  list<int>  $lojas */
    public function cancelar(int $biz, int $id, array $lojas): void
    {
        $this->abrir($biz, $id, $lojas, function (object $d) use ($biz) {
            // Cancelada antes pela tela de Devoluções: aqui só fecha a autorização.
            if (DB::table('devolucao_ocorrencias')->where('business_id', $biz)->where('id', $d->ocorrencia_id)->value('estado') !== DevolucaoOcorrencia::ESTADO_CANCELADA) {
                $this->ocorrencias->cancelar($biz, (int) $d->ocorrencia_id, 'Autorização de devolução '.$d->codigo.' cancelada');
            }
            $this->gravar($d, ['situacao' => 'cancelada']);
        });
    }

    /** O dinheiro foi devolvido no site ou no marketplace. @param  list<int>  $lojas */
    public function reembolsada(int $biz, int $id, array $lojas): void
    {
        $feito = DB::table('loja_devolucoes_correio')->where('business_id', $biz)->where('id', $id)->whereIn('loja_recebe', $lojas)->where('reembolso_pendente', 1)
            ->update(['reembolso_pendente' => 0, 'updated_at' => now()]);
        abort_if($feito === 0, 404);
    }

    /**
     * @param  list<int>  $lojas
     * @return list<array<string, mixed>> abertas e reembolso por fazer primeiro
     */
    public function lista(int $biz, array $lojas): array
    {
        $empresa = (string) DB::table('business')->where('id', $biz)->value('name');

        return DB::table('loja_devolucoes_correio as d')->join('transactions as t', 't.id', '=', 'd.transaction_id')->join('business_locations as l', 'l.id', '=', 'd.loja_recebe')
            ->leftJoin('contacts as c', 'c.id', '=', 't.contact_id')->leftJoin('devolucao_ocorrencias as o', 'o.id', '=', 'd.ocorrencia_id')->where('d.business_id', $biz)
            ->where(fn ($q) => $q->whereIn('d.loja_recebe', $lojas)->orWhereIn('t.location_id', $lojas))
            ->orderByRaw("d.situacao IN ('autorizada', 'postada') DESC, d.reembolso_pendente DESC")->orderByDesc('d.id')->limit(100)
            ->get(['d.*', 't.invoice_no', 'c.name as cliente', 'c.mobile', 'l.name as loja', 'l.landmark', 'l.city', 'l.state', 'l.zip_code', 'o.total'])
            ->map(function (object $d) use ($biz, $lojas, $empresa) {
                $ate = Carbon::parse($d->postar_ate)->format('d/m/Y');
                $endereco = implode(', ', array_filter([$d->landmark, $d->city, $d->state, $d->zip_code]));

                return ['id' => (int) $d->id, 'codigo' => (string) $d->codigo, 'venda' => (string) $d->invoice_no, 'cliente' => $d->cliente, 'celular' => $d->mobile, 'loja' => (string) $d->loja,
                    'situacao' => (string) $d->situacao, 'postar_ate' => (string) $d->postar_ate, 'atrasada' => $d->situacao === 'autorizada' && $d->postar_ate < Carbon::today()->toDateString(),
                    'rastreio' => $d->rastreio, 'recebo' => in_array((int) $d->loja_recebe, $lojas, true), 'reembolso_pendente' => (bool) $d->reembolso_pendente, 'valor' => round((float) $d->total, 2),
                    'pecas' => $this->combinado($biz, (int) $d->ocorrencia_id),
                    'aviso' => "Olá! A devolução da sua compra {$d->invoice_no} na {$empresa} foi autorizada. Poste até {$ate}, com o código {$d->codigo} escrito no pacote, para: {$d->loja}"
                        .($endereco === '' ? '.' : ", {$endereco}.").' Depois de postar, mande o código de rastreio por aqui.'];
            })->values()->all();
    }

    /** @param  list<array<string, mixed>>  $itens */
    private function esperar(int $biz, Transaction $venda, array $itens, int $userId): DevolucaoOcorrencia
    {
        $pct = $this->desconto->percentual($venda);
        if ($pct === null) {
            throw new LojaException('O desconto gravado nesta venda não dá para ler. Registre a devolução pela tela de Devoluções.');
        }
        $o = PrecoPagoDaLinha::peloValorPago(fn () => $this->ocorrencias->criarRascunho($biz, (int) $venda->id, $itens, ['desconto_tipo' => 'percentage', 'desconto_valor' => $pct,
            'motivo_geral' => 'Devolução pelo correio', 'canal' => DevolucaoOcorrencia::CANAL_TELA, 'created_by' => $userId]));

        return $this->ocorrencias->confirmar($biz, (int) $o->id);
    }

    /**
     * @param  array<int, float>  $pecas
     * @return list<array{sell_line_id: int, quantidade: float, resolucao: string, motivo: string, destino_tipo: string, destino_location_id: int}>
     */
    private function itens(array $pecas, string $motivo, int $loja): array
    {
        $itens = [];
        foreach ($pecas as $linha => $q) {
            if ($q > 0) {
                $itens[] = ['sell_line_id' => (int) $linha, 'quantidade' => $q, 'resolucao' => 'devolver', 'motivo' => $motivo, 'destino_tipo' => 'estoque', 'destino_location_id' => $loja];
            }
        }

        return $itens === [] ? throw new LojaException('Escolha a peça que vai voltar.') : $itens;
    }

    /** @return list<array{linha: int, nome: string, quantidade: float, motivo: ?string}> */
    private function combinado(int $biz, int $ocorrencia): array
    {
        return DB::table('devolucao_ocorrencia_itens as i')->join('transaction_sell_lines as l', 'l.id', '=', 'i.transaction_sell_line_id')->join('products as p', 'p.id', '=', 'l.product_id')
            ->join('variations as v', 'v.id', '=', 'l.variation_id')->where('i.business_id', $biz)->where('i.ocorrencia_id', $ocorrencia)->orderBy('i.id')
            ->get(['l.id', 'i.quantidade', 'i.motivo', 'p.name', 'p.type', 'v.name as grade'])
            ->map(fn (object $i) => ['linha' => (int) $i->id, 'nome' => trim($i->name.' '.($i->type === 'variable' ? $i->grade : '')), 'quantidade' => (float) $i->quantidade, 'motivo' => $i->motivo])->values()->all();
    }

    /**
     * @param  list<int>  $lojas
     * @param  callable(object): void  $acao
     */
    private function abrir(int $biz, int $id, array $lojas, callable $acao): void
    {
        DB::transaction(function () use ($biz, $id, $lojas, $acao) {
            $d = DB::table('loja_devolucoes_correio')->where('business_id', $biz)->where('id', $id)->lockForUpdate()->first();
            abort_if($d === null, 404);
            $daVenda = (int) DB::table('transactions')->where('id', $d->transaction_id)->value('location_id');
            abort_if(array_intersect([(int) $d->loja_recebe, $daVenda], $lojas) === [], 404);
            if (! in_array($d->situacao, self::ABERTAS, true)) {
                throw new LojaException('Esta devolução já foi recebida ou cancelada.');
            }
            try {
                $acao($d);
            } catch (SellReturnExceedsSold $e) {
                throw new LojaException($e->getMessage(), 0, $e);
            }
        });
    }

    /** @param  array<string, mixed>  $dados */
    private function gravar(object $d, array $dados): void
    {
        DB::table('loja_devolucoes_correio')->where('id', $d->id)->update($dados + ['updated_at' => now()]);
    }
}

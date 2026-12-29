<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Domain\Devolucao\Exceptions\ConsignacaoRecusada;
use App\Services\Loja\Condicional;
use App\Services\Loja\LojaException;
use App\Services\Loja\PedidosDaLoja;
use App\Services\Loja\RegrasDaLoja;
use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Quem espera um tamanho em falta (US-ESTOQUE-090). A fila é a ordem em que pediram; a peça chegou quando o saldo de venda da
 * loja cobre a vez da pessoa, venha de compra, transferência, devolução ou acerto. Nada é enviado: a tela abre a conversa pronta.
 *
 * "Guardar" cria a reserva que já existe (PedidosDaLoja), que tira a peça do saldo de venda e a devolve quando o prazo vence.
 * Quem perdeu o prazo sai da vez, e a peça passa para a próxima. Não é o AvisoDeTamanho, que fala da grade furada da loja.
 */
final class EsperaDoTamanho extends Assunto
{
    public const REGRA = 'espera_do_tamanho';

    private const TABELA = 'loja_espera_tamanho';

    private const DIAS_PARA_RESPONDER = 3;

    /** O que já terminou fica na lista por este tempo. */
    private const DIAS_NA_LISTA = 90;

    private const SELOS = ['chegou' => ['Chegou, avisar', 'warning'], 'avisada' => ['Avisada', 'success'], 'guardada' => ['Guardada', 'success'], 'esperando' => ['Esperando', 'neutral'],
        'comprou' => ['Comprou', 'success'], 'passou' => ['Passou o prazo', 'destructive'], 'cancelada' => ['Reserva cancelada', 'neutral']];

    public function __construct(
        private readonly RegrasDeSuprimentos $regras,
        private readonly RegrasDaLoja $daLoja,
    ) {}

    public function regra(): string
    {
        return self::REGRA;
    }

    public function titulo(): string
    {
        return 'Quem espera o tamanho';
    }

    public function explica(): string
    {
        return 'Anote quem quer uma peça em falta. Quando ela chega, a lista mostra quem avisar, na ordem em que pediram. O sistema não manda mensagem: abra a conversa e envie.';
    }

    public function permissaoDeVer(): string
    {
        return 'sell.create';
    }

    public function permissaoDeMudar(): string
    {
        return 'sell.create';
    }

    public function botao(): string
    {
        return 'Anotar pedido';
    }

    public function campos(Contexto $c): array
    {
        return ['cliente' => ['rotulo' => 'Cliente', 'tipo' => 'cliente'], 'produto' => ['rotulo' => 'Peça e tamanho', 'tipo' => 'produto'],
            'local' => ['rotulo' => 'Loja', 'tipo' => 'local'], 'quantidade' => ['rotulo' => 'Quantidade', 'tipo' => 'numero', 'inicial' => 1]];
    }

    public function colunas(): array
    {
        return ['cliente' => ['Cliente', 'texto'], 'peca' => ['Peça', 'texto'], 'loja' => ['Loja', 'texto'], 'quantidade' => ['Quer', 'qtd'], 'desde' => ['Pediu em', 'data'],
            'situacao' => ['Situação', 'selo'], 'ate' => ['Guardada até', 'data'], 'livre' => ['Livre para os outros', 'qtd'], 'conversa' => ['Conversa', 'conversa']];
    }

    public function acoes(Contexto $c): array
    {
        return [
            'guardar' => ['rotulo' => 'Guardar', 'confirma' => 'A peça sai do saldo de venda e fica reservada para esta pessoa. Se ela não vier até o prazo, volta para a loja e a próxima da fila aparece.'],
            'avisei' => ['rotulo' => 'Avisei', 'confirma' => 'Marca que a pessoa foi avisada hoje.'],
            'tirar' => ['rotulo' => 'Tirar da fila', 'confirma' => 'A pessoa não quer mais a peça.'],
        ];
    }

    public function numeros(Contexto $c): array
    {
        $fila = $this->fila($c);
        $quantos = fn (string $estado) => $fila->where('estado', $estado)->count();

        return [
            ['rotulo' => 'Chegou, avisar', 'valor' => $quantos('chegou'), 'tipo' => 'qtd'],
            ['rotulo' => 'Peças guardadas', 'valor' => (float) $fila->where('estado', 'guardada')->sum(fn ($x) => (float) $x->quantidade), 'tipo' => 'qtd'],
            ['rotulo' => 'Esperando', 'valor' => $quantos('esperando'), 'tipo' => 'qtd'],
            ['rotulo' => 'Venda recuperada', 'valor' => round((float) $fila->where('estado', 'comprou')->sum(fn ($x) => (float) $x->valor), 2), 'tipo' => 'dinheiro', 'nota' => 'Em '.self::DIAS_NA_LISTA.' dias'],
        ];
    }

    public function linhas(Contexto $c): iterable
    {
        $guarda = $this->daLoja->ligada($c->empresa, 'reserva_com_sinal');
        $ordem = array_flip(array_keys(self::SELOS));

        return $this->fila($c)->sortBy(fn ($x) => [$ordem[$x->estado], $x->id])->values()->map(fn ($x) => [
            'id' => $x->id, 'cliente' => $x->cliente, 'peca' => $x->peca, 'loja' => $x->loja, 'quantidade' => (float) $x->quantidade, 'desde' => substr((string) $x->created_at, 0, 10),
            'situacao' => self::SELOS[$x->estado], 'ate' => $x->estado === 'guardada' ? $x->devolver_ate : null, 'livre' => $x->livre,
            'conversa' => in_array($x->estado, ['chegou', 'avisada', 'guardada'], true) ? [(string) $x->celular, self::texto($x)] : null,
            'acoes' => match ($x->estado) {
                'chegou' => [...($guarda ? ['guardar'] : []), 'avisei', 'tirar'],
                'avisada' => [...($guarda ? ['guardar'] : []), 'tirar'],
                'guardada' => $x->avisado_em === null ? ['avisei'] : [],
                'esperando' => ['tirar'],
                default => [],
            },
        ]);
    }

    public function gravar(Contexto $c, array $d): string
    {
        if ($d['quantidade'] <= 0) {
            $this->recusar('A quantidade precisa ser maior que zero.');
        }
        if (DB::table('contacts')->where('id', $d['cliente'])->where('is_default', 1)->exists()) {
            $this->recusar('Escolha um cliente com cadastro, para ter a quem avisar.');
        }
        if (! DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('v.id', $d['produto'])->where('p.enable_stock', 1)->exists()) {
            $this->recusar('Este produto não controla estoque, então nunca falta.');
        }
        $naFila = $this->fila($c, (int) $d['local'], (int) $d['produto'])->contains(fn ($x) => (int) $x->contact_id === $d['cliente'] && in_array($x->estado, ['chegou', 'avisada', 'guardada', 'esperando'], true));
        if ($naFila) {
            $this->recusar('Este cliente já está na fila desta peça.');
        }
        DB::table(self::TABELA)->insert(['business_id' => $c->empresa, 'location_id' => $d['local'], 'contact_id' => $d['cliente'], 'variation_id' => $d['produto'], 'quantidade' => $d['quantidade'],
            'created_by' => $c->usuario->id, 'created_at' => now(), 'updated_at' => now()]);

        return 'Anotado. Quando a peça chegar, o nome aparece aqui.';
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        $r = $this->registro(self::TABELA, $c, $id);
        $c->podeFilial((int) $r->location_id) || $this->recusar('Você não cuida desta loja.');
        $x = $this->fila($c, (int) $r->location_id, (int) $r->variation_id)->firstWhere('id', $r->id) ?? $this->recusar('Esta pessoa já saiu da fila. Atualize a tela.');
        $gravar = fn (array $com) => DB::table(self::TABELA)->where('id', $x->id)->update($com + ['updated_at' => now()]);

        if ($acao === 'tirar') {
            in_array($x->estado, ['chegou', 'avisada', 'esperando'], true) || $this->recusar('Esta peça já está reservada. Cancele a reserva em Reservas e pedidos.');
            $gravar(['encerrado_em' => now()]);

            return 'Saiu da fila.';
        }
        if ($acao === 'avisei') {
            in_array($x->estado, ['chegou', 'avisada', 'guardada'], true) || $this->recusar('A peça ainda não chegou para esta pessoa.');
            if ($x->avisado_em === null) {
                $gravar(['avisado_em' => now(), 'avisado_por' => $c->usuario->id]);
            }

            return 'Marcado como avisado.';
        }

        $x->estado !== 'guardada' || $this->recusar('Esta peça já está guardada para esta pessoa.');
        in_array($x->estado, ['chegou', 'avisada'], true) || $this->recusar('Ainda não chegou peça para esta pessoa. A fila segue a ordem dos pedidos.');
        $variacao = (int) $x->variation_id;
        $reservas = app(PedidosDaLoja::class); // só aqui: o menu monta este controle em toda tela
        try {
            $reserva = $reservas->criar($c->empresa, [
                'contact_id' => (int) $x->contact_id, 'location_id' => (int) $x->location_id, 'devolver_ate' => $reservas->prazoPadrao($c->empresa), 'origem' => 'balcao', 'entrega' => 'retirada',
                'observacao' => 'Esperava esta peça', 'chave' => 'espera-'.$x->id, 'itens' => [['variation_id' => $variacao, 'quantidade' => (float) $x->quantidade,
                    'preco_unitario' => (float) (app(Condicional::class)->precos($c->empresa, (int) $x->location_id, [$variacao], (int) $x->contact_id)[$variacao] ?? 0)]],
            ], (int) $c->usuario->id);
        } catch (ConsignacaoRecusada|LojaException $e) {
            $this->recusar($e->getMessage());
        }
        $gravar(['remessa_id' => $reserva->id]);

        return "Guardada na reserva {$reserva->numero}. Avise a pessoa.";
    }

    /**
     * A fila com a vez de cada um. O saldo de venda cobre as pessoas em ordem; quando não cobre uma, ninguém passa na frente dela.
     *
     * @return Collection<int, \stdClass>
     */
    private function fila(Contexto $c, ?int $loja = null, ?int $variacao = null): Collection
    {
        $linhas = Listas::comProduto(DB::table(self::TABELA.' as x'), $c->empresa, 'x.variation_id')
            ->join('contacts as k', 'k.id', '=', 'x.contact_id')->join('business_locations as f', 'f.id', '=', 'x.location_id')
            ->leftJoin('loja_pedidos as r', fn ($j) => $j->on('r.remessa_id', '=', 'x.remessa_id')->on('r.business_id', '=', 'x.business_id'))
            ->leftJoin('consignacao_remessas as m', fn ($j) => $j->on('m.id', '=', 'x.remessa_id')->on('m.business_id', '=', 'x.business_id'))
            ->where('x.business_id', $c->empresa)->where('k.business_id', $c->empresa)->whereNull('x.encerrado_em')
            ->when($c->filiais !== null, fn ($q) => $q->whereIn('x.location_id', $c->filiais))
            ->when($loja !== null, fn ($q) => $q->where('x.location_id', $loja))->when($variacao !== null, fn ($q) => $q->where('x.variation_id', $variacao))
            ->where(fn ($q) => $q->where('x.created_at', '>=', now()->subDays(self::DIAS_NA_LISTA))->orWhere(fn ($y) => $y->whereNull('x.remessa_id')->whereNull('x.avisado_em'))->orWhereIn('r.etapa', ['reservado', 'separado']))
            ->orderBy('x.id')->limit(3000)
            ->selectRaw('x.*, k.name as cliente, k.mobile as celular, f.name as loja, r.etapa, m.devolver_ate, '.Listas::produto().' as peca, '
                .'(SELECT SUM(i.quantidade * i.preco_unitario) FROM consignacao_remessa_itens i WHERE i.remessa_id = x.remessa_id AND i.business_id = x.business_id) as valor')->get();

        $livre = DB::table('variation_location_details')->whereIn('variation_id', $linhas->pluck('variation_id')->unique())->whereIn('location_id', $linhas->pluck('location_id')->unique())
            ->get(['variation_id', 'location_id', 'qty_available'])->mapWithKeys(fn ($s) => ["{$s->location_id}-{$s->variation_id}" => max(0.0, (float) $s->qty_available)])->all();
        $dias = $this->regras->valor($c->empresa, self::REGRA);
        $prazo = Carbon::now()->subDays(is_int($dias) && $dias > 0 ? $dias : self::DIAS_PARA_RESPONDER);
        $parou = [];
        foreach ($linhas as $x) {
            $vez = "{$x->location_id}-{$x->variation_id}";
            $x->estado = match (true) {
                $x->remessa_id !== null => match ($x->etapa) {
                    'saiu', 'entregue' => 'comprou', 'vencido' => 'passou', 'cancelado' => 'cancelada', default => 'guardada',
                },
                $x->avisado_em !== null && Carbon::parse($x->avisado_em)->lt($prazo) => 'passou',
                default => 'esperando',
            };
            if ($x->estado !== 'esperando' || isset($parou[$vez])) {
                continue;
            }
            if (($livre[$vez] ?? 0.0) + 0.00005 < (float) $x->quantidade) {
                $parou[$vez] = true;

                continue;
            }
            $livre[$vez] = round($livre[$vez] - (float) $x->quantidade, 4);
            $x->estado = $x->avisado_em === null ? 'chegou' : 'avisada';
        }

        return $linhas->each(fn ($x) => $x->livre = $livre["{$x->location_id}-{$x->variation_id}"] ?? 0.0);
    }

    private static function texto(\stdClass $x): string
    {
        $oi = 'Oi, '.explode(' ', trim((string) $x->cliente))[0]."! Aqui é da {$x->loja}. ";

        return $oi.($x->estado === 'guardada'
            ? "A peça que você esperava chegou: {$x->peca}. Está guardada para você".($x->devolver_ate === null ? '.' : ' até '.Carbon::parse($x->devolver_ate)->format('d/m/Y').'.')
            : "A peça que você esperava chegou: {$x->peca}. Quer que eu guarde para você?");
    }
}

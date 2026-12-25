<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Contact;
use App\Contracts\Financeiro\ReceitaAvulsa;
use App\Domain\Devolucao\Exceptions\ConsignacaoRecusada;
use App\Domain\Devolucao\Models\ConsignacaoRemessa;
use App\Domain\Devolucao\Services\ConsignacaoDaVenda;
use App\Events\TransactionPaymentAdded;
use App\Services\Sells\TurnoDoCaixa;
use App\TransactionPayment;
use App\Utils\ContactUtil;
use App\Utils\TransactionUtil;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Reserva com sinal (chave `reserva_com_sinal`) e pedido de WhatsApp/Instagram (chave `pedido_online`), UC-VLOJ-350 a 357.
 *
 * As duas são a mesma coisa: peça guardada para um cliente, com prazo, que vira venda quando ele busca ou recebe. A peça
 * é a remessa de tipo `reserva` (ConsignacaoDaVenda): sai do saldo de venda ao reservar e volta ao cancelar.
 *
 * SINAL. Entra no saldo do cliente (contacts.balance), como o adiantamento que já existia, e a venda o consome. No
 * cancelamento a loja escolhe: fica de crédito, devolve ou retém. Quem venceu sozinho fica de crédito: a loja decide depois.
 * O dinheiro passa pelo turno aberto de quem recebeu ou devolveu; só o retido vira receita sem venda (UC-VLOJ-542 e 543).
 *
 * Nada é enviado: a mensagem ao cliente é texto para copiar. Tier 0: a empresa é sempre explícita.
 */
final class PedidosDaLoja
{
    public const ORIGENS = ['balcao' => 'Balcão', 'whatsapp' => 'WhatsApp', 'instagram' => 'Instagram', 'catalogo' => 'Catálogo', self::DO_TERMINAL => 'Autoatendimento'];

    /** Nasce no terminal (PedidoDoTerminal), nunca digitado nesta tela. */
    public const DO_TERMINAL = 'autoatendimento';

    public const ETAPAS = ['reservado' => 'Reservado', 'separado' => 'Separado', 'saiu' => 'Saiu para entrega', 'entregue' => 'Entregue', 'cancelado' => 'Cancelado', 'vencido' => 'Vencido'];

    public const FORMAS = ['pix' => 'Pix', 'dinheiro' => 'Dinheiro', 'cartao' => 'Cartão', 'prazo' => 'A prazo', 'credito' => 'Crédito do cliente'];

    /** O sinal entra por estas; o método é o mesmo da venda. */
    public const FORMAS_DO_SINAL = ['pix' => 'custom_pay_1', 'dinheiro' => 'cash', 'cartao' => 'card'];

    private const PRAZO_PADRAO = 7;

    public function __construct(
        private readonly RegrasDaLoja $regras,
        private readonly ConsignacaoDaVenda $pecas,
        private readonly TransactionUtil $util,
        private readonly ContactUtil $contatos,
        private readonly TurnoDoCaixa $turno,
        private readonly ReceitaAvulsa $receitas,
    ) {}

    public function ligada(int $biz): bool
    {
        return $this->regras->ligada($biz, 'reserva_com_sinal') || $this->regras->ligada($biz, 'pedido_online');
    }

    /** @return array<string, string> balcão exige a chave da reserva; as outras, a do pedido */
    public function origens(int $biz): array
    {
        $reserva = $this->regras->ligada($biz, 'reserva_com_sinal');
        $online = $this->regras->ligada($biz, 'pedido_online');

        return array_filter(self::ORIGENS, fn (string $o) => $o !== self::DO_TERMINAL && ($o === 'balcao' ? $reserva : $online), ARRAY_FILTER_USE_KEY);
    }

    public function prazoPadrao(int $biz): string
    {
        $dias = $this->regras->valor($biz, 'reserva_com_sinal');

        return Carbon::today()->addDays(is_int($dias) && $dias > 0 ? min($dias, 365) : self::PRAZO_PADRAO)->toDateString();
    }

    /**
     * @param  array{contact_id?:?int, cliente?:?array{nome:string, celular:string}, location_id:int, devolver_ate:?string, vendedora_id?:?int,
     *               observacao?:?string, chave?:?string, origem:string, entrega:string, endereco?:?string, frete?:?float, forma_combinada?:?string,
     *               sinal?:?float, sinal_forma?:?string, itens:list<array{variation_id:int, quantidade:float, preco_unitario:float}>}  $d
     */
    public function criar(int $biz, array $d, int $userId): ConsignacaoRemessa
    {
        if (! array_key_exists($d['origem'], $this->origens($biz))) {
            throw new ConsignacaoRecusada('Esta origem não está ligada nesta empresa.');
        }
        $sinal = round((float) ($d['sinal'] ?? 0), 2);
        $entrega = $d['entrega'] === 'entrega';
        $frete = $entrega ? round(max(0.0, (float) ($d['frete'] ?? 0)), 2) : 0.0;
        if ($entrega && trim((string) ($d['endereco'] ?? '')) === '') {
            throw new ConsignacaoRecusada('Informe o endereço da entrega.');
        }
        if ($sinal > 0 && ! isset(self::FORMAS_DO_SINAL[$d['sinal_forma'] ?? ''])) {
            throw new ConsignacaoRecusada('Escolha como o sinal foi pago.');
        }
        $total = round(array_sum(array_map(fn (array $i) => $i['quantidade'] * $i['preco_unitario'], $d['itens'])) + $frete, 2);
        if ($sinal > $total) {
            throw new ConsignacaoRecusada('O sinal passa do total da reserva.');
        }

        return ConsignacaoDaVenda::umPorVez($biz, function () use ($biz, $d, $userId, $sinal, $entrega, $frete) {
            $contato = ! empty($d['contact_id']) ? (int) $d['contact_id'] : $this->clienteDaConversa($biz, $d['cliente'] ?? null, $userId);
            $remessa = $this->pecas->criarRemessa($biz, [
                'tipo' => ConsignacaoRemessa::TIPO_RESERVA, 'contact_id' => $contato, 'location_id' => $d['location_id'], 'devolver_ate' => $d['devolver_ate'],
                'vendedora_id' => $d['vendedora_id'] ?? null, 'observacao' => $d['observacao'] ?? null, 'chave' => $d['chave'] ?? null, 'itens' => $d['itens'],
            ], $userId);
            if (DB::table('loja_pedidos')->where('business_id', $biz)->where('remessa_id', $remessa->id)->exists()) {
                return $remessa; // o mesmo envio de novo: nem peça nem sinal duas vezes
            }
            $pagamento = $sinal > 0 ? $this->dinheiro($biz, $contato, $sinal, self::FORMAS_DO_SINAL[$d['sinal_forma']], 'credit', 'Sinal da reserva '.$remessa->numero, $userId) : null;
            DB::table('loja_pedidos')->insert([
                'business_id' => $biz, 'remessa_id' => $remessa->id, 'origem' => $d['origem'], 'etapa' => 'reservado', 'entrega' => $entrega ? 'entrega' : 'retirada',
                'endereco' => $entrega ? mb_substr(trim((string) $d['endereco']), 0, 300) : null, 'frete' => $frete, 'forma_combinada' => $d['forma_combinada'] ?? null,
                'sinal' => $sinal, 'sinal_forma' => $sinal > 0 ? $d['sinal_forma'] : null, 'sinal_pagamento_id' => $pagamento?->id,
                'sinal_turno_id' => $sinal > 0 ? $this->turno->semVenda($biz, $userId, self::FORMAS_DO_SINAL[$d['sinal_forma']], $sinal, true) : null, 'created_at' => now(), 'updated_at' => now(),
            ]);

            return $remessa;
        });
    }

    public function separar(int $biz, int $id): void
    {
        DB::transaction(function () use ($biz, $id) {
            $this->naEtapa($this->pedido($biz, $id), ['reservado'], 'Só reserva ainda não separada pode ser separada.');
            $this->gravar($id, ['etapa' => 'separado']);
        });
    }

    /**
     * O cliente buscou, ou o pedido saiu para entrega: tudo vira venda, abatendo o sinal.
     *
     * @param  bool  $semCaixa  pago no terminal, sem ninguém no caixa: não entra no turno de quem ligou o terminal nem dá comissão a ele
     * @return array{venda_id: int, abatido: float}
     */
    public function concluir(int $biz, int $id, string $forma, ?string $vencimento, ?string $chave, int $userId, bool $semCaixa = false): array
    {
        return ConsignacaoDaVenda::umPorVez($biz, function () use ($biz, $id, $forma, $vencimento, $chave, $userId, $semCaixa) {
            $p = $this->pedido($biz, $id);
            if ($p->venda_id !== null && in_array($p->etapa, ['saiu', 'entregue'], true)) {
                return ['venda_id' => (int) $p->venda_id, 'abatido' => (float) $p->sinal]; // clique duplo
            }
            $this->naEtapa($p, ['reservado', 'separado'], 'Esta reserva já foi concluída ou cancelada.');
            $remessa = $this->pecas->remessa($biz, $id, true);
            $sinal = $this->sinalNoSaldo($biz, (int) $remessa->contact_id, (float) $p->sinal);
            $vaiEntregar = $p->entrega === 'entrega';
            $acerto = $this->pecas->fecharAcerto($biz, $id, [
                'itens' => DB::table('consignacao_remessa_itens')->where('business_id', $biz)->where('remessa_id', $id)->get()
                    ->map(fn (object $i) => ['item_id' => (int) $i->id, 'vendeu' => round((float) $i->quantidade - (float) $i->quantidade_vendida - (float) $i->quantidade_devolvida, 4), 'volta' => 0.0])
                    ->values()->all(),
                'forma' => $forma, 'vencimento' => $vencimento, 'chave' => $chave,
                'venda' => ['abater' => $sinal, 'frete' => (float) $p->frete, 'endereco' => $p->endereco, 'envio' => $vaiEntregar ? 'shipped' : null, 'sem_caixa' => $semCaixa],
            ], $userId);
            $this->gravar($id, ['etapa' => $vaiEntregar ? 'saiu' : 'entregue', 'entregue_em' => $vaiEntregar ? null : now(), 'venda_id' => $acerto->acumulador_transaction_id,
                'acerto_id' => $acerto->id, 'sinal_destino' => $sinal > 0 ? 'venda' : null]);

            return ['venda_id' => (int) $acerto->acumulador_transaction_id, 'abatido' => $sinal];
        });
    }

    public function entregue(int $biz, int $id): void
    {
        DB::transaction(function () use ($biz, $id) {
            $p = $this->pedido($biz, $id);
            $this->naEtapa($p, ['saiu'], 'Só pedido que saiu para entrega pode ser marcado como entregue.');
            DB::table('transactions')->where('business_id', $biz)->where('id', $p->venda_id)->update(['shipping_status' => 'delivered']);
            $this->gravar($id, ['etapa' => 'entregue', 'entregue_em' => now()]);
        });
    }

    /** A entrega voltou, ou concluiu por engano: a venda some, a peça volta a ficar reservada e o sinal volta ao saldo. */
    public function desfazer(int $biz, int $id, string $motivo): void
    {
        DB::transaction(function () use ($biz, $id, $motivo) {
            $p = $this->pedido($biz, $id);
            $this->naEtapa($p, ['saiu', 'entregue'], 'Esta reserva ainda não virou venda.');
            $this->pecas->cancelarAcerto($biz, (int) $p->acerto_id, $motivo);
            $this->gravar($id, ['etapa' => 'separado', 'entregue_em' => null, 'venda_id' => null, 'acerto_id' => null, 'sinal_destino' => null]);
        });
    }

    /** Cancela: a peça volta ao saldo e o sinal vai para onde a loja escolheu. */
    public function cancelar(int $biz, int $id, string $destino, ?string $forma, int $userId, string $etapa = 'cancelado'): void
    {
        ConsignacaoDaVenda::umPorVez($biz, function () use ($biz, $id, $destino, $forma, $userId, $etapa) {
            $p = $this->pedido($biz, $id);
            $this->naEtapa($p, ['reservado', 'separado'], 'Só reserva que ainda não virou venda pode ser cancelada.');
            $this->pecas->cancelarRemessa($biz, $id);
            $this->gravar($id, ['etapa' => $etapa, 'sinal_destino' => (float) $p->sinal > 0 ? 'credito' : null]);
            if ($destino !== 'credito') {
                $this->destinoDoSinal($biz, $id, $destino, $forma, $userId);
            }
        });
    }

    /** Sinal que ficou de crédito (cancelada ou vencida) e que a loja agora devolve ou retém. */
    public function destinoDoSinal(int $biz, int $id, string $destino, ?string $forma, int $userId): void
    {
        DB::transaction(function () use ($biz, $id, $destino, $forma, $userId) {
            $p = $this->pedido($biz, $id);
            $this->naEtapa($p, ['cancelado', 'vencido'], 'Cancele a reserva antes de decidir o sinal.');
            if ((float) $p->sinal <= 0) {
                return;
            }
            if ($p->sinal_destino !== 'credito') {
                throw new ConsignacaoRecusada('O sinal desta reserva já foi '.($p->sinal_destino === 'retido' ? 'retido' : 'devolvido').'.');
            }
            $remessa = $this->pecas->remessa($biz, $id, true);
            $contato = (int) $remessa->contact_id;
            $valor = $this->sinalNoSaldo($biz, $contato, (float) $p->sinal);
            if ($destino === 'devolvido') {
                if (! isset(self::FORMAS_DO_SINAL[$forma ?? ''])) {
                    throw new ConsignacaoRecusada('Escolha como o sinal foi devolvido.');
                }
                $this->dinheiro($biz, $contato, $valor, self::FORMAS_DO_SINAL[$forma], 'debit', 'Devolução do sinal da reserva '.$remessa->numero, $userId);
                $this->gravar($id, ['sinal_volta_turno_id' => $this->turno->semVenda($biz, $userId, self::FORMAS_DO_SINAL[$forma], $valor, false)]);
            } elseif ($destino === 'retido') {
                $this->util->updateContactBalance(Contact::where('business_id', $biz)->findOrFail($contato), $valor, 'deduct'); // @phpstan-ignore argument.type
                $this->receitas->lancar($biz, 'sinal_retido', $id, $contato, $valor, (string) $p->sinal_forma, 'Sinal retido da reserva '.$remessa->numero, $userId);
            } else {
                throw new ConsignacaoRecusada('Escolha o destino do sinal.');
            }
            $this->gravar($id, ['sinal_destino' => $destino]);
        });
    }

    /** Todo dia: reserva com o prazo vencido solta a peça; o sinal fica de crédito até a loja decidir. @return int quantas */
    public function vencer(int $biz): int
    {
        $n = 0;
        foreach (DB::table('loja_pedidos as p')->join('consignacao_remessas as r', 'r.id', '=', 'p.remessa_id')->where('p.business_id', $biz)
            // Pedido separado para entrega não vence: está na mão da loja, não do cliente.
            ->where(fn ($q) => $q->where('p.etapa', 'reservado')->orWhere(fn ($x) => $x->where('p.etapa', 'separado')->where('p.entrega', 'retirada')))
            ->where('r.devolver_ate', '<', Carbon::today()->toDateString())->pluck('p.remessa_id') as $id) {
            try {
                $this->cancelar($biz, (int) $id, 'credito', null, 0, 'vencido');
                $n++;
            } catch (ConsignacaoRecusada $e) {
                report($e);
            }
        }

        return $n;
    }

    /**
     * Lê a mensagem do catálogo ou da conversa: acha as peças pelo código ("2 x Camisa M (cód. ABC-M)").
     *
     * @return list<array{variation_id: int, quantidade: float}>
     */
    public function lerMensagem(int $biz, int $loja, string $texto): array
    {
        $pedidas = [];
        foreach (preg_split('/\R/u', $texto) ?: [] as $linha) {
            preg_match_all('/[\p{L}\p{N}][\p{L}\p{N}._\/-]*/u', $linha, $m);
            $qtd = preg_match('/(?:^|[\s-])(\d{1,3})\s*[xX]\s/u', $linha, $q) === 1 ? max(1, (int) $q[1]) : 1;
            foreach (array_unique($m[0]) as $palavra) {
                $pedidas[mb_strtoupper(rtrim($palavra, '.-/'))] ??= $qtd;
            }
        }
        if ($pedidas === []) {
            return [];
        }

        return DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->join('product_locations as pl', fn ($j) => $j->on('pl.product_id', '=', 'p.id')->where('pl.location_id', $loja))
            ->where('p.business_id', $biz)->where('p.is_inactive', 0)->whereNull('v.deleted_at')->whereIn('p.type', ['single', 'variable'])
            ->whereIn('v.sub_sku', array_map('strval', array_slice(array_keys($pedidas), 0, 400)))->orderBy('v.id')->limit(50)->get(['v.id', 'v.sub_sku'])
            ->map(fn (object $v) => ['variation_id' => (int) $v->id, 'quantidade' => (float) ($pedidas[mb_strtoupper((string) $v->sub_sku)] ?? 1)])->all();
    }

    /**
     * Texto pronto para copiar ou abrir no WhatsApp, conforme a etapa.
     *
     * @param  list<string>  $pecas
     */
    public function mensagem(string $etapa, string $cliente, string $loja, string $numero, array $pecas, float $total, float $sinal, ?string $ate, bool $entrega): string
    {
        $brl = fn (float $v) => 'R$ '.number_format($v, 2, ',', '.');
        $lista = implode("\n", array_map(fn (string $p) => '- '.$p, $pecas));
        $conta = 'Total '.$brl($total).($sinal > 0 ? ', sinal pago '.$brl($sinal).', falta '.$brl(round($total - $sinal, 2)) : '').'.';
        $prazo = $ate === null ? '' : ' Fica guardado até '.Carbon::parse($ate)->format('d/m/Y').'.';
        $corpo = match ($etapa) {
            'separado' => $entrega ? "Seu pedido {$numero} está separado e vai sair para entrega:\n{$lista}\n{$conta}" : "Seu pedido {$numero} está separado, pode vir buscar:\n{$lista}\n{$conta}{$prazo}",
            'saiu' => "Seu pedido {$numero} saiu para entrega:\n{$lista}",
            'entregue' => "Obrigada pela compra! Qualquer coisa com o pedido {$numero}, é só chamar.",
            'vencido', 'cancelado' => "A reserva {$numero} foi encerrada e as peças voltaram para a loja. Se ainda quiser, me chame.",
            default => "Reservei para você ({$numero}):\n{$lista}\n{$conta}{$prazo}",
        };

        return 'Oi, '.explode(' ', trim($cliente))[0]."! Aqui é da {$loja}. {$corpo}";
    }

    /** Cliente que só existe na conversa: acha pelo celular ou cadastra com nome e celular. @param array{nome?:string, celular?:string}|null $c */
    private function clienteDaConversa(int $biz, ?array $c, int $userId): int
    {
        $nome = trim((string) ($c['nome'] ?? ''));
        $celular = (string) preg_replace('/\D/', '', (string) ($c['celular'] ?? ''));
        if ($nome === '' || strlen($celular) < 10) {
            throw new ConsignacaoRecusada('Escolha o cliente, ou informe nome e celular com DDD para cadastrar.');
        }
        $final = substr($celular, -10);
        $achado = DB::table('contacts')->where('business_id', $biz)->whereIn('type', ['customer', 'both'])->whereNull('deleted_at')->where('is_default', 0)
            ->whereRaw("RIGHT(REGEXP_REPLACE(COALESCE(mobile, ''), '[^0-9]', ''), 10) = ?", [$final])->value('id');
        if ($achado !== null) {
            return (int) $achado;
        }
        $r = $this->contatos->createNewContact(['business_id' => $biz, 'type' => 'customer', 'name' => mb_substr($nome, 0, 180), 'first_name' => mb_substr($nome, 0, 180), 'mobile' => $celular, 'created_by' => $userId]);

        return (int) $r['data']->id;
    }

    /** O sinal ainda está inteiro no saldo do cliente? Se ele já gastou em outra compra, avisa em vez de abater duas vezes. */
    private function sinalNoSaldo(int $biz, int $contato, float $sinal): float
    {
        if ($sinal <= 0) {
            return 0.0;
        }
        $saldo = round((float) DB::table('contacts')->where('business_id', $biz)->where('id', $contato)->lockForUpdate()->value('balance'), 2);
        if (round($saldo * 100) < round($sinal * 100)) {
            throw new ConsignacaoRecusada('O saldo do cliente (R$ '.number_format(max(0, $saldo), 2, ',', '.').') não cobre mais o sinal de R$ '.number_format($sinal, 2, ',', '.').': parte dele já foi usada em outra compra.');
        }

        return round($sinal, 2);
    }

    /** Dinheiro sem venda: entra (sinal) ou sai (devolução), e o saldo do cliente acompanha. */
    private function dinheiro(int $biz, int $contato, float $valor, string $metodo, string $sentido, string $nota, int $userId): TransactionPayment
    {
        $ref = $this->util->setAndGetReferenceCount('sell_payment', $biz);
        $pagamento = TransactionPayment::create([
            'business_id' => $biz, 'amount' => $valor, 'method' => $metodo, 'payment_type' => $sentido, 'is_return' => $sentido === 'debit' ? 1 : 0,
            'is_advance' => $sentido === 'credit' ? 1 : 0, 'payment_for' => $contato, 'paid_on' => now()->format('Y-m-d H:i:s'), 'created_by' => $userId,
            'note' => $nota, 'payment_ref_no' => $this->util->generateReferenceNumber('sell_payment', $ref, $biz),
        ]);
        event(new TransactionPaymentAdded($pagamento, ['transaction_type' => 'sell', 'amount' => $valor, 'method' => $metodo]));
        $this->util->updateContactBalance(Contact::where('business_id', $biz)->lockForUpdate()->findOrFail($contato), $valor, $sentido === 'credit' ? 'add' : 'deduct'); // @phpstan-ignore argument.type

        return $pagamento;
    }

    public function pedido(int $biz, int $remessaId): object
    {
        $p = DB::table('loja_pedidos')->where('business_id', $biz)->where('remessa_id', $remessaId)->lockForUpdate()->first();
        if ($p === null) {
            throw new ConsignacaoRecusada('Reserva não encontrada.');
        }

        return $p;
    }

    /** @param list<string> $etapas */
    private function naEtapa(object $p, array $etapas, string $recusa): void
    {
        if (! in_array($p->etapa, $etapas, true)) {
            throw new ConsignacaoRecusada($recusa);
        }
    }

    /** @param array<string, mixed> $campos */
    private function gravar(int $remessaId, array $campos): void
    {
        DB::table('loja_pedidos')->where('remessa_id', $remessaId)->update($campos + ['updated_at' => now()]);
    }
}

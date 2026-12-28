<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Domain\Devolucao\Exceptions\ConsignacaoRecusada;
use App\Domain\Devolucao\Models\ConsignacaoRemessa;
use App\Domain\Devolucao\Services\ConsignacaoDaVenda;
use App\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Do "terminei" no terminal até a venda (caso G12, chave `autoatendimento`, UC-VLOJ-684 a 687).
 *
 *   montando → aguardando → pago
 *                         → cancelado (a atendente cancelou, ou a conferência deu diferente)
 *                         → expirado (ninguém pagou no prazo: as peças voltam a vender sozinhas)
 *
 * Reaproveita o que já existia: a peça fica guardada pela mesma reserva de `PedidosDaLoja`, a venda nasce por ela, e o Pix é o
 * de `PixNoCaixa` (o banco confirma, o servidor conclui uma vez). Conferência por amostra: em cada bloco de N pedidos do
 * terminal, um é sorteado; ele só é pago depois que a atendente confere. Tier 0: empresa sempre explícita.
 */
final class PedidoDoTerminal
{
    /** O que o caixa pode receber. A prazo e crédito pedem cliente e conversa: não saem daqui. */
    public const FORMAS = ['dinheiro' => 'Dinheiro', 'cartao' => 'Cartão', 'pix' => 'Pix'];

    /** O QR do pedido leva isto antes do código, para o leitor do caixa saber o que leu. */
    public const PREFIXO = 'AUTO-';

    public function __construct(
        private readonly Autoatendimento $sacola,
        private readonly ConsignacaoDaVenda $pecas,
        private readonly PedidosDaLoja $reservas,
        private readonly PixNoCaixa $pix,
    ) {}

    /** Fecha a sacola do terminal: confere o preço, guarda as peças e devolve o código para o caixa. */
    public function fechar(object $t, float $totalVisto, int $sacolas, ?string $cpf): void
    {
        $cpf = $cpf === null || $cpf === '' ? null : self::cpf($cpf);
        ConsignacaoDaVenda::umPorVez((int) $t->business_id, function () use ($t, $totalVisto, $sacolas, $cpf) {
            $term = DB::table('loja_terminais')->where('id', $t->id)->lockForUpdate()->first();
            $p = DB::table('loja_auto_pedidos')->where('id', $term->pedido_id)->lockForUpdate()->first();
            if ($p === null) {
                throw new LojaException('Passe ao menos uma peça.');
            }
            if ($p->situacao !== 'montando') {
                return; // o segundo toque no botão
            }
            if (DB::table('loja_auto_itens')->where('pedido_id', $p->id)->where('tirar', 1)->exists()) {
                throw new LojaException('Falta a atendente responder sobre a peça que você quer tirar.');
            }
            $daLoja = $sacolas > 0 ? $this->sacola->sacolaDaLoja($term) : null;
            if ($sacolas > 0 && $daLoja === null) {
                throw new LojaException('A loja não tem sacola para vender aqui.');
            }
            $conta = $this->sacola->conta($term, (int) $p->id, $daLoja, $sacolas);
            if ($conta['pecas'] - $sacolas <= 0) {
                throw new LojaException('Passe ao menos uma peça.');
            }
            if (abs($conta['total'] - $totalVisto) > 0.004) {
                throw new LojaException('O preço de uma peça mudou agora. Confira o total de novo antes de fechar.');
            }
            $biz = (int) $term->business_id;
            try {
                $remessa = $this->pecas->criarRemessa($biz, ['tipo' => ConsignacaoRemessa::TIPO_RESERVA, 'sem_cadastro' => true, 'contact_id' => $this->cliente($biz, $cpf), 'location_id' => (int) $term->location_id,
                    'devolver_ate' => now()->toDateString(), 'observacao' => 'Autoatendimento, '.$term->nome, 'chave' => 'auto-'.$p->id, 'itens' => $conta['linhas']], (int) $term->created_by);
            } catch (ConsignacaoRecusada $e) {
                report($e);
                throw new LojaException('Preciso da atendente para fechar esta compra. Aperte "Chamar a atendente".');
            }
            DB::table('loja_pedidos')->insert(['business_id' => $biz, 'remessa_id' => $remessa->id, 'origem' => PedidosDaLoja::DO_TERMINAL, 'etapa' => 'reservado', 'entrega' => 'retirada', 'created_at' => now(), 'updated_at' => now()]);
            if ($daLoja !== null) {
                DB::table('loja_auto_itens')->upsert([['business_id' => $biz, 'pedido_id' => $p->id, 'variation_id' => $daLoja->variation_id, 'quantidade' => $sacolas, 'tirar' => 0, 'created_at' => now(), 'updated_at' => now()]],
                    ['pedido_id', 'variation_id'], ['quantidade' => DB::raw('quantidade + VALUES(quantidade)'), 'updated_at']);
            }
            DB::table('loja_auto_pedidos')->where('id', $p->id)->update(['situacao' => 'aguardando', 'codigo' => $this->codigoLivre($biz), 'total' => $conta['total'], 'cpf' => $cpf, 'remessa_id' => $remessa->id,
                'conferir' => $this->sorteia($term), 'expira_em' => now()->addMinutes(max(1, (int) $term->minutos)), 'updated_at' => now()]);
        });
    }

    /** Pix no próprio terminal, se a empresa confirma Pix com o banco. */
    public function temPix(int $biz): bool
    {
        return $this->pix->ligado($biz);
    }

    /** O QR do Pix deste pedido. Pedir de novo devolve o mesmo, não cobra outra vez. @return array{copia_cola: string} */
    public function cobrarPix(object $p): array
    {
        $biz = (int) $p->business_id;

        return Cache::lock("loja:auto-pix:{$p->id}", 60)->block(20, function () use ($biz, $p) {
            $p = $this->vivo($biz, (int) $p->id);
            $this->podeReceber($p);
            if ($p->pix_id === null) {
                $autor = (int) DB::table('loja_terminais')->where('id', $p->terminal_id)->value('created_by');
                $novo = $this->pix->cobrar($biz, (int) $p->location_id, 0, (float) $p->total, $autor);
                DB::table('loja_auto_pedidos')->where('id', $p->id)->update(['pix_id' => $novo['id']]);
                $p->pix_id = $novo['id'];
            }
            // Quem está com o QR na mão ganha o prazo inteiro para pagar.
            DB::table('loja_auto_pedidos')->where('id', $p->id)->update(['expira_em' => now()->addMinutes($this->minutos($p)), 'updated_at' => now()]);

            return ['copia_cola' => (string) DB::table('loja_pix_no_caixa as x')->join('cobrancas as c', 'c.id', '=', 'x.cobranca_id')->where('x.business_id', $biz)->where('c.business_id', $biz)->where('x.id', $p->pix_id)->value('c.pix_emv')];
        });
    }

    /** O banco confirmou? Então conclui, uma vez só, sem ninguém no caixa. */
    public function conferirPix(object $p): bool
    {
        $biz = (int) $p->business_id;
        if ($p->situacao !== 'aguardando' || $p->pix_id === null) {
            return $p->situacao === 'pago';
        }
        $s = $this->pix->situacao($biz, (int) $p->pix_id);
        if (! $s['pago'] || round($s['valor'] * 100) < round((float) $p->total * 100)) {
            return false;
        }
        $this->virarVenda($biz, (int) $p->id, 'pix', (int) DB::table('loja_terminais')->where('id', $p->terminal_id)->value('created_by'), null);

        return true;
    }

    /** O caixa recebeu. Com o Pix confirmado pelo banco ligado, o Pix daqui também espera o banco. @return array{venda_id: int} */
    public function receber(int $biz, int $id, string $forma, User $quem): array
    {
        $p = $this->vivo($biz, $id);
        if ($p->situacao === 'pago') {
            return ['venda_id' => (int) $p->venda_id]; // clique duplo
        }
        $this->podeReceber($p);
        if ($p->pix_id !== null) {
            if ($this->conferirPix($p)) {
                return ['venda_id' => (int) $this->vivo($biz, $id)->venda_id];
            }
            if ($forma !== 'pix') {
                $this->pix->cancelar($biz, (int) $p->pix_id); // já pago: a recusa sobe, e ninguém paga duas vezes
                DB::table('loja_auto_pedidos')->where('id', $id)->update(['pix_id' => null]);
            }
        }
        if ($forma === 'pix' && $this->temPix($biz)) {
            throw new LojaException('O banco ainda não confirmou o Pix. Mostre o QR e espere a confirmação.');
        }

        return ['venda_id' => $this->virarVenda($biz, $id, $forma, (int) $quem->id, (int) $quem->id)];
    }

    /** A atendente contou as peças. "Diferente" cancela o pedido: o cliente passa tudo de novo, com ela. */
    public function conferir(int $biz, int $id, bool $certo, ?string $motivo, int $userId): void
    {
        ConsignacaoDaVenda::umPorVez($biz, function () use ($biz, $id, $certo, $motivo, $userId) {
            $p = DB::table('loja_auto_pedidos')->where('business_id', $biz)->where('id', $id)->lockForUpdate()->first();
            if ($p === null || $p->situacao !== 'aguardando' || ! $p->conferir || $p->conferido_em !== null) {
                throw new LojaException('Este pedido não está esperando conferência.');
            }
            DB::table('loja_auto_pedidos')->where('id', $id)->update(['conferido_por' => $userId, 'conferido_em' => now(), 'conferencia' => $certo ? 'certo' : 'diferente', 'motivo' => $certo ? null : mb_substr((string) $motivo, 0, 200), 'updated_at' => now()]);
            if (! $certo) {
                $this->soltarPecas($biz, $p, 'cancelado', $userId);
            }
        });
    }

    public function cancelar(int $biz, int $id, string $motivo, int $userId): void
    {
        $p = $this->vivo($biz, $id);
        self::exigirAguardando($p);
        if ($p->pix_id !== null) {
            $this->pix->cancelar($biz, (int) $p->pix_id);
        }
        ConsignacaoDaVenda::umPorVez($biz, function () use ($biz, $id, $motivo, $userId) {
            $p = DB::table('loja_auto_pedidos')->where('business_id', $biz)->where('id', $id)->lockForUpdate()->first();
            self::exigirAguardando($p); // UC-VLOJ-785: o caixa recebeu enquanto a tela mandava cancelar
            DB::table('loja_auto_pedidos')->where('id', $id)->update(['motivo' => mb_substr($motivo, 0, 200)]);
            $this->soltarPecas($biz, $p, 'cancelado', $userId);
        });
    }

    /** O prazo passou: solta as peças. Pix que o banco confirmou no último minuto vira venda, não vira sobra. @return int quantos soltou */
    public function soltarVencidos(int $biz): int
    {
        $n = 0;
        foreach (DB::table('loja_auto_pedidos')->where('business_id', $biz)->where('situacao', 'aguardando')->where('expira_em', '<', now())->orderBy('id')->limit(200)->get() as $p) {
            try {
                if ($p->pix_id !== null) {
                    if ($this->conferirPix($p)) {
                        continue;
                    }
                    $this->pix->cancelar($biz, (int) $p->pix_id); // banco fora do ar: fica para a próxima volta
                }
                ConsignacaoDaVenda::umPorVez($biz, function () use ($biz, $p, &$n) {
                    $p = DB::table('loja_auto_pedidos')->where('business_id', $biz)->where('id', $p->id)->lockForUpdate()->first();
                    if ($p->situacao === 'aguardando' && $p->expira_em < now()->toDateTimeString()) {
                        $this->soltarPecas($biz, $p, 'expirado', 0);
                        $n++;
                    }
                });
            } catch (LojaException|ConsignacaoRecusada $e) {
                report($e);
            }
        }
        // Sacola largada no meio não segura peça nenhuma; só deixa de aparecer como cliente comprando.
        DB::table('loja_auto_pedidos')->where('business_id', $biz)->where('situacao', 'montando')->where('updated_at', '<', now()->subMinutes(30))->update(['situacao' => 'abandonado']);

        return $n;
    }

    /** O pedido como está agora: se a reserva dele acabou por outro caminho (a rotina da madrugada), vale o que aconteceu lá. */
    public function vivo(int $biz, int $id): object
    {
        $p = DB::table('loja_auto_pedidos')->where('business_id', $biz)->where('id', $id)->first();
        abort_if($p === null, 404);
        if ($p->situacao === 'aguardando') {
            $r = DB::table('loja_pedidos')->where('business_id', $biz)->where('remessa_id', $p->remessa_id)->first(['etapa', 'venda_id']);
            $nova = match ($r->etapa ?? null) {
                'entregue', 'saiu' => ['situacao' => 'pago', 'venda_id' => $r->venda_id], 'cancelado' => ['situacao' => 'cancelado'], 'vencido' => ['situacao' => 'expirado'], default => null
            };
            if ($nova !== null) {
                if ($nova['situacao'] === 'pago' && $p->cpf !== null) {
                    DB::table('transactions')->where('business_id', $biz)->where('id', $r->venda_id)->update(['cpf_nota' => $p->cpf]);
                }
                DB::table('loja_auto_pedidos')->where('id', $id)->update($nova + ['cpf' => null, 'updated_at' => now()]);
                $p = DB::table('loja_auto_pedidos')->where('id', $id)->first();
            }
        }

        return $p;
    }

    /** @param list<int> $lojas */
    public function peloCodigo(int $biz, array $lojas, string $codigo): ?object
    {
        $codigo = strtoupper(trim($codigo));
        $codigo = str_starts_with($codigo, self::PREFIXO) ? substr($codigo, strlen(self::PREFIXO)) : $codigo;

        return DB::table('loja_auto_pedidos')->where('business_id', $biz)->whereIn('location_id', $lojas)->where('codigo', $codigo)->orderByDesc('id')->first();
    }

    /** CPF com os dois dígitos certos, só números. */
    public static function cpf(string $valor): string
    {
        $c = (string) preg_replace('/\D/', '', $valor);
        $certo = strlen($c) === 11 && preg_match('/^(\d)\1{10}$/', $c) !== 1;
        for ($n = 9; $certo && $n < 11; $n++) {
            $soma = 0;
            for ($i = 0; $i < $n; $i++) {
                $soma += (int) $c[$i] * ($n + 1 - $i);
            }
            $certo = (int) $c[$n] === ($soma * 10 % 11) % 10;
        }
        if (! $certo) {
            throw new LojaException('Este CPF não confere. Digite de novo, ou siga sem CPF.');
        }

        return $c;
    }

    private static function exigirAguardando(object $p): void
    {
        if ($p->situacao !== 'aguardando') {
            throw new LojaException(match ($p->situacao) {
                'pago' => 'Este pedido já foi pago.', 'expirado' => 'O prazo deste pedido acabou e as peças voltaram a vender. Passe de novo.', 'cancelado' => 'Este pedido foi cancelado.', default => 'O cliente ainda está passando as peças.'
            });
        }
    }

    private function podeReceber(object $p): void
    {
        self::exigirAguardando($p);
        if ($p->conferir && $p->conferido_em === null) {
            throw new LojaException('Este pedido foi sorteado para conferência. Confira as peças antes de receber.');
        }
    }

    private function virarVenda(int $biz, int $id, string $forma, int $autor, ?int $noCaixa): int
    {
        return ConsignacaoDaVenda::umPorVez($biz, function () use ($biz, $id, $forma, $autor, $noCaixa) {
            $p = DB::table('loja_auto_pedidos')->where('business_id', $biz)->where('id', $id)->lockForUpdate()->first();
            if ($p->situacao === 'pago') {
                return (int) $p->venda_id;
            }
            $this->podeReceber($p);
            try {
                $venda = $this->reservas->concluir($biz, (int) $p->remessa_id, $forma, null, 'auto-'.$id, $autor, $noCaixa === null)['venda_id'];
            } catch (ConsignacaoRecusada $e) {
                throw new LojaException($e->getMessage());
            }
            if ($p->cpf !== null) {
                DB::table('transactions')->where('business_id', $biz)->where('id', $venda)->update(['cpf_nota' => $p->cpf]);
            }
            if ($forma === 'pix' && $p->pix_id !== null) {
                DB::table('loja_pix_no_caixa')->where('business_id', $biz)->where('id', $p->pix_id)->update(['transaction_id' => $venda, 'updated_at' => now()]);
            }
            DB::table('loja_auto_pedidos')->where('id', $id)->update(['situacao' => 'pago', 'venda_id' => $venda, 'cpf' => null, 'fechado_por' => $noCaixa, 'updated_at' => now()]);

            return $venda;
        });
    }

    private function soltarPecas(int $biz, object $p, string $situacao, int $userId): void
    {
        $this->reservas->cancelar($biz, (int) $p->remessa_id, 'credito', null, $userId, $situacao === 'expirado' ? 'vencido' : 'cancelado');
        DB::table('loja_auto_pedidos')->where('id', $p->id)->update(['situacao' => $situacao, 'cpf' => null, 'fechado_por' => $userId ?: null, 'updated_at' => now()]);
    }

    /** Um sorteado por bloco de N: a conta fecha em 1 a cada N e o cliente não sabe quando é a vez. */
    private function sorteia(object $term): bool
    {
        $n = (int) $term->conferir_a_cada;
        if ($n <= 0) {
            return false;
        }
        $novo = (int) $term->sorteado === 0 || (int) $term->no_bloco >= $n;
        $sorteado = $novo ? random_int(1, $n) : (int) $term->sorteado;
        $vez = $novo ? 1 : (int) $term->no_bloco + 1;
        DB::table('loja_terminais')->where('id', $term->id)->update(['no_bloco' => $vez, 'sorteado' => $sorteado]);

        return $vez === $sorteado;
    }

    /** Quem deu o CPF e já é cliente leva a compra na ficha dele; os outros são consumidor final. */
    private function cliente(int $biz, ?string $cpf): int
    {
        if ($cpf !== null) {
            $limpo = fn (string $c) => "REPLACE(REPLACE(REPLACE(COALESCE({$c}, ''), '.', ''), '-', ''), ' ', '')";
            $dele = DB::table('contacts')->where('business_id', $biz)->whereIn('type', ['customer', 'both'])->whereNull('deleted_at')->where('contact_status', 'active')->where('is_default', 0)
                ->where(fn ($q) => $q->whereRaw($limpo('cpf_cnpj').' = ?', [$cpf])->orWhereRaw($limpo('tax_number').' = ?', [$cpf]))->limit(2)->pluck('id');
            if ($dele->count() === 1) {
                return (int) $dele[0];
            }
        }
        $padrao = DB::table('contacts')->where('business_id', $biz)->where('is_default', 1)->whereIn('type', ['customer', 'both'])->whereNull('deleted_at')->orderBy('id')->value('id');
        if ($padrao === null) {
            throw new LojaException('Preciso da atendente para fechar esta compra. Aperte "Chamar a atendente".');
        }

        return (int) $padrao;
    }

    private function codigoLivre(int $biz): string
    {
        do {
            $codigo = TerminaisDaLoja::sortear(5);
        } while (DB::table('loja_auto_pedidos')->where('business_id', $biz)->where('codigo', $codigo)->exists());

        return $codigo;
    }

    private function minutos(object $p): int
    {
        return max(5, (int) DB::table('loja_terminais')->where('id', $p->terminal_id)->value('minutos'));
    }
}

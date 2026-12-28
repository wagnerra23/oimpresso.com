<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Http\Controllers\StockTransferController;
use App\Services\Suprimentos\MovimentoInterno;
use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use App\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Receber a transferência contando: conclui pelo mesmo caminho da tela de transferências e trata a falta na hora. O que se
 * perdeu sai como ajuste no destino, com o motivo; o que ficou na origem volta por uma transferência já concluída.
 */
final class ReceberTransferencia extends Assunto
{
    public function __construct(private readonly MovimentoInterno $movimento) {}

    public function regra(): string
    {
        return 'conferir_transferencia';
    }

    public function titulo(): string
    {
        return 'Receber transferência';
    }

    public function explica(): string
    {
        return 'Conte o que chegou da outra filial. Se faltou, diga se perdeu no caminho ou ficou na origem, e o saldo dos dois lados fecha.';
    }

    public function colunas(): array
    {
        return ['numero' => ['Transferência', 'texto'], 'data' => ['Data', 'data'], 'de' => ['De', 'texto'], 'para' => ['Para', 'texto'], 'itens' => ['Enviado', 'texto'], 'situacao' => ['Situação', 'selo']];
    }

    public function acoes(Contexto $c): array
    {
        return ['receber' => ['rotulo' => 'Receber', 'campos' => ['itens' => ['rotulo' => 'O que chegou', 'tipo' => 'itens', 'fixo' => true, 'campos' => [
            'produto' => ['rotulo' => 'Produto', 'tipo' => 'produto', 'fixo' => true], 'chegou' => ['rotulo' => 'Chegou', 'tipo' => 'numero']]],
            'falta' => ['rotulo' => 'Se faltou, o que houve', 'tipo' => 'escolha', 'opcoes' => ['perdida' => 'Perdeu ou quebrou no caminho', 'origem' => 'Ficou na filial de origem'], 'inicial' => 'origem']]]];
    }

    public function linhas(Contexto $c): iterable
    {
        $faltas = Listas::comProduto(DB::table('estoque_transferencia_faltas as x'), $c->empresa, 'x.variation_id')->where('x.business_id', $c->empresa)->groupBy('x.transfer_id')
            ->selectRaw("x.transfer_id, GROUP_CONCAT(CONCAT('faltou ', TRIM(TRAILING '.' FROM TRIM(TRAILING '0' FROM x.enviada - x.recebida)), ' de ', ".Listas::produto().", IF(x.destino = 'origem', ' (ficou na origem)', ' (perdido)')) SEPARATOR '; ') as faltou");

        $transferencias = DB::table('transactions as s')->join('transactions as e', fn ($j) => $j->on('e.transfer_parent_id', '=', 's.id')->where('e.type', 'purchase_transfer'))->join('business_locations as de', 'de.id', '=', 's.location_id')
            ->join('business_locations as pa', 'pa.id', '=', 'e.location_id')->leftJoinSub($faltas, 'x', 'x.transfer_id', '=', 's.id')->where('s.business_id', $c->empresa)->where('s.type', 'sell_transfer')
            ->when($c->filiais !== null, fn ($q) => $q->whereIn('e.location_id', $c->filiais))->where(fn ($q) => $q->whereIn('s.status', ['pending', 'in_transit'])->orWhereNotNull('x.faltou'))
            ->orderByRaw("(s.status = 'final'), s.id desc")->limit(500)->get(['s.id', 's.ref_no', 's.status', 's.transaction_date', 'de.name as de', 'pa.name as para', 'x.faltou']);
        $itens = Listas::comProduto(DB::table('transaction_sell_lines as l'), $c->empresa, 'l.variation_id')->whereIn('l.transaction_id', $transferencias->pluck('id'))->groupBy('l.transaction_id', 'l.variation_id', 'p.type', 'p.name', 'v.name')
            ->selectRaw('l.transaction_id, l.variation_id, SUM(l.quantity) as q, '.Listas::produto().' as produto')->get()->groupBy('transaction_id');

        return $transferencias->map(fn ($t) => ['id' => $t->id, 'numero' => $t->ref_no, 'data' => $t->transaction_date, 'de' => $t->de, 'para' => $t->para,
            'itens' => ($itens[$t->id] ?? collect())->map(fn ($i) => Listas::br($i->q).' '.$i->produto)->implode('; '),
            'situacao' => $t->status === 'final' ? ['Recebida: '.$t->faltou, 'warning'] : ($t->status === 'in_transit' ? ['A caminho', 'warning'] : ['Pendente', 'neutral']),
            'acoes' => $t->status === 'final' ? [] : ['receber'],
            'valores' => ['receber' => ['itens' => ($itens[$t->id] ?? collect())->map(fn ($i) => ['produto' => ['id' => (int) $i->variation_id, 'label' => $i->produto], 'chegou' => (float) $i->q])->values()->all()]]]);
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        $saida = Transaction::where('business_id', $c->empresa)->where('type', 'sell_transfer')->whereIn('status', ['pending', 'in_transit'])->lockForUpdate()->find((int) $id) ?? $this->recusar('Esta transferência já foi recebida.');
        $destino = (int) Transaction::where('business_id', $c->empresa)->where('type', 'purchase_transfer')->where('transfer_parent_id', $saida->id)->value('location_id');
        $c->podeFilial($destino) || $this->recusar('Só quem é da filial de destino recebe.');
        $enviado = DB::table('transaction_sell_lines')->where('transaction_id', $saida->id)->groupBy('variation_id')->selectRaw('variation_id, SUM(quantity) as q, SUM(quantity * unit_price_inc_tax) / SUM(quantity) as custo')->get()->keyBy('variation_id');
        $chegou = array_column($d['itens'], 'chegou', 'produto');
        if (array_diff($enviado->keys()->all(), array_keys($chegou)) !== [] || count($chegou) !== $enviado->count()) {
            $this->recusar('Diga quanto chegou de cada produto. Se não chegou nada, ponha zero.');
        }
        $faltas = [];
        foreach ($enviado as $v => $e) {
            $falta = round($e->q - $chegou[$v], 4);
            if ($falta < 0) {
                $this->recusar('Chegou mais do que foi enviado. Corrija a transferência na origem antes de receber.');
            }
            if ($falta > 0) {
                $faltas[$v] = ['variation_id' => (int) $v, 'quantidade' => $falta, 'custo' => (float) $e->custo];
            }
        }
        $this->concluir((int) $saida->id);
        if ($faltas === []) {
            return "Transferência {$saida->ref_no} recebida inteira.";
        }
        $nota = "Falta na transferência {$saida->ref_no}";
        $movimento = $d['falta'] === 'perdida' ? $this->movimento->sair($c->empresa, $destino, array_values($faltas), $nota, (int) $c->usuario->id)
            : tap($this->movimento->transferir($c->empresa, $destino, (int) $saida->location_id, array_values($faltas), $nota, (int) $c->usuario->id), fn ($t) => $this->concluir((int) $t->id));
        DB::table('estoque_transferencia_faltas')->insert(array_values(array_map(fn ($f) => ['business_id' => $c->empresa, 'transfer_id' => $saida->id, 'variation_id' => $f['variation_id'], 'enviada' => $enviado[$f['variation_id']]->q,
            'recebida' => $chegou[$f['variation_id']], 'destino' => $d['falta'], 'movimento_id' => $movimento->id, 'created_by' => $c->usuario->id, 'created_at' => now(), 'updated_at' => now()], $faltas)));

        return $d['falta'] === 'perdida' ? 'Recebida. O que faltou saiu do estoque como perda.' : 'Recebida. O que faltou voltou para o saldo da origem.';
    }

    /** O mesmo caminho da tela de transferências: saldo dos dois lados, lotes e venda sem lote. */
    private function concluir(int $id): void
    {
        $pedido = Request::create("/stock-transfers/update-status/{$id}", 'POST', ['status' => 'completed']);
        $pedido->setLaravelSession(request()->session());
        $pedido->setUserResolver(fn () => auth()->user());
        $r = app(StockTransferController::class)->updateStatus($pedido, $id);
        if ((int) ($r['success'] ?? 0) !== 1) {
            $this->recusar((string) ($r['msg'] ?? 'Não foi possível concluir a transferência.'));
        }
    }
}

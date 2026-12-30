<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Jobs\EmitirBoletoDoTituloJob;
use Modules\Financeiro\Services\CobrancaAbertaDoTitulo;

/** Boleto de várias contas de uma vez, em fila, pela conta escolhida (US-FIN-101). A mesma emissão da tela: dívida com cobrança aberta não ganha outra. */
final class BoletosEmLote extends Rotina
{
    public function chave(): string
    {
        return 'boletos_em_lote';
    }

    public function paraFazer(): array
    {
        return ['financeiro.contas_receber.create', 'financeiro.lancamentos.create'];
    }

    public function campos(int $biz): array
    {
        $prontas = DB::table('fin_contas_bancarias')->where('business_id', $biz)->where('ativo_para_boleto', true)->whereNull('deleted_at')->pluck('id')->flip();

        // Quem já tem boleto ou Pix que o cliente pode pagar sai da lista: as próximas aparecem no lugar.
        $semCobranca = fn ($q) => app(CobrancaAbertaDoTitulo::class)->semCobranca($q, $biz);

        return [['nome' => 'titulos', 'rotulo' => 'Contas a receber', 'tipo' => 'varios', 'obrigatorio' => true, 'opcoes' => $this->opcoesDeTitulos($biz, 'receber', $semCobranca),
            'dica' => 'Mostra até '.self::LISTA.' contas sem cobrança, da mais antiga. Emitidas estas, abra de novo para ver as próximas.'],
            ['nome' => 'conta', 'rotulo' => 'Emitir pela conta', 'tipo' => 'escolha', 'obrigatorio' => true, 'opcoes' => array_values(array_filter($this->opcoesDeContas($biz), fn (array $c) => $prontas->has($c['id'])))]];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [$titulos, $ja] = $this->conta($biz, $d);
        $novos = $titulos->reject(fn ($t) => isset($ja[$t->id]));

        return $this->quadro(['Cliente', 'Conta', 'Vence em', 'Valor', 'Situação'],
            $titulos->map(fn ($t) => [(string) $t->cliente_descricao, (string) $t->numero, self::dia($t->vencimento), self::reais(self::centavos($t->valor_aberto)), isset($ja[$t->id]) ? 'Já tem cobrança: fica fora' : 'Vai emitir'])->values()->all(),
            [['Boletos a emitir', (string) $novos->count()], ['Total', self::reais($novos->sum(fn ($t) => self::centavos($t->valor_aberto)))]], ['Emitir não envia nada ao cliente. O banco pode cobrar por boleto.']);
    }

    public function fazer(int $biz, array $d, User $quem): string
    {
        [$titulos, $ja, $conta] = $this->conta($biz, $d);
        $novos = $titulos->reject(fn ($t) => isset($ja[$t->id]));
        if ($novos->isEmpty()) {
            throw new \DomainException('Todas as contas escolhidas já têm cobrança.');
        }
        foreach ($novos as $t) {
            EmitirBoletoDoTituloJob::dispatch($biz, (int) $t->id, (int) $quem->id, $conta)->afterCommit();
        }

        return $novos->count().' boleto(s) na fila. O que o banco recusar fica escrito na conta.';
    }

    /** @return array{0: \Illuminate\Support\Collection<int, \Modules\Financeiro\Models\Titulo>, 1: array<int, true>, 2: int} */
    private function conta(int $biz, array $d): array
    {
        $titulos = $this->abertos($biz, $d['titulos'] ?? [], 'receber');
        $conta = $this->contaDaEmpresa($biz, $d['conta'] ?? 0);
        if (! DB::table('fin_contas_bancarias')->where('id', $conta)->where('ativo_para_boleto', true)->exists()) {
            throw new \DomainException('Esta conta não está ativa para boleto.');
        }
        $cobrancas = app(CobrancaAbertaDoTitulo::class);

        return [$titulos, array_fill_keys($titulos->filter(fn ($t) => $cobrancas->abertas($biz, (int) $t->id)->isNotEmpty())->map(fn ($t) => (int) $t->id)->all(), true), $conta];
    }
}

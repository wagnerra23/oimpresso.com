<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\ContaAClassificar;

/**
 * Empréstimo: o dinheiro entra na conta sem virar receita, e cada parcela nasce em duas contas a pagar, o principal (dívida,
 * fora do resultado) e os juros (despesa). O saldo devedor é a soma do principal em aberto (US-FIN-100).
 */
final class Emprestimo extends Rotina
{
    public function chave(): string
    {
        return 'emprestimos';
    }

    public function paraFazer(): array
    {
        return ['financeiro.lancamentos.create'];
    }

    public function campos(int $biz): array
    {
        return [
            ['nome' => 'nome', 'rotulo' => 'Banco ou nome do empréstimo', 'tipo' => 'texto', 'obrigatorio' => true],
            ['nome' => 'valor', 'rotulo' => 'Valor recebido', 'tipo' => 'valor', 'obrigatorio' => true],
            ['nome' => 'taxa', 'rotulo' => 'Juros ao mês (%)', 'tipo' => 'numero', 'obrigatorio' => true, 'padrao' => 0],
            ['nome' => 'parcelas', 'rotulo' => 'Parcelas', 'tipo' => 'numero', 'obrigatorio' => true],
            ['nome' => 'sistema', 'rotulo' => 'Parcelas', 'tipo' => 'escolha', 'padrao' => 'price', 'opcoes' => [['id' => 'price', 'texto' => 'Todas iguais (Price)'], ['id' => 'sac', 'texto' => 'Caindo todo mês (SAC)']]],
            ['nome' => 'entrou_em', 'rotulo' => 'Dia em que o dinheiro entrou', 'tipo' => 'data', 'obrigatorio' => true],
            ['nome' => 'conta', 'rotulo' => 'Conta onde entrou', 'tipo' => 'escolha', 'obrigatorio' => true, 'opcoes' => $this->opcoesDeContas($biz)],
            ['nome' => 'primeiro', 'rotulo' => 'Primeiro vencimento', 'tipo' => 'data', 'obrigatorio' => true],
        ];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [$valor, $parcelas, $primeiro] = $this->conta($biz, $d);
        $saldo = $valor;
        $linhas = [];
        foreach ($parcelas as $i => [$principal, $juros]) {
            $saldo -= $principal;
            $linhas[] = [(string) ($i + 1), $primeiro->addMonthsNoOverflow($i)->format('d/m/Y'), self::reais($principal), self::reais($juros), self::reais($principal + $juros), self::reais($saldo)];
        }
        $juros = array_sum(array_column($parcelas, 1));
        $aberto = DB::table('fin_titulos')->where('business_id', $biz)->where('origem_chave', 'like', 'emprestimo:%:p')->whereIn('status', ['aberto', 'parcial'])->sum('valor_aberto');

        return $this->quadro(['Parcela', 'Vencimento', 'Principal', 'Juros', 'Total', 'Saldo devedor'], $linhas,
            [['Recebido', self::reais($valor)], ['Juros no total', self::reais($juros)], ['Total a pagar', self::reais($valor + $juros)], ['Saldo devedor de outros empréstimos', self::reais(self::centavos($aberto))]],
            ['Confira com o contrato do banco: tarifa, IOF e seguro não entram nesta conta.']);
    }

    public function fazer(int $biz, array $d, User $quem): string
    {
        [$valor, $parcelas, $primeiro, $nome, $conta, $entrou] = $this->conta($biz, $d);
        $passivo = ContaAClassificar::garantir($biz, '2.1.99.902', 'Empréstimos a pagar', 'passivo', 'credito', '2.1');
        $despesa = ContaAClassificar::garantir($biz, '5.3.99.901', 'Juros de empréstimos', 'despesa', 'debito', '5.3');
        $id = (string) \Illuminate\Support\Str::ulid();
        $n = count($parcelas);
        foreach ($parcelas as $i => [$principal, $juros]) {
            $venc = $primeiro->addMonthsNoOverflow($i)->toDateString();
            foreach (['p' => [$principal, $passivo, ''], 'j' => [$juros, $despesa, 'Juros de ']] as $parte => [$c, $plano, $antes]) {
                if ($c > 0) {
                    $this->lancar($biz, 'pagar', $c, $nome, $venc, $quem, ['plano_conta_id' => $plano, 'observacoes' => $antes."empréstimo {$nome}, parcela ".($i + 1)." de {$n}",
                        'origem_chave' => "emprestimo:{$id}:".($i + 1).":{$parte}", 'parcela_total' => null]);
                }
            }
        }
        MovimentoDeConta::gravar($biz, $conta, $valor, $entrou->toDateString(), "Empréstimo {$nome}", (int) $quem->id);

        return "Empréstimo {$nome}: ".self::reais($valor)." em {$n} parcela(s).";
    }

    /** @return array{0: int, 1: list<array{0: int, 1: int}>, 2: \Carbon\CarbonImmutable, 3: string, 4: int, 5: \Carbon\CarbonImmutable} */
    private function conta(int $biz, array $d): array
    {
        $nome = mb_substr(trim((string) ($d['nome'] ?? '')), 0, 120);
        $valor = self::centavos($d['valor'] ?? 0);
        $taxa = (float) ($d['taxa'] ?? 0);
        $n = (int) ($d['parcelas'] ?? 0);
        match (true) {
            $nome === '' => throw new \DomainException('Dê um nome ao empréstimo.'),
            $valor < 1 => throw new \DomainException('Informe o valor recebido.'),
            $taxa < 0 || $taxa > 30 => throw new \DomainException('Os juros ao mês precisam ficar entre 0 e 30%.'),
            $n < 1 || $n > 420 || $n > $valor => throw new \DomainException('Informe a quantidade de parcelas.'),
            default => null,
        };
        $parcelas = self::parcelar($valor, $taxa / 100, $n, ($d['sistema'] ?? 'price') === 'sac');

        return [$valor, $parcelas, self::data($d, 'primeiro'), $nome, $this->contaDaEmpresa($biz, $d['conta'] ?? 0), self::data($d, 'entrou_em')];
    }

    /**
     * Principal e juros de cada parcela, em centavos. A última leva o que sobrou do principal: a soma fecha no valor.
     *
     * @return list<array{0: int, 1: int}>
     */
    public static function parcelar(int $valor, float $taxa, int $n, bool $sac): array
    {
        $igual = $taxa > 0 ? $valor * $taxa / (1 - (1 + $taxa) ** -$n) : $valor / $n;
        $saldo = $valor;
        $saida = [];
        for ($i = 1; $i <= $n; $i++) {
            $juros = (int) round($saldo * $taxa);
            $principal = $i === $n ? $saldo : min($saldo, (int) round($sac ? $valor / $n : $igual - $juros));
            $saldo -= $principal;
            $saida[] = [$principal, $juros];
        }

        return $saida;
    }
}

<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro;

/** O que a operadora deve depositar por dia, já sem a taxa, contra o que apareceu no extrato (US-FIN-101). */
final class ConferirCartao extends Consulta
{
    public function chave(): string
    {
        return 'cartao';
    }

    public function campos(int $biz): array
    {
        return [
            ['nome' => 'mes', 'rotulo' => 'Mês do depósito', 'tipo' => 'mes', 'obrigatorio' => true, 'padrao' => now()->format('Y-m')],
            ['nome' => 'conta', 'rotulo' => 'Conta onde cai', 'tipo' => 'escolha', 'obrigatorio' => true, 'opcoes' => $this->opcoesDeContas($biz)],
            ['nome' => 'texto', 'rotulo' => 'Como a operadora aparece no extrato', 'tipo' => 'texto', 'obrigatorio' => true, 'dica' => 'Um pedaço do texto da linha, como o nome da operadora.'],
        ];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [, $de, $ate] = self::mesInteiro($d);
        $conta = $this->contaDaEmpresa($biz, $d['conta'] ?? 0);
        $texto = trim((string) ($d['texto'] ?? ''));
        $regra = app(RecursosDoFinanceiro::class)->opcoes($biz, 'cartao');
        match (true) {
            mb_strlen($texto) < 3 => throw new \DomainException('Escreva ao menos três letras do texto do extrato.'),
            ! isset($regra['taxa_debito']) => throw new \DomainException('Informe antes as taxas da operadora.'),
            default => null,
        };
        $esperado = $bruto = [];
        foreach (array_keys(TaxasDoCartao::TIPOS) as $tipo) {
            $dias = (int) $regra["dias_{$tipo}"];
            $vendas = DB::table('transaction_payments as p')->join('transactions as t', 't.id', '=', 'p.transaction_id')->where('t.business_id', $biz)->where('t.type', 'sell')->where('p.method', 'card')
                ->whereRaw($tipo === 'debito' ? "p.card_type = 'debit'" : "COALESCE(p.card_type, '') <> 'debit'")
                ->whereBetween('p.paid_on', [\Carbon\CarbonImmutable::parse($de)->subDays($dias)->toDateString().' 00:00:00', \Carbon\CarbonImmutable::parse($ate)->subDays($dias)->toDateString().' 23:59:59'])
                ->get(['p.paid_on', 'p.amount', 'p.is_return']);
            foreach ($vendas as $v) {
                $dia = \Carbon\CarbonImmutable::parse($v->paid_on)->addDays($dias)->toDateString();
                $valor = self::centavos($v->amount) * ($v->is_return ? -1 : 1);
                $bruto[$dia] = ($bruto[$dia] ?? 0) + $valor;
                $esperado[$dia] = ($esperado[$dia] ?? 0) + $valor - (int) round($valor * (float) $regra["taxa_{$tipo}"] / 100); // a operadora arredonda venda a venda
            }
        }
        $parecido = '%'.addcslashes($texto, '%_\\').'%';
        $caiu = DB::table('fin_bank_statement_lines')->where('business_id', $biz)->where('conta_bancaria_id', $conta)->whereNull('deleted_at')->where('valor', '>', 0)->whereBetween('data_movimento', [$de, $ate])->where('descricao', 'like', $parecido)
            ->get(['data_movimento as dia', 'valor'])->concat(DB::table('fin_extrato_lancamentos')->where('business_id', $biz)->where('conta_bancaria_id', $conta)->where('tipo', '!=', 'D')->whereBetween('data', [$de, $ate])->where('descricao', 'like', $parecido)->get(['data as dia', 'valor']))
            ->groupBy(fn ($l) => substr((string) $l->dia, 0, 10))->map(fn ($g) => $g->sum(fn ($l) => self::centavos($l->valor)))->all();
        $dias = array_unique([...array_keys($esperado), ...array_keys($caiu)]);
        sort($dias);
        $linhas = array_map(function (string $dia) use ($bruto, $esperado, $caiu): array {
            [$e, $c] = [$esperado[$dia] ?? 0, $caiu[$dia] ?? 0];

            return [self::dia($dia), self::reais($bruto[$dia] ?? 0), self::reais($e), self::reais($c), $e === $c ? 'Confere' : ($dia > now()->toDateString() ? 'Ainda vai cair' : ($c < $e ? 'Faltam ' : 'Sobram ').self::reais(abs($e - $c)))];
        }, $dias);

        return $this->quadro(['Cai em', 'Vendido no cartão', 'Deve cair', 'Caiu', 'Situação'], $linhas,
            [['Taxa da operadora', self::reais(array_sum($bruto) - array_sum($esperado))], ['Deve cair no mês', self::reais(array_sum($esperado))], ['Caiu no mês', self::reais(array_sum($caiu))]],
            ['Fim de semana e feriado empurram o depósito: confira a soma de dois dias vizinhos antes de reclamar com a operadora.']);
    }
}

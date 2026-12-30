<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\BaixaManual;
use Modules\Financeiro\Services\ContaAClassificar;

/** Aplicação e resgate: o que se aplica só muda de lugar, e o que passa do aplicado no resgate vira receita de rendimento (US-FIN-100). */
final class Aplicacao extends Rotina
{
    public function __construct(private readonly BaixaManual $baixa)
    {
    }

    public function chave(): string
    {
        return 'aplicacoes';
    }

    public function paraFazer(): array
    {
        return ['financeiro.contas_bancarias.manage'];
    }

    public function campos(int $biz): array
    {
        return [
            ['nome' => 'acao', 'rotulo' => 'O que fazer', 'tipo' => 'escolha', 'obrigatorio' => true, 'opcoes' => [['id' => 'aplicar', 'texto' => 'Aplicar dinheiro'], ['id' => 'resgatar', 'texto' => 'Resgatar']]],
            ['nome' => 'aplicacao', 'rotulo' => 'Aplicação (no resgate)', 'tipo' => 'escolha', 'opcoes' => DB::table('fin_aplicacoes')->where('business_id', $biz)->where('saldo', '>', 0)->orderBy('nome')->get()
                ->map(fn ($a) => ['id' => (int) $a->id, 'texto' => "{$a->nome} · ".self::reais(self::centavos($a->saldo))])->all()],
            ['nome' => 'nome', 'rotulo' => 'Nome (ao aplicar)', 'tipo' => 'texto'],
            ['nome' => 'conta', 'rotulo' => 'Conta bancária', 'tipo' => 'escolha', 'obrigatorio' => true, 'opcoes' => $this->opcoesDeContas($biz)],
            ['nome' => 'data', 'rotulo' => 'Data', 'tipo' => 'data', 'obrigatorio' => true],
            ['nome' => 'valor', 'rotulo' => 'Valor aplicado ou resgatado do que foi aplicado', 'tipo' => 'valor', 'obrigatorio' => true],
            ['nome' => 'rendimento', 'rotulo' => 'Rendimento que veio junto, já sem imposto', 'tipo' => 'valor', 'padrao' => 0],
        ];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [$a, $valor, $rende, $data, , $nome] = $this->conta($biz, $d);
        $antes = $a === null ? 0 : self::centavos($a->saldo);

        return $this->quadro(['Aplicação', 'Data', 'Movimento', 'Rendimento', 'Fica aplicado'], [[$nome, $data->format('d/m/Y'), ($a === null ? 'Aplica ' : 'Resgata ').self::reais($valor), self::reais($rende),
            self::reais($a === null ? $valor : $antes - $valor)]], [['Muda no saldo da conta', self::reais($a === null ? -$valor : $valor + $rende)], ['Vira receita', self::reais($rende)]]);
    }

    public function fazer(int $biz, array $d, User $quem): string
    {
        [$a, $valor, $rende, $data, $conta, $nome] = $this->conta($biz, $d);
        MovimentoDeConta::gravar($biz, $conta, $a === null ? -$valor : $valor, $data->toDateString(), ($a === null ? 'Aplicação ' : 'Resgate ').$nome, (int) $quem->id);
        if ($a === null) {
            DB::table('fin_aplicacoes')->insert(['business_id' => $biz, 'nome' => $nome, 'saldo' => $valor / 100, 'created_by' => $quem->id, 'created_at' => now(), 'updated_at' => now()]);

            return self::reais($valor)." aplicados em {$nome}.";
        }
        DB::table('fin_aplicacoes')->where('business_id', $biz)->where('id', $a->id)->update(['saldo' => (self::centavos($a->saldo) - $valor) / 100, 'updated_at' => now()]);
        if ($rende > 0) {
            $t = $this->lancar($biz, 'receber', $rende, $nome, $data->toDateString(), $quem, ['observacoes' => "Rendimento de {$nome}",
                'plano_conta_id' => ContaAClassificar::garantir($biz, '3.3.99.901', 'Rendimento de aplicações', 'receita', 'credito', '3.3')]);
            $this->baixa->gravar($t, $conta, null, 'transferencia', $data->toDateString(), (int) $quem->id, '', [], "Rendimento de {$nome}");
        }

        return self::reais($valor)." resgatados de {$nome}".($rende > 0 ? ', com '.self::reais($rende).' de rendimento' : '').'.';
    }

    /** @return array{0: ?object, 1: int, 2: int, 3: \Carbon\CarbonImmutable, 4: int, 5: string} */
    private function conta(int $biz, array $d): array
    {
        $resgata = ($d['acao'] ?? '') === 'resgatar';
        $a = $resgata ? (DB::table('fin_aplicacoes')->where('business_id', $biz)->where('id', (int) ($d['aplicacao'] ?? 0))->lockForUpdate()->first() ?? throw new \DomainException('Escolha a aplicação.')) : null;
        $nome = $a === null ? mb_substr(trim((string) ($d['nome'] ?? '')), 0, 120) : (string) $a->nome;
        $valor = self::centavos($d['valor'] ?? 0);
        $rende = self::centavos($d['rendimento'] ?? 0);
        match (true) {
            ! in_array($d['acao'] ?? '', ['aplicar', 'resgatar'], true) => throw new \DomainException('Escolha aplicar ou resgatar.'),
            $nome === '' => throw new \DomainException('Dê um nome à aplicação.'),
            $valor < 1 => throw new \DomainException('Informe o valor.'),
            $rende < 0 || ($rende > 0 && ! $resgata) => throw new \DomainException('Rendimento só entra no resgate.'),
            $resgata && $valor > self::centavos($a->saldo) => throw new \DomainException('Não há tudo isso aplicado. O que passar é rendimento: informe no campo dele.'),
            default => null,
        };

        return [$a, $valor, $rende, self::data($d, 'data'), $this->contaDaEmpresa($biz, $d['conta'] ?? 0), $nome];
    }
}

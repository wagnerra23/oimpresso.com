<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Modules\Financeiro\Models\TituloBaixa;
use Modules\Financeiro\Services\BaixaManual;
use Modules\Financeiro\Services\ContaAClassificar;

/** Imposto retido num pagamento: o fornecedor recebe o líquido e a guia vira conta a pagar. A despesa continua a mesma (US-FIN-100). */
final class ReterImposto extends Rotina
{
    private const IMPOSTOS = ['ISS', 'INSS', 'IRRF', 'PIS, COFINS e CSLL'];

    public function chave(): string
    {
        return 'reter_imposto';
    }

    public function paraFazer(): array
    {
        return ['financeiro.contas_pagar.pagar'];
    }

    public function campos(int $biz): array
    {
        return [
            ['nome' => 'titulo', 'rotulo' => 'Conta a pagar', 'tipo' => 'escolha', 'obrigatorio' => true, 'opcoes' => $this->opcoesDeTitulos($biz, 'pagar')],
            ['nome' => 'imposto', 'rotulo' => 'Imposto', 'tipo' => 'escolha', 'obrigatorio' => true, 'opcoes' => array_map(fn (string $i) => ['id' => $i, 'texto' => $i], self::IMPOSTOS)],
            ['nome' => 'percentual', 'rotulo' => 'Percentual', 'tipo' => 'numero', 'obrigatorio' => true, 'dica' => 'O percentual da nota. Confirme com o contador.'],
            ['nome' => 'vencimento', 'rotulo' => 'Vencimento da guia', 'tipo' => 'data', 'obrigatorio' => true],
        ];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [$t, $imposto, $retido, $venc] = $this->conta($biz, $d);

        return $this->quadro(['Conta', 'Vencimento', 'Valor'], [
            [(string) $t->cliente_descricao, self::dia($t->vencimento), self::reais(self::centavos($t->valor_aberto) - $retido)],
            ["Guia de {$imposto}", $venc->format('d/m/Y'), self::reais($retido)],
        ], [['Valor da conta', self::reais(self::centavos($t->valor_total))], ['Retido', self::reais($retido)]]);
    }

    public function fazer(int $biz, array $d, User $quem): string
    {
        [$t, $imposto, $retido, $venc] = $this->conta($biz, $d);
        $this->abater($t, $retido, TituloBaixa::MEIO_COMPENSACAO, "{$imposto} retido", $quem);
        $guia = $this->lancar($biz, 'pagar', $retido, "Guia de {$imposto}", $venc->toDateString(), $quem, ['competencia_mes' => (string) $t->competencia_mes,
            'plano_conta_id' => ContaAClassificar::garantir($biz, '2.1.99.901', 'Impostos retidos a recolher', 'passivo', 'credito', '2.1'),
            'origem_chave' => "retido:{$t->id}:".md5($imposto), 'observacoes' => "{$imposto} retido da conta {$t->numero}"]);

        app(BaixaManual::class)->acertarOrigem($biz, (int) $t->id); // a compra passa a contar o retido, e fecha quando o resto for pago

        return "{$imposto} retido: guia {$guia->numero} de ".self::reais($retido).'.';
    }

    /** @return array{0: \Modules\Financeiro\Models\Titulo, 1: string, 2: int, 3: \Carbon\CarbonImmutable} */
    private function conta(int $biz, array $d): array
    {
        $t = $this->abertos($biz, [$d['titulo'] ?? 0], 'pagar')->first();
        $imposto = (string) ($d['imposto'] ?? '');
        $pct = (float) ($d['percentual'] ?? 0);
        if (! in_array($imposto, self::IMPOSTOS, true)) {
            throw new \DomainException('Escolha o imposto.');
        }
        if ($pct <= 0 || $pct > 40) {
            throw new \DomainException('O percentual precisa ficar entre 0 e 40.');
        }
        if (\Modules\Financeiro\Models\Titulo::query()->where('business_id', $biz)->where('origem_chave', "retido:{$t->id}:".md5($imposto))->exists()) {
            throw new \DomainException("O {$imposto} desta conta já foi retido.");
        }
        $retido = (int) round(self::centavos($t->valor_total) * $pct / 100);
        if ($retido < 1 || $retido >= self::centavos($t->valor_aberto)) {
            throw new \DomainException('O imposto não cabe no que falta pagar desta conta.');
        }

        return [$t, $imposto, $retido, self::data($d, 'vencimento')];
    }
}

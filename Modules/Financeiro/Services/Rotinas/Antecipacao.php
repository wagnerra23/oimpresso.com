<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Str;
use Modules\Financeiro\Services\BaixaManual;
use Modules\Financeiro\Services\ContaAClassificar;

/** Antecipação: as contas saem do que há a receber pelo valor inteiro e a taxa do banco vira despesa paga, na mesma conta (US-FIN-100). */
final class Antecipacao extends Rotina
{
    public function __construct(private readonly BaixaManual $baixa)
    {
    }

    public function chave(): string
    {
        return 'antecipar';
    }

    public function paraFazer(): array
    {
        return ['financeiro.contas_receber.baixar'];
    }

    public function campos(int $biz): array
    {
        return [
            ['nome' => 'titulos', 'rotulo' => 'Contas antecipadas', 'tipo' => 'varios', 'obrigatorio' => true, 'opcoes' => $this->opcoesDeTitulos($biz, 'receber')],
            ['nome' => 'taxa', 'rotulo' => 'Taxa cobrada', 'tipo' => 'valor', 'obrigatorio' => true],
            ['nome' => 'quem', 'rotulo' => 'Quem antecipou', 'tipo' => 'texto', 'obrigatorio' => true],
            ['nome' => 'conta', 'rotulo' => 'Conta onde entrou', 'tipo' => 'escolha', 'obrigatorio' => true, 'opcoes' => $this->opcoesDeContas($biz)],
            ['nome' => 'data', 'rotulo' => 'Data', 'tipo' => 'data', 'obrigatorio' => true],
        ];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [$titulos, $total, $taxa] = $this->conta($biz, $d);

        return $this->quadro(['Pessoa', 'Conta', 'Vencia em', 'Valor'], $titulos->map(fn ($t) => [(string) $t->cliente_descricao, (string) $t->numero, self::dia($t->vencimento), self::reais(self::centavos($t->valor_aberto))])->values()->all(),
            [['Total das contas', self::reais($total)], ['Taxa', self::reais($taxa).' ('.number_format($taxa / $total * 100, 2, ',', '.').'%)'], ['Entra na conta', self::reais($total - $taxa)]],
            ['Se o cliente não pagar e o banco cobrar de volta, estorne a baixa da conta dele.']);
    }

    public function fazer(int $biz, array $d, User $quem): string
    {
        [$titulos, $total, $taxa, $conta, $data, $banco] = $this->conta($biz, $d);
        foreach ($titulos as $t) {
            $this->baixa->gravar($t, $conta, null, 'transferencia', $data->toDateString(), (int) $quem->id, '', [], "Antecipada com {$banco}");
            $this->baixa->acertarOrigem($biz, (int) $t->id);
        }
        if ($taxa > 0) {
            $despesa = \Modules\Financeiro\Services\Recursos\AlcadaDePagamento::jaSaiu(fn () => $this->lancar($biz, 'pagar', $taxa, $banco, $data->toDateString(), $quem, ['observacoes' => 'Taxa de antecipação de '.$titulos->count().' conta(s)',
                'plano_conta_id' => ContaAClassificar::garantir($biz, '5.3.99.902', 'Taxa de antecipação', 'despesa', 'debito', '5.3')]));
            $this->baixa->gravar($despesa, $conta, null, 'transferencia', $data->toDateString(), (int) $quem->id, (string) Str::uuid(), [], 'Taxa de antecipação');
        }

        return $titulos->count().' conta(s) antecipada(s): entraram '.self::reais($total - $taxa).'.';
    }

    /** @return array{0: \Illuminate\Support\Collection<int, \Modules\Financeiro\Models\Titulo>, 1: int, 2: int, 3: int, 4: \Carbon\CarbonImmutable, 5: string} */
    private function conta(int $biz, array $d): array
    {
        $titulos = $this->abertos($biz, $d['titulos'] ?? [], 'receber');
        $total = (int) $titulos->sum(fn ($t) => self::centavos($t->valor_aberto));
        $taxa = self::centavos($d['taxa'] ?? 0);
        $banco = mb_substr(trim((string) ($d['quem'] ?? '')), 0, 120);
        if ($taxa < 0 || $taxa >= $total || $banco === '') {
            throw new \DomainException('Informe quem antecipou e uma taxa menor que o total.');
        }

        return [$titulos, $total, $taxa, $this->contaDaEmpresa($biz, $d['conta'] ?? 0), self::data($d, 'data'), $banco];
    }
}

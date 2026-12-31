<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;

/** Despesa que o funcionário pagou do bolso: nasce como conta a pagar a ele e espera aprovação (US-FIN-100). */
final class Reembolso extends Rotina
{
    public function chave(): string
    {
        return 'reembolso';
    }

    public function paraFazer(): array
    {
        return ['financeiro.lancamentos.create', 'financeiro.contas_pagar.create'];
    }

    public function permissoes(): array
    {
        return ['financeiro.dashboard.view', 'financeiro.lancamentos.create'];
    }

    public function campos(int $biz): array
    {
        return [
            ['nome' => 'funcionario', 'rotulo' => 'Funcionário', 'tipo' => 'escolha', 'obrigatorio' => true, 'opcoes' => DB::table('users')->where('business_id', $biz)->whereNull('deleted_at')
                ->orderBy('first_name')->get(['id', 'first_name', 'last_name'])->map(fn ($u) => ['id' => (int) $u->id, 'texto' => trim("{$u->first_name} {$u->last_name}")])->all()],
            ['nome' => 'motivo', 'rotulo' => 'O que foi pago', 'tipo' => 'texto', 'obrigatorio' => true],
            ['nome' => 'valor', 'rotulo' => 'Valor', 'tipo' => 'valor', 'obrigatorio' => true],
            ['nome' => 'gasto_em', 'rotulo' => 'Data do gasto', 'tipo' => 'data', 'obrigatorio' => true],
            ['nome' => 'vencimento', 'rotulo' => 'Reembolsar até', 'tipo' => 'data', 'obrigatorio' => true],
            ['nome' => 'plano', 'rotulo' => 'Plano de contas', 'tipo' => 'escolha', 'opcoes' => $this->opcoesDePlanos($biz, ['despesa', 'custo'])],
        ];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [$pessoa, $motivo, $valor, $gasto, $venc] = $this->conta($biz, $d);

        return $this->quadro(['Funcionário', 'Gasto', 'Data', 'Reembolsar até', 'Valor'], [[$pessoa, $motivo, $gasto->format('d/m/Y'), $venc->format('d/m/Y'), self::reais($valor)]], [],
            ['O pagamento só sai depois de aprovado. Anexe o comprovante na conta.']);
    }

    public function fazer(int $biz, array $d, User $quem): string
    {
        [$pessoa, $motivo, $valor, $gasto, $venc] = $this->conta($biz, $d);
        $t = $this->lancar($biz, 'pagar', $valor, $pessoa, $venc->toDateString(), $quem, ['competencia_mes' => $gasto->format('Y-m'), 'observacoes' => "Reembolso: {$motivo}",
            'plano_conta_id' => $this->planoDaEmpresa($biz, $d['plano'] ?? null), 'metadata' => ['reembolso_de' => (int) $d['funcionario'], 'gasto_em' => $gasto->toDateString()]]);
        $t->forceFill(['aprovacao_status' => 'pendente'])->save();

        return "Reembolso {$t->numero} de {$pessoa}: ".self::reais($valor).', esperando aprovação.';
    }

    /** @return array{0: string, 1: string, 2: int, 3: \Carbon\CarbonImmutable, 4: \Carbon\CarbonImmutable} */
    private function conta(int $biz, array $d): array
    {
        $u = DB::table('users')->where('business_id', $biz)->where('id', (int) ($d['funcionario'] ?? 0))->whereNull('deleted_at')->first(['first_name', 'last_name'])
            ?? throw new \DomainException('Escolha o funcionário.');
        $motivo = trim((string) ($d['motivo'] ?? ''));
        $valor = self::centavos($d['valor'] ?? 0);
        $gasto = self::data($d, 'gasto_em');
        match (true) {
            $motivo === '' => throw new \DomainException('Escreva o que foi pago.'),
            $valor < 1 => throw new \DomainException('Informe o valor.'),
            $gasto->isFuture() => throw new \DomainException('A data do gasto não pode ser futura.'),
            default => null,
        };

        return [trim("{$u->first_name} {$u->last_name}"), mb_substr($motivo, 0, 200), $valor, $gasto, self::data($d, 'vencimento')];
    }
}

<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;

/** Contrato com valor fechado, pago por medição (US-FIN-101). */
final class NovoContrato extends Rotina
{
    public function chave(): string
    {
        return 'contratos';
    }

    public function paraFazer(): array
    {
        return ['financeiro.lancamentos.create'];
    }

    public function campos(int $biz): array
    {
        return [
            ['nome' => 'numero', 'rotulo' => 'Número', 'tipo' => 'texto', 'obrigatorio' => true],
            ['nome' => 'tipo', 'rotulo' => 'Contrato a', 'tipo' => 'escolha', 'obrigatorio' => true, 'opcoes' => [['id' => 'pagar', 'texto' => 'Pagar'], ['id' => 'receber', 'texto' => 'Receber']]],
            ['nome' => 'pessoa', 'rotulo' => 'Pessoa', 'tipo' => 'escolha', 'obrigatorio' => true, 'opcoes' => $this->opcoesDeContatos($biz, ['customer', 'supplier', 'both'])],
            ['nome' => 'objeto', 'rotulo' => 'O que foi contratado', 'tipo' => 'texto', 'obrigatorio' => true],
            ['nome' => 'valor', 'rotulo' => 'Valor total', 'tipo' => 'valor', 'obrigatorio' => true],
            ['nome' => 'retencao', 'rotulo' => 'Garantia retida em cada medição (%)', 'tipo' => 'numero', 'padrao' => 0, 'dica' => 'Fica para o fim do contrato.'],
            ['nome' => 'fim', 'rotulo' => 'Termina em', 'tipo' => 'data', 'obrigatorio' => true],
            ['nome' => 'plano', 'rotulo' => 'Plano de contas', 'tipo' => 'escolha', 'opcoes' => $this->opcoesDePlanos($biz, ['receita', 'despesa', 'custo'])],
        ];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        $c = $this->conta($biz, $d);

        return $this->quadro(['Contrato', 'Pessoa', 'Termina em', 'Garantia', 'Valor'], [[$c['numero'], $c['pessoa'], self::dia($c['fim']), number_format($c['retencao'], 2, ',', '.').'%', self::reais($c['valor'])]], [], ['Nenhuma conta nasce agora: cada medição lança a sua.']);
    }

    public function fazer(int $biz, array $d, User $quem): string
    {
        $c = $this->conta($biz, $d);
        DB::table('fin_contratos')->insert(['business_id' => $biz, 'numero' => $c['numero'], 'tipo' => $d['tipo'], 'contato_id' => (int) $d['pessoa'], 'objeto' => $c['objeto'], 'valor' => $c['valor'] / 100, 'retencao' => $c['retencao'],
            'fim' => $c['fim'], 'plano_conta_id' => $c['plano'], 'created_by' => $quem->id, 'created_at' => now(), 'updated_at' => now()]);

        return "Contrato {$c['numero']} guardado: ".self::reais($c['valor']).'.';
    }

    /** @return array{numero: string, pessoa: string, objeto: string, valor: int, retencao: float, fim: string, plano: int|null} */
    private function conta(int $biz, array $d): array
    {
        $p = $this->contatoDaEmpresa($biz, $d['pessoa'] ?? 0);
        $c = ['numero' => mb_substr(trim((string) ($d['numero'] ?? '')), 0, 60), 'pessoa' => (string) ($p->name ?: $p->supplier_business_name), 'objeto' => mb_substr(trim((string) ($d['objeto'] ?? '')), 0, 255),
            'valor' => self::centavos($d['valor'] ?? 0), 'retencao' => round((float) ($d['retencao'] ?? 0), 2), 'fim' => self::data($d, 'fim')->toDateString(), 'plano' => $this->planoDaEmpresa($biz, $d['plano'] ?? null)];
        match (true) {
            $c['numero'] === '' || $c['objeto'] === '' || ! in_array($d['tipo'] ?? '', ['pagar', 'receber'], true) => throw new \DomainException('Preencha o número, o tipo e o que foi contratado.'),
            $c['valor'] < 1 => throw new \DomainException('Informe o valor.'),
            $c['retencao'] < 0 || $c['retencao'] > 50 => throw new \DomainException('A garantia vai de 0 a 50%.'),
            DB::table('fin_contratos')->where('business_id', $biz)->where('numero', $c['numero'])->exists() => throw new \DomainException('Já existe contrato com este número.'),
            default => null,
        };

        return $c;
    }
}

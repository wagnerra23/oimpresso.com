<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\Transaction;
use App\User;
use Illuminate\Support\Facades\DB;

/**
 * Regra `relatorios_so_as_proprias` (Segurança › Regras), que nasce desligada: quem na lista de Vendas só vê as
 * próprias (`Transaction::soVeAsPropriasVendas`) passa a ver só as próprias também em Vendas por produto, Pagamentos
 * de venda e Comissão por vendedor. "Próprias" é o mesmo da lista: as que a pessoa criou e as de comissão dela,
 * conforme a permissão, com a equipe que a empresa marcou (`Alcance`).
 *
 * Tier 0: a empresa vem no parâmetro, e o filtro de `business_id` continua na consulta de quem chama.
 */
final class RelatoriosDeCadaUm
{
    public const REGRA = 'relatorios_so_as_proprias';

    public function __construct(private readonly RegrasDaEmpresa $regras) {}

    public function limita(int $businessId, ?User $quem): bool
    {
        return $quem !== null && Transaction::soVeAsPropriasVendas($quem) && $this->regras->vale(self::REGRA, $businessId);
    }

    /**
     * As pessoas de quem ela pode ver totais e comissão: ela e a equipe. null = todas.
     *
     * @return non-empty-list<int>|null
     */
    public function pessoas(int $businessId, ?User $quem): ?array
    {
        return $this->limita($businessId, $quem) ? Alcance::equipe($quem->id) : null;
    }

    /**
     * Para `->tap(...)` numa consulta com a venda em `$tabela`. Sem limite, não mexe na consulta.
     *
     * @return \Closure(mixed): void
     */
    public function vendas(int $businessId, ?User $quem, string $tabela = 'transactions'): \Closure
    {
        $limita = $this->limita($businessId, $quem);

        return function ($consulta) use ($limita, $quem, $tabela): void {
            if ($limita) {
                $consulta->where(fn ($q) => $this->daPessoa($q, $quem, $tabela));
            }
        };
    }

    /**
     * Devoluções: vale de quem é a venda devolvida; a devolução sem venda de origem é de quem a lançou.
     *
     * @return \Closure(mixed): void
     */
    public function devolucoes(int $businessId, ?User $quem): \Closure
    {
        $limita = $this->limita($businessId, $quem);

        return function ($consulta) use ($limita, $quem, $businessId): void {
            if (! $limita) {
                return;
            }
            $consulta->where(fn ($q) => $q
                ->whereIn('transactions.return_parent_id', DB::table('transactions as venda')->where('venda.business_id', $businessId)
                    ->where(fn ($v) => $this->daPessoa($v, $quem, 'venda'))->select('venda.id'))
                ->orWhere(fn ($semVenda) => $semVenda->whereNull('transactions.return_parent_id')
                    ->whereIn('transactions.created_by', Alcance::equipe($quem->id))));
        };
    }

    /** O mesmo recorte de `Transaction::queAListaMostraPara`, para a venda finalizada. */
    private function daPessoa(mixed $q, User $quem, string $tabela): void
    {
        $equipe = Alcance::equipe($quem->id);
        if ($quem->hasAnyPermission(Transaction::VE_AS_QUE_CRIOU)) {
            $q->orWhereIn($tabela.'.created_by', $equipe);
        }
        if ($quem->hasAnyPermission(Transaction::VE_AS_DE_COMISSAO)) {
            $q->orWhereIn($tabela.'.commission_agent', $equipe);
        }
    }
}

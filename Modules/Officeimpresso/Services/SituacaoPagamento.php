<?php

declare(strict_types=1);

namespace Modules\Officeimpresso\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Situação da mensalidade de cada empresa-cliente, para o time da operadora.
 *
 * As mensalidades ficam na empresa configurada em `officeimpresso.mensalidade_business_id`
 * (247, decisão [W] 2026-12-21) e o atendimento na operadora. A fatura (`rb_invoices`) aponta
 * para um CONTATO dessa empresa, não para o `business` do cliente: a ligação é o CNPJ
 * (`contacts.tax_number` × `business.cnpj`, só dígitos).
 *
 * Cross-tenant de propósito, e por isso devolve UMA palavra por empresa e nada mais: nenhum
 * valor, vencimento, número de fatura, quantidade ou nome de contato sai daqui. Quem vê é
 * quem já abre a ficha (authorizeAccess = usuário da operadora, AcessoOperador).
 *
 *  - em_atraso : há fatura vencida e não paga (`overdue`, ou `open` com vencimento antes de hoje)
 *  - em_dia    : o contato tem fatura e nenhuma em atraso
 *  - sem_vinculo : CNPJ vazio, nenhum contato com o CNPJ, ou contato sem fatura — nunca
 *                  vira "em dia" sem ter sido conferido
 */
final class SituacaoPagamento
{
    public const EM_DIA = 'em_dia';

    public const EM_ATRASO = 'em_atraso';

    public const SEM_VINCULO = 'sem_vinculo';

    /**
     * @param  array<int, int>  $empresaIds
     * @return array<int, string> empresa_id => situação
     */
    public function paraEmpresas(array $empresaIds): array
    {
        $empresaIds = array_values(array_unique(array_map('intval', $empresaIds)));
        $saida = array_fill_keys($empresaIds, self::SEM_VINCULO);
        $cobranca = (int) config('officeimpresso.mensalidade_business_id', 0);

        if ($empresaIds === [] || $cobranca <= 0) {
            return $saida;
        }

        // empresa => CNPJ só com dígitos; CNPJ vazio fica sem vínculo.
        $cnpjDe = [];
        foreach (DB::table('business')->whereIn('id', $empresaIds)->get(['id', 'cnpj']) as $b) {
            $digitos = self::digitos($b->cnpj);
            if ($digitos !== '') {
                $cnpjDe[(int) $b->id] = $digitos;
            }
        }
        if ($cnpjDe === []) {
            return $saida;
        }

        // Contatos da empresa de cobrança com esses CNPJs. Tabela core sem escopo global;
        // o business_id é filtrado aqui à mão.
        $contatosDoCnpj = [];
        DB::table('contacts')
            ->where('business_id', $cobranca)
            ->whereNull('deleted_at')
            ->whereNotNull('tax_number')
            ->whereIn(DB::raw(self::sqlDigitos('tax_number')), array_values(array_unique($cnpjDe)))
            ->get(['id', 'tax_number'])
            ->each(function ($c) use (&$contatosDoCnpj) {
                $contatosDoCnpj[self::digitos($c->tax_number)][] = (int) $c->id;
            });
        if ($contatosDoCnpj === []) {
            return $saida;
        }

        $contatos = array_merge(...array_values($contatosDoCnpj));
        $hoje = Carbon::today()->toDateString();

        $comFatura = [];
        $emAtraso = [];
        DB::table('rb_invoices')
            ->where('business_id', $cobranca)
            ->whereIn('contact_id', $contatos)
            ->whereNull('deleted_at')
            ->whereNotIn('status', ['canceled', 'refunded'])
            ->groupBy('contact_id')
            ->selectRaw(
                "contact_id, MAX(CASE WHEN status = 'overdue' OR (status = 'open' AND vencimento < ?) THEN 1 ELSE 0 END) as atrasada",
                [$hoje]
            )
            ->get()
            ->each(function ($r) use (&$comFatura, &$emAtraso) {
                $comFatura[(int) $r->contact_id] = true;
                if ((int) $r->atrasada === 1) {
                    $emAtraso[(int) $r->contact_id] = true;
                }
            });

        foreach ($cnpjDe as $empresaId => $cnpj) {
            $ids = $contatosDoCnpj[$cnpj] ?? [];
            $temFatura = array_filter($ids, fn ($id) => isset($comFatura[$id]));
            if ($temFatura === []) {
                continue;
            }
            $saida[$empresaId] = array_filter($ids, fn ($id) => isset($emAtraso[$id])) !== []
                ? self::EM_ATRASO
                : self::EM_DIA;
        }

        return $saida;
    }

    public function paraEmpresa(int $empresaId): string
    {
        return $this->paraEmpresas([$empresaId])[$empresaId];
    }

    /**
     * Esta empresa-cliente já paga (ou vai pagar) a mensalidade por contrato? Procura na empresa das mensalidades e na operadora,
     * porque o contrato fechado no funil nasce na empresa do negócio. Pausado e em atraso contam; cancelado não. CNPJ vazio = não.
     *
     * Quem cobra o fim do teste pergunta antes, para o mesmo cliente não ser cobrado pelos dois caminhos (US-RB-086).
     */
    public function temContrato(int $empresaId): bool
    {
        $cnpj = self::digitos(DB::table('business')->where('id', $empresaId)->value('cnpj'));
        if ($cnpj === '') {
            return false;
        }
        $quemCobra = array_values(array_diff(self::quemCobra(), [$empresaId]));

        return $quemCobra !== [] && DB::table('rb_subscriptions as s')->join('contacts as c', fn ($j) => $j->on('c.id', '=', 's.contact_id')->on('c.business_id', '=', 's.business_id'))
            ->whereIn('s.business_id', $quemCobra)->whereNull('s.deleted_at')->where('s.status', '!=', 'canceled')->whereNull('c.deleted_at')
            ->whereRaw(self::sqlDigitos('c.tax_number').' = ?', [$cnpj])->exists();
    }

    /** @return list<int> as empresas que cobram mensalidade: a das mensalidades e a operadora */
    public static function quemCobra(): array
    {
        return array_values(array_unique(array_filter([(int) config('officeimpresso.mensalidade_business_id', 0), (int) config('app.saas_owner_business_id', 0)], fn (int $id) => $id > 0)));
    }

    /**
     * O caminho inverso de temContrato(): de quais empresas-clientes é este contato de quem cobra a mensalidade. CNPJ vazio = nenhuma.
     *
     * @return list<int>
     */
    public function empresasDoContato(int $quemCobraId, int $contatoId): array
    {
        $cnpj = self::digitos(DB::table('contacts')->where('business_id', $quemCobraId)->where('id', $contatoId)->value('tax_number'));
        if ($cnpj === '' || ! in_array($quemCobraId, self::quemCobra(), true)) {
            return [];
        }

        return DB::table('business')->where('id', '!=', $quemCobraId)->whereRaw(self::sqlDigitos('cnpj').' = ?', [$cnpj])
            ->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    private static function digitos(?string $v): string
    {
        return preg_replace('/\D+/', '', (string) $v) ?? '';
    }

    private static function sqlDigitos(string $coluna): string
    {
        return "REPLACE(REPLACE(REPLACE(REPLACE({$coluna}, '.', ''), '/', ''), '-', ''), ' ', '')";
    }
}

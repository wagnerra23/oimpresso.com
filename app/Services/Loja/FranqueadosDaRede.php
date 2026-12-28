<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\User;
use Illuminate\Support\Facades\DB;

/**
 * Quem são os franqueados e o que cada pessoa enxerga deles (caso G13, chave `franquia`, UC-VLOJ-688 e 689).
 *
 * O franqueado é um cliente do cadastro com contrato (% de royalties, % de fundo de propaganda, mínimo por mês e dia de vencer) e
 * lojas: as que vendem por este sistema, e "de fora", quando a venda chega por relatório.
 *
 * QUEM VÊ O QUÊ. A rede (gerente com acesso a todas as lojas) vê todos. As outras pessoas só veem o franqueado cujas lojas são
 * TODAS delas: quem trabalha em uma de duas lojas não vê a conta do dono. Tier 0: empresa sempre explícita.
 */
final class FranqueadosDaRede
{
    public const CHAVE = 'franquia';

    public const PERMISSOES = ['business_settings.access', 'purchase.create', 'purchase_n_sell_report.view'];

    /** A rede: cadastra, aprova e fecha o mês. */
    public function ehDaRede(User $u, int $biz): bool
    {
        return $u->can('business_settings.access') && $u->permitted_locations($biz) === 'all';
    }

    /** @return list<int> os franqueados que esta pessoa pode ver */
    public function visiveis(User $u, int $biz): array
    {
        $lojas = $this->lojas($biz);
        $todos = DB::table('loja_franqueados')->where('business_id', $biz)->orderBy('id')->pluck('id')->map(fn ($i) => (int) $i)->all();
        if ($this->ehDaRede($u, $biz)) {
            return $todos;
        }
        $minhas = $u->permitted_locations($biz);
        if ($minhas === 'all') {
            return []; // funcionário da rede sem a permissão de gerente: contrato de franqueado não é com ele
        }
        $minhas = array_map('intval', (array) $minhas);

        return array_values(array_filter($todos, fn (int $f) => ($dele = array_column($lojas[$f] ?? [], 'id')) !== [] && array_diff($dele, $minhas) === []));
    }

    /** @return array<int, list<array{id: int, nome: string}>> franqueado => lojas dele neste sistema */
    public function lojas(int $biz): array
    {
        $saida = [];
        foreach (DB::table('loja_franqueado_lojas as f')->join('business_locations as l', 'l.id', '=', 'f.location_id')->where('f.business_id', $biz)->where('l.business_id', $biz)->orderBy('l.name')->get(['f.franqueado_id', 'l.id', 'l.name']) as $l) {
            $saida[(int) $l->franqueado_id][] = ['id' => (int) $l->id, 'nome' => (string) $l->name];
        }

        return $saida;
    }

    /** @param list<int> $ids @return list<array<string, mixed>> */
    public function lista(int $biz, array $ids): array
    {
        $lojas = $this->lojas($biz);

        return DB::table('loja_franqueados as f')->join('contacts as c', 'c.id', '=', 'f.contact_id')->where('f.business_id', $biz)->where('c.business_id', $biz)->whereIn('f.id', $ids)->orderBy('c.name')
            ->get(['f.*', 'c.name', 'c.supplier_business_name'])->map(fn (object $f) => [
                'id' => (int) $f->id, 'contact_id' => (int) $f->contact_id, 'nome' => trim((string) ($f->supplier_business_name ?: $f->name)), 'lojas' => $lojas[(int) $f->id] ?? [], 'de_fora' => (bool) $f->de_fora,
                'royalties_pct' => (float) $f->royalties_pct, 'fundo_pct' => (float) $f->fundo_pct, 'minimo' => (float) $f->minimo, 'dia_vencimento' => (int) $f->dia_vencimento,
                'tabela' => $f->selling_price_group_id === null ? null : (int) $f->selling_price_group_id, 'inicio' => (string) $f->inicio, 'fim' => $f->fim,
            ])->all();
    }

    public function um(int $biz, int $id): object
    {
        $f = DB::table('loja_franqueados')->where('business_id', $biz)->where('id', $id)->first();
        abort_if($f === null, 404);

        return $f;
    }

    /**
     * Cadastra ou muda o contrato. Mudança vale para os meses ainda abertos: o mês fechado guarda os percentuais dele.
     *
     * @param  array{contact_id: int, lojas: list<int>, de_fora: bool, royalties_pct: float, fundo_pct: float, minimo: float, dia_vencimento: int, tabela: ?int, inicio: string, fim: ?string}  $d
     */
    public function salvar(int $biz, ?int $id, array $d, int $userId): int
    {
        if ($d['lojas'] === [] && ! $d['de_fora']) {
            throw new LojaException('Escolha a loja do franqueado, ou marque que a loja dele é de fora do sistema.');
        }
        if (DB::table('contacts')->where('business_id', $biz)->where('id', $d['contact_id'])->whereIn('type', ['customer', 'both'])->where('is_default', 0)->whereNull('deleted_at')->doesntExist()) {
            throw new LojaException('Escolha o franqueado no cadastro de clientes.');
        }
        if ($d['fim'] !== null && $d['fim'] < $d['inicio']) {
            throw new LojaException('O contrato acaba antes de começar. Confira as datas.');
        }
        if ($d['tabela'] !== null && DB::table('selling_price_groups')->where('business_id', $biz)->where('id', $d['tabela'])->whereNull('deleted_at')->doesntExist()) {
            throw new LojaException('Esta tabela de preço não existe mais.');
        }

        return DB::transaction(function () use ($biz, $id, $d, $userId) {
            if (DB::table('loja_franqueados')->where('business_id', $biz)->where('contact_id', $d['contact_id'])->when($id, fn ($q) => $q->where('id', '<>', $id))->lockForUpdate()->exists()) {
                throw new LojaException('Este cliente já é um franqueado. Abra o contrato dele.');
            }
            $deOutro = DB::table('loja_franqueado_lojas')->whereIn('location_id', $d['lojas'])->when($id, fn ($q) => $q->where('franqueado_id', '<>', $id))->exists();
            if ($deOutro) {
                throw new LojaException('Uma das lojas já é de outro franqueado.');
            }
            $campos = ['contact_id' => $d['contact_id'], 'de_fora' => $d['de_fora'], 'royalties_pct' => $d['royalties_pct'], 'fundo_pct' => $d['fundo_pct'], 'minimo' => $d['minimo'], 'dia_vencimento' => $d['dia_vencimento'],
                'selling_price_group_id' => $d['tabela'], 'inicio' => $d['inicio'], 'fim' => $d['fim'], 'updated_at' => now()];
            if ($id === null) {
                $id = (int) DB::table('loja_franqueados')->insertGetId($campos + ['business_id' => $biz, 'created_by' => $userId, 'created_at' => now()]);
            } else {
                $this->um($biz, $id);
                DB::table('loja_franqueados')->where('id', $id)->update($campos);
                DB::table('loja_franqueado_lojas')->where('franqueado_id', $id)->delete();
            }
            DB::table('loja_franqueado_lojas')->insert(array_map(fn (int $l) => ['business_id' => $biz, 'franqueado_id' => $id, 'location_id' => $l], $d['lojas']));

            return $id;
        });
    }
}

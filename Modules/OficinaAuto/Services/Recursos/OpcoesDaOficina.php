<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services\Recursos;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Whatsapp\Entities\WhatsappConversation;

/** Buscas curtas que preenchem as escolhas das telas (pessoa, fornecedor, compra…) e os nomes de quem já foi escolhido. */
final class OpcoesDaOficina
{
    public const TIPOS = ['usuario', 'cliente', 'fornecedor', 'seguradora', 'unidade', 'compra', 'veiculo', 'peca', 'conversa'];

    private const LIMITE = 20;

    /** @return list<array{id:int,nome:string,detalhe?:string}> */
    public function buscar(int $businessId, string $tipo, string $q, int $limite = self::LIMITE): array
    {
        $q = trim($q);
        if ($tipo === 'conversa') {
            $nomes = $this->nomes($businessId, 'contacts', $q === '' ? [] : DB::table('contacts')->where('business_id', $businessId)->where('name', 'like', "%{$q}%")->limit(200)->pluck('id')->all());
            $conversas = WhatsappConversation::query()->where('business_id', $businessId)
                ->when($q !== '', fn ($c) => $c->where(fn ($w) => $w->whereIn('contact_id', array_keys($nomes))->orWhere('customer_phone', 'like', "%{$q}%")))
                ->orderByDesc('id')->limit($limite)->get();
            $nomes += $this->nomes($businessId, 'contacts', $conversas->pluck('contact_id')->filter()->all());

            return $conversas->map(fn ($c) => ['id' => (int) $c->getKey(), 'nome' => ($nomes[$c->getAttribute('contact_id')] ?? 'Sem nome').' · '.$c->getAttribute('customer_phone')])->values()->all();
        }
        if ($tipo === 'peca') {
            return $this->pecas($businessId, $q, $limite);
        }
        [$consulta, $nome] = $this->consulta($businessId, $tipo);

        $lista = $consulta->when($q !== '', fn (Builder $c) => $c->whereRaw("{$nome} LIKE ?", ["%{$q}%"]))
            ->orderByRaw($tipo === 'compra' ? 'id DESC' : $nome)->limit($limite)->selectRaw("id, {$nome} AS nome")->get()
            ->map(fn (object $l) => ['id' => (int) $l->id, 'nome' => trim((string) $l->nome)]);
        $iguais = $tipo === 'cliente' ? $this->quemEQuem($businessId, $lista->all()) : [];

        return $lista->map(fn (array $l) => $l + (isset($iguais[$l['id']]) ? ['detalhe' => $iguais[$l['id']]] : []))->all();
    }

    /**
     * Clientes de nome igual na mesma lista: a cidade e o fim do celular dizem quem é quem.
     *
     * @param list<array{id:int,nome:string}> $lista
     * @return array<int,string>
     */
    public function quemEQuem(int $businessId, array $lista): array
    {
        $porNome = collect($lista)->groupBy(fn (array $l) => mb_strtolower(trim($l['nome'])));
        $ids = $porNome->filter(fn ($g) => $g->count() > 1)->flatten(1)->pluck('id')->all();

        return $ids === [] ? [] : DB::table('contacts')->where('business_id', $businessId)->whereIn('id', $ids)->get(['id', 'city', 'mobile'])
            ->mapWithKeys(function (object $c): array {
                $fim = substr((string) preg_replace('/\\D/', '', (string) $c->mobile), -4);

                return [(int) $c->id => implode(' · ', array_filter([trim((string) $c->city), $fim === '' ? '' : "celular final {$fim}"])) ?: "cadastro {$c->id}"];
            })->all();
    }

    /**
     * Peça do cadastro, por nome ou código, com o saldo e o preço de venda (este só para quem vê valores).
     *
     * @return list<array{id:int,nome:string,detalhe:string,preco:?float}>
     */
    private function pecas(int $businessId, string $q, int $limite): array
    {
        $veValores = app(ValoresDaOs::class)->podeVer();

        return DB::table('products as p')->where('p.business_id', $businessId)->where('p.is_inactive', 0)
            ->when($q !== '', fn (Builder $c) => $c->where(fn (Builder $w) => $w->where('p.name', 'like', "%{$q}%")->orWhere('p.sku', 'like', "%{$q}%")))
            ->orderBy('p.name')->limit($limite)->select(['p.id', 'p.name', 'p.sku', 'p.enable_stock'])
            ->selectSub(DB::table('variations')->whereColumn('product_id', 'p.id')->whereNull('deleted_at')->orderBy('id')->limit(1)->select('sell_price_inc_tax'), 'preco')
            ->selectSub(DB::table('variation_location_details as d')->join('business_locations as l', 'l.id', '=', 'd.location_id')->where('l.business_id', $businessId)
                ->whereNull('l.deleted_at')->whereColumn('d.product_id', 'p.id')->selectRaw('COALESCE(SUM(d.qty_available), 0)'), 'saldo')
            ->get()->map(fn (object $l) => [
                'id' => (int) $l->id, 'nome' => trim((string) $l->name),
                'detalhe' => implode(' · ', array_filter([(string) $l->sku, (int) $l->enable_stock === 1 ? rtrim(rtrim(number_format((float) $l->saldo, 3, ',', '.'), '0'), ',').' em estoque' : ''])),
                'preco' => $veValores && $l->preco !== null ? round((float) $l->preco, 2) : null,
            ])->all();
    }

    /** @return array{0:Builder,1:string} a consulta já presa à empresa e a expressão do nome (fixa, nunca vinda da tela) */
    private function consulta(int $businessId, string $tipo): array
    {
        return match ($tipo) {
            'usuario' => [DB::table('users')->where('business_id', $businessId)->where('user_type', 'user')->whereNull('deleted_at'), "TRIM(CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, '')))"],
            'fornecedor' => [DB::table('contacts')->where('business_id', $businessId)->whereIn('type', ['supplier', 'both'])->whereNull('deleted_at'), "COALESCE(NULLIF(supplier_business_name, ''), name)"],
            'unidade' => [DB::table('business_locations')->where('business_id', $businessId)->whereNull('deleted_at'), 'name'],
            'compra' => [DB::table('transactions')->where('business_id', $businessId)->where('type', 'purchase'), 'ref_no'],
            'veiculo' => [DB::table('vehicles')->where('business_id', $businessId)->whereNull('deleted_at'), 'plate'],
            default => [DB::table('contacts')->where('business_id', $businessId)->whereIn('type', ['customer', 'both'])->whereNull('deleted_at'), 'name'],
        };
    }

    /** @return array<int,string> nome de cada pessoa da empresa */
    public function nomes(int $businessId, string $tabela, ?array $ids = null): array
    {
        $nome = ['users' => "TRIM(CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, '')))", 'contacts' => "COALESCE(NULLIF(name, ''), supplier_business_name)", 'business_locations' => 'name'][$tabela];

        return DB::table($tabela)->where('business_id', $businessId)->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))
            ->selectRaw("id, {$nome} AS nome")->pluck('nome', 'id')->all();
    }

    /**
     * Nome de quem aparece na ficha da OS e na dos itens, para a tela não mostrar número.
     *
     * @param object $os ficha da OS @param list<object> $itens fichas dos itens
     * @return array{pessoas:array<int,string>,contatos:array<int,string>,unidade:?string}
     */
    public function nomesDaOs(int $businessId, object $os, array $itens, array $outrasPessoas = []): array
    {
        $junta = fn (array $deOs, array $doItem): array => array_values(array_unique(array_filter(array_merge(
            array_map(fn (string $c) => $os->{$c}, $deOs), ...array_map(fn (object $i) => array_map(fn (string $c) => $i->{$c}, $doItem), $itens)))));

        return ['pessoas' => $this->nomes($businessId, 'users', array_merge($junta(['consultor_id', 'qualidade_por', 'desconto_por'], ['mecanico_id', 'retirada_por']), $outrasPessoas)),
            'contatos' => $this->nomes($businessId, 'contacts', $junta(['seguradora_id'], ['fornecedor_id'])),
            'unidade' => $os->location_id === null ? null : ($this->nomes($businessId, 'business_locations', [(int) $os->location_id])[$os->location_id] ?? null)];
    }
}

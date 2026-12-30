<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;

/** Dá um cobrador a cada cliente, com a meta do mês (US-FIN-101). O resultado sai em "Quem deve", por cobrador. */
final class DefinirCobrador extends Rotina
{
    public function chave(): string
    {
        return 'cobradores';
    }

    public function paraFazer(): array
    {
        return ['financeiro.contas_receber.baixar', 'financeiro.contas_receber.create'];
    }

    public function campos(int $biz): array
    {
        return [
            ['nome' => 'cobrador', 'rotulo' => 'Cobrador', 'tipo' => 'escolha', 'obrigatorio' => true, 'opcoes' => DB::table('users')->where('business_id', $biz)->whereNull('deleted_at')->orderBy('first_name')
                ->get(['id', 'first_name'])->map(fn ($u) => ['id' => (int) $u->id, 'texto' => (string) $u->first_name])->all()],
            ['nome' => 'meta', 'rotulo' => 'Meta de recebimento no mês', 'tipo' => 'valor', 'padrao' => 0],
            ['nome' => 'clientes', 'rotulo' => 'Clientes', 'tipo' => 'varios', 'obrigatorio' => true, 'opcoes' => $this->opcoesDeContatos($biz, ['customer', 'both'])],
        ];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [$cobrador, $clientes, $meta] = $this->conta($biz, $d);
        $de = DB::table('fin_cobradores as k')->join('users as u', 'u.id', '=', 'k.user_id')->where('k.business_id', $biz)->pluck('u.first_name', 'k.cliente_id');

        $linhas = [];
        foreach ($clientes as $c) {
            $linhas[] = [(string) $c->name, (string) ($de[$c->id] ?? 'Ninguém'), (string) $cobrador->first_name];
        }

        return $this->quadro(['Cliente', 'Hoje', 'Fica com'], $linhas, [['Meta do mês', self::reais($meta)]]);
    }

    public function fazer(int $biz, array $d, User $quem): string
    {
        [$cobrador, $clientes, $meta] = $this->conta($biz, $d);
        $linhas = [];
        foreach ($clientes as $c) {
            $linhas[] = ['business_id' => $biz, 'cliente_id' => $c->id, 'user_id' => $cobrador->id, 'meta' => $meta / 100, 'created_at' => now(), 'updated_at' => now()];
        }
        DB::table('fin_cobradores')->upsert($linhas,
            ['business_id', 'cliente_id'], ['user_id', 'meta', 'updated_at']);
        DB::table('fin_cobradores')->where('business_id', $biz)->where('user_id', $cobrador->id)->update(['meta' => $meta / 100]); // a meta é da pessoa, não de cada cliente

        return "{$clientes->count()} cliente(s) com {$cobrador->first_name}.";
    }

    /** @return array{0: object, 1: \Illuminate\Support\Collection<int, \stdClass>, 2: int} */
    private function conta(int $biz, array $d): array
    {
        $cobrador = DB::table('users')->where('business_id', $biz)->where('id', (int) ($d['cobrador'] ?? 0))->whereNull('deleted_at')->first(['id', 'first_name']) ?? throw new \DomainException('Escolha o cobrador.');
        $ids = array_values(array_unique(array_map('intval', (array) ($d['clientes'] ?? []))));
        $clientes = DB::table('contacts')->where('business_id', $biz)->whereIn('id', $ids)->whereNull('deleted_at')->orderBy('name')->get(['id', 'name']);
        if ($ids === [] || $clientes->count() !== count($ids)) {
            throw new \DomainException('Escolha os clientes da lista.');
        }
        $meta = self::centavos($d['meta'] ?? 0);

        return $meta >= 0 ? [$cobrador, $clientes, $meta] : throw new \DomainException('A meta não pode ser negativa.');
    }
}

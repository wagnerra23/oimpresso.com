<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use Illuminate\Support\Facades\DB;

/** Diz quem vê e usa uma conta bancária (US-FIN-105). Quem confere é `ContasReservadas`. */
final class ReservarConta extends Regra
{
    public function chave(): string
    {
        return 'por_conta';
    }

    public function campos(int $biz): array
    {
        return [['nome' => 'conta', 'rotulo' => 'Conta', 'tipo' => 'escolha', 'obrigatorio' => true, 'opcoes' => $this->contas($biz)->map(fn (string $n, int $id): array => ['id' => $id, 'texto' => $n])->values()->all()],
            ['nome' => 'pessoas', 'rotulo' => 'Quem vê e usa', 'tipo' => 'varios', 'opcoes' => $this->pessoas($biz)->map(fn (string $n, int $id): array => ['id' => $id, 'texto' => $n])->values()->all(),
                'dica' => 'Ninguém marcado: a conta volta a ficar aberta a todos. O administrador sempre vê.']];
    }

    protected function regra(int $biz, array $d): array
    {
        $contas = $this->contas($biz);
        $todas = $this->pessoas($biz);
        $conta = (int) ($d['conta'] ?? 0);
        $ids = array_values(array_unique(array_map('intval', (array) ($d['pessoas'] ?? []))));
        if (! $contas->has($conta)) {
            throw new \DomainException('Escolha a conta.');
        }
        if ($todas->only($ids)->count() !== count($ids)) {
            throw new \DomainException('Escolha as pessoas da lista.');
        }
        $regra = (array) ($this->atual($biz)['contas'] ?? []);
        unset($regra[$conta]);
        if ($ids !== []) {
            $regra[$conta] = $ids;
        }

        return ['contas' => $regra, 'nomes' => $contas->all(), 'pessoas' => $todas->all()];
    }

    protected function dizer(array $r): array
    {
        return collect($r['nomes'] ?? [])->map(fn (string $nome, int|string $id) => [$nome, isset($r['contas'][$id])
            ? implode(', ', array_map(fn ($p) => (string) ($r['pessoas'][$p] ?? 'Pessoa que saiu'), (array) $r['contas'][$id])) : 'Todos com a permissão da tela'])->values()->all();
    }

    /** @return \Illuminate\Support\Collection<int, string> */
    private function contas(int $biz): \Illuminate\Support\Collection
    {
        return DB::table('accounts')->where('business_id', $biz)->whereNull('deleted_at')->where('is_closed', 0)->orderBy('name')->pluck('name', 'id')->map(fn ($n) => (string) $n);
    }

    /** @return \Illuminate\Support\Collection<int, string> */
    private function pessoas(int $biz): \Illuminate\Support\Collection
    {
        return DB::table('users')->where('business_id', $biz)->whereNull('deleted_at')->orderBy('first_name')->get(['id', 'first_name', 'last_name'])
            ->mapWithKeys(fn (object $u) => [(int) $u->id => trim("{$u->first_name} {$u->last_name}")]);
    }
}

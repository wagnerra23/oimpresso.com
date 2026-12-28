<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Fila das vendedoras no balcão (caso M28, chave `lista_da_vez`, UC-VLOJ-231 a 234).
 *
 * A primeira da fila atende. Quando termina, com ou sem venda, vai para o fim. Se a cliente pediu outra vendedora
 * ("preferência"), essa atende sem perder o lugar. Cada atendimento termina ligado a uma venda ou com o motivo de não ter
 * vendido: é daí que saem a conversão e o que a loja deixou de vender por falta de tamanho.
 *
 * A fila é do dia e da loja: no dia seguinte começa vazia. O computador do balcão é um só, então qualquer pessoa que vende
 * nesta loja mexe na fila; fica gravado quem mexeu (`created_by`).
 *
 * Não mexe em venda, valor nem estoque. Tier 0: empresa e loja sempre explícitas.
 */
final class ListaDaVez
{
    public const MOTIVOS = ['tamanho' => 'Não tinha o tamanho', 'preco' => 'Achou caro', 'cor' => 'Não tinha a cor', 'olhando' => 'Só olhando', 'outro' => 'Outro motivo'];

    public function __construct(private readonly RegrasDaLoja $regras) {}

    public function ligada(int $businessId): bool
    {
        return $this->regras->ligada($businessId, 'lista_da_vez');
    }

    /**
     * A fila de agora: quem espera (na ordem), quem atende, quem está em pausa.
     *
     * @return list<array{user_id: int, nome: string, situacao: string, desde: string, preferencia: bool}>
     */
    public function hoje(int $businessId, int $lojaId): array
    {
        return DB::table('loja_lista_da_vez as v')->join('users as u', 'u.id', '=', 'v.user_id')
            ->leftJoin('loja_atendimentos as a', fn ($j) => $j->on('a.user_id', '=', 'v.user_id')->on('a.location_id', '=', 'v.location_id')->whereNull('a.fim')->where('a.inicio', '>=', Carbon::today()))
            ->where('v.business_id', $businessId)->where('v.location_id', $lojaId)->where('v.dia', Carbon::today()->toDateString())->where('v.situacao', '!=', 'saiu')
            ->orderBy('v.ordem')->orderBy('v.id')
            ->selectRaw("v.user_id, v.situacao, v.updated_at, a.inicio, COALESCE(a.preferencia, 0) as preferencia, TRIM(CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, ''))) as nome")
            ->get()->map(fn (object $r) => ['user_id' => (int) $r->user_id, 'nome' => (string) $r->nome, 'situacao' => (string) $r->situacao,
                'desde' => (string) ($r->inicio ?? $r->updated_at), 'preferencia' => (bool) $r->preferencia])->values()->all();
    }

    /** Entra no fim da fila (ou volta da pausa, também para o fim). */
    public function entrar(int $businessId, int $lojaId, int $userId): void
    {
        $this->travada($businessId, $lojaId, function (array $fila) use ($businessId, $lojaId, $userId) {
            $minha = $fila[$userId] ?? null;
            if ($minha !== null && in_array($minha->situacao, ['fila', 'atendendo'], true)) {
                return; // tocar duas vezes não faz perder o lugar
            }
            DB::table('loja_lista_da_vez')->updateOrInsert($this->chave($businessId, $lojaId, $userId),
                ['ordem' => $this->fim($fila), 'situacao' => 'fila', 'updated_at' => now()] + ($minha === null ? ['created_at' => now()] : []));
        });
    }

    public function pausar(int $businessId, int $lojaId, int $userId): void
    {
        $this->mudar($businessId, $lojaId, $userId, 'fila', 'pausa', 'Só quem está na fila pode pausar.');
    }

    public function sair(int $businessId, int $lojaId, int $userId): void
    {
        $this->travada($businessId, $lojaId, function (array $fila) use ($businessId, $lojaId, $userId) {
            if (($fila[$userId]->situacao ?? null) === 'atendendo') {
                throw new ListaDaVezException('Termine o atendimento antes de sair da fila.');
            }
            DB::table('loja_lista_da_vez')->where($this->chave($businessId, $lojaId, $userId))->update(['situacao' => 'saiu', 'updated_at' => now()]);
        });
    }

    /** Começa a atender. Fora da vez, só com `$preferencia` (a cliente pediu por ela). */
    public function atender(int $businessId, int $lojaId, int $userId, bool $preferencia, int $quemMexeu): void
    {
        $this->travada($businessId, $lojaId, function (array $fila) use ($businessId, $lojaId, $userId, $preferencia, $quemMexeu) {
            if (($fila[$userId]->situacao ?? null) !== 'fila') {
                throw new ListaDaVezException('Esta vendedora não está esperando na fila.');
            }
            $primeira = array_key_first(array_filter($fila, fn (object $v) => $v->situacao === 'fila'));
            if ($primeira !== $userId && ! $preferencia) {
                throw new ListaDaVezException('Não é a vez dela. Se a cliente pediu por esta vendedora, marque "a cliente pediu".');
            }
            DB::table('loja_atendimentos')->insert(['business_id' => $businessId, 'location_id' => $lojaId, 'user_id' => $userId,
                'preferencia' => $primeira !== $userId, 'inicio' => now(), 'created_by' => $quemMexeu, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('loja_lista_da_vez')->where($this->chave($businessId, $lojaId, $userId))->update(['situacao' => 'atendendo', 'updated_at' => now()]);
        });
    }

    /**
     * Termina o atendimento, com a venda ou com o motivo.
     *
     * @param  array{vendeu: bool, transaction_id?: ?int, motivo?: ?string, observacao?: ?string, product_id?: ?int, tamanho?: ?string}  $como
     */
    public function terminar(int $businessId, int $lojaId, int $userId, array $como): void
    {
        $this->travada($businessId, $lojaId, function (array $fila) use ($businessId, $lojaId, $userId, $como) {
            $aberto = DB::table('loja_atendimentos')->where('business_id', $businessId)->where('location_id', $lojaId)->where('user_id', $userId)
                ->whereNull('fim')->orderByDesc('id')->lockForUpdate()->first();
            if ($aberto === null || ($fila[$userId]->situacao ?? null) !== 'atendendo') {
                throw new ListaDaVezException('Esta vendedora não está atendendo.');
            }
            $venda = null;
            if ($como['vendeu'] && ! empty($como['transaction_id'])) {
                $venda = (int) $como['transaction_id'];
                if (! in_array($venda, array_column($this->vendasSemAtendimento($businessId, $lojaId, (string) $aberto->inicio), 'id'), true)) {
                    throw new ListaDaVezException('Esta venda não é desta loja, foi feita antes deste atendimento ou já está em outro.');
                }
            }
            if (! $como['vendeu'] && ! isset(self::MOTIVOS[$como['motivo'] ?? ''])) {
                throw new ListaDaVezException('Diga por que não vendeu.');
            }
            $faltou = ! $como['vendeu'] && in_array($como['motivo'], ['tamanho', 'cor'], true);
            DB::table('loja_atendimentos')->where('id', $aberto->id)->update([
                'fim' => now(), 'vendeu' => $como['vendeu'], 'transaction_id' => $venda, 'motivo' => $como['vendeu'] ? null : $como['motivo'],
                'observacao' => $como['vendeu'] ? null : ($como['observacao'] ?? null), 'product_id' => $faltou ? ($como['product_id'] ?? null) : null,
                'tamanho' => $faltou ? ($como['tamanho'] ?? null) : null, 'updated_at' => now(),
            ]);
            DB::table('loja_lista_da_vez')->where($this->chave($businessId, $lojaId, $userId))
                ->update(['situacao' => 'fila', 'updated_at' => now()] + ($aberto->preferencia ? [] : ['ordem' => $this->fim($fila)]));
        });
    }

    /**
     * Vendas desta loja lançadas depois que o atendimento começou e que ainda não estão em nenhum, para a pessoa escolher
     * (UC-VLOJ-722). Vale a hora em que a venda entrou no sistema: a data dela pode ter sido escolhida à mão.
     * Sem `$desde`, conta do atendimento aberto mais antigo da loja; a tela corta pelo de cada vendedora (`lancada`).
     *
     * @return list<array{id: int, numero: string, hora: string, total: float, vendedora: ?int, lancada: string}>
     */
    public function vendasSemAtendimento(int $businessId, int $lojaId, ?string $desde = null): array
    {
        $desde ??= DB::table('loja_atendimentos')->where('business_id', $businessId)->where('location_id', $lojaId)->whereNull('fim')->where('inicio', '>=', Carbon::today())->min('inicio');
        if ($desde === null) {
            return [];
        }

        return DB::table('transactions as t')->where('t.business_id', $businessId)->where('t.location_id', $lojaId)->where('t.type', 'sell')->where('t.status', 'final')
            ->where('t.created_at', '>=', $desde)->whereNotExists(fn ($q) => $q->selectRaw('1')->from('loja_atendimentos as a')->whereColumn('a.transaction_id', 't.id'))
            ->orderByDesc('t.id')->limit(30)->get(['t.id', 't.invoice_no', 't.transaction_date', 't.final_total', 't.commission_agent', 't.created_by', 't.created_at'])
            ->map(fn (object $t) => ['id' => (int) $t->id, 'numero' => (string) $t->invoice_no, 'hora' => substr((string) $t->transaction_date, 11, 5),
                'total' => round((float) $t->final_total, 2), 'vendedora' => (int) ($t->commission_agent ?? $t->created_by) ?: null, 'lancada' => (string) $t->created_at])->values()->all();
    }

    /**
     * Conversão e motivos do período. Atendimento ainda aberto não conta.
     *
     * @param  list<int>  $lojas
     * @return array{atendimentos: int, vendas: int, conversao: ?float, motivos: list<array{motivo: string, nome: string, vezes: int}>, vendedoras: list<array{nome: string, atendimentos: int, vendas: int, conversao: ?float}>, faltou: list<array{peca: string, tamanho: ?string, vezes: int}>}
     */
    public function periodo(int $businessId, array $lojas, Carbon $de, Carbon $ate): array
    {
        $base = fn () => DB::table('loja_atendimentos as a')->where('a.business_id', $businessId)->whereIn('a.location_id', $lojas)->whereNotNull('a.fim')
            ->whereBetween('a.inicio', [$de->copy()->startOfDay(), $ate->copy()->endOfDay()]);
        $porVendedora = $base()->join('users as u', 'u.id', '=', 'a.user_id')->groupBy('a.user_id', 'u.first_name', 'u.last_name')
            ->selectRaw("TRIM(CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, ''))) as nome, COUNT(*) as atendimentos, SUM(a.vendeu) as vendas")->orderByDesc('atendimentos')->get();
        $motivos = $base()->where('a.vendeu', 0)->groupBy('a.motivo')->selectRaw('a.motivo, COUNT(*) as vezes')->orderByDesc('vezes')->pluck('vezes', 'motivo');
        $total = (int) $porVendedora->sum('atendimentos');
        $vendas = (int) $porVendedora->sum('vendas');

        return [
            'atendimentos' => $total, 'vendas' => $vendas, 'conversao' => self::pct($vendas, $total),
            'motivos' => $motivos->map(fn ($v, $m) => ['motivo' => (string) $m, 'nome' => self::MOTIVOS[$m] ?? (string) $m, 'vezes' => (int) $v])->values()->all(),
            'vendedoras' => $porVendedora->map(fn (object $v) => ['nome' => (string) $v->nome, 'atendimentos' => (int) $v->atendimentos, 'vendas' => (int) $v->vendas,
                'conversao' => self::pct((int) $v->vendas, (int) $v->atendimentos)])->all(),
            'faltou' => $base()->join('products as p', fn ($j) => $j->on('p.id', '=', 'a.product_id')->where('p.business_id', $businessId))
                ->groupBy('a.product_id', 'p.name', 'a.tamanho')->selectRaw('p.name as peca, a.tamanho, COUNT(*) as vezes')->orderByDesc('vezes')->limit(20)->get()
                ->map(fn (object $f) => ['peca' => (string) $f->peca, 'tamanho' => $f->tamanho, 'vezes' => (int) $f->vezes])->all(),
        ];
    }

    private static function pct(int $parte, int $todo): ?float
    {
        return $todo > 0 ? round($parte / $todo * 100, 1) : null;
    }

    private function mudar(int $businessId, int $lojaId, int $userId, string $de, string $para, string $senao): void
    {
        $this->travada($businessId, $lojaId, function (array $fila) use ($businessId, $lojaId, $userId, $de, $para, $senao) {
            if (($fila[$userId]->situacao ?? null) !== $de) {
                throw new ListaDaVezException($senao);
            }
            DB::table('loja_lista_da_vez')->where($this->chave($businessId, $lojaId, $userId))->update(['situacao' => $para, 'updated_at' => now()]);
        });
    }

    /**
     * Lê a fila com as linhas travadas: dois toques ao mesmo tempo não põem duas vendedoras com a mesma vez.
     *
     * @param  callable(array<int, object>): void  $acao  recebe a fila por vendedora, na ordem
     */
    private function travada(int $businessId, int $lojaId, callable $acao): void
    {
        DB::transaction(function () use ($businessId, $lojaId, $acao) {
            $fila = DB::table('loja_lista_da_vez')->where('business_id', $businessId)->where('location_id', $lojaId)->where('dia', Carbon::today()->toDateString())
                ->orderBy('ordem')->orderBy('id')->lockForUpdate()->get()->keyBy('user_id')->all();
            $acao($fila);
        }, 10); // A fila vazia não tem linha para travar: várias entrando juntas se cruzam, o banco derruba uma e ela tenta de novo.
    }

    /** @return array{business_id: int, location_id: int, dia: string, user_id: int} */
    private function chave(int $businessId, int $lojaId, int $userId): array
    {
        return ['business_id' => $businessId, 'location_id' => $lojaId, 'dia' => Carbon::today()->toDateString(), 'user_id' => $userId];
    }

    /** @param array<int, object> $fila */
    private function fim(array $fila): int
    {
        return 1 + max([0, ...array_map(fn (object $v) => (int) $v->ordem, array_values($fila))]);
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\User;
use Illuminate\Support\Facades\DB;

/**
 * Revisão periódica: a foto de quem entra e com que função, uma decisão por pessoa e o fechamento com
 * nome, data e selo. O selo cobre o conteúdo inteiro: mudar a revisão depois de fechada aparece.
 */
final class RevisaoDeAcessos
{
    public const DECISOES = ['manter', 'mudar', 'retirar'];

    public const A_CADA_MESES = 6;

    public function abrir(int $businessId, User $quem): int
    {
        return DB::transaction(function () use ($businessId, $quem): int {
            DB::table('business')->where('id', $businessId)->lockForUpdate()->value('id');
            $aberta = DB::table('acesso_revisoes')->where('business_id', $businessId)->whereNull('fechada_em')->value('id');
            if ($aberta) {
                return (int) $aberta;
            }

            return (int) DB::table('acesso_revisoes')->insertGetId([
                'business_id' => $businessId, 'aberta_por' => $quem->id, 'aberta_em' => now(), 'itens' => json_encode($this->foto($businessId)),
            ]);
        });
    }

    public function decidir(int $businessId, int $revisao, int $pessoa, string $decisao, ?string $nota): bool
    {
        return DB::transaction(function () use ($businessId, $revisao, $pessoa, $decisao, $nota): bool {
            $l = DB::table('acesso_revisoes')->where('business_id', $businessId)->whereNull('fechada_em')->where('id', $revisao)->lockForUpdate()->first();
            $itens = $l ? (array) json_decode((string) $l->itens, true) : [];
            $i = array_search($pessoa, array_column($itens, 'id'), true);
            if ($i === false) {
                return false;
            }
            $itens[$i]['decisao'] = $decisao;
            $itens[$i]['nota'] = $nota;
            DB::table('acesso_revisoes')->where('id', $l->id)->update(['itens' => json_encode($itens)]);

            return true;
        });
    }

    /** Mensagem quando não dá para fechar; null quando fechou. */
    public function fechar(int $businessId, int $revisao, User $quem): ?string
    {
        return DB::transaction(function () use ($businessId, $revisao, $quem): ?string {
            $l = DB::table('acesso_revisoes')->where('business_id', $businessId)->whereNull('fechada_em')->where('id', $revisao)->lockForUpdate()->first();
            if (! $l) {
                return 'Esta revisão já foi fechada.';
            }
            $faltam = count(array_filter((array) json_decode((string) $l->itens, true), fn ($i) => empty($i['decisao'])));
            if ($faltam > 0) {
                return $faltam === 1 ? 'Falta decidir sobre 1 pessoa.' : "Falta decidir sobre {$faltam} pessoas.";
            }
            $nome = trim($quem->first_name.' '.$quem->last_name) ?: (string) $quem->username;
            $fim = now()->toDateTimeString();
            DB::table('acesso_revisoes')->where('id', $l->id)->update(['fechada_por' => $quem->id, 'fechada_por_nome' => $nome, 'fechada_em' => $fim,
                'selo' => $this->selo($businessId, (int) $l->id, (string) $l->itens, (int) $quem->id, $fim)]);

            return null;
        });
    }

    /** @return array{aberta: array<string, mixed>|null, fechadas: array<int, array<string, mixed>>, vencida: bool} */
    public function daEmpresa(int $businessId): array
    {
        $todas = DB::table('acesso_revisoes')->where('business_id', $businessId)->orderByDesc('id')->limit(12)->get();
        $aberta = $todas->firstWhere('fechada_em', null);
        $fechadas = $todas->whereNotNull('fechada_em')->values();

        return [
            'aberta' => $aberta ? ['id' => (int) $aberta->id, 'desde' => $aberta->aberta_em, 'itens' => json_decode((string) $aberta->itens, true)] : null,
            'fechadas' => $fechadas->map(fn ($l) => ['id' => (int) $l->id, 'quando' => $l->fechada_em, 'quem' => $l->fechada_por_nome,
                'pessoas' => count((array) json_decode((string) $l->itens, true)), 'integra' => $this->integra($l)])->all(),
            'vencida' => $this->vencida($businessId),
        ];
    }

    public function vencida(int $businessId): bool
    {
        $ultima = DB::table('acesso_revisoes')->where('business_id', $businessId)->max('fechada_em');

        return $ultima === null || $ultima < now()->subMonths(self::A_CADA_MESES)->toDateTimeString();
    }

    /** @return iterable<int, array<int, string>>|null */
    public function linhas(int $businessId, int $revisao): ?iterable
    {
        $l = DB::table('acesso_revisoes')->where('business_id', $businessId)->whereNotNull('fechada_em')->where('id', $revisao)->first();
        if (! $l) {
            return null;
        }
        $rotulo = ['manter' => 'Manter', 'mudar' => 'Mudar a função', 'retirar' => 'Tirar o acesso'];

        return (function () use ($l, $rotulo): iterable {
            foreach ((array) json_decode((string) $l->itens, true) as $i) {
                yield [$i['nome'], (string) $i['usuario'], $i['funcoes'], (string) ($i['ultima'] ?? ''), $rotulo[$i['decisao']] ?? '', (string) ($i['nota'] ?? '')];
            }
            yield ['Fechada por', (string) $l->fechada_por_nome, 'em', (string) $l->fechada_em, 'Conferência', $this->integra($l) ? 'Sem alteração depois do fechamento' : 'ALTERADA depois do fechamento'];
        })();
    }

    private function integra(object $l): bool
    {
        return hash_equals((string) $l->selo, $this->selo((int) $l->business_id, (int) $l->id, (string) $l->itens, (int) $l->fechada_por, (string) $l->fechada_em));
    }

    /** O banco pode devolver o JSON com outro espaçamento: o selo é do conteúdo em ordem fixa, não do texto. */
    private function selo(int $businessId, int $id, string $itens, int $quem, string $quando): string
    {
        $linhas = array_map(function ($i): array {
            ksort($i);

            return $i;
        }, (array) json_decode($itens, true));

        return hash_hmac('sha256', json_encode([$businessId, $id, $linhas, $quem, $quando]), (string) config('app.key'));
    }

    /** @return array<int, array<string, mixed>> */
    private function foto(int $businessId): array
    {
        $ultimas = DB::table('acesso_entradas')->where('business_id', $businessId)->where('resultado', 'entrou')->groupBy('user_id')
            ->selectRaw('user_id, MAX(created_at) as u')->pluck('u', 'user_id');

        return User::query()->where('business_id', $businessId)->where('user_type', 'user')->where('allow_login', 1)->where('status', 'active')
            ->with('roles')->orderBy('first_name')->get()
            ->map(fn (User $u) => ['id' => (int) $u->id, 'nome' => trim($u->first_name.' '.$u->last_name) ?: (string) $u->username, 'usuario' => $u->username,
                'funcoes' => $u->getRoleNames()->map(fn ($n) => (string) preg_replace('/#\d+$/', '', (string) $n))->implode(', '),
                'ultima' => $ultimas[$u->id] ?? null, 'decisao' => null, 'nota' => null])->all();
    }
}

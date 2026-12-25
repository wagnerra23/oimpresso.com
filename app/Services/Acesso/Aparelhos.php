<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;

/**
 * Onde cada pessoa está conectada. Encerrar vale no pedido seguinte da sessão. A marca de
 * encerrada fica no cache pelo tempo de vida da sessão, para não custar consulta por pedido.
 */
final class Aparelhos
{
    private const ANOTAR_A_CADA = 300; // segundos entre atualizações de "visto em"

    /** Sessão encerrada de longe? Aproveita e anota que ela está em uso. */
    public function encerrada(Request $request, User $u): bool
    {
        if (! $request->hasSession()) {
            return false;
        }
        $sessao = $this->marca($request->session()->getId());
        if (Cache::get('acesso.encerrada.'.$sessao)) {
            return true;
        }

        $visto = (int) $request->session()->get('acesso.visto_em', 0);
        if (now()->getTimestamp() - $visto >= self::ANOTAR_A_CADA || $request->session()->get('acesso.sessao') !== $sessao) {
            $this->anotar($request, $u, $sessao);
            $request->session()->put(['acesso.visto_em' => now()->getTimestamp(), 'acesso.sessao' => $sessao]);
        }

        return false;
    }

    private function anotar(Request $request, User $u, string $sessao): void
    {
        try {
            $linha = ['business_id' => $u->business_id, 'user_id' => $u->id, 'visto_em' => now(), 'ip' => EnderecoDeRede::de($request),
                'nome' => self::nome($request->userAgent()), 'aparelho' => hash('sha256', (string) $request->userAgent())];
            if (! DB::table('acesso_aparelhos')->where('sessao', $sessao)->update($linha)) {
                DB::table('acesso_aparelhos')->insertOrIgnore($linha + ['sessao' => $sessao, 'entrou_em' => now()]);
            }
        } catch (\Illuminate\Database\QueryException) {
            // tabela ainda não migrada: a lista fica vazia, o sistema segue
        }
    }

    /** @return array<int, array<string, mixed>> */
    public function de(int $businessId, ?int $userId = null, ?string $sessaoAtual = null): array
    {
        $vida = now()->subMinutes((int) config('session.lifetime'));
        $web = DB::table('acesso_aparelhos as a')->join('users as u', 'u.id', '=', 'a.user_id')
            ->where('a.business_id', $businessId)->whereNull('a.encerrado_em')->where('a.visto_em', '>=', $vida)
            ->when($userId, fn ($q) => $q->where('a.user_id', $userId))
            ->orderByDesc('a.visto_em')->limit(500)
            ->get(['a.id', 'a.user_id', 'a.nome', 'a.ip', 'a.entrou_em', 'a.visto_em', 'a.sessao', 'u.first_name', 'u.last_name'])
            ->map(fn ($l) => ['id' => 'web-'.$l->id, 'user_id' => (int) $l->user_id, 'pessoa' => trim($l->first_name.' '.$l->last_name),
                'canal' => 'Sistema', 'nome' => $l->nome, 'ip' => $l->ip, 'entrou_em' => $l->entrou_em, 'visto_em' => $l->visto_em,
                'atual' => $sessaoAtual !== null && hash_equals($l->sessao, $this->marca($sessaoAtual))]);

        $app = DB::table('oauth_access_tokens as t')->join('users as u', 'u.id', '=', 't.user_id')
            ->leftJoin('oauth_clients as c', 'c.id', '=', 't.client_id')
            ->where('u.business_id', $businessId)->where('t.revoked', false)
            ->where(fn ($q) => $q->whereNull('t.expires_at')->orWhere('t.expires_at', '>', now()))
            ->whereNotIn('u.id', $this->centrais())
            ->when($userId, fn ($q) => $q->where('u.id', $userId))
            ->orderByDesc('t.created_at')->limit(500)
            ->get(['t.id', 'u.id as user_id', 'u.first_name', 'u.last_name', 'c.name as nome', 't.created_at'])
            ->map(fn ($l) => ['id' => 'app-'.$l->id, 'user_id' => (int) $l->user_id, 'pessoa' => trim($l->first_name.' '.$l->last_name),
                'canal' => 'Aplicativo', 'nome' => $l->nome, 'ip' => null, 'entrou_em' => $l->created_at, 'visto_em' => null, 'atual' => false]);

        return $web->concat($app)->values()->all();
    }

    /** Encerra um acesso da empresa ("web-12", "app-…"). */
    public function encerrar(int $businessId, string $id, int $por): bool
    {
        [$canal, $chave] = explode('-', $id, 2) + [1 => ''];
        if ($canal === 'app') {
            return AcessoDoAplicativo::encerrar(Passport::token()->newQuery()->whereKey($chave)
                ->whereIn('user_id', DB::table('users')->where('business_id', $businessId)->whereNotIn('id', $this->centrais())->select('id'))) > 0;
        }

        $linha = DB::table('acesso_aparelhos')->where('business_id', $businessId)->where('id', (int) $chave)->whereNull('encerrado_em')->first();
        if ($canal !== 'web' || ! $linha) {
            return false;
        }
        Cache::put('acesso.encerrada.'.$linha->sessao, 1, now()->addMinutes((int) config('session.lifetime') + 5));
        DB::table('acesso_aparelhos')->where('id', $linha->id)->update(['encerrado_em' => now(), 'encerrado_por' => $por]);
        $this->esquecerLembrados((int) $linha->user_id);

        return true;
    }

    /** Tudo de uma pessoa, menos a sessão de quem pede. Devolve quantos encerrou. */
    public function encerrarTudo(int $businessId, int $userId, int $por, ?string $menosSessao = null): int
    {
        $n = 0;
        foreach ($this->de($businessId, $userId, $menosSessao) as $a) {
            $n += ! $a['atual'] && $this->encerrar($businessId, $a['id'], $por) ? 1 : 0;
        }
        // Inclui o aparelho parado, que não está na lista.
        if (! in_array($userId, $this->centrais(), true)) {
            AcessoDoAplicativo::encerrarDe($userId);
        }
        $this->esquecerLembrados($userId);

        return $n;
    }

    /** O "lembrar de mim" é um só por pessoa: trocar o código faz todos os aparelhos pedirem a senha de novo. */
    public function esquecerLembrados(int $userId): void
    {
        User::query()->whereKey($userId)->toBase()->update(['remember_token' => Str::random(60)]);
    }

    public static function nome(?string $ua): string
    {
        $ua = (string) $ua;
        $onde = match (true) {
            str_contains($ua, 'iPhone') => 'iPhone', str_contains($ua, 'iPad') => 'iPad', str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Windows') => 'Windows', str_contains($ua, 'Mac OS') => 'Mac', str_contains($ua, 'Linux') => 'Linux',
            default => 'aparelho não identificado',
        };
        $com = match (true) {
            str_contains($ua, 'Edg/') => 'Edge', str_contains($ua, 'OPR/') => 'Opera', str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Chrome/') => 'Chrome', str_contains($ua, 'Safari/') => 'Safari', default => null,
        };

        return $com ? "{$com} no {$onde}" : ucfirst($onde);
    }

    private function marca(string $sessao): string
    {
        return hash('sha256', $sessao);
    }

    /** @return array<int, int> */
    private function centrais(): array
    {
        return array_map('intval', (array) config('connector.delphi_master_user_ids', []));
    }
}

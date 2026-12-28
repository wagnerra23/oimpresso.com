<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\Notifications\EntradaDeLugarNovo;
use App\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Quem entrou, quando, de onde, e as recusas. Nunca guarda a senha digitada. */
final class HistoricoDeEntradas
{
    public const RESULTADOS = [
        'entrou' => 'Entrou', 'senha_errada' => 'Senha errada', 'muitas_tentativas' => 'Muitas tentativas',
        'recusado' => 'Acesso recusado', 'codigo_errado' => 'Código errado',
        'liberado' => 'Liberado pelo administrador',
    ];

    public function anotar(?User $u, string $resultado, ?Request $request = null, string $canal = 'web', ?string $digitado = null): void
    {
        $request ??= request();
        try {
            $novo = $resultado === 'entrou' && $u !== null && $this->lugarNovo($u, $request);
            DB::table('acesso_entradas')->insert([
                'business_id' => $u?->business_id, 'user_id' => $u?->id,
                'usuario' => mb_substr((string) ($u->username ?? $digitado), 0, 100),
                'resultado' => $resultado, 'canal' => $canal, 'ip' => EnderecoDeRede::de($request),
                'aparelho' => Aparelhos::nome($request->userAgent()), 'created_at' => now(),
            ]);
            if ($novo) {
                $this->avisarLugarNovo($u, $request);
            }
        } catch (\Throwable $e) {
            \Log::warning('acesso.entrada_nao_anotada', ['erro' => $e::class]); // nunca impede o login
        }
    }

    /** Aparelho que a pessoa nunca usou, ou o de sempre numa rede distante. Primeira entrada da conta não conta. */
    private function lugarNovo(User $u, Request $request): bool
    {
        if (trim((string) $u->email) === '' || ! app(RegrasDaEmpresa::class)->vale('avisar_lugar_novo', (int) $u->business_id)) {
            return false;
        }
        $antes = DB::table('acesso_entradas')->where('user_id', $u->id)->where('resultado', 'entrou');
        $ip = EnderecoDeRede::de($request);
        // Celular troca de endereço dentro da mesma operadora: mesmo aparelho na mesma faixa é conhecido.
        $faixa = str_contains($ip, ':') ? implode(':', array_slice(explode(':', $ip), 0, 2)).':' : implode('.', array_slice(explode('.', $ip), 0, 2)).'.';

        // Entrada antiga, de quando o aparelho não era anotado, vale pela rede.
        return (clone $antes)->exists() && ! (clone $antes)->where(fn ($q) => $q->where(fn ($m) => $m->where('ip', $ip)->whereNull('aparelho'))
            ->orWhere(fn ($m) => $m->where('aparelho', Aparelhos::nome($request->userAgent()))->where('ip', 'like', $faixa.'%')))->exists();
    }

    private function avisarLugarNovo(User $u, Request $request): void
    {
        $fuso = (string) (DB::table('business')->where('id', $u->business_id)->value('time_zone') ?: config('app.timezone'));
        $u->notify(new EntradaDeLugarNovo(now()->setTimezone($fuso)->format('d/m/Y H:i'), Aparelhos::nome($request->userAgent()) ?: 'aparelho não identificado', EnderecoDeRede::de($request)));
    }

    public function aoFalhar(Failed $e): void
    {
        $this->anotar($e->user instanceof User ? $e->user : null, 'senha_errada', digitado: $e->credentials['username'] ?? null);
    }

    public function aoTravar(Lockout $e): void
    {
        $usuario = (string) $e->request->input('username');
        $this->anotar(User::query()->where('username', $usuario)->first(), 'muitas_tentativas', $e->request, digitado: $usuario);
    }

    /**
     * @param  array<string, string|null>  $f  user_id, resultado, de, ate
     */
    public function consulta(int $businessId, array $f = []): \Illuminate\Database\Query\Builder
    {
        return DB::table('acesso_entradas as e')->leftJoin('users as u', 'u.id', '=', 'e.user_id')
            ->where('e.business_id', $businessId)
            ->when($f['user_id'] ?? null, fn ($q, $v) => $q->where('e.user_id', (int) $v))
            ->when($f['resultado'] ?? null, fn ($q, $v) => $q->where('e.resultado', $v))
            ->when($f['de'] ?? null, fn ($q, $v) => $q->where('e.created_at', '>=', $v.' 00:00:00'))
            ->when($f['ate'] ?? null, fn ($q, $v) => $q->where('e.created_at', '<=', $v.' 23:59:59'))
            ->orderByDesc('e.id')
            ->select(['e.id', 'e.created_at', 'e.usuario', 'e.resultado', 'e.canal', 'e.ip', 'e.aparelho', 'u.first_name', 'u.last_name']);
    }

    /**
     * Sinais fora do comum dos últimos dias: muitas recusas, entrada de madrugada e rede nova.
     *
     * @return array<int, array{tipo: string, texto: string, quando: string}>
     */
    public function alertas(int $businessId, int $dias = 7): array
    {
        $desde = now()->subDays($dias);
        $alertas = [];

        $recusas = DB::table('acesso_entradas')->where('business_id', $businessId)->where('created_at', '>=', $desde)
            ->whereIn('resultado', ['senha_errada', 'muitas_tentativas', 'codigo_errado'])
            ->groupBy('usuario')->havingRaw('COUNT(*) >= 5')->selectRaw('usuario, COUNT(*) as n, MAX(created_at) as quando')->get();
        foreach ($recusas as $r) {
            $alertas[] = ['tipo' => 'recusas', 'texto' => "{$r->n} tentativas recusadas com o usuário {$r->usuario}", 'quando' => (string) $r->quando];
        }

        $entradas = DB::table('acesso_entradas')->where('business_id', $businessId)->where('resultado', 'entrou')
            ->where('created_at', '>=', $desde)->orderBy('id')->get(['user_id', 'usuario', 'ip', 'created_at']);
        $fuso = (string) (DB::table('business')->where('id', $businessId)->value('time_zone') ?: config('app.timezone'));
        foreach ($entradas as $e) {
            $hora = (int) \Carbon\Carbon::parse($e->created_at, config('app.timezone'))->setTimezone($fuso)->format('H');
            if ($hora < 5) {
                $alertas[] = ['tipo' => 'horario', 'texto' => "{$e->usuario} entrou de madrugada", 'quando' => (string) $e->created_at];
            }
        }
        foreach ($entradas->groupBy('user_id') as $uid => $daPessoa) {
            $antes = DB::table('acesso_entradas')->where('user_id', $uid)->where('resultado', 'entrou')->where('created_at', '<', $desde)->distinct()->pluck('ip');
            foreach ($antes->isEmpty() ? [] : $daPessoa->whereNotIn('ip', $antes)->unique('ip') as $e) {
                $alertas[] = ['tipo' => 'rede', 'texto' => "{$e->usuario} entrou de uma rede nova", 'quando' => (string) $e->created_at];
            }
        }

        usort($alertas, fn ($a, $b) => strcmp($b['quando'], $a['quando']));

        return $alertas;
    }
}

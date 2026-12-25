<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\Business;
use App\User;
use App\Utils\TransactionUtil;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Uma pessoa com login em mais de uma empresa troca entre elas sem sair, e vê os números somados.
 *
 * O isolamento segue o de sempre (ADR 0093): a sessão tem um usuário e a empresa dele. Trocar é entrar com o
 * outro login da própria pessoa, que provou a senha dele ao ligar os dois. Só com a regra `varias_empresas`
 * ligada nas duas empresas; segundo fator, horário, rede e bloqueio da outra empresa continuam valendo.
 */
final class MinhasEmpresas
{
    public function __construct(
        private readonly RegrasDaEmpresa $regras,
        private readonly SituacaoDoAcesso $situacao,
        private readonly SegundoFator $fator,
    ) {}

    public function permitida(int $businessId): bool
    {
        return $this->regras->vale('varias_empresas', $businessId);
    }

    /**
     * Os outros logins da pessoa que valem agora.
     *
     * @return list<array{id: int, business_id: int, empresa: string, usuario: User}>
     */
    public function outras(User $u): array
    {
        if (! $this->permitida((int) $u->business_id)) {
            return [];
        }
        try {
            $meu = DB::table('acesso_vinculos')->where('business_id', $u->business_id)->where('user_id', $u->id)->first();
        } catch (QueryException) {
            return []; // tabela ainda não migrada
        }
        if ($meu === null || ! hash_equals((string) $meu->senha, self::marca($u))) {
            return [];
        }
        $saida = [];
        // SUPERADMIN: logins da mesma pessoa em outras empresas; só o vínculo dela, nunca dado da empresa.
        foreach (DB::table('acesso_vinculos')->where('pessoa', $meu->pessoa)->where('user_id', '!=', $u->id)->orderBy('id')->get() as $v) {
            $outro = User::query()->where('business_id', $v->business_id)->find($v->user_id);
            $empresa = Business::query()->whereKey($v->business_id)->where('is_active', 1)->value('name');
            if ($outro instanceof User && $empresa !== null && hash_equals((string) $v->senha, self::marca($outro)) && $this->permitida((int) $v->business_id)) {
                $saida[] = ['id' => (int) $v->id, 'business_id' => (int) $v->business_id, 'empresa' => (string) $empresa, 'usuario' => $outro];
            }
        }

        return $saida;
    }

    public function ligar(User $eu, string $usuario, string $senha, Request $request): void
    {
        $this->naoPeloSuporte($request);
        abort_unless($this->permitida((int) $eu->business_id), 404);
        if ($s = TentativasDeSenha::espera($usuario, $request)) {
            throw ValidationException::withMessages(['usuario' => 'Muitas tentativas. Tente de novo em '.(int) ceil($s / 60).' minutos.']);
        }
        // SUPERADMIN: procura o login que a pessoa digitou, como a tela de entrada; só vale com a senha dele.
        $outro = User::query()->where('username', $usuario)->first();
        if (! $outro instanceof User || ! Hash::check($senha, (string) $outro->password)) {
            TentativasDeSenha::errou($usuario);
            throw ValidationException::withMessages(['usuario' => 'Usuário ou senha não conferem.']);
        }
        TentativasDeSenha::acertou($usuario);
        $motivo = match (true) {
            (int) $outro->business_id === (int) $eu->business_id => 'Esse login é desta mesma empresa.',
            ! $this->permitida((int) $outro->business_id) => 'A outra empresa não liberou a troca. O administrador dela liga em Segurança.',
            default => $this->situacao->motivoDoBloqueio($outro, $request),
        };
        if ($motivo !== null) {
            throw ValidationException::withMessages(['usuario' => $motivo]);
        }
        DB::transaction(function () use ($eu, $outro): void {
            $pessoa = DB::table('acesso_vinculos')->where('user_id', $eu->id)->lockForUpdate()->value('pessoa') ?? (string) Str::ulid();
            foreach ([$eu, $outro] as $u) {
                DB::table('acesso_vinculos')->updateOrInsert(['user_id' => $u->id, 'business_id' => $u->business_id], ['pessoa' => $pessoa, 'senha' => self::marca($u)]);
            }
        });
        app(RegistroDeAcesso::class)->mudou($eu, 'login_de_outra_empresa_ligado', [], ['empresa' => (int) $outro->business_id], (int) $eu->business_id);
        app(RegistroDeAcesso::class)->mudou($outro, 'login_de_outra_empresa_ligado', [], ['empresa' => (int) $eu->business_id], (int) $outro->business_id);
    }

    public function desligar(User $eu, int $vinculo): void
    {
        $alvo = collect($this->outras($eu))->firstWhere('id', $vinculo);
        abort_if($alvo === null, 404);
        $pessoa = DB::table('acesso_vinculos')->where('business_id', $eu->business_id)->where('user_id', $eu->id)->value('pessoa');
        DB::table('acesso_vinculos')->where('business_id', $alvo['business_id'])->where('id', $vinculo)->delete();
        // Sobrou só um login: não há mais o que juntar.
        if (DB::table('acesso_vinculos')->where('pessoa', $pessoa)->count() < 2) {
            DB::table('acesso_vinculos')->where('pessoa', $pessoa)->delete();
        }
        app(RegistroDeAcesso::class)->mudou($eu, 'login_de_outra_empresa_desligado', ['empresa' => $alvo['business_id']], [], (int) $eu->business_id);
    }

    /** Troca a sessão inteira pela do outro login. O segundo fator dele, se houver, é pedido na tela seguinte. */
    public function entrar(User $eu, int $businessId, Request $request): void
    {
        $this->naoPeloSuporte($request);
        $alvo = collect($this->outras($eu))->firstWhere('business_id', $businessId);
        abort_if($alvo === null, 404);
        $motivo = $this->situacao->motivoDoBloqueio($alvo['usuario'], $request) ?? $this->regras->contaParada($alvo['usuario']);
        app(HistoricoDeEntradas::class)->anotar($alvo['usuario'], $motivo === null ? 'entrou' : 'recusado', $request);
        abort_if($motivo !== null, 403, (string) $motivo);
        $request->session()->flush();
        Auth::guard('web')->login($alvo['usuario']);
        $request->session()->regenerate(true);
    }

    /**
     * Os números do mês em cada empresa da pessoa, e a soma. A empresa entra na soma só se, com o login de lá,
     * a pessoa vê o painel; com segundo fator, só depois de entrar nela.
     *
     * @return array{linhas: list<array{empresa: string, business_id: int, vendido: float|null, a_receber: float|null, motivo: string|null}>, vendido: float, a_receber: float}
     */
    public function somado(User $eu, Request $request): array
    {
        $todas = [['business_id' => (int) $eu->business_id, 'empresa' => (string) Business::query()->whereKey($eu->business_id)->value('name'), 'usuario' => $eu], ...$this->outras($eu)];
        $saida = ['linhas' => [], 'vendido' => 0.0, 'a_receber' => 0.0];
        foreach ($todas as $e) {
            $u = $e['usuario'];
            $motivo = match (true) {
                ! $this->veOPainel($u, $e['business_id']) => 'Seu login desta empresa não vê o painel.',
                (int) $u->id !== (int) $eu->id && ($this->fator->ligado($u) || $this->fator->exigido($u)) => 'Entre nesta empresa para ver: ela pede o segundo fator.',
                (int) $u->id !== (int) $eu->id => $this->situacao->motivoDoBloqueio($u, $request),
                default => null,
            };
            $n = $motivo === null ? $this->doMes($u, $e['business_id']) : ['vendido' => null, 'a_receber' => null];
            $saida['linhas'][] = ['empresa' => $e['empresa'], 'business_id' => $e['business_id'], 'motivo' => $motivo] + $n;
            $saida['vendido'] = round($saida['vendido'] + (float) $n['vendido'], 2);
            $saida['a_receber'] = round($saida['a_receber'] + (float) $n['a_receber'], 2);
        }

        return $saida;
    }

    /** @return array{vendido: float, a_receber: float} */
    private function doMes(User $u, int $businessId): array
    {
        // A conta é a mesma do painel, nas lojas que o login de lá alcança.
        $lojas = $u->permitted_locations($businessId);
        $t = (array) app(TransactionUtil::class)->getSellTotals($businessId, now()->startOfMonth()->toDateString(), now()->toDateString(), null, null, $lojas === 'all' ? null : $lojas);

        return ['vendido' => round((float) ($t['total_sell_inc_tax'] ?? 0), 2), 'a_receber' => round((float) ($t['invoice_due'] ?? 0), 2)];
    }

    /** O Gate de administrador olha a empresa da sessão; aqui a pergunta é sobre o login de lá. */
    private function veOPainel(User $u, int $businessId): bool
    {
        return $u->hasRole('Admin#'.$businessId) || $u->checkPermissionTo('dashboard.data');
    }

    private function naoPeloSuporte(Request $request): void
    {
        abort_if($request->session()->has('previous_user_id') || $request->session()->has('acesso_plataforma_por'), 403, 'Conta acessada pela plataforma: a troca de empresa é só da própria pessoa.');
    }

    private static function marca(User $u): string
    {
        return hash_hmac('sha256', (string) $u->password, (string) config('app.key'));
    }
}

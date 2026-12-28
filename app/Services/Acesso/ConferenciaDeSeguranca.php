<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\User;
use Illuminate\Support\Facades\DB;

/** Nota de segurança da empresa, de 0 a 10, com o que fazer em cada item. Só lê. */
final class ConferenciaDeSeguranca
{
    private const PARADA_DIAS = 60;

    public function __construct(
        private readonly RegrasDaEmpresa $regras,
        private readonly ProtecaoDeConta $protecao,
    ) {}

    /** @return array{nota: float, itens: array<int, array{chave: string, titulo: string, ok: bool, detalhe: string}>} */
    public function da(int $businessId): array
    {
        $r = $this->regras->de($businessId);
        $pessoas = User::query()->where('business_id', $businessId)->where('user_type', 'user')
            ->where('status', 'active')->where('allow_login', 1)->with('roles.permissions')->get();
        $admins = $this->protecao->administradoresAtivos($businessId);
        $comFator = DB::table('acesso_contas')->where('business_id', $businessId)->whereNotNull('fator_ligado_em')->pluck('user_id')->map(fn ($i) => (int) $i)->all();
        $semFator = array_diff($admins, $comFator);
        $parados = $this->parados($businessId, $pessoas->pluck('id')->all());
        $emComum = $pessoas->filter(fn (User $u) => trim((string) $u->email) === '')->count();

        $itens = [
            ['admins_com_fator', 'Administradores com segundo fator', $semFator === [], $semFator === [] ? 'Todos usam.' : count($semFator).' sem segundo fator.'],
            ['mais_de_um_admin', 'Mais de um administrador', count($admins) >= 2, count($admins) >= 2 ? 'Se um ficar sem acesso, o outro resolve.' : 'Só uma conta de administrador entra no sistema.'],
            ['poucos_admins', 'Administradores só quem precisa', $pessoas->count() < 4 || count($admins) <= max(2, (int) ceil($pessoas->count() / 4)), count($admins).' de '.$pessoas->count().' pessoas são administradoras.'],
            ['sem_contas_paradas', 'Nenhuma conta parada', $parados === 0, $parados === 0 ? 'Todas em uso.' : "{$parados} sem entrar há mais de ".self::PARADA_DIAS.' dias.'],
            ['senha_forte', 'Senha com 10 caracteres ou mais', (int) $r['senha_minimo'] >= 10, 'Hoje a empresa exige '.(int) $r['senha_minimo'].'.'],
            ['email_proprio', 'Cada pessoa com e-mail próprio', $emComum === 0, $emComum === 0 ? 'Todos têm.' : "{$emComum} sem e-mail para recuperar a senha."],
        ];
        $ok = count(array_filter($itens, fn ($i) => $i[2]));

        return [
            'nota' => round(10 * $ok / count($itens), 1),
            'itens' => array_map(fn ($i) => ['chave' => $i[0], 'titulo' => $i[1], 'ok' => $i[2], 'detalhe' => $i[3]], $itens),
        ];
    }

    /** Conta com histórico e sem entrada recente. Sem histórico ainda não é parada: a contagem começou há pouco. */
    private function parados(int $businessId, array $ids): int
    {
        $ultimas = DB::table('acesso_entradas')->where('business_id', $businessId)->whereIn('user_id', $ids)->where('resultado', 'entrou')
            ->groupBy('user_id')->selectRaw('user_id, MAX(created_at) as ultima');

        return DB::query()->fromSub($ultimas, 'x')->where('ultima', '<', now()->subDays(self::PARADA_DIAS))->count();
    }
}

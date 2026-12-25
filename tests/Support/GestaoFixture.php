<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\Gestao\FuncoesDaGestao;
use App\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Dados fictícios das telas de gestão: relógio parado, setor, pessoa, venda e dia de ponto. */
final class GestaoFixture
{
    public static function relogio(?string $quando): void
    {
        Carbon::setTestNow($quando);
        CarbonImmutable::setTestNow($quando);
    }

    public static function ligar(int $biz, string ...$funcoes): void
    {
        app(FuncoesDaGestao::class)->mudar($biz, array_fill_keys($funcoes, true));
    }

    public static function categoria(int $biz, string $nome, string $tipo = 'hrm_department'): int
    {
        return (int) DB::table('categories')->insertGetId(['name' => $nome, 'business_id' => $biz, 'parent_id' => 0, 'category_type' => $tipo, 'created_by' => DB::table('users')->where('business_id', $biz)->value('id'), 'created_at' => now()]);
    }

    public static function pessoa(int $biz, string $nome, ?int $setor = null, float $salario = 0, ?string $admissao = null, array $extra = []): User
    {
        $u = User::factory()->create(['business_id' => $biz, 'first_name' => $nome, 'last_name' => 'Teste'] + $extra);
        DB::table('users')->where('id', $u->id)->update(['essentials_department_id' => $setor, 'essentials_salary' => $salario ?: null, 'essentials_pay_period' => 'month']);
        if ($admissao) {
            DB::table('ponto_colaborador_config')->insert(['business_id' => $biz, 'user_id' => $u->id, 'matricula' => 'T' . $u->id, 'controla_ponto' => 1, 'admissao' => $admissao, 'created_at' => now(), 'updated_at' => now()]);
        }

        return User::findOrFail($u->id);
    }

    public static function responsavel(int $biz, int $setor, int $user, array $extra = []): void
    {
        DB::table('gestao_setor_responsaveis')->insert(['business_id' => $biz, 'setor_id' => $setor, 'user_id' => $user] + $extra);
    }

    public static function venda(int $biz, float $valor, string $dia, ?int $vendedor = null, array $extra = []): int
    {
        $p = EstoqueFixture::singleProduct($biz, false);
        $v = EstoqueFixture::saleWithLine($p, 0, EstoqueFixture::locationId($biz), 1, $valor);
        DB::table('transactions')->where('id', $v['transaction_id'])->update($extra + ['type' => 'sell', 'status' => 'final', 'transaction_date' => "{$dia} 10:00:00", 'created_at' => "{$dia} 10:00:00",
            'commission_agent' => $vendedor, 'final_total' => $valor, 'total_before_tax' => $valor]);

        return (int) $v['transaction_id'];
    }

    public static function cliente(int $biz, string $nome): int
    {
        return (int) DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => 'customer', 'name' => $nome, 'mobile' => '', 'contact_id' => 'T' . uniqid(), 'created_by' => DB::table('users')->where('business_id', $biz)->value('id'), 'created_at' => now(), 'updated_at' => now()]);
    }

    public static function dia(int $biz, int $user, string $dia, array $campos): void
    {
        DB::table('ponto_apuracao_dia')->insert($campos + ['business_id' => $biz, 'colaborador_config_id' => DB::table('ponto_colaborador_config')->where('business_id', $biz)->where('user_id', $user)->value('id'), 'data' => $dia, 'estado' => 'CALCULADO', 'created_at' => now(), 'updated_at' => now()]);
    }

    public static function licenca(int $biz, int $user, string $de, string $ate, bool $ferias = false, string $status = 'approved'): int
    {
        $tipo = DB::table('essentials_leave_types')->where('business_id', $biz)->where('leave_type', $ferias ? 'Férias T' : 'Licença T')->value('id')
            ?: DB::table('essentials_leave_types')->insertGetId(['business_id' => $biz, 'leave_type' => $ferias ? 'Férias T' : 'Licença T', 'ferias_clt' => $ferias, 'created_at' => now()]);

        return (int) DB::table('essentials_leaves')->insertGetId(['business_id' => $biz, 'user_id' => $user, 'essentials_leave_type_id' => $tipo, 'start_date' => $de, 'end_date' => $ate, 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
    }
}

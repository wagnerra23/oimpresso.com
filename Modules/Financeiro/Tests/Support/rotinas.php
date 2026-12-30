<?php

declare(strict_types=1);

use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro;
use Modules\Financeiro\Services\Rotinas\RotinasDoFinanceiro;
use Spatie\Permission\Models\Permission;

/** Apoio dos testes das rotinas do Financeiro (US-FIN-100 e US-FIN-101). `$t` é o teste, com o CenarioDoDinheiro. */
function rfLigar(object $t, string ...$r): void
{
    foreach ($r as $x) {
        app(RecursosDoFinanceiro::class)->definir($t->biz, $x, true, $t->eu->id);
    }
    rfPode($t->eu, ...$r);
}

/** Dá à pessoa a permissão da ação das rotinas dessas funções que ela já podia abrir (US-FIN-112). A que ela nem abre segue fechada. */
function rfPode(User $quem, string ...$funcoes): void
{
    foreach (RotinasDoFinanceiro::TODAS as $classe) {
        $rotina = app($classe);
        $pede = $rotina->paraFazer();
        $tem = fn (array $permissoes) => collect($permissoes)->contains(fn (string $p) => $quem->can($p));
        if (in_array($rotina->chave(), $funcoes, true) && $pede !== [] && $tem($rotina->permissoes()) && ! $tem($pede)) {
            $quem->givePermissionTo(Permission::findOrCreate($pede[0], 'web'));
        }
    }
}

function rfPrevia(object $t, string $rotina, array $dados, $quem = null): TestResponse
{
    return $t->como($quem)->postJson("/financeiro/rotinas/{$rotina}/previa", ['dados' => $dados]);
}

/** Vê a prévia e confirma, como a tela. */
function rfFazer(object $t, string $rotina, array $dados, $quem = null, ?string $chave = null): TestResponse
{
    $marca = rfPrevia($t, $rotina, $dados, $quem)->assertOk()->json('marca');

    return $t->como($quem)->post("/financeiro/rotinas/{$rotina}", ['dados' => $dados, 'marca' => $marca, 'idempotency_key' => $chave ?? (string) Str::uuid()]);
}

function rfTitulo(object $t, string $tipo, float $valor, array $extra = []): int
{
    return (int) DB::table('fin_titulos')->insertGetId($extra + ['business_id' => $t->biz, 'numero' => 'RF-'.substr(uniqid(), -8), 'tipo' => $tipo, 'status' => 'aberto',
        'cliente_descricao' => 'Pessoa RF', 'valor_total' => $valor, 'valor_aberto' => $valor, 'emissao' => '2031-04-01', 'vencimento' => '2031-04-10', 'competencia_mes' => '2031-04',
        'origem' => 'manual', 'created_by' => $t->eu->id, 'created_at' => now(), 'updated_at' => now()]);
}

function rfPlano(object $t, string $tipo, string $nome = 'Plano RF', ?int $biz = null): int
{
    return (int) DB::table('fin_planos_conta')->insertGetId(['business_id' => $biz ?? $t->biz, 'codigo' => '9.8.'.random_int(1000, 99999), 'nome' => $nome, 'tipo' => $tipo, 'nivel' => 3,
        'natureza' => $tipo === 'receita' ? 'credito' : 'debito', 'aceita_lancamento' => true, 'ativo' => true, 'created_at' => now(), 'updated_at' => now()]);
}

function rfSaldo(object $t): float
{
    $a = DB::table('fin_contas_bancarias')->where('id', $t->conta)->value('account_id');

    return round((float) DB::table('account_transactions')->where('account_id', $a)->whereNull('deleted_at')->selectRaw("SUM(IF(type = 'credit', amount, -amount)) s")->value('s'), 2);
}

function rfT(int $id): object
{
    $c = DB::table('fin_titulos')->find($id);

    return (object) ['status' => $c->status, 'aberto' => round((float) $c->valor_aberto, 2), 'total' => round((float) $c->valor_total, 2), 'venc' => $c->vencimento];
}

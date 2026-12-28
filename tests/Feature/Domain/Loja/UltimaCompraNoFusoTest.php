<?php

declare(strict_types=1);
// Cobre UC-VLOJ-802 (x41: a lista de clientes dizia "há 3h" para a compra de 2 minutos).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

uses(DatabaseTransactions::class);

it('UC-VLOJ-802 · a última compra da cliente sai com o fuso da empresa, e a hora gravada não muda', function () {
    CaixaDaLoja::semRede();
    $empresa = $this->seededTenant();
    $vizinha = $this->seededSupportClientTenant();
    foreach ([['America/Sao_Paulo', '-03:00'], ['America/Manaus', '-04:00']] as [$fuso, $diferenca]) {
        DB::table('business')->where('id', $empresa->id)->update(['time_zone' => $fuso]);
        $pessoa = $this->usuarioComPermissoes(['customer.view'], $empresa);
        CaixaDaLoja::entrar($this, $pessoa);
        session(['business_timezone' => $fuso]);
        $cliente = CaixaDaLoja::cliente((int) $empresa->id);
        $nome = 'Cliente Fuso '.uniqid();
        DB::table('contacts')->where('id', $cliente)->update(['name' => $nome, 'is_customer' => 1]);
        $gravada = Carbon::now($fuso)->subMinutes(2)->format('Y-m-d H:i:s');
        // A venda da vizinha para o mesmo contato, mais nova, não conta.
        foreach ([[$empresa->id, $gravada], [$vizinha->id, Carbon::now($fuso)->format('Y-m-d H:i:s')]] as [$biz, $quando]) {
            $ids[$biz] = DB::table('transactions')->insertGetId(['business_id' => $biz, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'paid', 'contact_id' => $cliente, 'invoice_no' => uniqid('F'), 'transaction_date' => $quando,
                'final_total' => 10, 'created_by' => EstoqueFixture::userId((int) $biz), 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }

        $r = $this->flushHeaders()->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Partial-Component' => 'Cliente/Index', 'X-Inertia-Partial-Data' => 'customers',
            'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])->get('/cliente?type=customer&q='.urlencode($nome))->assertOk();
        $linha = collect($r->json('props.customers.data'))->firstWhere('id', $cliente);
        foreach (['last_purchase_at', 'last_os_at'] as $campo) {
            expect($linha[$campo])->toBe(str_replace(' ', 'T', $gravada).$diferenca)
                // O instante é o certo em qualquer relógio: 2 minutos atrás, e não 3 horas.
                ->and((int) round((time() - strtotime($linha[$campo])) / 60))->toBe(2);
        }
        expect(DB::table('transactions')->where('id', $ids[$empresa->id])->value('transaction_date'))->toBe($gravada);
    }
});

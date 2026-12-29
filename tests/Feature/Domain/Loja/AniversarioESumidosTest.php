<?php

declare(strict_types=1);

use App\Services\Loja\RegrasDaLoja;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Jobs\DespacharMensagemDoSistemaJob;
use Modules\Whatsapp\Services\Regua\ReguaDeRelacionamento;
use Tests\Support\ClienteDaLojaFixture;
use Tests\Support\EstoqueFixture;

/**
 * Para quem a loja liga hoje: aniversariantes (painel do CRM e régua do WhatsApp) e clientes sumidos.
 * O aniversário entra pela ficha do cliente (PATCH /cliente/{id}/identificacao), que grava `contacts.nascimento`.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Schema::hasTable('crm_schedules')) {
        $this->markTestSkipped('Schema UltimatePOS MySQL com CRM ausente.');
    }
    $this->loja = new ClienteDaLojaFixture($this);
    $this->fichaDe = function (string $nome, string $nascimento, array $extra = []) {
        $id = $this->loja->cliente($nome, $extra);
        $this->loja->como($this->loja->gerente);
        $this->patchJson("/cliente/{$id}/identificacao", ['nascimento' => $nascimento])->assertOk();

        return $id;
    };
    /** Prop adiada de uma página Inertia, pedida como o navegador pede. */
    $this->prop = function (string $url, string $pagina, string $prop) {
        $manifesto = public_path('build-inertia/manifest.json');
        $r = $this->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
            'X-Inertia-Version' => file_exists($manifesto) ? md5_file($manifesto) : '1',
            'X-Inertia-Partial-Component' => $pagina, 'X-Inertia-Partial-Data' => $prop])->get($url)->assertOk()->json("props.{$prop}");
        $this->flushHeaders();

        return $r;
    };
    $this->anos = fn (int $dias) => now()->addDays($dias)->subYears(30)->format('Y-m-d');
});

it('UC-VLOJ-17 · [T0] o aniversário preenchido na ficha aparece entre os aniversariantes', function () {
    $hoje = ($this->fichaDe)('Hoje pela Ficha', ($this->anos)(0));
    $logo = ($this->fichaDe)('Daqui a 5 pela Ficha', ($this->anos)(5));
    $longe = ($this->fichaDe)('Daqui a 60 pela Ficha', ($this->anos)(60));
    $antigo = $this->loja->cliente('Hoje pelo Cadastro Antigo', ['dob' => ($this->anos)(0)]);
    // Os dois campos preenchidos e diferentes: vale o da ficha, e a pessoa entra uma vez só.
    $corrigido = ($this->fichaDe)('Corrigida na Ficha', ($this->anos)(0), ['dob' => ($this->anos)(5)]);
    $alheia = $this->loja->cliente('Da Vizinha', ['nascimento' => ($this->anos)(0)], (int) $this->loja->vizinha->id);

    $this->loja->como($this->loja->admin());
    $lista = ($this->prop)('/crm/dashboard', 'Crm/Painel/Index', 'negocio')['aniversarios'];
    $meus = [$hoje, $logo, $longe, $antigo, $corrigido, $alheia];
    expect(array_values(array_intersect(array_column($lista['hoje'], 'id'), $meus)))->toEqualCanonicalizing([$hoje, $antigo, $corrigido])
        ->and(array_values(array_intersect(array_column($lista['proximos'], 'id'), $meus)))->toBe([$logo]);
});

it('UC-VLOJ-18 · [T0] a mensagem de aniversário só usa a ficha quando a empresa liga a chave', function () {
    if (! Schema::hasTable('whatsapp_reguas_relacionamento')) {
        $this->markTestSkipped('Tabelas da régua ausentes.');
    }
    Bus::fake([DespacharMensagemDoSistemaJob::class]);
    foreach ([$this->loja->biz, (int) $this->loja->vizinha->id] as $biz) {
        Channel::query()->withoutGlobalScopes()->forceCreate([
            'business_id' => $biz, 'channel_uuid' => (string) Str::uuid(), 'label' => 'VLOJ', 'type' => Channel::TYPE_WHATSAPP_WHATSMEOW,
            'status' => 'active', 'channel_health' => 'healthy', 'handles_outbound_default' => true, 'display_identifier' => '+55 47 3'.random_int(100, 999).'-'.random_int(1000, 9999),
        ]);
        DB::table('whatsapp_reguas_relacionamento')->where('business_id', $biz)->delete();
        DB::table('whatsapp_reguas_relacionamento')->insert(['business_id' => $biz, 'tipo' => 'aniversario', 'ativo' => true, 'texto' => 'Parabéns, {nome}!',
            'created_at' => now(), 'updated_at' => now()]);
    }
    $celular = fn () => ['mobile' => '4898'.random_int(1000000, 9999999), 'whatsapp_opt_in_at' => now()->subMonth()];
    $daFicha = ($this->fichaDe)('Ficha Fictícia', ($this->anos)(0), $celular());
    $semOptIn = ($this->fichaDe)('Sem Autorização', ($this->anos)(0));
    $mudou = ($this->fichaDe)('Data Corrigida', ($this->anos)(5), $celular() + ['dob' => ($this->anos)(0), 'aniversario_mmdd' => null]);
    $antigo = $this->loja->cliente('Cadastro Antigo', $celular() + ['dob' => ($this->anos)(0)]);
    $alheia = $this->loja->cliente('Da Vizinha', $celular() + ['nascimento' => ($this->anos)(0)], (int) $this->loja->vizinha->id);
    $rodar = fn (int $biz) => app(ReguaDeRelacionamento::class)->executar($biz, CarbonImmutable::now(), fn () => 30)['aniversario'];
    $foram = fn () => DB::table('whatsapp_regua_envios')->whereIn('contact_id', [$daFicha, $semOptIn, $mudou, $antigo, $alheia])->orderBy('contact_id')->pluck('contact_id')->all();

    // Ligada só na vizinha: aqui a ficha segue de fora, como sempre foi.
    app(RegrasDaLoja::class)->definir((int) $this->loja->vizinha->id, 'aniversario_da_ficha_na_regua', true);
    expect($rodar($this->loja->biz))->toBe(2)->and($foram())->toBe([$mudou, $antigo]);

    // Outra empresa zerada, com a chave: entra quem tem a data de hoje na ficha; a corrigida para outro dia, não.
    DB::table('whatsapp_regua_envios')->whereIn('contact_id', [$mudou, $antigo])->delete();
    app(RegrasDaLoja::class)->definir($this->loja->biz, 'aniversario_da_ficha_na_regua', true);
    expect($rodar($this->loja->biz))->toBe(2)->and($foram())->toBe([$daFicha, $antigo]);
    // Rodar de novo no mesmo ano não repete.
    expect($rodar($this->loja->biz))->toBe(0);
});

it('UC-VLOJ-19 · [T0] cliente sumida é a que já comprou e não compra há mais de 90 dias', function () {
    $this->loja->como($this->loja->gerente);
    $sumidas = fn () => (int) ($this->prop)('/cliente', 'Cliente/Index', 'kpis')['sem_compra_90d'];
    $antes = $sumidas();

    $this->loja->como($this->loja->vendedora);
    $vender = fn (string $nome, int $dias, array $extra = []) => [$c = $this->loja->cliente($nome),
        $this->loja->vender($c, 10, ['cash' => 10], $extra + ['transaction_date' => now()->subDays($dias)->format('d/m/Y H:i')])];
    [$sumida] = $vender('Sumida há 91', 91);
    $vender('Comprou há 89', 89);
    [$voltou] = $vender('Sumiu e voltou', 200);
    $this->loja->vender($voltou, 10, ['cash' => 10]);
    $this->loja->cliente('Nunca comprou');
    $vender('Só orçamento antigo', 120, ['status' => 'quotation']);
    // Venda antiga de cliente da vizinha não conta aqui.
    $alheia = $this->loja->cliente('Da Vizinha', [], (int) $this->loja->vizinha->id);
    DB::table('transactions')->insert(['business_id' => $this->loja->vizinha->id, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'paid',
        'contact_id' => $alheia, 'transaction_date' => now()->subDays(200), 'final_total' => 10, 'created_by' => $this->loja->gerente->id,
        'created_at' => now(), 'updated_at' => now()]);

    $this->loja->como($this->loja->gerente);
    expect($sumidas() - $antes)->toBe(1);
    // Segundo caminho: última compra por cliente.
    expect(DB::table('transactions')->where('contact_id', $sumida)->where('type', 'sell')->max('transaction_date'))->toBeLessThan((string) now()->subDays(90));
});

<?php

// @covers-us US-SELL-081
// @covers-us US-SELL-082
// @covers-us US-SELL-083
// @covers-us US-SELL-084

declare(strict_types=1);
// Cobre UC-V421 (resources/js/Pages/Sells/CreateV3.casos.md) — jornada da gráfica virtual; passos 4 e 5 também UC-V422.

use App\Http\Controllers\SellsV3Controller;
use App\Services\Sells\BaseEdicaoVendaV3;
use App\Services\Sells\MedidasDaLinhaV3;
use App\Transaction;
use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\EstoqueFixture;

/**
 * Gráfica virtual — a jornada inteira, medida passo a passo (UC-V421).
 *
 * Âncora: o pedido do [W] em 2026-12-13, "Pode criar uma gráfica virtual, e fazer as operações esperadas
 * e Testar todas crie e teste meça tudo". A gráfica nasce no tenant fictício 98 (ADR 0358; nunca biz=4 nem
 * biz=1), com o modelo de fluxo `grafica`, a Produção no pacote, lona e adesivo com estoque e lastro de
 * compra, um roteiro ligado à lona e um roteiro padrão. Depois faz o que uma gráfica faz, pelas rotas que a
 * tela chama: orçamento com medidas na V3 → gaveta oferece "Abrir na V3" → transforma em venda, o que aprova no
 * processo do modelo (1 OS por item, UC-V422) → painel da produção → pronto para faturar → recebe pela baixa do
 * Financeiro → e confere que nada saiu para fora (WhatsApp, e-mail, notificação, HTTP, NF-e, NFS-e).
 *
 * Um teste só, porque cada passo usa o estado do anterior (a transação do DatabaseTransactions desfaz
 * tudo no fim). Cada passo é medido à parte e sai numa tabela no log do CI — `grep GRAFICA-VIRTUAL`.
 *
 * MEDIÇÃO, por passo: resultado, tempo de parede (ms), número de consultas SQL (DB::listen) e lacunas.
 * Resultado: ok · lacuna (o sistema ainda não faz; registrado, não fingido) · falhou · pulado (dependia
 * de um passo que não deu certo).
 *
 * NOTA de 0 a 10, por passo:
 *   10 = feito pelo caminho de verdade (a rota que a tela chama), dentro do orçamento de tempo e de consultas;
 *   −3 se precisou de atalho (serviço ou banco direto onde a gráfica usaria a tela);
 *   −1 se passou do orçamento de tempo; −2 se passou do dobro (idem para consultas);
 *   −2 por lacuna registrada no passo;
 *   falhou ou pulado = 0. Nota nunca fica abaixo de 0.
 * O orçamento de cada passo está na chamada (`ms` e `consultas`).
 *
 * O teste só fica vermelho por passo OBRIGATÓRIO que falhou (1 a 7, 2b, 2c e 9; 2b desde o conserto das 3 casas,
 * UC-V423; 2c desde o unitário de 10 casas, UC-V424). O recebimento (8) entra na tabela com a nota que tirou e a causa — achado medido, não teste pulado.
 *
 * Valores de teste (conta à mão): lona 2 peças de 1,20 × 0,80 m = 1,92 m² × 55,00 = 105,60;
 * adesivo 10 peças de 0,30 × 0,30 m = 0,90 m² × 40,00 = 36,00; total 141,60. Estoque da lona 50 → 48,08.
 *
 * Não roda local (proibicoes.md): lane `Pest (Sells · MySQL)` (sells-pest.yml), que tem as tabelas do PCP.
 */
uses(DatabaseTransactions::class);

/** Mede um passo da jornada. Um objeto por teste; nada global além da classe. */
final class GraficaVirtualMedidor
{
    /** @var list<array{id:string, nome:string, resultado:string, ms:int, consultas:int, nota:int, obs:string, obrigatorio:bool}> */
    public array $passos = [];

    public int $consultas = 0;

    /** @var array<string, bool> */
    private array $ok = [];

    /** @var list<string> */
    private array $lacunas = [];

    /** @var list<string> */
    private array $notas = [];

    private bool $atalho = false;

    public function lacuna(string $texto): void
    {
        $this->lacunas[] = $texto;
    }

    public function atalho(string $texto): void
    {
        $this->atalho = true;
        $this->notas[] = 'atalho: '.$texto;
    }

    public function nota(string $texto): void
    {
        $this->notas[] = $texto;
    }

    /** @param list<string> $depende */
    public function passo(string $id, string $nome, int $orcMs, int $orcConsultas, bool $obrigatorio, array $depende, callable $fn): void
    {
        $this->lacunas = [];
        $this->notas = [];
        $this->atalho = false;
        foreach ($depende as $d) {
            if (! ($this->ok[$d] ?? false)) {
                $this->registrar($id, $nome, 'pulado', 0, 0, 0, "depende do passo $d", $obrigatorio);

                return;
            }
        }

        $consultasAntes = $this->consultas;
        $inicio = hrtime(true);
        $erro = null;
        try {
            $fn($this);
        } catch (\Throwable $e) {
            $erro = $e;
        }
        $ms = (int) round((hrtime(true) - $inicio) / 1e6);
        $consultas = $this->consultas - $consultasAntes;

        if ($erro !== null) {
            $msg = preg_replace('/\s+/', ' ', $erro->getMessage()) ?? '';
            $obs = array_merge([class_basename($erro).': '.mb_substr($msg, 0, 300)], $this->notas);
            $this->registrar($id, $nome, 'falhou', $ms, $consultas, 0, implode(' · ', $obs), $obrigatorio);

            return;
        }

        $nota = 10 - ($this->atalho ? 3 : 0) - 2 * count($this->lacunas);
        $nota -= $ms > 2 * $orcMs ? 2 : ($ms > $orcMs ? 1 : 0);
        $nota -= $consultas > 2 * $orcConsultas ? 2 : ($consultas > $orcConsultas ? 1 : 0);
        $obs = array_merge(array_map(fn ($l) => 'lacuna: '.$l, $this->lacunas), $this->notas);
        if ($ms > $orcMs) {
            $obs[] = "lento: {$ms} ms > {$orcMs} ms";
        }
        if ($consultas > $orcConsultas) {
            $obs[] = "consultas: {$consultas} > {$orcConsultas}";
        }
        $this->registrar($id, $nome, $this->lacunas === [] ? 'ok' : 'lacuna', $ms, $consultas, max(0, $nota), implode(' · ', $obs), $obrigatorio);
        $this->ok[$id] = true;
    }

    private function registrar(string $id, string $nome, string $resultado, int $ms, int $consultas, int $nota, string $obs, bool $obrigatorio): void
    {
        $this->passos[] = compact('id', 'nome', 'resultado', 'ms', 'consultas', 'nota', 'obs', 'obrigatorio');
    }

    public function tabela(): string
    {
        $linhas = ['GRAFICA-VIRTUAL | passo | resultado | ms | consultas | nota | observação'];
        foreach ($this->passos as $p) {
            $linhas[] = sprintf('GRAFICA-VIRTUAL | %s %s%s | %s | %d | %d | %d | %s', $p['id'], $p['nome'], $p['obrigatorio'] ? ' *' : '',
                $p['resultado'], $p['ms'], $p['consultas'], $p['nota'], $p['obs'] !== '' ? $p['obs'] : '—');
        }
        $media = $this->passos === [] ? 0 : array_sum(array_column($this->passos, 'nota')) / count($this->passos);
        $linhas[] = sprintf('GRAFICA-VIRTUAL | média | %.2f de 10 | %d ms | %d consultas | (* = obrigatório)', $media,
            array_sum(array_column($this->passos, 'ms')), array_sum(array_column($this->passos, 'consultas')));

        return implode(PHP_EOL, $linhas).PHP_EOL;
    }

    /** @return list<string> */
    public function obrigatoriosQueFalharam(): array
    {
        return array_values(array_map(fn ($p) => $p['id'].' '.$p['nome'].' — '.$p['obs'],
            array_filter($this->passos, fn ($p) => $p['obrigatorio'] && in_array($p['resultado'], ['falhou', 'pulado'], true))));
    }
}

function gvjPermitir(User $user, array $nomes): void
{
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    foreach ($nomes as $nome) {
        Permission::findOrCreate($nome, 'web');
        $user->givePermissionTo($nome);
    }
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
}

/** Material com estoque e lastro de compra (sem lastro o update recusa ao virar venda). */
function gvjMaterial(object $t, string $nome, float $estoque): object
{
    $produto = EstoqueFixture::singleProduct($t->biz);
    DB::table('products')->where('id', $produto->productId)->update(['name' => $nome]);
    EstoqueFixture::setStock($produto, 0, $t->loc, $estoque);
    $compra = (int) DB::table('transactions')->insertGetId([
        'business_id' => $t->biz, 'type' => 'purchase', 'status' => 'received', 'location_id' => $t->loc,
        'payment_status' => 'paid', 'transaction_date' => now()->subDay(), 'total_before_tax' => 0, 'final_total' => 0,
        'created_by' => $t->user->id, 'essentials_duration' => 0, 'created_at' => now()->subDay(), 'updated_at' => now()->subDay(),
    ]);
    DB::table('purchase_lines')->insert([
        'transaction_id' => $compra, 'product_id' => $produto->productId, 'variation_id' => $produto->variations[0]['variation_id'],
        'quantity' => $estoque, 'quantity_sold' => 0, 'quantity_adjusted' => 0, 'quantity_returned' => 0,
        'purchase_price' => 0, 'purchase_price_inc_tax' => 0, 'item_tax' => 0, 'created_at' => now()->subDay(), 'updated_at' => now()->subDay(),
    ]);

    return $produto;
}

/** Linha no formato que a V3 grava (gravacao-dominio.ts::montarPayloadVenda). */
function gvjLinha(object $produto, float|string $qtd, float|string $preco): array
{
    return [
        'product_id' => $produto->productId, 'variation_id' => (int) $produto->variations[0]['variation_id'],
        'name' => 'x', 'variation' => null, 'sku' => 'x', 'quantity' => $qtd, 'unit_price' => $preco,
        'discount' => 0, 'discount_type' => 'percentage', 'imei_number' => '', 'unit_price_inc_tax' => $preco,
        'item_tax' => 0, 'tax_id' => null, 'line_discount_type' => 'percentage', 'line_discount_amount' => 0,
        'enable_stock' => 1, 'product_type' => 'single',
    ];
}

/** Payload do POST /pos que a V3 manda para gravar um orçamento. */
function gvjPayloadOrcamento(object $t, array $linhas, array $producao, float $total): array
{
    return [
        'location_id' => $t->loc, 'contact_id' => $t->cliente, 'transaction_date' => now()->format('d/m/Y H:i'),
        'status' => 'quotation', 'invoice_no' => '', 'pay_term_number' => '', 'pay_term_type' => 'days', 'sinal_minimo_pct' => null,
        'commission_agent' => null, 'price_group' => null, 'default_price_group' => null, 'tax_rate_id' => null, 'vehicle_id' => null,
        'products' => $linhas,
        'payment' => [['amount' => 0, 'method' => 'cash', 'paid_on' => '', 'account_id' => null, 'note' => '']],
        'discount_type' => 'fixed', 'discount_amount' => 0, 'rp_redeemed' => 0, 'rp_redeemed_amount' => '0.00',
        'sale_note' => '', 'additional_notes' => '', 'staff_note' => '', 'is_recurring' => 0,
        'customer_secondary_address' => '', 'shipping_details' => '', 'shipping_address' => '',
        'shipping_charges' => 0, 'shipping_status' => '', 'delivered_to' => '',
        'is_direct_sale' => 1, 'is_save_and_print' => 0, 'final_total' => $total,
        'origem_tela' => 'venda_v3', 'producao_linhas' => $producao,
    ];
}

function gvjComo(object $t): void
{
    $t->actingAs($t->user);
    session([
        'user.business_id' => $t->biz, 'user.id' => $t->user->id, 'business' => $t->business, 'currency' => $t->moeda,
    ]);
}

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/seed ausente (sqlite :memory: ou DB vazio) — roda na lane MySQL.');
    }
    $this->biz = EstoqueFixture::businessId();
    expect($this->biz)->toBe(98); // a gráfica virtual é o tenant fictício; nunca 4 nem 1

    // Producao no pacote da gráfica (como no ProducaoOsDaVendaV3ContratoTest).
    $this->partialMock(ModuleUtil::class, function ($m) {
        $m->shouldReceive('hasThePermissionInSubscription')->byDefault()->passthru();
        $m->shouldReceive('hasThePermissionInSubscription')->withSomeOfArgs('producao_module')->andReturn(true);
    });
    // O bloco "Pronto para faturar" aparece com a gravação da V3 ligada.
    config(['feature-flags.forced_on' => SellsV3Controller::FLAG_GRAVAR]);
});

it('UC-V421 · gráfica virtual: do orçamento com medidas ao recebimento, cada passo medido e nada sai para fora', function () {
    $m = new GraficaVirtualMedidor();
    DB::listen(function () use ($m) {
        $m->consultas++;
    });

    // ── Vigia do que sairia para fora (passo 9). Nada é enviado de verdade: tudo é registrado. ──
    $saidas = [];
    $internos = [];
    // O render das telas Inertia chama o servidor de SSR local (config inertia.ssr.url): é a própria
    // aplicação, não sai da casa. Fica anotado à parte; qualquer outra chamada HTTP conta como saída.
    $ssr = rtrim((string) config('inertia.ssr.url'), '/');
    Http::fake(function ($request) use (&$saidas, &$internos, $ssr) {
        $url = $request->url();
        if ($ssr !== '' && str_starts_with($url, $ssr)) {
            $internos[] = 'SSR do Inertia';
        } else {
            $saidas[] = 'HTTP '.$request->method().' '.parse_url($url, PHP_URL_HOST).parse_url($url, PHP_URL_PATH);
        }

        return Http::response('', 599);
    });
    Mail::fake();
    Notification::fake();
    if (class_exists(\Modules\Whatsapp\Services\Notify\NotificadorClienteWhatsapp::class)) {
        $whats = Mockery::mock(\Modules\Whatsapp\Services\Notify\NotificadorClienteWhatsapp::class)->shouldIgnoreMissing();
        $whats->shouldReceive('notificar', 'notificarSigiloso', 'notificarNumero')->andReturnUsing(function () use (&$saidas) {
            $saidas[] = 'WhatsApp ao cliente';
            throw new RuntimeException('Gráfica virtual: envio de WhatsApp ao cliente bloqueado.');
        });
        app()->instance(\Modules\Whatsapp\Services\Notify\NotificadorClienteWhatsapp::class, $whats);
    }
    foreach ([
        \Modules\Whatsapp\Events\WhatsappMessageSent::class => 'WhatsApp enviado',
        \Modules\Whatsapp\Events\OmnichannelMessageSent::class => 'mensagem omnichannel enviada',
        \Modules\NfeBrasil\Events\NFeAutorizada::class => 'NF-e autorizada',
        \Modules\NfeBrasil\Events\NFCeAutorizada::class => 'NFC-e autorizada',
        \Modules\ComunicacaoVisual\Events\InstalacaoConcluida::class => 'instalação concluída (avisa o cliente)',
    ] as $evento => $rotulo) {
        if (class_exists($evento)) {
            Event::listen($evento, function () use (&$saidas, $rotulo) {
                $saidas[] = $rotulo;
            });
        }
    }
    $jobs = [];
    Queue::before(function (JobProcessing $e) use (&$jobs) {
        $jobs[] = class_basename($e->job->resolveName());
    });
    $notas = fn (string $tabela) => Schema::hasTable($tabela) ? DB::table($tabela)->where('business_id', $this->biz)->count() : 0;
    $nfeAntes = $notas('nfe_emissoes');
    $nfseAntes = $notas('nfse_emissoes');

    // ── 1. Montar a gráfica virtual ──────────────────────────────────────────────────────────────
    $m->passo('1', 'Montar a gráfica (modelo grafica, roteiros, materiais)', 4000, 500, true, [], function (GraficaVirtualMedidor $p) {
        $this->loc = EstoqueFixture::locationId($this->biz, '-GVJ');
        $this->user = User::where('business_id', $this->biz)->orderBy('id')->firstOrFail();
        $this->business = \App\Business::findOrFail($this->biz);
        $this->business->date_format = 'd/m/Y';
        $this->business->time_format = 24;
        $moeda = DB::table('currencies')->where('id', $this->business->currency_id)->first();
        $this->moeda = ['id' => (int) ($moeda->id ?? 1), 'code' => (string) ($moeda->code ?? 'BRL'), 'symbol' => (string) ($moeda->symbol ?? 'R$'),
            'thousand_separator' => (string) ($moeda->thousand_separator ?? '.'), 'decimal_separator' => (string) ($moeda->decimal_separator ?? ',')];
        gvjPermitir($this->user, ['sell.create', 'sell.update', 'sell.view', 'direct_sell.access', 'direct_sell.view', 'direct_sell.update',
            'access_all_locations', 'producao.access', 'fluxos.configurar', 'financeiro.contas_receber.view', 'financeiro.contas_receber.baixar']);
        gvjComo($this);

        // Cliente com os dados que a nota lê (documento gerado na hora, sem literal) e o consumidor padrão.
        $doc = '9'.substr(str_pad((string) random_int(0, PHP_INT_MAX), 18, '7'), 0, 10);
        $this->cliente = (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz, 'type' => 'customer',
            'name' => 'Cliente Gráfica Virtual', 'contact_id' => 'GVJ-'.uniqid(), 'mobile' => '', 'tax_number' => $doc,
            'address_line_1' => 'Rua de Teste', 'neighborhood' => 'Centro', 'city' => 'Cidade Teste', 'state' => 'SC', 'zip_code' => '88000000',
            'is_default' => 0, 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);
        if (! DB::table('contacts')->where('business_id', $this->biz)->where('is_default', 1)->whereIn('type', ['customer', 'both'])->exists()) {
            DB::table('contacts')->insert(['business_id' => $this->biz, 'type' => 'customer', 'name' => 'Consumidor final', 'contact_id' => 'GVJ-CF-'.uniqid(),
                'is_default' => 1, 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);
        }

        // Modelo de fluxo pela tela de Fluxos ("Usar modelo").
        $this->post('/fluxos/modelo', ['modelo' => 'grafica'])->assertRedirect();
        expect(DB::table('fsm_modelos_empresa')->where('business_id', $this->biz)->value('modelo'))->toBe('grafica');
        // Quem lança a venda avança o processo do modelo (o papel nasce do AplicarModelo).
        $this->user->assignRole(Role::firstOrCreate(['name' => 'vendas.enviar#'.$this->biz, 'guard_name' => 'web', 'business_id' => $this->biz]));
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        // Materiais: o cadastro de produto não é parte desta jornada.
        $this->lona = gvjMaterial($this, 'Lona 440 g impressa', 50);
        $this->adesivo = gvjMaterial($this, 'Adesivo vinil recortado', 50);
        $p->atalho('lona e adesivo pela EstoqueFixture (estoque e lastro de compra), não pela tela de produto');

        // Roteiros pela tela da Produção: um ligado à lona e o padrão da casa.
        $etapas = [['nome' => 'Impressão', 'horas' => 1], ['nome' => 'Acabamento', 'horas' => 0.5]];
        $nomeLona = 'Lona GVJ '.uniqid();
        $nomePadrao = 'Padrão GVJ '.uniqid();
        $this->post('/producao/roteiros', ['familia' => 'Comunicação visual', 'nome' => $nomeLona, 'etapas' => $etapas])->assertSessionHasNoErrors()->assertRedirect();
        $this->post('/producao/roteiros', ['familia' => 'Comunicação visual', 'nome' => $nomePadrao, 'etapas' => $etapas])->assertSessionHasNoErrors()->assertRedirect();
        $this->roteiroLona = (int) DB::table('pcp_roteiros')->where('business_id', $this->biz)->where('nome', $nomeLona)->value('id');
        $this->roteiroPadrao = (int) DB::table('pcp_roteiros')->where('business_id', $this->biz)->where('nome', $nomePadrao)->value('id');
        expect($this->roteiroLona)->toBeGreaterThan(0)->and($this->roteiroPadrao)->toBeGreaterThan(0);
        $this->put("/producao/roteiros/{$this->roteiroLona}/produtos", ['product_ids' => [$this->lona->productId]])->assertSessionHasNoErrors();
        $this->put("/producao/roteiros/{$this->roteiroPadrao}/padrao", ['padrao' => true])->assertSessionHasNoErrors();
        expect(DB::table('pcp_produto_roteiro')->where('business_id', $this->biz)->where('product_id', $this->lona->productId)->value('roteiro_id'))
            ->toEqual($this->roteiroLona);
        expect(DB::table('pcp_roteiros')->where('business_id', $this->biz)->where('padrao', true)->pluck('id')->map(fn ($i) => (int) $i)->all())
            ->toBe([$this->roteiroPadrao]);

        // Conta bancária da gráfica (destino da baixa do Financeiro, passo 8).
        if (Schema::hasTable('fin_contas_bancarias') && ! DB::table('fin_contas_bancarias')->where('business_id', $this->biz)->whereNull('deleted_at')->exists()) {
            $conta = DB::table('accounts')->insertGetId(['business_id' => $this->biz, 'name' => 'GVJ-'.uniqid(), 'account_number' => '999',
                'created_at' => now(), 'updated_at' => now()]);
            DB::table('fin_contas_bancarias')->insert(['business_id' => $this->biz, 'account_id' => $conta, 'banco_codigo' => '077',
                'agencia' => '0001', 'carteira' => '112', 'beneficiario_documento' => '9'.substr(str_pad((string) random_int(0, PHP_INT_MAX), 20, '3'), 0, 13),
                'beneficiario_razao_social' => 'Gráfica Virtual', 'created_at' => now(), 'updated_at' => now()]);
            $p->nota('conta bancária pela fixture');
        }
    });

    // ── 2. Orçamento na V3 com medidas ───────────────────────────────────────────────────────────
    $m->passo('2', 'Orçamento na V3 com medidas (POST /pos)', 3000, 400, true, ['1'], function (GraficaVirtualMedidor $p) {
        gvjComo($this);
        // A tela abre gravando (flag da gravação ligada).
        $props = $this->get('/sells/create-v3')->assertOk()->assertInertia(fn ($page) => $page->component('Sells/CreateV3'))->viewData('page')['props'];
        expect($props['gravacao'] ?? null)->not->toBeNull();

        $this->producao = [
            ['pecas' => 2, 'altura' => 1.2, 'largura' => 0.8, 'area' => 1.92, 'tipo_impressao' => 'Digital UV', 'local_aplicacao' => 'Fachada da loja', 'funcionario_id' => $this->user->id],
            ['pecas' => 10, 'altura' => 0.3, 'largura' => 0.3, 'area' => 0.9, 'tipo_impressao' => 'Recorte', 'local_aplicacao' => 'Vitrine', 'funcionario_id' => null],
        ];
        $resposta = $this->post('/pos', gvjPayloadOrcamento($this, [gvjLinha($this->lona, 1.92, 55), gvjLinha($this->adesivo, 0.9, 40)], $this->producao, 141.6));

        $this->venda = (int) DB::table('transaction_sell_lines')->where('product_id', $this->lona->productId)->value('transaction_id');
        expect($this->venda)->toBeGreaterThan(0, 'o store não gravou o orçamento: status '.$resposta->status());
        $this->linhaLona = (int) DB::table('transaction_sell_lines')->where('transaction_id', $this->venda)->where('product_id', $this->lona->productId)->value('id');
        $this->linhaAdesivo = (int) DB::table('transaction_sell_lines')->where('transaction_id', $this->venda)->where('product_id', $this->adesivo->productId)->value('id');

        $venda = DB::table('transactions')->where('id', $this->venda)->first();
        expect((int) $venda->business_id)->toBe($this->biz)
            ->and($venda->status)->toBe('draft')->and((int) $venda->is_quotation)->toBe(1)
            ->and((float) $venda->final_total)->toBe(141.6); // 105,60 + 36,00 à mão
        expect((float) DB::table('transaction_sell_lines')->where('id', $this->linhaLona)->value('quantity'))->toBe(1.92);

        $medidas = MedidasDaLinhaV3::daVenda($this->biz, $this->venda);
        expect(array_keys($medidas))->toEqualCanonicalizing([$this->linhaLona, $this->linhaAdesivo]);
        expect($medidas[$this->linhaLona])->toMatchArray(['pecas' => 2, 'altura' => 1.2, 'largura' => 0.8, 'area' => 1.92,
            'tipo_impressao' => 'Digital UV', 'local_aplicacao' => 'Fachada da loja', 'funcionario_id' => (int) $this->user->id]);
        expect($medidas[$this->linhaAdesivo])->toMatchArray(['pecas' => 10, 'area' => 0.9, 'tipo_impressao' => 'Recorte', 'funcionario_id' => null]);

        // Entra no Orçamento do processo do modelo; não baixa estoque nem vira conta a receber.
        $etapa = DB::table('sale_process_stages as s')->join('sale_processes as p', 'p.id', '=', 's.process_id')
            ->where('s.id', $venda->current_stage_id)->first(['s.key', 'p.key as processo']);
        expect($etapa?->processo)->toBe('flx_grafica_venda')->and($etapa?->key)->toBe('orcamento');
        expect(EstoqueFixture::currentStock($this->lona, 0, $this->loc))->toBe(50.0);
        if (Schema::hasTable('fin_titulos')) {
            expect(DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem', 'venda')->where('origem_id', $this->venda)->where('status', '!=', 'cancelado')->count())->toBe(0);
        }

        // A gaveta do orçamento já diz que ainda é orçamento.
        $texto = collect($this->getJson("/sells/{$this->venda}/faturar-receber")->assertOk()->json('data.prontidao.itens'))->firstWhere('chave', 'venda_final')['texto'] ?? '';
        expect($texto)->toContain('orçamento');
    });

    // ── 2b. Área de 3 casas, como a V3 manda ─────────────────────────────────────────────────────
    // A V3 (montarPayloadVenda) posta a quantidade como número JSON. 0,75 × 1,50 m = 1,125 m² vai como 1.125.
    // Até 13/12/2026 o num_uf do store lia "ponto + 3 dígitos" como milhar e gravava 1125; consertado com o
    // sim do [W] (UC-V423): número nativo passa como veio. Agora o passo é obrigatório.
    $m->passo('2b', 'Área de 3 casas no orçamento da V3 (1,125 m²)', 2000, 300, true, ['1'], function (GraficaVirtualMedidor $p) {
        gvjComo($this);
        $placa = gvjMaterial($this, 'Placa PS 2 mm', 20);
        $banner = gvjMaterial($this, 'Banner 280 g', 20);
        $producao = [['pecas' => 1, 'altura' => 1.5, 'largura' => 0.75, 'area' => 1.125, 'tipo_impressao' => 'Digital UV', 'local_aplicacao' => null, 'funcionario_id' => null], null];
        // Banner: 7 × 12,345 com 3,333% na linha, os números que o UC-V380 (gravacao-dominio.test.ts) manda como número.
        $linhaBanner = gvjLinha($banner, 7, 12.345);
        $linhaBanner['discount'] = 3.333;
        $linhaBanner['line_discount_amount'] = 3.333;
        // À mão: 1,125 × 40,00 = 45,00; 7 × 12,345 = 86,415 − 3,333% = 83,53; total 128,53.
        $this->postJson('/pos', gvjPayloadOrcamento($this, [gvjLinha($placa, 1.125, 40), $linhaBanner], $producao, 128.53));

        $linha = DB::table('transaction_sell_lines')->where('product_id', $placa->productId)->first(['transaction_id', 'quantity']);
        expect($linha)->not->toBeNull('o store não gravou o orçamento da placa');
        $doBanner = DB::table('transaction_sell_lines')->where('product_id', $banner->productId)->first(['unit_price_before_discount', 'line_discount_amount', 'unit_price']);
        $qtd = (float) $linha->quantity;
        $total = (float) DB::table('transactions')->where('id', $linha->transaction_id)->value('final_total');
        $n = fn ($v, $c = 4) => rtrim(rtrim(number_format((float) $v, $c, ',', ''), '0'), ',');
        $p->nota(sprintf('gravado: placa %s m² (esperado 1,125); banner preço %s e desconto %s%% (esperado 12,345 e 3,333); total %s (esperado 128,53)',
            $n($qtd), $n($doBanner->unit_price_before_discount ?? 0), $n($doBanner->line_discount_amount ?? 0), number_format($total, 2, ',', '')));
        // Antes do conserto: 1125, 12345 e 3333. Agora gravado como digitado, e as linhas batem com o total.
        expect($qtd)->toEqualWithDelta(1.125, 0.00001)
            ->and((float) $doBanner->unit_price_before_discount)->toEqualWithDelta(12.345, 0.00001)
            ->and((float) $doBanner->line_discount_amount)->toEqualWithDelta(3.333, 0.00001)
            ->and($total)->toBe(128.53);
        $somaDasLinhas = (float) DB::table('transaction_sell_lines')->where('transaction_id', $linha->transaction_id)
            ->sum(DB::raw('quantity * unit_price'));
        expect(round($somaDasLinhas, 2))->toBe(128.53);
    });

    // ── 2c. Unitário de 10 casas, como numa nota de importação ──────────────────────────────────
    // O leiaute da NF-e aceita 4 casas em qCom e 10 em vUnCom. Até UC-V424 o preço unitário da venda e da
    // compra era decimal(22,4) e arredondava na 5ª casa. À mão: 1,1234 × 12,3456789012 = 13,869135... → 13,87.
    $m->passo('2c', 'Unitário de 10 casas no orçamento da V3 (nota de importação)', 2000, 300, true, ['1'], function (GraficaVirtualMedidor $p) {
        gvjComo($this);
        $importado = gvjMaterial($this, 'Vinil importado', 20);
        $this->postJson('/pos', gvjPayloadOrcamento($this, [gvjLinha($importado, 1.1234, 12.3456789012)], [null], 13.87));

        $linha = DB::table('transaction_sell_lines')->where('product_id', $importado->productId)
            ->first(['quantity', 'unit_price_before_discount', 'unit_price']);
        expect($linha)->not->toBeNull('o store não gravou o orçamento do vinil importado');
        $p->nota(sprintf('gravado: quantidade %s (esperado 1.1234); unitário %s (esperado 12.3456789012)',
            rtrim(rtrim((string) $linha->quantity, '0'), '.'), rtrim(rtrim((string) $linha->unit_price_before_discount, '0'), '.')));
        expect((float) $linha->quantity)->toEqualWithDelta(1.1234, 0.000001)
            ->and((string) $linha->unit_price_before_discount)->toStartWith('12.3456789012')
            ->and((string) $linha->unit_price)->toStartWith('12.3456789012');

        // As colunas de preço da compra (onde a nota de importação entra) têm as mesmas 10 casas.
        $casas = DB::table('information_schema.columns')
            ->where('table_schema', DB::getDatabaseName())
            ->whereIn('table_name', ['transaction_sell_lines', 'purchase_lines'])
            ->whereIn('column_name', ['unit_price_before_discount', 'unit_price', 'unit_price_inc_tax', 'pp_without_discount', 'purchase_price', 'purchase_price_inc_tax'])
            ->selectRaw('column_name as coluna, numeric_scale as casas') // alias: o MySQL 8 devolve COLUMN_NAME em maiúsculas
            ->pluck('casas', 'coluna')->map(fn ($v) => (int) $v)->all();
        ksort($casas);
        expect($casas)->toBe([
            'pp_without_discount' => 10, 'purchase_price' => 10, 'purchase_price_inc_tax' => 10,
            'unit_price' => 10, 'unit_price_before_discount' => 10, 'unit_price_inc_tax' => 10,
        ]);
    });

    // ── 3. Gaveta mostra "Abrir na V3" e a V3 reabre com as medidas ──────────────────────────────
    $m->passo('3', 'Gaveta "Abrir na V3" e reabrir com medidas', 2500, 300, true, ['2'], function (GraficaVirtualMedidor $p) {
        gvjComo($this);
        $url = $this->withHeaders(['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'])
            ->get("/sells/{$this->venda}/sheet-data")->assertOk()->json('urls.editar_v3');
        expect($url)->toBe("/sells/{$this->venda}/edit-v3");

        $props = $this->get($url)->assertOk()->assertInertia(fn ($page) => $page->component('Sells/CreateV3'))->viewData('page')['props'];
        expect($props['edicao']['saleId'])->toBe($this->venda)
            ->and($props['edicao']['status'])->toBe('quotation')
            ->and($props['edicao']['podeConverter'])->toBeTrue();
        $itens = collect($props['cena']['itens'])->keyBy('sellLineId');
        expect($itens)->toHaveCount(2);
        expect($itens[$this->linhaLona]['dimensoes'])->toEqual(['pecas' => 2, 'altura' => 1.2, 'largura' => 0.8, 'area' => 1.92]);
        expect($itens[$this->linhaLona]['impressao'])->toBe('Digital UV')
            ->and($itens[$this->linhaLona]['local'])->toBe('Fachada da loja')
            ->and($itens[$this->linhaLona]['executanteId'])->toBe((string) $this->user->id);
        expect($itens[$this->linhaAdesivo]['dimensoes'])->toEqual(['pecas' => 10, 'altura' => 0.3, 'largura' => 0.3, 'area' => 0.9]);
    });

    // ── 4. Transformar em venda pela V3 ──────────────────────────────────────────────────────────
    $m->passo('4', 'Transformar em venda pela V3 (PUT /pos/{id}) → Aprovado, 1 OS por item', 3000, 500, true, ['3'], function (GraficaVirtualMedidor $p) {
        gvjComo($this);
        $pt = fn ($n) => number_format((float) $n, 4, ',', ''); // a edição manda texto pt-BR de 4 casas
        $base = app(BaseEdicaoVendaV3::class)->daVenda(Transaction::findOrFail($this->venda));
        $linhas = [];
        foreach ([[$this->lona, 1.92, 55, $this->linhaLona], [$this->adesivo, 0.9, 40, $this->linhaAdesivo]] as [$produto, $qtd, $preco, $id]) {
            $linha = gvjLinha($produto, $pt($qtd), $pt($preco));
            $linha['discount'] = $pt(0);
            $linha['line_discount_amount'] = $pt(0);
            $linha['transaction_sell_lines_id'] = $id;
            $linhas[] = $linha;
        }
        $payload = array_merge($base, [
            'contact_id' => $base['contact_id'], 'discount_type' => 'fixed', 'discount_amount' => 0, 'shipping_charges' => 0,
            'sale_note' => '', 'additional_notes' => '', 'staff_note' => '', 'commission_agent' => null, 'price_group' => null,
            'default_price_group' => null, 'pay_term_number' => '', 'pay_term_type' => 'days', 'final_total' => 141.6, 'round_off_amount' => 0,
            'origem_tela' => 'venda_v3', 'status' => 'final', 'invoice_no' => '', 'products' => $linhas,
            'producao_linhas' => $this->producao, 'is_credit_sale' => 1,
        ]);
        $this->put("/pos/{$this->venda}", $payload);

        $venda = DB::table('transactions')->where('id', $this->venda)->first();
        expect($venda->status)->toBe('final')->and((int) $venda->is_quotation)->toBe(0)
            ->and((float) $venda->final_total)->toBe(141.6)
            ->and((float) DB::table('transaction_payments')->where('transaction_id', $this->venda)->sum('amount'))->toBe(0.0);
        // Estoque pelo caminho de sempre: 50 − 1,92 = 48,08 e 50 − 0,90 = 49,10.
        expect(EstoqueFixture::currentStock($this->lona, 0, $this->loc))->toBe(48.08)
            ->and(EstoqueFixture::currentStock($this->adesivo, 0, $this->loc))->toBe(49.1);
        expect(MedidasDaLinhaV3::daLinha($this->biz, $this->linhaLona))->toMatchArray(['pecas' => 2, 'area' => 1.92, 'tipo_impressao' => 'Digital UV']);
        expect(MedidasDaLinhaV3::daLinha($this->biz, $this->linhaAdesivo))->toMatchArray(['pecas' => 10, 'area' => 0.9]);
        // UC-V422: transformar em venda roda a ação de aprovar do processo do modelo (a mesma do botão,
        // pelo mesmo motor): a venda sai de Orçamento para Aprovado e nasce 1 OS por item.
        $etapa = DB::table('sale_process_stages')->where('id', $venda->current_stage_id)->value('key');
        $p->nota("etapa depois de converter: $etapa");
        expect($etapa)->toBe('aprovado');
        $aprovacao = DB::table('sale_stage_history as h')->join('sale_stage_actions as a', 'a.id', '=', 'h.action_id')
            ->join('sale_process_stages as de', 'de.id', '=', 'h.from_stage_id')
            ->join('sale_process_stages as para', 'para.id', '=', 'h.to_stage_id')
            ->where('h.business_id', $this->biz)->where('h.transaction_id', $this->venda)->where('para.key', 'aprovado')
            ->get(['a.key', 'de.key as de', 'h.user_id']);
        expect($aprovacao)->toHaveCount(1);
        expect($aprovacao[0]->de)->toBe('orcamento')->and((int) $aprovacao[0]->user_id)->toBe((int) $this->user->id);
        $p->nota('ação: '.$aprovacao[0]->key);

        $ordens = DB::table('pcp_ordens')->where('business_id', $this->biz)->where('transaction_id', $this->venda)->orderBy('id')->get()->keyBy('transaction_sell_line_id');
        expect($ordens)->toHaveCount(2);
        $lona = $ordens[$this->linhaLona];
        $adesivo = $ordens[$this->linhaAdesivo];
        expect((int) $lona->roteiro_id)->toBe($this->roteiroLona)->and((int) $adesivo->roteiro_id)->toBe($this->roteiroPadrao);
        expect([(int) $lona->pecas, (float) $lona->altura, (float) $lona->largura, (float) $lona->area, $lona->tipo_impressao, $lona->local_aplicacao, (int) $lona->funcionario_id])
            ->toBe([2, 1.2, 0.8, 1.92, 'Digital UV', 'Fachada da loja', (int) $this->user->id]);
        expect([(int) $adesivo->pecas, (float) $adesivo->area, $adesivo->local_aplicacao])->toBe([10, 0.9, 'Vitrine']);
        expect(DB::table('pcp_programacoes')->where('business_id', $this->biz)->whereIn('os_id', $ordens->pluck('id'))->count())->toBe(4);

        // "1 OS por produto" depois da aprovação: idempotente.
        $this->postJson("/producao/vendas/{$this->venda}/criar-os")->assertOk()->assertJson(['created_count' => 0, 'existing_count' => 2]);
        expect(DB::table('pcp_ordens')->where('business_id', $this->biz)->where('transaction_id', $this->venda)->count())->toBe(2);
        $this->ordens = $ordens->pluck('id')->map(fn ($i) => (int) $i)->values()->all();
    });

    // ── 5. Aprovar de novo não existe; nada duplica ──────────────────────────────────────────────
    $m->passo('5', 'Aprovar de novo não existe (FSM); OS e aprovação não duplicam', 3000, 500, true, ['4'], function (GraficaVirtualMedidor $p) {
        gvjComo($this);
        $acoes = $this->getJson("/api/sells/{$this->venda}/fsm-actions")->assertOk()->json();
        expect($acoes['in_pipeline'])->toBeTrue()->and($acoes['current_stage']['key'])->toBe('aprovado');
        $aprovar = collect($acoes['actions'])->first(fn ($a) => ($a['target_stage']['key'] ?? null) === 'aprovado');
        expect($aprovar)->toBeNull('a venda já aprovada ainda oferece ação para Aprovado');
        $p->nota('ações em Aprovado: '.collect($acoes['actions'])->pluck('key')->implode(', '));

        // Uma aprovação só no histórico, e "1 OS por produto" de novo segue sem criar OS.
        $aprovacoes = DB::table('sale_stage_history as h')->join('sale_process_stages as para', 'para.id', '=', 'h.to_stage_id')
            ->where('h.business_id', $this->biz)->where('h.transaction_id', $this->venda)->where('para.key', 'aprovado')->count();
        expect($aprovacoes)->toBe(1);
        $this->postJson("/producao/vendas/{$this->venda}/criar-os")->assertOk()->assertJson(['created_count' => 0, 'existing_count' => 2]);
        expect(DB::table('pcp_ordens')->where('business_id', $this->biz)->where('transaction_id', $this->venda)->orderBy('id')->pluck('id')->map(fn ($i) => (int) $i)->all())
            ->toBe($this->ordens);
        expect(DB::table('pcp_programacoes')->where('business_id', $this->biz)->whereIn('os_id', $this->ordens)->count())->toBe(4);
    });

    // ── 6. Painel da produção na venda e cartões do gerente ──────────────────────────────────────
    $m->passo('6', 'Painel da produção na gaveta e cartões do gerente', 1500, 120, true, ['5'], function (GraficaVirtualMedidor $p) {
        gvjComo($this);
        $painel = $this->getJson("/sells/{$this->venda}/producao")->assertOk()->json();
        expect($painel['disponivel'])->toBeTrue()
            ->and(array_column($painel['ordens'], 'id'))->toBe($this->ordens);
        $porId = collect($painel['ordens'])->keyBy('id');
        expect($porId[$this->ordens[0]]['etapas_total'])->toBe(2)
            ->and($porId[$this->ordens[0]]['etapa_atual'])->toBe('Impressão');
        expect($painel['entregue']['bloqueado'])->toBeTrue()
            ->and($painel['entregue']['total'])->toBe(2)->and($painel['entregue']['prontas'])->toBe(0);

        try {
            $cartoes = $this->getJson("/sells/{$this->venda}/cartoes-do-gerente");
            if ($cartoes->status() !== 200) {
                $p->lacuna("cartões do gerente respondem {$cartoes->status()}");
            } else {
                expect($cartoes->json('cartoes'))->toBeArray();
                $p->nota(count($cartoes->json('cartoes')).' cartão(ões) do gerente');
            }
        } catch (\Throwable $e) {
            $p->lacuna('cartões do gerente: '.class_basename($e));
        }
    });

    // ── 7. Pronto para faturar: o que falta (NF-e manual) ────────────────────────────────────────
    $m->passo('7', 'Pronto para faturar: checklist do que falta', 1200, 100, true, ['5'], function (GraficaVirtualMedidor $p) {
        gvjComo($this);
        $dados = $this->getJson("/sells/{$this->venda}/faturar-receber")->assertOk()->json('data');
        expect($dados['ligado'])->toBeTrue()->and($dados['venda']['valor'])->toEqual(141.6);
        $itens = collect($dados['prontidao']['itens'])->keyBy('chave');
        expect($itens['venda_final']['ok'])->toBeTrue()
            ->and($itens['os_producao']['ok'])->toBeFalse()
            ->and($itens['os_producao']['texto'])->toBe('Produção por terminar: 0 de 2 OS prontas.')
            ->and($itens['cliente_fiscal']['ok'])->toBeTrue()
            ->and($itens['emissao_manual']['informativo'])->toBeTrue();
        expect($dados['prontidao']['pronto'])->toBeFalse();
        foreach ($itens as $item) {
            if (! $item['ok'] && ! $item['informativo']) {
                expect($item['onde'] ?? '')->not->toBeEmpty("a linha {$item['chave']} diz onde arrumar");
            }
        }
        $p->nota('falta: '.$itens->reject(fn ($i) => $i['ok'] || $i['informativo'])->keys()->implode(', '));
    });

    // ── 8. Recebimento: a receber do Financeiro e baixa pelo caminho real ────────────────────────
    $m->passo('8', 'Receber: título do Financeiro e baixa (POST baixar)', 2500, 300, false, ['4'], function (GraficaVirtualMedidor $p) {
        gvjComo($this);
        if (! Schema::hasTable('fin_titulos') || ! Route::has('financeiro.unificado.baixar')) {
            $p->lacuna('Financeiro fora desta lane: sem título e sem baixa');

            return;
        }
        $antes = $this->getJson("/sells/{$this->venda}/faturar-receber")->assertOk()->json('data');
        $recebivel = $antes['recebivel'];
        $p->nota('antes: '.$recebivel['situacao']);
        if ($recebivel['titulo_id'] === null) {
            $p->lacuna('a venda convertida não ganhou título a receber ('.$recebivel['situacao'].')');

            return;
        }
        expect($recebivel['situacao'])->toBe('a_receber')
            ->and((float) $recebivel['valor_aberto'])->toBe(141.6)
            ->and($antes['pode']['receber'])->toBeTrue();

        $this->post("/financeiro/unificado/{$recebivel['titulo_id']}/baixar", ['valor_baixa' => '141.60', 'meio_pagamento' => 'pix'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $erro = session('error');
        expect($erro)->toBeNull('a baixa recusou: '.json_encode($erro, JSON_UNESCAPED_UNICODE));

        $depois = $this->getJson("/sells/{$this->venda}/faturar-receber")->assertOk()->json('data.recebivel');
        expect($depois['situacao'])->toBe('recebido')
            ->and((float) $depois['valor_aberto'])->toBe(0.0)
            ->and((float) $depois['valor_recebido'])->toBe(141.6);
        // 2º caminho: a soma das baixas gravadas pelo Financeiro para o título e os filhos.
        $ids = DB::table('fin_titulos')->where('business_id', $this->biz)->where('titulo_pai_id', $recebivel['titulo_id'])->pluck('id')->push($recebivel['titulo_id'])->all();
        expect((float) DB::table('fin_titulo_baixas')->whereIn('titulo_id', $ids)->sum('valor_baixa'))->toBe(141.6);
        // 3º: a venda no núcleo concorda com o Financeiro (UC-SH-19) — a lista de vendas lê `payment_status`.
        $situacaoNaVenda = (string) DB::table('transactions')->where('business_id', $this->biz)->where('id', $this->venda)->value('payment_status');
        $p->nota('venda depois da baixa: payment_status='.$situacaoNaVenda);
        expect($situacaoNaVenda)->toBe('paid', 'a baixa no Financeiro não marcou a venda como paga no núcleo');
    });

    // ── 9. Nada saiu para fora ───────────────────────────────────────────────────────────────────
    $m->passo('9', 'Nada saiu para fora (WhatsApp, e-mail, HTTP, NF-e, NFS-e)', 300, 20, true, [], function (GraficaVirtualMedidor $p) use (&$saidas, &$internos, &$jobs, $notas, $nfeAntes, $nfseAntes) {
        $vezes = fn (array $lista) => implode(', ', array_map(fn ($k, $v) => "{$k}×{$v}", array_keys(array_count_values($lista)), array_count_values($lista)));
        $p->nota('jobs: '.($jobs === [] ? 'nenhum' : $vezes($jobs)));
        if ($internos !== []) {
            $p->nota('chamadas internas: '.$vezes($internos));
        }
        // O gatilho da NFC-e (EmitirNfceAoFinalizarVenda) roda em toda venda gravada e para sozinho:
        // orçamento, venda a prazo ou emissão automática desligada. O que não pode rodar é o job que emite.
        if (in_array('EmitirNfceAoFinalizarVenda', $jobs, true)) {
            $p->nota('o gatilho da NFC-e rodou e parou (venda a prazo; emissão automática desligada)');
        }
        expect($saidas)->toBe([], 'saiu para fora: '.implode(', ', $saidas));
        Mail::assertNothingOutgoing();
        Notification::assertNothingSent();
        $suspeitos = array_values(array_filter($jobs, fn ($j) => $j !== 'EmitirNfceAoFinalizarVenda'
            && preg_match('/nfe|nfce|nfse|danfe|whats|mail|sms|notific|cobranca|mensagem|enviar/i', $j) === 1));
        expect($suspeitos)->toBe([], 'job de envio rodou: '.implode(', ', $suspeitos));
        expect($notas('nfe_emissoes'))->toBe($nfeAntes, 'NF-e emitida')->and($notas('nfse_emissoes'))->toBe($nfseAntes, 'NFS-e emitida');
    });

    fwrite(STDERR, PHP_EOL.$m->tabela());

    expect($m->obrigatoriosQueFalharam())->toBe([]);
});

<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Jobs\EnviarLinkAprovacaoWhatsappJob;
use Tests\Support\WithSeededTenant;
<<<<<<< HEAD
=======
use Modules\Financeiro\Services\LinkDePagamentoDoTitulo;
use Modules\PaymentGateway\Events\CobrancaPaga;
>>>>>>> 4c95f0d6a167cfcd52f257cd127c6f4c2cc664f7
use Tests\Support\OficinaFixture;
use Tests\TestCase;

uses(TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (! OficinaFixture::pronto()) {
        $this->markTestSkipped("Precisa do MySQL com o schema do UltimatePOS (lane oficinaauto-pest).");
    }
    Bus::fake([EnviarLinkAprovacaoWhatsappJob::class]);
    $this->f = new OficinaFixture($this);
});

/** Casos da oficina pequena: entrega, garantia e acompanhamento. */
function avisoFalso(bool $sai = true): object
{
    $fake = new class($sai) implements \App\Contracts\Atendimento\AvisaClienteWhatsapp
    {
        public array $textos = [];

        public function __construct(private bool $sai) {}

        public function avisar(int $businessId, int $contactId, string $texto): array
        {
            $this->textos[] = $texto;

            return ['enviado' => $this->sai, 'motivo' => $this->sai ? null : 'sem_celular'];
        }
    };
    app()->instance(\App\Contracts\Atendimento\AvisaClienteWhatsapp::class, $fake);

    return $fake;
}

it('P03 e P49 · objetos deixados, quem deixou, quem retirou e quem autorizou ficam na OS e no papel', function () {
    $this->f->ligar('entrega');
    $os = $this->f->os(null, ['mileage_at_service' => 1000, 'fuel_level_at_entry' => 50, 'entry_damages' => ['Risco na porta']]);
    $this->f->fazer('patch', $os, 'ficha', ['objetos_deixados' => 'Cadeirinha e óculos', 'deixado_por' => 'Filho do cliente'])->assertOk();
    $this->f->fazer('patch', $os, 'ficha', ['retirado_por' => 'Vizinho', 'retirada_autorizada_por' => 'Cliente Exemplo'])->assertOk();
    expect($this->f->fazer('get', $os, 'recursos')->json('ficha'))->toMatchArray(['objetos_deixados' => 'Cadeirinha e óculos', 'deixado_por' => 'Filho do cliente',
        'retirado_por' => 'Vizinho', 'retirada_autorizada_por' => 'Cliente Exemplo']);
    $html = $this->get("/oficina-auto/ordens-servico/{$os}/print", ['X-Requested-With' => 'XMLHttpRequest'])->json('receipt.html_content');
    expect($html)->toContain('Cadeirinha e óculos')->toContain('Retirado por: Vizinho');
});

it('P23 · entregar sem receber só com liberação do gerente', function () {
    $this->f->ligar('entrega');
    [$os] = $this->f->osOrcada('pronto_retirada');
    $this->f->acao($os, 'entregar')->assertStatus(422);
    expect($this->f->etapa($os))->toBe('pronto_retirada')->and($this->f->linha($os)->status)->toBe('concluida')->and($this->f->linha($os)->delivered_at)->toBeNull();
    $this->f->como($this->f->usuario(['oficinaauto.service_order.view', 'oficinaauto.service_order.update']));
    $this->f->fazer('post', $os, 'liberar-entrega', ['motivo' => 'x'])->assertForbidden();
    $this->f->como($this->f->gerente);
    $this->f->fazer('post', $os, 'liberar-entrega', ['motivo' => 'Cliente paga sexta'])->assertOk();
    $this->f->acao($os, 'entregar')->assertOk();
    expect($this->f->linha($os)->status)->toBe('entregue');
    $e = json_decode(DB::table('oficina_os_eventos')->where('service_order_id', $os)->where('tipo', 'entrega_liberada')->value('dados'), true);
    expect($e)->toMatchArray(['motivo' => 'Cliente paga sexta', 'falta' => 480]);
});

it('P23 · com a conta paga a entrega segue direto', function () {
    $this->f->ligar('entrega');
    [$os] = $this->f->osOrcada('pronto_retirada');
    $this->f->receber((int) $this->f->venda($os)->id);
    $this->f->acao($os, 'entregar')->assertOk();
    expect($this->f->linha($os)->status)->toBe('entregue');
});

it('P33 · carro pronto que ninguém retira aparece com os dias', function () {
    $this->f->ligar('entrega');
    $this->f->ajustar(['dias_parado' => 3]);
    [$os] = $this->f->osOrcada('pronto_retirada');
    expect($this->getJson('/oficina-auto/carros-parados')->assertOk()->json('parados'))->toBe([]);
    $this->travel(4)->days();
    expect($this->getJson('/oficina-auto/carros-parados')->json('parados.0'))->toMatchArray(['os' => $os, 'dias' => 4]);
});

it('P42 · reclamação de dano guarda as fotos de entrada e saída e o que foi anotado na chegada', function () {
    $this->f->ligar('entrega');
    \Illuminate\Support\Facades\Storage::fake('public');
    \Illuminate\Support\Facades\Storage::fake('local');
    $os = $this->f->os(null, ['entry_damages' => ['Risco na porta']]);
    $this->f->fazer('patch', $os, 'ficha', ['objetos_deixados' => 'Rádio'])->assertOk();
    $fotos = [];
    foreach (['entrada', 'saida'] as $n) {
        $this->post("/oficina-auto/ordens-servico/{$os}/fotos", ['photo' => \Illuminate\Http\UploadedFile::fake()->image("{$n}.jpg", $n === 'saida' ? 20 : 10, 10)], ['Accept' => 'application/json'])->assertSuccessful();
        $fotos[] = (int) DB::table('arquivos')->max('id');
    }
    $dados = ['tipo' => 'dano', 'descricao' => 'Amassado no capô', 'fotos_entrada' => [$fotos[0]], 'fotos_saida' => [$fotos[1]]];
    $this->f->fazer('post', $os, 'ocorrencia', $dados)->assertOk();
    $e = json_decode(DB::table('oficina_os_eventos')->where('service_order_id', $os)->where('tipo', 'ocorrencia')->value('dados'), true);
    expect($e)->toMatchArray(['fotos_entrada' => [$fotos[0]], 'fotos_saida' => [$fotos[1]], 'avarias_na_entrada' => ['Risco na porta'], 'objetos_na_entrada' => 'Rádio']);
    $this->f->fazer('post', $this->f->os(), 'ocorrencia', $dados)->assertStatus(422); // foto de outra OS
});

it('P53 · teste de rua guarda quem dirigiu e quanto rodou', function () {
    $this->f->ligar('entrega');
    $os = $this->f->os();
    $this->f->fazer('post', $os, 'teste-de-rua', ['km_saida' => 1010, 'km_volta' => 1000])->assertStatus(422);
    $this->f->fazer('post', $os, 'teste-de-rua', ['km_saida' => 1000, 'km_volta' => 1012, 'obs' => 'Sem barulho'])->assertOk();
    $e = DB::table('oficina_os_eventos')->where('service_order_id', $os)->where('tipo', 'teste_de_rua')->sole();
    expect(json_decode($e->dados, true)['rodou'])->toBe(12)->and((int) $e->user_id)->toBe((int) $this->f->gerente->id);
});

it('P55 · avisa o cliente que o carro está pronto, uma vez, e diz quando não saiu', function () {
    $this->f->ligar('entrega');
    $fake = avisoFalso();
    [$os] = $this->f->osOrcada('em_execucao');
    $this->f->fazer('post', $os, 'avisar-pronto')->assertStatus(422);
    $this->f->acao($os, 'concluir_servico')->assertOk();
    expect($fake->textos)->toBe([]); // concluir não manda mensagem sozinho
    $this->f->fazer('post', $os, 'avisar-pronto')->assertOk();
    $this->f->fazer('post', $os, 'avisar-pronto')->assertStatus(422);
    expect($fake->textos)->toHaveCount(1)->and($fake->textos[0])->toContain('pronto para retirada');
    avisoFalso(false);
    [$outra] = $this->f->osOrcada('pronto_retirada');
    $this->f->fazer('post', $outra, 'avisar-pronto')->assertStatus(422);
    expect(DB::table('oficina_os_fichas')->where('service_order_id', $outra)->value('pronto_avisado_em'))->toBeNull();
});

it('P62 · descarte de óleo e resíduo com coletor e comprovante', function () {
    $this->f->ligar('entrega');
    $this->postJson('/oficina-auto/residuos', ['residuo' => 'oleo', 'quantidade' => 20])->assertStatus(422);
    $this->postJson('/oficina-auto/residuos', ['residuo' => 'oleo', 'quantidade' => 20, 'unidade' => 'litro', 'coletor' => 'Coletora Exemplo', 'comprovante' => 'MTR 1'])->assertOk();
    expect($this->getJson('/oficina-auto/residuos')->json('residuos.0.dados'))->toMatchArray(['coletor' => 'Coletora Exemplo', 'quantidade' => 20]);
});

it('P25 e P27 · garantia por item no papel, vigente na volta e vencida depois do prazo ou do km', function () {
    $this->f->ligar('garantia');
    $v = $this->f->veiculo();
    $os = $this->f->os($v, ['mileage_at_service' => 10000]);
    $itens = $this->f->orcar($os);
    $this->f->fazer('patch', $os, "items/{$itens['peca']}/ficha", ['garantia_dias' => 30, 'garantia_km' => 1000])->assertOk();
    $this->f->ate($os, 'entregue');
    $html = $this->get("/oficina-auto/ordens-servico/{$os}/print", ['X-Requested-With' => 'XMLHttpRequest'])->json('receipt.html_content');
    expect($html)->toContain('Pastilha de freio: 30 dias ou 1.000 km')->toContain('Troca das pastilhas: 90 dias');
    $tipos = fn (int $km) => array_column($this->getJson("/oficina-auto/avisos-da-abertura?vehicle_id={$v}&km={$km}")->json('avisos'), 'tipo');
    expect($tipos(10500))->toBe(['garantia', 'garantia'])->and($tipos(11500))->toBe(['garantia_vencida', 'garantia']);
    $this->travel(31)->days();
    expect($tipos(10500))->toBe(['garantia_vencida', 'garantia']);
});

it('P26, P27 e P43 · retorno: garantia sai sem cobrar, vencida pede confirmação, e o que não é garantia cobra', function () {
    $this->f->ligar('garantia');
    [$os, $itens] = $this->f->osOrcada('entregue');
    $gratis = $this->f->fazer('post', $os, 'retorno', ['itens' => [$itens['peca']], 'tipo' => 'garantia', 'motivo' => 'Freio chiando'])->assertOk()->json('os');
    $this->f->ate($gratis, 'pronto_retirada');
    expect((int) $this->f->linha($gratis)->garantia_de_id)->toBe($os)->and((float) $this->f->venda($gratis)->final_total)->toBe(0.0)->and($this->f->saldo())->toBe(6.0);

    $cobravel = $this->f->fazer('post', $os, 'retorno', ['itens' => [$itens['peca'], $itens['mao_obra']], 'tipo' => 'cobravel', 'motivo' => 'Outro dano'])->assertOk()->json('os');
    $this->f->ate($cobravel, 'pronto_retirada');
    expect((float) $this->f->venda($cobravel)->final_total)->toBe(480.0);

    $this->travel(91)->days();
    $pedido = ['itens' => [$itens['peca']], 'tipo' => 'garantia', 'motivo' => 'De novo'];
    $this->f->fazer('post', $os, 'retorno', $pedido)->assertStatus(422);
    $this->f->fazer('post', $os, 'retorno', $pedido + ['confirma_vencida' => true])->assertOk();
});

it('P38 · cliente acompanha pelo link, sem ver valor, e link mexido ou função desligada não abre', function () {
    $this->f->ligar('acompanhamento');
    [$os] = $this->f->osOrcada('em_execucao');
    $url = $this->f->fazer('get', $os, 'link')->assertOk()->json('url');
    $caminho = parse_url($url, PHP_URL_PATH);
    $this->f->como(null);
    $r = $this->getJson($caminho)->assertOk();
    expect($r->json('etapa'))->not->toBeEmpty()->and(collect($r->json('etapas'))->where('atual', true)->count())->toBe(1)
        ->and($r->getContent())->not->toContain('480')->not->toContain('4890000');
    $this->getJson(substr($caminho, 0, -1).(str_ends_with($caminho, 'a') ? 'b' : 'a'))->assertNotFound();
    $this->travel(61)->days();
    $this->getJson($caminho)->assertNotFound();
    $this->travelBack();
    $this->f->ligar();
    $this->getJson($caminho)->assertNotFound();
});
<<<<<<< HEAD
=======

it('P52 · o cliente paga pelo link; o banco avisa, a conta baixa sozinha e o carro pode sair', function () {
    config(['financeiro.link_pagamento.enabled' => true]);
    $this->f->ligar('entrega', 'venda');
    [$os] = $this->f->osOrcada('em_execucao');
    $this->f->acao($os, 'concluir_servico')->assertOk();
    $venda = $this->f->venda($os);
    $titulo = DB::table('fin_titulos')->where('business_id', $this->f->biz)->where('origem', 'venda')->where('origem_id', $venda->id)->first();
    $token = app(LinkDePagamentoDoTitulo::class)->gerar($this->f->biz, (int) $titulo->id, $this->f->gerente->id)['token'];
    $this->get("/pagar/{$token}")->assertOk();
    $this->f->como($this->f->gerente);
    $this->f->acao($os, 'entregar')->assertStatus(422); // ainda falta receber

    // O banco é simulado: aqui entra o aviso de pagamento que ele manda.
    $novo = ['business_id' => $this->f->biz, 'created_at' => now(), 'updated_at' => now()];
    $credencial = (int) DB::table('payment_gateway_credentials')->insertGetId($novo + ['gateway_key' => 'inter', 'ambiente' => 'sandbox', 'ativo' => true, 'nome_display' => 'Banco simulado', 'config_json' => '{}']);
    $conta = (int) DB::table('accounts')->insertGetId($novo + ['name' => 'Conta simulada', 'account_number' => '778', 'created_by' => $this->f->gerente->id]);
    DB::table('fin_contas_bancarias')->insert($novo + ['account_id' => $conta, 'banco_codigo' => '077', 'agencia' => '0001', 'carteira' => '112', 'beneficiario_documento' => '00.000.000/0000-00', 'beneficiario_razao_social' => 'Teste', 'payment_gateway_credential_id' => $credencial]); // pii-allowlist: documento zerado de teste
    $centavos = (int) round((float) $titulo->valor_aberto * 100);
    $cobranca = (int) DB::table('cobrancas')->insertGetId($novo + ['payment_gateway_credential_id' => $credencial, 'gateway_external_id' => 'ext-'.uniqid(), 'tipo' => 'pix_cobv', 'status' => 'paga', 'valor_centavos' => $centavos, 'valor_pago_centavos' => $centavos,
        'vencimento' => now()->toDateString(), 'paga_em' => now(), 'origem_type' => 'fin_titulo', 'origem_id' => $titulo->id, 'forma_pagamento' => 'pix', 'idempotency_key' => 'idem-'.uniqid()]);
    event(new CobrancaPaga(cobrancaId: $cobranca, businessId: $this->f->biz, valorPagoCentavos: $centavos, pagaEm: new DateTimeImmutable, formaPagamento: 'pix', occurredAt: new DateTimeImmutable, payerCpfCnpj: null, origemType: 'fin_titulo', origemId: (int) $titulo->id));
    expect(DB::table('transactions')->where('id', $venda->id)->value('payment_status'))->toBe('paid')
        ->and((float) DB::table('fin_titulo_baixas')->where('titulo_id', $titulo->id)->sum('valor_baixa'))->toBe((float) $venda->final_total); // entra uma vez só
    $this->f->acao($os, 'entregar')->assertOk();
});
>>>>>>> 4c95f0d6a167cfcd52f257cd127c6f4c2cc664f7

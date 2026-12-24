<?php
// @covers-us US-COMVIS-056
// @covers-us US-COMVIS-057
// @covers-us US-COMVIS-058
// @covers-us US-COMVIS-059
// @covers-us US-COMVIS-060
// @covers-us US-COMVIS-061

declare(strict_types=1);

use App\Contracts\Ia\LimiteDeIa;
use App\Exceptions\LimiteDeIaAtingido;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Modules\ComunicacaoVisual\Ai\LeitorDePedidoAgent;
use Modules\ComunicacaoVisual\Ai\RevisorDeArteAgent;
use Modules\ComunicacaoVisual\Entities\Os;
use Modules\ComunicacaoVisual\Http\Controllers\DataController;
use Modules\ComunicacaoVisual\Notifications\AvisoDoDiaNotification;
use Modules\ComunicacaoVisual\Services\Automacao\AvisosDoDia;
use Modules\ComunicacaoVisual\Services\Automacao\MenosTrocas;
use Modules\ComunicacaoVisual\Services\Automacao\PrecoParecido;
use Modules\ComunicacaoVisual\Services\Automacao\RitmoDaMaquina;
use Modules\ComunicacaoVisual\Services\Automacao\TextoDeRetorno;
use Modules\ComunicacaoVisual\Services\OrcamentoCalculator;
use Modules\ComunicacaoVisual\Services\OrcamentoGravador;
use Modules\ComunicacaoVisual\Services\OrcamentoViraOs;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;
use Tests\Support\EstoqueFixture;
use Tests\Support\WithSeededTenant;

/**
 * Automação e IA da gráfica. Contratos: `Painel.casos.md` UC-CVAUT-01..06, `Ordem.casos.md` UC-CVAUT-07 e
 * `Index.casos.md` UC-CVAUT-08. IA sempre falsa (`Agent::fake`); o limite é o contrato da plataforma, trocado por um de
 * teste. Tenant 98 contra 99 (ADR 0358). Nunca biz=1 nem biz=4. ⚠️ SKIP em SQLite: leia assertions.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('comvis_leituras_ia')) {
        $this->markTestSkipped('Requer MySQL com a migration das leituras.');
    }
    try {
        $this->biz = $this->seededTenant();
        $this->outra = $this->seededSupportClientTenant();
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente: '.$e->getMessage());
    }
    Carbon::setTestNow('2026-10-20 08:00:00'); // terça
    DB::table('comvis_os')->whereIn('business_id', [$this->biz->id, $this->outra->id])->update(['status_etapa' => 'cancelada']);
    DB::table('comvis_apontamentos')->whereIn('business_id', [$this->biz->id, $this->outra->id])->delete();
    $this->user = $this->usuarioComPermissoes(['comvis.os.update_status', 'comvis.os.view', 'comvis.orcamento.create', 'comvis.orcamento.view', 'comvis.material.manage'], $this->biz);
    $this->ligar = fn (string ...$r) => array_map(fn ($x) => app(RecursosDaGrafica::class)->definir($this->biz->id, $x, true, null), $r);
    $this->como = fn ($u = null) => $this->actingAs($u ?? $this->user)->withSession(['user.business_id' => $this->biz->id, 'business.id' => $this->biz->id, 'user.id' => ($u ?? $this->user)->id]);
    $this->api = fn (string $m, string $rota, array $d = []) => ($this->como)()->json($m, "/comunicacao-visual/api/{$rota}", $d);
    $this->material = fn (int $biz, string $nome, array $x = []) => (int) DB::table('comvis_materiais')->insertGetId($x + ['business_id' => $biz, 'nome' => $nome, 'categoria' => 'lona', 'unidade' => 'm2', 'preco_venda_m2' => 50, 'preco_custo_m2' => 30,
        'perda_pct' => 0, 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $this->orcar = function (int $biz, int $material, float $m2, string $prazo = '2026-10-30', float $preco = 50, string $emissao = '2026-10-20') {
        return app(OrcamentoGravador::class)->gravar($biz, app(OrcamentoCalculator::class)->calcular(['data_emissao' => $emissao, 'data_prazo' => $prazo,
            'itens' => [['material_id' => $material, 'descricao' => 'Banner', 'largura_m' => $m2, 'altura_m' => 1, 'quantidade' => 1, 'preco_unitario_m2' => $preco]]], $biz), 'enviado');
    };
    $this->os = fn (...$a) => app(OrcamentoViraOs::class)->aprovar($a[0], ($this->orcar)(...$a)->id)[0];
    $this->apontar = fn (object $os, float $m2, string $quando, array $x = []) => DB::table('comvis_apontamentos')->insert($x + ['business_id' => $os->business_id, 'os_id' => $os->id, 'orcamento_item_id' => $os->itens[0]->orcamento_item_id,
        'operador_id' => $this->user->id, 'maquina' => 'Plotter 1', 'iniciado_em' => $quando, 'finalizado_em' => $quando, 'duracao_segundos' => 600, 'm2_produzido' => $m2, 'created_at' => now(), 'updated_at' => now()]);
    $this->lona = ($this->material)($this->biz->id, 'Lona T');
    $this->avisos = fn () => collect(app(AvisosDoDia::class)->listar($this->biz->id));
    /** Limite de IA de teste: null = sem limite definido. */
    $this->limite = function (?int $franquia) {
        $l = new class($franquia) implements LimiteDeIa
        {
            /** @var list<array{0: int, 1: string}> */
            public array $usos = [];

            public function __construct(public ?int $franquia) {}

            public function estado(int $businessId): array
            {
                return ['respostas' => count($this->usos), 'franquia' => $this->franquia, 'parada' => $this->franquia === null || count($this->usos) >= $this->franquia, 'conversa_parada' => false, 'volta_em' => '2026-11-01'];
            }

            public function usar(int $businessId, string $funcao, callable $chamada, ?int $userId = null): mixed
            {
                if (($e = $this->estado($businessId))['parada']) {
                    throw new LimiteDeIaAtingido($e);
                }
                $r = $chamada();
                $this->usos[] = [$businessId, $funcao];

                return $r;
            }
        };
        app()->instance(LimiteDeIa::class, $l);

        return $l;
    };
});

afterEach(fn () => Carbon::setTestNow());

it('UC-CVAUT-01 o ritmo sai dos dias trabalhados e vale na previsão até alguém informar outro', function () {
    $os = ($this->os)($this->biz->id, $this->lona, 500);
    $deLa = ($this->os)($this->outra->id, ($this->material)($this->outra->id, 'L'), 500);
    foreach (['2026-10-12', '2026-10-13', '2026-10-14', '2026-10-15'] as $d) {
        ($this->apontar)($os, 20, "{$d} 10:00:00");
        ($this->apontar)($deLa, 99, "{$d} 10:00:00");
    }
    expect(app(RitmoDaMaquina::class)->aprender($this->biz->id))->toBe(['m2_por_dia' => null, 'dias' => 4]); // poucos dias
    ($this->apontar)($os, 10, '2026-10-16 10:00:00');
    ($this->apontar)($os, 30, '2026-10-16 15:00:00');
    ($this->apontar)($os, 999, '2026-10-16 16:00:00', ['observacoes' => '[CANCELADO] errei']);
    ($this->apontar)($os, 999, '2026-09-01 10:00:00'); // fora dos 30 dias
    // 4 × 20 + 40 = 120 m² em 5 dias = 24 por dia
    expect(app(RitmoDaMaquina::class)->aprender($this->biz->id))->toBe(['m2_por_dia' => 24.0, 'dias' => 5]);
    expect(app(AvisosDoDia::class)->m2PorDia($this->biz->id))->toBeNull(); // desligada, nada muda
    ($this->ligar)('automacao', 'painel_producao');
    expect(app(AvisosDoDia::class)->m2PorDia($this->biz->id))->toBe(24.0);
    app(RecursosDaGrafica::class)->ajustar($this->biz->id, 'painel_producao', ['m2_por_dia' => 40]);
    expect(app(AvisosDoDia::class)->m2PorDia($this->biz->id))->toBe(40.0);
});

it('UC-CVAUT-02 avisa OS que atrasa, semana cheia, material acabando, gasto demais, perda maior e OS parada', function () {
    ($this->ligar)('automacao', 'painel_producao');
    $produto = EstoqueFixture::singleProduct($this->biz->id);
    EstoqueFixture::setStock($produto, 0, EstoqueFixture::locationId($this->biz->id), 12);
    $vinil = ($this->material)($this->biz->id, 'Vinil T', ['product_id' => $produto->productId]);
    app(RecursosDaGrafica::class)->ajustar($this->biz->id, 'painel_producao', ['m2_por_dia' => 10]);
    expect(($this->avisos)()->all())->toBe([])->and(app(AvisosDoDia::class)->resumo($this->biz->id))->toBeNull();

    $pronta = ($this->os)($this->biz->id, $vinil, 80);
    ($this->apontar)($pronta, 57, '2026-10-01 10:00:00', ['m2_refugo' => 3]);  // perda antiga 5%
    ($this->apontar)($pronta, 27, '2026-10-19 10:00:00', ['m2_refugo' => 3]);  // 60 + 30 = 90 m² de vinil no mês = 3 por dia; 12 ÷ 3 = 4 dias · perda 10%
    $longa = ($this->os)($this->biz->id, $this->lona, 60, '2026-10-23');       // 60 m² a 10 por dia = 6 dias úteis = 27/10
    $parada = ($this->os)($this->biz->id, $this->lona, 1);
    DB::table('comvis_os')->where('id', $parada->id)->update(['parada_desde' => '2026-09-10', 'parada_motivo' => 'arte']);

    $a = ($this->avisos)()->groupBy('tipo')->map(fn ($g) => $g->pluck('texto')->all());
    expect($a['atrasar'])->toBe(["{$longa->numero} fica pronta em 27/10, e o prazo é 23/10."])
        ->and($a['semana'])->toBe(['Os próximos 5 dias pedem 60 m², e a gráfica imprime 50 m² em 5 dias.'])
        ->and($a['material'])->toBe(['Vinil T dura mais 4 dias no ritmo do último mês.'])
        ->and($a['gasto'])->toBe(["{$pronta->numero} já gastou 90 m² e devia gastar 80 m²."])
        ->and($a['parada'])->toBe(["{$parada->numero} espera o cliente há 40 dias."])
        ->and($a->has('perda'))->toBeFalse(); // 10% não passa do dobro de 5%
    ($this->apontar)($pronta, 0, '2026-10-19 11:00:00', ['m2_refugo' => 3]);
    expect(($this->avisos)()->where('tipo', 'perda')->pluck('texto')->all())->toBe(['Plotter 1 perdeu 18,2% nos últimos 7 dias; antes perdia 5%.']); // 6 de 33
    expect(app(AvisosDoDia::class)->listar($this->outra->id))->toBe([]);
});

it('UC-CVAUT-03 o aviso do dia vai uma vez para o sino de quem cuida da gráfica, só na empresa que ligou', function () {
    $semCadastro = $this->usuarioComPermissoes(['comvis.os.view'], $this->biz);
    $deLa = $this->usuarioComPermissoes(['comvis.material.manage'], $this->outra);
    foreach ([$this->biz->id, $this->outra->id] as $biz) {
        $os = ($this->os)($biz, ($this->material)($biz, 'M'), 1);
        DB::table('comvis_os')->where('id', $os->id)->update(['parada_desde' => '2026-09-01', 'parada_motivo' => 'arte']);
    }
    $meus = fn ($u) => DB::table('notifications')->where('type', AvisoDoDiaNotification::class)->where('notifiable_id', $u->id)->count();
    $this->artisan('comunicacao-visual:avisos-do-dia')->assertSuccessful();
    expect($meus($this->user))->toBe(0); // desligada
    ($this->ligar)('automacao');
    $this->artisan('comunicacao-visual:avisos-do-dia')->assertSuccessful();
    $this->artisan('comunicacao-visual:avisos-do-dia')->assertSuccessful();
    if (! \Modules\ComunicacaoVisual\Http\Middleware\ComunicacaoVisualLiberado::pacoteAtivo($this->biz->id)) {
        $this->markTestSkipped('Empresa de teste sem o pacote.');
    }
    expect([$meus($this->user), $meus($semCadastro), $meus($deLa)])->toBe([1, 0, 0]);
    $n = $this->user->notifications()->where('type', AvisoDoDiaNotification::class)->first();
    expect(app(DataController::class)->parse_notification($n)['msg'])->toBe('Gráfica hoje: 1 OS parada pelo cliente.');
});

it('UC-CVAUT-04 juntar o mesmo material diminui a troca de bobina e nunca cria atraso', function () {
    $p = fn (int $id, string $mat, float $m2, ?string $prazo) => ['item_id' => $id, 'numero' => "OS-{$id}", 'descricao' => 'x', 'material' => $mat, 'falta_m2' => $m2, 'prazo' => $prazo, 'parada' => false, 'secagem_horas' => null];
    $s = app(MenosTrocas::class);
    // 10 m² por dia. Lona, vinil, lona, vinil: 3 trocas; juntando fica 1.
    $folgada = [$p(1, 'Lona', 5, '2026-10-30'), $p(2, 'Vinil', 5, '2026-10-30'), $p(3, 'Lona', 5, '2026-10-30'), $p(4, 'Vinil', 5, '2026-10-30')];
    $r = $s->sugerir($folgada, 10);
    expect([$r['trocas_hoje'], $r['trocas'], array_column($r['ordem'], 'item_id')])->toBe([3, 1, [1, 3, 2, 4]]);
    // A 2 vence hoje: 5 + 5 cabem hoje; com a 3 na frente ela passaria para amanhã.
    $apertada = $folgada;
    $apertada[1]['prazo'] = '2026-10-20';
    expect(array_column($s->sugerir($apertada, 10)['ordem'] ?? $apertada, 'item_id'))->toBe([1, 2, 4, 3]);
    expect($s->sugerir($folgada, null))->toBeNull()->and($s->sugerir([$p(1, 'Lona', 5, null)], 10))->toBeNull();
});

it('UC-CVAUT-05 preço de trabalho parecido é o do meio, do mesmo material e tamanho, e só da empresa', function () {
    ($this->ligar)('automacao');
    foreach ([40, 60, 45] as $preco) {
        ($this->os)($this->biz->id, $this->lona, 2, '2026-10-30', $preco);
    }
    ($this->os)($this->biz->id, $this->lona, 20, '2026-10-30', 10);      // grande demais
    ($this->orcar)($this->biz->id, $this->lona, 2, '2026-10-30', 5);     // não fechou
    $lonaDeLa = ($this->material)($this->outra->id, 'L');
    ($this->os)($this->outra->id, $lonaDeLa, 2, '2026-10-30', 1);
    ($this->api)('GET', "preco-parecido?material_id={$this->lona}&area=2.5")->assertOk()->assertExactJson(['parecido' => ['trabalhos' => 3, 'meio' => 45, 'menor' => 40, 'maior' => 60]]);
    ($this->api)('GET', "preco-parecido?material_id={$lonaDeLa}&area=2")->assertOk()->assertExactJson(['parecido' => null]);
    ($this->os)($this->biz->id, $this->lona, 2, '2026-10-30', 50);
    expect(app(PrecoParecido::class)->buscar($this->biz->id, $this->lona, 2)['meio'])->toBe(47.5); // 40, 45, 50, 60
    app(RecursosDaGrafica::class)->definir($this->biz->id, 'automacao', false, null);
    ($this->api)('GET', "preco-parecido?material_id={$this->lona}&area=2")->assertNotFound();
});

it('UC-CVAUT-06 orçamento parado vem com o texto pronto, e o sistema não manda nada', function () {
    $c = (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz->id, 'type' => 'customer', 'name' => 'Marina Souza', 'mobile' => '', 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('comvis_orcamentos')->where('business_id', $this->biz->id)->update(['status' => 'recusado']);
    $o = ($this->orcar)($this->biz->id, $this->lona, 3, '2026-10-30', 50, '2026-10-15');
    DB::table('comvis_orcamentos')->where('id', $o->id)->update(['contato_id' => $c, 'data_validade' => '2026-10-25']);
    $novo = ($this->orcar)($this->biz->id, $this->lona, 1); // de hoje
    $vencido = ($this->orcar)($this->biz->id, $this->lona, 1, '2026-10-30', 50, '2026-10-01');
    DB::table('comvis_orcamentos')->where('id', $vencido->id)->update(['data_validade' => '2026-10-10']);
    \Illuminate\Support\Facades\Http::fake();
    $l = app(TextoDeRetorno::class)->listar($this->biz->id);
    expect(array_column($l, 'orcamento_id'))->toBe([(int) $o->id])->and($l[0]['dias'])->toBe(5)
        ->and($l[0]['texto'])->toBe("Oi Marina, tudo bem? Passando para saber se ficou alguma dúvida no orçamento {$o->numero}, de R\$ ".'150,00'.". Ele vale até 25/10. Se quiser mudar medida, material ou prazo, eu refaço.");
    \Illuminate\Support\Facades\Http::assertNothingSent();
    ($this->ligar)('automacao');
    ($this->como)()->get('/comunicacao-visual/painel')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->loadDeferredProps(fn (AssertableInertia $d) => $d->has('automacao.retornos', 1)->where('automacao.juntar', null)->etc()));
    expect($novo->status)->toBe('enviado');
});

it('UC-CVAUT-07 a IA aponta o erro de texto da arte, paga uma vez por arquivo e para no limite', function () {
    Storage::fake(config('filesystems.default'));
    $os = ($this->os)($this->biz->id, $this->lona, 2);
    $deLa = ($this->os)($this->outra->id, ($this->material)($this->outra->id, 'L'), 1);
    $arquivo = function (object $os, string $nome) {
        Storage::put("media/{$nome}", UploadedFile::fake()->image($nome, 20, 20)->getContent());

        return (int) DB::table('media')->insertGetId(['business_id' => $os->business_id, 'file_name' => $nome, 'uploaded_by' => $this->user->id, 'model_type' => Os::class, 'model_id' => $os->id, 'created_at' => now(), 'updated_at' => now()]);
    };
    [$png, $segundo, $cdr, $alheio] = [$arquivo($os, 'arte.png'), $arquivo($os, 'arte2.png'), $arquivo($os, 'arte.cdr'), $arquivo($deLa, 'deles.png')];
    RevisorDeArteAgent::fake([['legivel' => true, 'erros' => [['trecho' => 'Promossão', 'sugestao' => 'Promoção', 'motivo' => 'ortografia'], ['trecho' => 'Casa', 'sugestao' => 'Casa', 'motivo' => 'igual']]]])->preventStrayPrompts();
    $limite = ($this->limite)(1);

    ($this->api)('POST', "os/{$os->id}/arquivos/{$png}/revisar")->assertNotFound(); // desligada
    ($this->ligar)('ia_arte');
    ($this->api)('POST', "os/{$os->id}/arquivos/{$alheio}/revisar")->assertNotFound();
    ($this->api)('POST', "os/{$os->id}/arquivos/{$cdr}/revisar")->assertStatus(422);
    expect($limite->usos)->toBe([]);

    $esperado = ['legivel' => true, 'erros' => [['trecho' => 'Promossão', 'sugestao' => 'Promoção', 'motivo' => 'ortografia']]];
    ($this->api)('POST', "os/{$os->id}/arquivos/{$png}/revisar")->assertOk()->assertExactJson($esperado);
    ($this->api)('POST', "os/{$os->id}/arquivos/{$png}/revisar")->assertOk()->assertExactJson($esperado);
    expect($limite->usos)->toBe([[$this->biz->id, 'grafica.revisar_arte']]);
    expect(($this->api)('POST', "os/{$os->id}/arquivos/{$segundo}/revisar")->assertStatus(422)->json('message'))->toContain('limite de IA deste mês');
    ($this->limite)(null);
    expect(($this->api)('POST', "os/{$os->id}/arquivos/{$segundo}/revisar")->assertStatus(422)->json('message'))->toContain('ainda não tem limite de IA');
});

it('UC-CVAUT-08 a IA lê o pedido e devolve peças para conferir, sem gravar e sem material de outra empresa', function () {
    $lonaDeLa = ($this->material)($this->outra->id, 'L');
    $antes = DB::table('comvis_orcamentos')->count();
    LeitorDePedidoAgent::fake([
        ['pecas' => [['descricao' => 'Faixa', 'largura_m' => 3, 'altura_m' => 0.7, 'quantidade' => 2, 'material_id' => $this->lona], ['descricao' => 'Placa', 'largura_m' => 900, 'altura_m' => null, 'quantidade' => 0, 'material_id' => $lonaDeLa]], 'prazo' => '2026-10-28'],
        ['pecas' => [], 'prazo' => '2026-02-31'],
    ])->preventStrayPrompts();
    $limite = ($this->limite)(10);
    ($this->api)('POST', 'orcamentos/ler-pedido', ['texto' => 'x'])->assertNotFound(); // desligada
    ($this->ligar)('ia_pedido');
    ($this->api)('POST', 'orcamentos/ler-pedido', [])->assertStatus(422);
    ($this->api)('POST', 'orcamentos/ler-pedido', ['texto' => 'Quero 2 faixas de 3m x 70cm em lona e uma placa, pra dia 28'])->assertOk()->assertExactJson(['prazo' => '2026-10-28', 'pecas' => [
        ['descricao' => 'Faixa', 'largura_m' => 3, 'altura_m' => 0.7, 'quantidade' => 2, 'material_id' => $this->lona],
        ['descricao' => 'Placa', 'largura_m' => null, 'altura_m' => null, 'quantidade' => 1, 'material_id' => null]]]);
    LeitorDePedidoAgent::assertPrompted(fn ($p) => str_contains($p->prompt, '3m x 70cm') && str_contains((string) $p->agent->instructions(), "{$this->lona}: Lona T") && ! str_contains((string) $p->agent->instructions(), "{$lonaDeLa}: "));
    ($this->api)('POST', 'orcamentos/ler-pedido', ['texto' => 'oi'])->assertStatus(422);
    expect($limite->usos)->toHaveCount(2)->and(DB::table('comvis_orcamentos')->count())->toBe($antes);
});

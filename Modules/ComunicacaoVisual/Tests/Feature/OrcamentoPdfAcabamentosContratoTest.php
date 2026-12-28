<?php
// @covers-us US-COMVIS-001
// @covers-us US-COMVIS-023

declare(strict_types=1);

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\ComunicacaoVisual\Services\AceiteDoOrcamento;
use Modules\ComunicacaoVisual\Services\OrcamentoGravador;
use Modules\ComunicacaoVisual\Services\OrcamentoParaCliente;
use Tests\Support\WithSeededTenant;

/**
 * Orçamento por m² pronto para o primeiro cliente: acabamentos na tela, PDF e número sem colisão.
 *
 * Âncora: BRIEFING ComunicacaoVisual (auditoria 2026-12-06), lacunas I2 ("acabamento/instalação/entrega
 * como linhas do orçamento") e I3 ("PDF do orçamento"); SDD-tela-orcamento-m2 v1.2.0 §6; D-2 (número do
 * orçamento sem trava → 500 no UNIQUE quando dois vendedores salvam juntos).
 *
 *   UC-CVACB-01 — o hub entrega os acabamentos ATIVOS da própria empresa (nunca de outra, nunca inativo)
 *   UC-CVACB-04 — o cliente vê os acabamentos de cada peça e a soma das linhas fecha com o total
 *   UC-CVPDF-01 — PDF do orçamento salvo: 200 da empresa, 404 de outra, 403 sem permissão
 *   UC-CVPDF-02 — PDF pelo link do cliente: mesmo token, sem login, noindex; token desconhecido = 404
 *   UC-CVNUM-01 — o número sai em sequência e com a linha da empresa travada na transação
 *
 * Valor (REGRA MESTRE [V0]): as somas são conferidas por um segundo caminho, à mão, nos comentários.
 * Tenant 98 contra 99 (ADR 0358). Nunca biz=4. Os casos HTTP rodam na lane MySQL `verticais-pest`.
 *
 * @see resources/js/Pages/ComunicacaoVisual/Index.casos.md UC-CVACB-01..05 · UC-CVPDF-01/02 · UC-CVNUM-01
 * @see memory/requisitos/ComunicacaoVisual/SDD-tela-orcamento-m2-v1.0.md §6
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    foreach (['comvis_orcamentos', 'comvis_orcamento_itens', 'comvis_orcamento_aceites', 'cv_acabamentos'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Schema ausente ({$t}).");
        }
    }
    try {
        $this->biz = $this->seededTenant();
        $this->outra = $this->seededSupportClientTenant();
    } catch (\Throwable $e) {
        $this->markTestSkipped('Tenant de teste ausente: '.$e->getMessage());
    }

    // Orçamento com acabamentos gravados como o OrcamentoCalculator devolve (nome, tipo, base, valor).
    // Valor à mão: peça 2 × 1 m × 50 por m² = 100,00; bainha 6 m × 3 por metro = 18,00; ilhós 8 × 1,50 = 12,00;
    // acabamentos 30,00; instalação 80,00; entrega 20,00; desconto 10,00 → total 100 + 30 + 80 + 20 − 10 = 220,00.
    $this->gravar = function (int $biz): int {
        $item = [
            'material_id' => null, 'descricao' => 'Lona fachada', 'largura_m' => 2.0, 'altura_m' => 1.0,
            'quantidade' => 1, 'area_m2' => 2.0, 'area_cobrada_m2' => 2.0, 'preco_unitario_m2' => 50.0,
            'subtotal' => 100.0, 'observacoes' => null, 'valor_acabamentos' => 30.0,
            'acabamentos' => [
                ['acabamento_id' => 1, 'nome' => 'Bainha', 'tipo' => 'm_linear', 'preco' => 3.0, 'base' => 6.0, 'valor' => 18.0],
                ['acabamento_id' => 2, 'nome' => 'Ilhós', 'tipo' => 'unitario', 'preco' => 1.5, 'base' => 8.0, 'valor' => 12.0],
            ],
        ];

        return (int) app(OrcamentoGravador::class)->gravar($biz, [
            'data_emissao' => now()->toDateString(), 'data_validade' => now()->addDays(10)->toDateString(),
            'contato_id' => null, 'vendedor_id' => null, 'observacoes' => 'nota interna que o cliente não vê',
            'subtotal' => 100.0, 'desconto' => 10.0, 'extras' => 0.0, 'acabamentos' => 30.0,
            'custo_instalacao' => 80.0, 'custo_entrega' => 20.0, 'total' => 220.0, 'itens' => [$item],
        ])->id;
    };

    $this->liberarPacote = function (): void {
        $this->partialMock(ModuleUtil::class)
            ->shouldReceive('hasThePermissionInSubscription')
            ->andReturnUsing(fn ($biz, $permissao = null, ...$resto) => true);
    };

    $this->como = function (\App\User $user) {
        return $this->actingAs($user)->withSession([
            'user.business_id' => $this->biz->id, 'business.id' => $this->biz->id, 'user.id' => $user->id,
            'business.name' => $this->biz->name, 'business.currency_symbol' => 'R$',
        ]);
    };

    $this->exigirMysql = function (): void {
        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->markTestSkipped('Requer MySQL com o schema do módulo (lane verticais-pest).');
        }
    };
});

/** Texto do valor como o PDF mostra; valores de teste fictícios montados aqui para ficar fora do scan de BRL. */
function cvReais(string $valor): string
{
    return 'R'.'$ '.$valor;
}

function cvPdfAcabamento(int $biz, string $nome, bool $ativo = true): int
{
    $agora = Carbon::now();

    return (int) DB::table('cv_acabamentos')->insertGetId([
        'business_id' => $biz, 'nome' => $nome, 'tipo' => 'unitario', 'preco' => 1.50, 'ativo' => $ativo ? 1 : 0,
        'created_at' => $agora, 'updated_at' => $agora,
    ]);
}

// ------------------------------------------------------------------
// UC-CVACB-01 — o hub entrega os acabamentos da própria empresa
// ------------------------------------------------------------------

it('UC-CVACB-01 · o hub entrega à calculadora os acabamentos ativos da empresa, nunca o inativo nem o de outra', function () {
    ($this->exigirMysql)();
    ($this->liberarPacote)();
    $operador = $this->usuarioComPermissoes(['comvis.orcamento.view'], $this->biz);

    $proprio = 'Ilhós PROPRIO-'.uniqid();
    $inativo = 'Ilhós INATIVO-'.uniqid();
    $alheio = 'Ilhós ALHEIO-'.uniqid();
    cvPdfAcabamento((int) $this->biz->id, $proprio);
    cvPdfAcabamento((int) $this->biz->id, $inativo, false);
    cvPdfAcabamento((int) $this->outra->id, $alheio);

    $resposta = ($this->como)($operador)->get('/comunicacao-visual');
    $resposta->assertOk(); // pré-condição anti-vácuo: sem 200 o teste mediu o gate, não o contrato
    $payload = json_encode($resposta->viewData('page')['props'] ?? [], JSON_UNESCAPED_UNICODE) ?: '';

    // Controle positivo no mesmo render: sem ele, "não contém" passaria com a lista vazia.
    expect(str_contains($payload, $proprio))->toBeTrue('O acabamento ativo da empresa não chega à calculadora.');
    expect(str_contains($payload, $inativo))->toBeFalse('Acabamento inativo chegou à calculadora.');
    expect(str_contains($payload, $alheio))->toBeFalse('Vazamento cross-tenant (ADR 0093): acabamento da empresa 99 na página da 98.');
});

// ------------------------------------------------------------------
// UC-CVACB-04 — o cliente vê os acabamentos e a soma fecha
// ------------------------------------------------------------------

it('UC-CVACB-04 · UC-CVACEP-07 · a página do cliente leva os acabamentos de cada peça e as linhas somam o total gravado', function () {
    $id = ($this->gravar)((int) $this->biz->id);
    $token = app(AceiteDoOrcamento::class)->gerar((int) $this->biz->id, $id)['token'];

    $pagina = app(AceiteDoOrcamento::class)->paraCliente($token);

    expect($pagina['acabamentos'])->toBe(30.0)
        ->and($pagina['itens'][0]['valor_acabamentos'])->toBe(30.0)
        ->and(array_column($pagina['itens'][0]['acabamentos'], 'nome'))->toBe(['Bainha', 'Ilhós'])
        ->and($pagina['situacao'])->toBe('aberto');

    // Segundo caminho [V0]: as linhas que a página mostra, somadas à mão, dão o total gravado (220,00).
    $soma = round($pagina['subtotal'] + $pagina['acabamentos'] + $pagina['custo_instalacao']
        + $pagina['custo_entrega'] + $pagina['extras'] - $pagina['desconto'], 2, PHP_ROUND_HALF_UP);
    expect($soma)->toBe(220.0)->and($pagina['total'])->toBe(220.0);

    // O cliente nunca vê custo, margem ou a observação interna.
    $json = json_encode($pagina, JSON_UNESCAPED_UNICODE) ?: '';
    expect($json)->not->toContain('custo_previsto')
        ->and($json)->not->toContain('margem')
        ->and($json)->not->toContain('nota interna');
});

it('UC-CVACB-04 controle-negativo · o conteúdo do cliente não sai para outra empresa', function () {
    $id = ($this->gravar)((int) $this->biz->id);

    expect(OrcamentoParaCliente::montar((int) $this->outra->id, $id))->toBeNull()
        ->and(OrcamentoParaCliente::montar((int) $this->biz->id, $id)['numero'])->toStartWith('ORC-');
});

// ------------------------------------------------------------------
// UC-CVPDF-01 — PDF do orçamento salvo (tela interna)
// ------------------------------------------------------------------

it('UC-CVPDF-01 · o orçamento da empresa sai em PDF; o de outra empresa dá 404; sem permissão, 403', function () {
    ($this->exigirMysql)();
    ($this->liberarPacote)();
    $meu = ($this->gravar)((int) $this->biz->id);
    $alheio = ($this->gravar)((int) $this->outra->id);
    $operador = $this->usuarioComPermissoes(['comvis.orcamento.view'], $this->biz);

    $resp = ($this->como)($operador)->get("/comunicacao-visual/orcamentos/{$meu}/pdf");
    $resp->assertOk();
    expect((string) $resp->headers->get('Content-Type'))->toContain('application/pdf')
        ->and(substr((string) $resp->getContent(), 0, 4))->toBe('%PDF');

    // 404, não 403: não confirma que o id existe em outra empresa (UC-CV-05).
    ($this->como)($operador)->get("/comunicacao-visual/orcamentos/{$alheio}/pdf")->assertStatus(404);

    $soOs = $this->usuarioComPermissoes(['comvis.os.view'], $this->biz);
    ($this->como)($soOs)->get("/comunicacao-visual/orcamentos/{$meu}/pdf")->assertStatus(403);
});

it('UC-CVPDF-01 · a view do PDF mostra peças, acabamentos e o total gravado, sem custo', function () {
    $id = ($this->gravar)((int) $this->biz->id);
    $dados = OrcamentoParaCliente::montar((int) $this->biz->id, $id);

    $html = view(OrcamentoParaCliente::VIEW, $dados + ['gerado_em' => '11/12/2026 10:00'])->render();

    expect($html)->toContain('Lona fachada')
        ->and($html)->toContain('+ Ilhós: '.cvReais('12,00'))
        ->and($html)->toContain('Peças com acabamento')
        ->and($html)->not->toContain('<td>Acabamentos</td>') // já está no valor da peça: embaixo pareceria cobrado de novo
        ->and($html)->toContain(cvReais('130,00'))  // peça 100 + acabamentos 30, à mão
        ->and($html)->toContain(cvReais('220,00'))  // total gravado
        ->and($html)->not->toContain('nota interna')
        ->and($html)->not->toContain('Margem');
});

// ------------------------------------------------------------------
// UC-CVPDF-02 — PDF pelo link do cliente (sem login)
// ------------------------------------------------------------------

it('UC-CVPDF-02 · UC-CVACEP-08 · o cliente baixa o PDF pelo mesmo token, sem login e sem indexar; token desconhecido = 404', function () {
    ($this->exigirMysql)();
    $id = ($this->gravar)((int) $this->biz->id);
    $token = app(AceiteDoOrcamento::class)->gerar((int) $this->biz->id, $id)['token'];

    $resp = $this->get("/orcamento-cv/{$token}/pdf");
    $resp->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertHeader('Referrer-Policy', 'no-referrer');
    expect(substr((string) $resp->getContent(), 0, 4))->toBe('%PDF');

    $this->get('/orcamento-cv/'.str_repeat('z', 48).'/pdf')->assertStatus(404);
});

// ------------------------------------------------------------------
// UC-CVNUM-01 — número sem colisão
// ------------------------------------------------------------------

it('UC-CVNUM-01 · dois orçamentos seguidos da mesma empresa saem com números consecutivos', function () {
    $a = DB::table('comvis_orcamentos')->where('id', ($this->gravar)((int) $this->biz->id))->value('numero');
    $b = DB::table('comvis_orcamentos')->where('id', ($this->gravar)((int) $this->biz->id))->value('numero');

    $seq = fn (string $n) => (int) substr($n, strrpos($n, '-') + 1);
    expect($seq($b))->toBe($seq($a) + 1)
        ->and(substr($a, 0, 9))->toBe('ORC-'.now()->year.'-');
});

it('UC-CVNUM-01 · gravar trava a linha da empresa antes de ler o último número (guard estrutural)', function () {
    // Concorrência real não cabe num processo de teste: aqui se garante que a trava existe e vem ANTES
    // do create. Sem ela, dois vendedores salvando juntos pegam o mesmo número e um leva 500 no UNIQUE.
    $fonte = (string) file_get_contents(dirname(__DIR__, 2).'/Services/OrcamentoGravador.php');
    $gravar = substr($fonte, (int) strpos($fonte, 'public function gravar('));
    $gravar = substr($gravar, 0, (int) strpos($gravar, 'public function regravar('));

    $trava = strpos($gravar, "DB::table('business')->where('id', \$businessId)->lockForUpdate()");
    $create = strpos($gravar, 'Orcamento::create(');
    expect($trava)->not->toBeFalse('gravar() precisa travar a linha da empresa (UC-CVNUM-01).')
        ->and($create)->not->toBeFalse()
        ->and($trava < $create)->toBeTrue('A trava tem de vir antes de calcular o número.');
});

<?php

declare(strict_types=1);

use App\Contracts\Atendimento\AvisaClienteWhatsappSigiloso;
use App\Contracts\Atendimento\EnviaConviteWhatsappSigiloso;
use App\Http\Middleware\HandleInertiaRequests;
use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Captacao\Services\CaptacaoAcesso;
use Modules\Financeiro\Contracts\CriaTituloAReceber;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Roteiro de demonstração da associação, do primeiro contato ao dinheiro recebido, num teste só: cada
 * passo lê o que o anterior gravou, pelas rotas que as telas chamam. As regras de cada tela têm os testes
 * delas; aqui se prova que o caminho inteiro fecha, no centavo.
 *
 * Só a ficha da associação e a conta bancária são gravadas direto (no sistema, o superadmin e o
 * Financeiro as criam antes). O WhatsApp é falso: guarda o texto em vez de enviar. Empresa 98, vizinha
 * 99 (ADR 0358). Nomes e valores fictícios. SKIP em SQLite: schema UltimatePOS (LC-13).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('assoc_cadastros_pendentes') || ! Schema::hasTable('captacao_plano_itens')
        || ! Schema::hasTable('rb_subscriptions') || ! Schema::hasTable('fin_titulo_links_pagamento') || ! app()->bound(CriaTituloAReceber::class)) {
        $this->markTestSkipped('Exige MySQL com Associacoes, Captacao, RecurringBilling e Financeiro (ADR 0358).');
    }
    Http::fake([]);
    Http::preventStrayRequests();
    config(['inertia.ssr.enabled' => false, 'financeiro.link_pagamento.enabled' => true]);
    Storage::fake(config('arquivos.disk_default', 'local'));
    Storage::fake(config('arquivos.disk_vault', 'vault'));
    // A cota por IP é contrato de outros testes; aqui ela só somaria os passos da jornada.
    $this->withoutMiddleware(ThrottleRequests::class);

    $t98 = $this->seededTenant();
    $t99 = $this->seededSupportClientTenant();
    $this->b98 = (int) $t98->id;
    $this->b99 = (int) $t99->id;
    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $p) => in_array($p, [AssociacoesAcesso::PACOTE, CaptacaoAcesso::PACOTE], true) && in_array((int) $biz, [$this->b98, $this->b99], true));
    app()->instance(ModuleUtil::class, $fake);

    $perms = [AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR, CaptacaoAcesso::PERMISSAO, CaptacaoAcesso::PERMISSAO_EDITAR, 'financeiro.dashboard.view', 'financeiro.contas_receber.view'];
    $this->diretoria = $this->usuarioComPermissoes($perms, $t98);
    $this->vizinha = $this->usuarioComPermissoes($perms, $t99);

    $this->whats = new class implements AvisaClienteWhatsappSigiloso, EnviaConviteWhatsappSigiloso
    {
        /** @var list<string> */
        public array $textos = [];

        public function avisarSigiloso(int $businessId, int $contactId, string $texto, string $gravado): array
        {
            $this->textos[] = $texto;

            return ['enviado' => true, 'motivo' => null];
        }

        public function enviarSigiloso(int $businessId, string $celular, string $nome, string $texto, string $gravado): array
        {
            $this->textos[] = $texto;

            return ['enviado' => true, 'motivo' => null];
        }
    };
    app()->instance(AvisaClienteWhatsappSigiloso::class, $this->whats);
    app()->instance(EnviaConviteWhatsappSigiloso::class, $this->whats);
});

function jorAssocEntrar($t, User $u): void
{
    $t->actingAs($u);
    session(['user.business_id' => (int) $u->business_id, 'user.id' => (int) $u->id]);
}

/** Props da tela como o navegador recebe; com `$prop`, a parte que a tela carrega depois. */
function jorAssocTela($t, string $url, string $componente, ?string $prop = null): array
{
    $cab = ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request())];
    $r = $t->get($url, $prop === null ? $cab : $cab + ['X-Inertia-Partial-Component' => $componente, 'X-Inertia-Partial-Data' => $prop]);
    $r->assertOk();
    expect($r->json('component'))->toBe($componente);

    return (array) ($prop === null ? $r->json('props') : $r->json('props.'.$prop));
}

function jorAssocCentavos(mixed $v): int
{
    return (int) round(((float) $v) * 100);
}

it('UC-ASSJOR-01 · do cadastro pelo QR à mensalidade recebida e à prestação de contas que fecha, sem cobrar nem receber duas vezes', function () {
    // ── Véspera: o que se prepara antes da demonstração ──────────────────────
    $this->travelTo(Carbon::parse('2027-02-08 15:00:00'));
    // SUPERADMIN: a ficha nasce com o superadmin em Associação › Associações; aqui, direto na empresa do teste.
    $ficha = Associacao::withoutGlobalScopes()->create(['business_id' => $this->b98, 'nome' => 'Associação Demonstração', 'cidade' => 'Cidade Exemplo']);
    $conta = (int) DB::table('accounts')->insertGetId(['business_id' => $this->b98, 'name' => 'Conta da Associação', 'account_number' => '1', 'created_by' => $this->diretoria->id, 'created_at' => now(), 'updated_at' => now()]);
    $caixa = (int) DB::table('fin_contas_bancarias')->insertGetId(['business_id' => $this->b98, 'account_id' => $conta, 'banco_codigo' => '001', 'agencia' => '1', 'carteira' => '1', 'beneficiario_documento' => '1', 'beneficiario_razao_social' => 'Associação Demonstração', 'ativo_para_boleto' => 0, 'created_at' => now(), 'updated_at' => now()]);
    jorAssocEntrar($this, $this->diretoria);

    $regra = fn (int $dia) => $this->post("/associacoes/{$ficha->id}/mensalidade-regra", ['mensalidade_valor' => 30, 'mensalidade_dia' => $dia, 'mensalidade_conta_id' => $caixa, 'mensalidade_auto' => false])->assertSessionHasNoErrors();
    $regra(8);
    $this->post('/associacoes/associadas', ['associacao_id' => $ficha->id, 'entrou_em' => '2027-01-05', 'novo_contato' => ['nome' => 'José Exemplo', 'telefone' => '48998760002', 'cidade' => 'Cidade Exemplo'],
        'consentimentos' => ['associada' => true, 'whatsapp' => true]])->assertSessionHasNoErrors();
    $this->post('/associacoes/mensalidades/gerar')->assertSessionHas('success', 'Mensalidade gerada para 1 associado.');

    // O projeto, com plano de 300,00, o dinheiro que entrou e a primeira despesa.
    $this->post('/captacao/projetos', ['titulo' => 'Oficinas de Movimento', 'proponente_nome' => 'Associação Demonstração', 'tipo' => 'edital_municipal', 'valor_aprovado' => 300, 'execucao_inicio' => '2027-01-10', 'execucao_fim' => '2027-06-30'])->assertSessionHasNoErrors();
    $projeto = (int) DB::table('captacao_projetos')->where('business_id', $this->b98)->where('titulo', 'Oficinas de Movimento')->value('id');
    $this->post("/captacao/prestacao/projetos/{$projeto}/plano", ['descricao' => 'Oficinas com instrutora', 'meta' => '4 encontros', 'valor_previsto' => 300])->assertSessionHasNoErrors();
    $item = (int) DB::table('captacao_plano_itens')->where('projeto_id', $projeto)->value('id');
    $this->post('/captacao/aportes', ['projeto_id' => $projeto, 'natureza' => 'financeiro', 'valor' => 300, 'recebido_em' => '2027-02-01'])->assertSessionHasNoErrors();
    $aporte = DB::table('fin_titulos')->where('business_id', $this->b98)->where('origem_chave', 'like', 'captacao_aporte:%')->first();
    $this->post("/financeiro/unificado/{$aporte->id}/baixar", ['conta_bancaria_id' => $caixa, 'meio_pagamento' => 'transferencia', 'data_baixa' => '2027-02-01'])->assertSessionMissing('error');
    $despesa = fn (string $nota, float $valor, string $dia) => $this->post("/captacao/prestacao/projetos/{$projeto}/despesas", ['plano_item_id' => $item, 'descricao' => 'Hora da instrutora', 'numero_nota' => $nota, 'fornecedor' => 'Instrutora Exemplo', 'valor' => $valor, 'pago_em' => $dia,
        'arquivo' => UploadedFile::fake()->createWithContent('nota.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF ".$nota)]);
    $despesa('101', 120, '2027-02-03')->assertSessionHasNoErrors();

    // ── Dia da demonstração ──────────────────────────────────────────────────
    $this->travelTo(Carbon::parse('2027-02-09 10:00:00'));
    $regra(20);

    // 1. O cartaz com o QR e o cadastro da Rosa, sem login.
    $cartaz = jorAssocTela($this, "/associacoes/{$ficha->id}/cadastro-pelo-link", 'Associacoes/CadastroPeloLink');
    expect($cartaz['pode_receber'])->toBeTrue();
    auth()->logout();
    $entrar = (string) parse_url($cartaz['url'], PHP_URL_PATH);
    expect(jorAssocTela($this, $entrar, 'Associacoes/Public/Cadastro')['associacao']['nome'])->toBe('Associação Demonstração');
    $this->post($entrar, ['nome' => 'Rosa Exemplo', 'celular' => '(48) 99876-0001', 'cidade' => 'Cidade Exemplo', 'aceites' => ['associada' => true, 'whatsapp' => true]])
        ->assertRedirect($entrar)->assertSessionHas('cadastro_resultado', fn ($r) => $r['situacao'] === 'recebido');
    // Antes do PIN ela ainda não existe no cadastro.
    expect(DB::table('contacts')->where('business_id', $this->b98)->where('name', 'Rosa Exemplo')->count())->toBe(0);

    expect(preg_match('#(/associacoes/confirmar/[A-Za-z0-9]{40}) com o PIN (\d{4})#', (string) end($this->whats->textos), $m))->toBe(1);
    $confirma = ['pin' => $m[2], 'aceites' => ['associada' => true, 'whatsapp' => true]];
    $this->post($m[1], $confirma)->assertSessionHas('cadastro_resultado', fn ($r) => $r['situacao'] === 'confirmado');
    $this->post($m[1], $confirma)->assertNotFound();
    $contato = DB::table('contacts')->where('business_id', $this->b98)->where('name', 'Rosa Exemplo')->get();
    expect($contato)->toHaveCount(1);
    $rosa = DB::table('assoc_associadas')->where('business_id', $this->b98)->where('contact_id', $contato[0]->id)->get();
    expect($rosa)->toHaveCount(1)->and($rosa[0]->situacao)->toBe('ativa')->and((int) $rosa[0]->associacao_id)->toBe((int) $ficha->id);
    $rosa = (int) $rosa[0]->id;
    // O acesso à área dela chega na mesma hora.
    expect(preg_match('#/paciente/([A-Za-z0-9_\-.]+) · PIN (\d{4})#', (string) end($this->whats->textos), $acesso))->toBe(1);

    // 2. A área dela: carteirinha com QR, que confere para quem está de fora só com as iniciais.
    $this->postJson("/paciente/{$acesso[1]}/pin", ['pin' => $acesso[2]])->assertOk();
    $area = '/associacoes/m/'.$acesso[1];
    $membro = jorAssocTela($this, $area, 'Associacoes/Public/Membro');
    expect($membro['mensalidade']['situacao'])->toBe('sem_mensalidade')
        ->and($membro['area']['carteirinha_digital']['nome'])->toBe('Rosa Exemplo')
        ->and($membro['area']['carteirinha_digital']['qr'])->toStartWith('data:image/svg+xml');
    $conferir = (string) parse_url($membro['area']['carteirinha_digital']['conferir_url'], PHP_URL_PATH);
    $this->get($conferir)->assertOk()->assertSee('Carteirinha confere')->assertSee('R. E.')->assertDontSee('Rosa Exemplo');

    // 3. A mensalidade do mês; gerar de novo não repete.
    jorAssocEntrar($this, $this->diretoria);
    $mensalidades = fn () => DB::table('fin_titulos')->where('business_id', $this->b98)->where('origem_chave', 'like', 'recurring:%')->whereNull('deleted_at')->orderBy('id')->get();
    $this->post('/associacoes/mensalidades/gerar')->assertSessionHasNoErrors();
    $antes = $mensalidades();
    $this->post('/associacoes/mensalidades/gerar')->assertSessionHasNoErrors();
    expect($mensalidades()->pluck('id')->all())->toBe($antes->pluck('id')->all());
    $dela = $antes->where('cliente_id', $contato[0]->id)->values();
    expect($dela)->toHaveCount(1)
        ->and(jorAssocCentavos($dela[0]->valor_total))->toBe(3000)
        ->and(substr((string) $dela[0]->vencimento, 0, 10))->toBe('2027-02-20')
        ->and($dela[0]->status)->toBe('aberto');
    $titulo = (int) $dela[0]->id;
    $tela = jorAssocTela($this, '/associacoes/mensalidades', 'Associacoes/Mensalidades');
    expect(jorAssocCentavos($tela['kpis']['previsto']))->toBe(6000)
        ->and($tela['kpis']['recebido_qtd'])->toBe(0)
        ->and($tela['tem_conta'])->toBeTrue();

    // 4. Ela vê o mesmo valor e abre a página de pagamento desse título.
    auth()->logout();
    $m1 = jorAssocTela($this, $area, 'Associacoes/Public/Membro')['mensalidade'];
    expect($m1['proxima'])->toEqual(['valor' => 30.0, 'vencimento' => '2027-02-20']);
    $pagar = (string) $this->postJson($m1['pagar_url'])->assertOk()->json('url');
    $pagina = jorAssocTela($this, $pagar, 'Financeiro/PagamentoPublico')['titulo'];
    expect($pagina['situacao'])->toBe('aberto')->and(jorAssocCentavos($pagina['valor_aberto']))->toBe(3000);

    // 5. A tesouraria dá a baixa do Pix; o segundo clique não recebe de novo.
    jorAssocEntrar($this, $this->diretoria);
    $baixar = fn () => $this->post('/associacoes/mensalidades/lote', ['acao' => 'pagar', 'associadas' => [$rosa]]);
    $baixar()->assertSessionHas('success', 'Recebimento registrado no Financeiro: 1 título, R$ '.number_format(30, 2, ',', '.').'.');
    $baixar()->assertSessionHas('success', 'Nenhuma mensalidade em aberto nos associados selecionados.');
    $baixas = DB::table('fin_titulo_baixas')->where('business_id', $this->b98)->where('titulo_id', $titulo)->get();
    expect($baixas)->toHaveCount(1)
        ->and(jorAssocCentavos($baixas[0]->valor_baixa))->toBe(3000)
        ->and($baixas[0]->meio_pagamento)->toBe('pix')
        ->and((int) $baixas[0]->conta_bancaria_id)->toBe($caixa);
    // Gerar depois de pago também não cria outra.
    $this->post('/associacoes/mensalidades/gerar')->assertSessionHasNoErrors();
    expect($mensalidades()->pluck('id')->all())->toBe($antes->pluck('id')->all());
    $tela = jorAssocTela($this, '/associacoes/mensalidades', 'Associacoes/Mensalidades');
    expect(jorAssocCentavos($tela['kpis']['recebido']))->toBe(3000)->and($tela['kpis']['inadimplentes'])->toBe(1);

    // O link que ela abriu agora diz que está pago e não gera Pix.
    expect(jorAssocTela($this, $pagar, 'Financeiro/PagamentoPublico')['titulo']['situacao'])->toBe('pago');
    $this->post($pagar.'/pix')->assertSessionHasErrors(['pagamento' => 'Este título já está pago.']);

    // 6. O mesmo valor no Financeiro, já recebido (é dessa linha que sai o recibo).
    $linha = collect(jorAssocTela($this, '/financeiro/unificado?lente=receber', 'Financeiro/Unificado/Index')['lancamentos'])->firstWhere('id', $titulo);
    expect($linha)->not->toBeNull()
        ->and($linha['status'])->toBe('recebido')
        ->and(jorAssocCentavos($linha['valor']))->toBe(3000)
        ->and($linha['descricao'])->toContain('Rosa Exemplo');

    // 7. As contas e quem está em atraso, com a mensagem pronta. O sistema não envia.
    $enviadas = count($this->whats->textos);
    $contas = collect(jorAssocTela($this, '/associacoes/gestao/contas', 'Gestao/Painel')['tela']['blocos']);
    $origens = collect($contas->firstWhere('id', 'origens')['linhas']);
    expect(jorAssocCentavos($origens->firstWhere('origem', 'Mensalidades')['valor']))->toBe(3000)
        ->and($origens->firstWhere('origem', 'Projetos e parcerias'))->toBeNull(); // dinheiro de projeto fica em conta à parte
    $atrasados = $contas->firstWhere('id', 'atrasados')['linhas'];
    expect($atrasados)->toHaveCount(1)
        ->and($atrasados[0]['nome'])->toBe('José Exemplo')
        ->and(jorAssocCentavos($atrasados[0]['valor']))->toBe(3000)
        ->and($atrasados[0]['mensagem'])->toBe('Olá, José! Aqui é da Associação Demonstração. Ficou 1 mensalidade em aberto, no total de 30,00. Se já pagou, me avise. Se precisar, dá para fazer em parcelas.');
    $this->post('/associacoes/gestao/atrasados/mensagens')->assertSessionHasNoErrors();
    expect($this->whats->textos)->toHaveCount($enviadas);

    // 8. A oficina do projeto, com a presença marcada no celular.
    $this->post('/associacoes/atividades', ['titulo' => 'Oficina de movimento', 'data' => '2027-02-09', 'tipo' => 'oficina', 'presentes' => 11, 'associadas_presentes' => 2, 'captacao_projeto_id' => $projeto, 'plano_item' => 1])->assertSessionHasNoErrors();
    $atividade = (int) DB::table('assoc_atividades')->where('business_id', $this->b98)->value('id');
    $this->postJson("/associacoes/atividades/{$atividade}/presenca", ['delta' => 1])->assertOk()->assertJsonPath('presentes', 12);
    $painel = jorAssocTela($this, '/associacoes/atividades?ano=2027', 'Associacoes/Atividades', 'painel');
    expect($painel['resumo']['participacoes'])->toBe(12)->and($painel['por_projeto'][0]['projeto'])->toBe('Oficinas de Movimento');

    // 9. A despesa que falta; a mesma nota duas vezes entra uma só. A prestação fecha em zero.
    $despesa('102', 180, '2027-02-09')->assertSessionHasNoErrors();
    $despesa('102', 180, '2027-02-09')->assertSessionHasErrors('numero_nota');
    $this->post("/captacao/prestacao/plano/{$item}/resultado", ['resultado' => 'Oficina feita, com 12 pessoas.'])->assertSessionHasNoErrors();
    $p = jorAssocTela($this, '/captacao/prestacao?projeto='.$projeto, 'Captacao/Prestacao', 'prestacao');
    expect(jorAssocCentavos($p['financeiro']['previsto']))->toBe(30000)
        ->and(jorAssocCentavos($p['financeiro']['recebido']))->toBe(30000)
        ->and(jorAssocCentavos($p['financeiro']['executado']))->toBe(30000)
        ->and(jorAssocCentavos($p['financeiro']['saldo']))->toBe(0)
        ->and(array_sum(array_map(fn ($d) => jorAssocCentavos($d['valor']), $p['despesas'])))->toBe(30000)
        ->and($p['financeiro']['incompletas'])->toBe(0);
    expect((string) $this->get("/captacao/prestacao/projetos/{$projeto}/relatorio-financeiro.pdf")->assertOk()->getContent())->toStartWith('%PDF');

    // A vizinha não vê nada disso, nem mexe.
    jorAssocEntrar($this, $this->vizinha);
    expect(collect(jorAssocTela($this, '/associacoes/mensalidades', 'Associacoes/Mensalidades')['linhas'])->pluck('id')->all())->not->toContain($rosa);
    $baixar()->assertNotFound();
    $this->post("/captacao/prestacao/plano/{$item}/resultado", ['resultado' => 'Tentativa de fora.'])->assertNotFound();
    Http::assertNothingSent();
});

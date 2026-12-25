<?php

declare(strict_types=1);
// @covers-us US-JURIDICO-030
// Jornada de demonstração de um escritório de advocacia: do primeiro contato ao dinheiro recebido, num teste só.
// Cada passo começa do que o anterior gravou e passa pela rota que a tela usa. Pessoas, processo e valores são inventados
// (o foro 9999 não existe); nada sai do servidor.

use App\Services\Funcoes\FuncoesDaEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Juridico\Entities\Prazo;
use Modules\Juridico\Services\CalculadoraDePrazo;
use Modules\Juridico\Services\Escritorio\AgendaDoEscritorio;
use Modules\Juridico\Services\Escritorio\EquipeDoEscritorio;
use Modules\Juridico\Services\Escritorio\HonorariosDoCaso;
use Modules\Juridico\Services\JuridicoAcesso as JUR;
use Modules\Juridico\Tests\Support\JuridicoFixtures as J;

uses(Tests\TestCase::class, DatabaseTransactions::class);

const JURJOR_CNJ = '9999901-79.2026.8.24.9999';
const JURJOR_G = '/juridico/escritorio/gestao';

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('jr_custodia') || ! Schema::hasTable('empresa_funcoes')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Juridico (ADR 0358).');
    }
    Http::preventStrayRequests();
    config(['inertia.ssr.enabled' => false]);
    Storage::fake((string) config('juridico.disco'));
    $this->withoutVite();
    $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
    $this->travelTo(Carbon::parse('2027-01-11 09:00:00'));

    $t98 = $this->seededTenant();
    $t99 = $this->seededSupportClientTenant();
    $this->b = (int) $t98->id;
    expect($this->b)->toBe(98)->and((int) $t99->id)->toBe(99);
    // O calendário só pergunta aos módulos instalados; o banco de teste não passa pela tela de instalar.
    DB::table('system')->updateOrInsert(['key' => 'juridico_version'], ['value' => '1.0']);
    J::pacotes([98, 99], [JUR::PACOTE_ESCRITORIO]);
    $this->socia = $this->usuarioComPermissoes([JUR::PERMISSAO, EquipeDoEscritorio::GESTOR, 'financeiro.dashboard.view'], $t98);
    $this->vizinha = $this->usuarioComPermissoes([JUR::PERMISSAO, EquipeDoEscritorio::GESTOR, 'financeiro.dashboard.view'], $t99);
    J::advogado($this->vizinha, '40009');

    $conta = (int) DB::table('accounts')->insertGetId(['business_id' => 98, 'name' => 'Banco Exemplo', 'account_number' => '1', 'created_by' => $this->socia->id, 'created_at' => now(), 'updated_at' => now()]);
    $this->conta = (int) DB::table('fin_contas_bancarias')->insertGetId(['business_id' => 98, 'account_id' => $conta, 'banco_codigo' => '001', 'agencia' => '1', 'carteira' => '1', 'beneficiario_documento' => '1', 'beneficiario_razao_social' => 'Escritório Exemplo', 'ativo_para_boleto' => 0, 'created_at' => now(), 'updated_at' => now()]);

    /** Página da tela, como o navegador recebe. */
    $this->props = function (string $url): array {
        $v = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
        $r = $this->get($url, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $v])->assertOk()->json('props');
        $this->flushHeaders();

        return $r;
    };
    $this->bloco = fn (string $url, string $id): array => collect(($this->props)($url)['tela']['blocos'])->firstWhere('id', $id) ?? [];
    /** Valor de um número grande da tela de gestão, pelo rótulo. */
    $this->numero = fn (string $url, string $rotulo) => collect(($this->props)($url)['tela']['blocos'])->where('tipo', 'numeros')->flatMap(fn ($b) => $b['itens'])->firstWhere('rotulo', $rotulo)['valor'];
    $this->envia = fn (string $url, array $d = []) => $this->from(JURJOR_G)->post($url, $d)->assertRedirect();
    $this->ok = function (string $url, array $d = []): string {
        ($this->envia)($url, $d)->assertSessionHasNoErrors();

        return (string) session('status.msg');
    };
    $this->texto = fn (): string => (string) (collect((array) session('juridico_textos'))->last()['texto'] ?? '');
    $this->link = fn (): string => preg_match('#https?://\S+#', ($this->texto)(), $m) === 1 ? (string) parse_url($m[0], PHP_URL_PATH) : '';
    $this->agenda = fn (): array => $this->withHeader('X-Requested-With', 'XMLHttpRequest')->get('/calendar?start=2027-02-01&end=2027-02-28&events[]='.AgendaDoEscritorio::TIPO)->assertOk()->json();
    $this->centavos = fn ($v): int => (int) round(((float) $v) * 100);
});

it('UC-JURJOR-01 · do primeiro contato ao dinheiro recebido: conflito, processo, prazo com recesso, peça, honorário e a primeira parcela de 1.666,67 recebida uma vez', function () {
    J::como($this, $this->socia);

    // Preparo: OAB, funções, dias sem expediente e um caso antigo, tudo pelas rotas das telas.
    $this->from('/juridico')->post('/juridico/perfil', ['oab_numero' => '99999', 'oab_uf' => 'sc'])->assertSessionHasNoErrors();
    foreach (['honorarios', 'pre_cadastro', 'portal_cliente', 'comprovante'] as $f) {
        ($this->ok)(JURJOR_G.'/funcoes/'.$f, ['ligada' => 1]);
        expect(app(FuncoesDaEmpresa::class)->ligada(98, 'juridico', $f))->toBeTrue();
    }
    ($this->ok)(JURJOR_G.'/cadastros/feriados', ['dia' => '2027-02-08', 'ate' => '2027-02-09', 'nome' => 'Carnaval, sem expediente', 'tribunal' => 'TJSC']);
    $antiga = (int) DB::table('contacts')->insertGetId(['business_id' => 98, 'type' => 'customer', 'name' => 'Padaria Modelo', 'mobile' => '48900000001', 'contact_status' => 'active', 'created_by' => $this->socia->id, 'created_at' => now(), 'updated_at' => now()]);
    ($this->ok)(JURJOR_G.'/casos', ['contact_id' => $antiga, 'titulo' => 'Contrato de aluguel', 'area' => 'civel']);

    // 1 · Primeiro contato: o escritório gera o link, a Helena conta o caso e manda o contrato pelo celular.
    ($this->ok)(JURJOR_G.'/pre-cadastros/link');
    $porta = ($this->link)();
    $this->get($porta)->assertOk()->assertSee('Conte o seu caso');
    $relato = ['nome' => 'Helena Exemplo', 'celular' => '(48) 90000-1111', 'relato' => 'Paguei a reforma e a construtora parou a obra.'];
    $this->post($porta, $relato + ['arquivos' => [UploadedFile::fake()->create('contrato.pdf', 20, 'application/pdf')]])->assertOk()->assertSee('Recebemos');
    $this->post($porta, $relato)->assertNotFound(); // clique duplo não manda duas vezes
    $novo = ($this->bloco)(JURJOR_G.'/pre-cadastros', 'novos')['linhas'];
    expect($novo)->toHaveCount(1)->and($novo[0]['nome'])->toBe('Helena Exemplo')->and($novo[0]['arquivos'])->toBe(1);

    // 2 · Conflito: a parte contrária que já é cliente aparece; a construtora está livre.
    expect(($this->ok)(JURJOR_G.'/conflito', ['cliente' => 'Helena Exemplo', 'contraria' => 'Padaria Modelo']))->toBe('Possível conflito: Padaria Modelo é cliente do escritório.')
        ->and(($this->ok)(JURJOR_G.'/conflito', ['cliente' => 'Helena Exemplo', 'contraria' => 'Construtora Modelo']))->toBe('Nada encontrado com estes nomes e documentos.');

    // 3 · Aceita o pré-cadastro (vira cliente) e abre o caso com o número do processo.
    ($this->ok)(JURJOR_G."/pre-cadastros/{$novo[0]['id']}/aceitar");
    ($this->envia)(JURJOR_G."/pre-cadastros/{$novo[0]['id']}/aceitar")->assertSessionHasErrors();
    $achado = $this->getJson(JURJOR_G.'/clientes.json?q=Helena')->assertOk()->json();
    $this->flushHeaders();
    $helena = (int) DB::table('contacts')->where('business_id', 98)->where('name', 'Helena Exemplo')->sole()->id;
    expect(json_encode($achado))->toContain('Helena Exemplo')->toContain((string) $helena);
    $dados = ['contact_id' => $helena, 'titulo' => 'Reforma parada', 'area' => 'civel', 'numero' => JURJOR_CNJ, 'vara' => 'Vara Fictícia', 'contraria' => 'Construtora Modelo', 'valor_causa' => 40000];
    ($this->envia)(JURJOR_G.'/casos', ['contraria' => 'Padaria Modelo'] + $dados)->assertSessionHasErrors('geral'); // com conflito não abre sem conferir
    ($this->envia)(JURJOR_G.'/casos', ['numero' => '9999901-78.2026.8.24.9999'] + $dados)->assertSessionHasErrors('geral'); // dígito errado
    ($this->ok)(JURJOR_G.'/casos', $dados);
    ($this->envia)(JURJOR_G.'/casos', $dados)->assertSessionHasErrors('geral'); // o mesmo processo não entra de novo
    $caso = (int) DB::table('jr_casos')->where('business_id', 98)->where('contact_id', $helena)->sole()->id;
    $c = "/juridico/escritorio/casos/{$caso}/gestao";
    $proc = ($this->bloco)($c, 'processos')['linhas'];
    expect($proc)->toHaveCount(1)->and($proc[0]['numero'])->toBe(JURJOR_CNJ)->and($proc[0]['tribunal'])->toBe('TJSC');

    // 4 · Procuração a partir do modelo, com o nome de quem entrou pelo link.
    $modelo = collect(($this->props)("/juridico/escritorio/casos/{$caso}")['modelos'])->firstWhere('valor', 'procuracao');
    expect($modelo['rotulo'])->toBe('Procuração');
    $this->from("/juridico/escritorio/casos/{$caso}")->post("/juridico/casos/{$caso}/documentos", ['modelo' => 'procuracao', 'campos' => ['outorgante_nome' => 'Helena Exemplo', 'outorgante_qualificacao' => 'brasileira, professora, residente na Rua Fictícia, 10', 'cidade' => 'Tubarão']])->assertSessionHasNoErrors();
    $doc = (int) DB::table('jr_documentos')->where('caso_id', $caso)->sole()->id;
    $procuracao = $this->get("/juridico/casos/{$caso}/documentos/{$doc}/texto")->assertOk();
    $procuracao = $procuracao->baseResponse instanceof \Symfony\Component\HttpFoundation\StreamedResponse ? $procuracao->streamedContent() : (string) $procuracao->getContent();
    expect($procuracao)->toContain('OUTORGANTE: Helena Exemplo')->toContain('OAB/SC 99999')->toContain('11 de janeiro de 2027');

    // 5 · Publicação de 18/12: andamento com a versão do cliente e o prazo de 15 dias úteis.
    ($this->ok)($c.'/andamento', ['quando' => '2026-12-18T10:00', 'texto' => 'Intimação para manifestação sobre a contestação', 'para_cliente' => 'A construtora respondeu. Vamos rebater ponto por ponto.']);
    ($this->ok)($c.'/andamento', ['quando' => '2027-01-11T09:00', 'texto' => 'Anotação interna: pedir as notas do pedreiro']);
    // 18/12 não conta; o recesso vai até 20/01; o primeiro dia é 21/01. Com 08 e 09/02 sem expediente, vence em 12/02.
    expect(app(CalculadoraDePrazo::class)->vencimento(CarbonImmutable::parse('2026-12-18'), 15, 'uteis')->toDateString())->toBe('2027-02-10')
        ->and(($this->ok)($c.'/prazo', ['tipo' => 'processual', 'descricao' => 'Manifestação sobre a contestação', 'inicio' => '2026-12-18', 'dias' => 15]))->toBe('Prazo criado: vence em 12/02/2027.');
    $prazo = ($this->bloco)('/juridico/escritorio/prazos', 'prazos')['linhas'];
    expect($prazo)->toHaveCount(1)->and($prazo[0]['vence'])->toBe('2027-02-12')->and($prazo[0]['caso']['texto'])->toBe('Helena Exemplo · Reforma parada')->and($prazo[0]['aviso']['texto'])->toBe('Faltam 32 dias');
    // No calendário da empresa, sem o nome da cliente.
    $ev = ($this->agenda)();
    $this->flushHeaders();
    expect($ev)->toHaveCount(1)->and($ev[0]['title'])->toBe('Prazo')->and($ev[0]['start'])->toBe('2027-02-12')->and($ev[0]['url'])->toBe($c.'?parte=prazos')->and(json_encode($ev))->not->toContain('Helena');

    // 6 · A peça, protocolada, e o prazo cumprido com o mesmo protocolo.
    ($this->ok)($c.'/peca', ['titulo' => 'Manifestação sobre a contestação', 'texto' => 'Primeira versão da manifestação de Helena Exemplo.']);
    $peca = (int) ($this->bloco)($c.'?parte=pecas', 'pecas')['linhas'][0]['id'];
    ($this->ok)($c."/peca-versao/{$peca}", ['texto' => 'Versão revista da manifestação de Helena Exemplo.']);
    ($this->ok)($c."/peca-protocolar/{$peca}", ['protocolo' => 'DEMO-0001']);
    ($this->envia)($c."/peca-protocolar/{$peca}", ['protocolo' => 'DEMO-0002'])->assertSessionHasErrors('geral');
    expect(($this->bloco)($c.'?parte=pecas', 'pecas')['linhas'][0])->toMatchArray(['versoes' => 2, 'obs' => 'Protocolo DEMO-0001, versão 2']);
    ($this->envia)(JURJOR_G."/prazos/{$prazo[0]['id']}/cumprir")->assertSessionHasErrors('geral'); // sem comprovante não fecha
    ($this->ok)(JURJOR_G."/prazos/{$prazo[0]['id']}/cumprir", ['protocolo' => 'DEMO-0001']);
    ($this->ok)(JURJOR_G."/prazos/{$prazo[0]['id']}/cumprir", ['protocolo' => 'OUTRO']); // clique duplo não troca nada
    $p = Prazo::query()->findOrFail($prazo[0]['id']);
    expect($p->protocolo)->toBe('DEMO-0001')->and((int) $p->cumprido_por)->toBe((int) $this->socia->id)->and($p->cumprido_em->format('d/m/Y'))->toBe('11/01/2027')
        ->and(($this->bloco)('/juridico/escritorio/prazos', 'prazos')['linhas'])->toBeEmpty()->and(($this->agenda)())->toBeEmpty();
    $this->flushHeaders();
    ($this->ok)($c.'/mover', ['etapa' => 'andamento']);

    // 7 · Honorário de 5.000,00 em 3 vezes: o centavo não some e o clique duplo não cria outro contrato.
    $k = ['tipo' => 'fixo', 'valor' => 5000, 'parcelas' => 3, 'inicio' => '2027-01-11'];
    ($this->ok)($c.'/contrato', $k);
    ($this->envia)($c.'/contrato', $k)->assertSessionHasErrors('geral');
    $titulos = fn () => DB::table('fin_titulos')->where('business_id', 98)->where('origem_chave', 'like', HonorariosDoCaso::ORIGEM.':%')->whereNull('deleted_at')->orderBy('vencimento')->get();
    $t = $titulos();
    expect($t->map(fn ($x) => ($this->centavos)($x->valor_total))->all())->toBe([166667, 166667, 166666])->and($t->sum(fn ($x) => ($this->centavos)($x->valor_total)))->toBe(500000)
        ->and($t->map(fn ($x) => substr((string) $x->vencimento, 0, 10))->all())->toBe(['2027-01-11', '2027-02-11', '2027-03-11'])->and($t->pluck('cliente_id')->map(fn ($v) => (int) $v)->unique()->values()->all())->toBe([$helena])->and($t->pluck('tipo')->unique()->values()->all())->toBe(['receber']);

    // 8 · Recebe a primeira parcela no Financeiro. O segundo clique, com a mesma chave ou com outra, não recebe de novo.
    // A linha é achada pelo nome da cliente.
    $lista = collect(($this->props)('/financeiro/unificado?lente=receber&busca=Helena')['lancamentos']);
    expect($lista->pluck('id')->map(fn ($i) => (int) $i)->all())->toBe([(int) $t[0]->id])->and($lista[0]['descricao'])->toBe('Honorário, parcela 1 de 3')->and(($this->centavos)($lista[0]['valor_aberto']))->toBe(166667);
    $baixa = ['valor_baixa' => 1666.67, 'conta_bancaria_id' => $this->conta, 'meio_pagamento' => 'pix', 'plano_conta_id' => null, 'data_baixa' => '2027-01-11', 'idempotency_key' => (string) Str::uuid()];
    $url = "/financeiro/unificado/{$t[0]->id}/baixar";
    ($this->envia)($url, $baixa)->assertSessionHasNoErrors()->assertSessionHas('success', 'Recebimento confirmado');
    ($this->envia)($url, $baixa)->assertSessionHas('success', 'Recebimento já registrado.');
    ($this->envia)($url, ['idempotency_key' => (string) Str::uuid()] + $baixa)->assertSessionHas('error');
    $b = DB::table('fin_titulo_baixas')->where('business_id', 98)->whereIn('titulo_id', $t->pluck('id'))->get();
    expect($b)->toHaveCount(1)->and(($this->centavos)($b[0]->valor_baixa))->toBe(166667)->and($b[0]->meio_pagamento)->toBe('pix')->and($titulos()->pluck('status')->all())->toBe(['quitado', 'aberto', 'aberto']);

    // 9 · O mesmo valor no caso, no escritório e no Financeiro.
    $doCaso = $c.'?parte=dinheiro';
    $linha = collect(($this->bloco)(JURJOR_G.'/dinheiro', 'casos')['linhas'])->sole();
    $doMes = ($this->props)('/financeiro/unificado?lente=receber')['kpis'];
    $tudo = ($this->props)('/financeiro/unificado?lente=receber&data_inicio=2027-01-01&data_fim=2027-03-31')['kpis'];
    foreach ([($this->numero)($doCaso, 'Honorário recebido'), $linha['recebido'], $linha['resultado'], $doMes['recebido']['valor'], $tudo['recebido']['valor']] as $v) {
        expect(($this->centavos)($v))->toBe(166667);
    }
    foreach ([($this->numero)($doCaso, 'A receber'), $linha['a_receber'], $tudo['a_receber']['valor']] as $v) {
        expect(($this->centavos)($v))->toBe(333333);
    }
    expect(($this->centavos)($doMes['a_receber']['valor']))->toBe(0) // o Financeiro abre no mês: as outras duas vencem depois
        ->and(array_column(($this->bloco)($doCaso, 'cobrancas')['linhas'], 'situacao'))->toBe(['Paga', 'Em aberto', 'Em aberto']);

    // 10 · O que a cliente recebe: o relatório e o link, em palavras simples, sem a anotação interna.
    ($this->ok)(JURJOR_G.'/relatorio', ['contact_id' => $helena, 'de' => '2026-12-01', 'ate' => '2027-01-11']);
    expect(($this->texto)())->toContain('Helena Exemplo')->toContain('1 em andamento, 0 encerrados')->toContain('Reforma parada · '.JURJOR_CNJ.' · Em andamento')->toContain('18/12/2026: A construtora respondeu.')->not->toContain('Anotação interna')->not->toContain('Intimação');
    ($this->ok)($c.'/portal', ['acao' => 'gerar']);
    $portal = ($this->link)();

    // O escritório vizinho não abre o caso nem recebe a parcela.
    J::como($this, $this->vizinha);
    $this->get($c)->assertNotFound();
    $this->post("/financeiro/unificado/{$t[1]->id}/baixar", $baixa)->assertNotFound();
    expect($titulos()->pluck('status')->all())->toBe(['quitado', 'aberto', 'aberto']);

    // A cliente abre sem senha.
    $this->flushSession();
    $this->get($portal)->assertOk()->assertSee('Olá, Helena')->assertSee('O pedido foi entregue e está sendo analisado.')->assertSee('A construtora respondeu')->assertDontSee('Anotação interna')->assertDontSee('Intimação')->assertDontSee('1.666,67');
});

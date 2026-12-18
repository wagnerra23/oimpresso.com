<?php

declare(strict_types=1);

// @covers-uc UC-JUNICA-81 — "como estão as mensalidades?" é respondido na conversa com os números da ficha
// `mensalidades` do RecurringBilling, só da empresa da conversa e só com pacote + permissão.

use App\Contracts\Jana\Ficha;
use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Jana\Ai\Agents\ChatCopilotoAgent;
use Modules\Jana\Ai\Tools\Mensalidades\MensalidadesNaConversaTool;
use Modules\Jana\Entities\Conversa;
use Modules\Jana\Services\Ai\RegistrosCitados;
use Modules\Jana\Services\Modulos\FichasAoLado;

uses(Tests\TestCase::class);

/**
 * Empresas fictícias 98 e 99 (ADR 0358). Hoje = 14/12/2026. Mês pedido = dezembro.
 * Empresa 98, conta à mão:
 *  - assinaturas ativas: 1 (Alfa, com nota) e 2 (Beta, sem nota); a 3 está cancelada → 2 ativas, 1 sem nota (Beta).
 *  - faturas de dezembro: RB-1 paga 100 e RB-2 paga 100 (com nota despachada) → pagas 2 · R$ 200,00;
 *    RB-3 aberta, vence 20/12, 50 → em aberto 1 · R$ 50,00; RB-4 aberta vencida em 10/12, 70, e RB-5 overdue 30
 *    → vencidas 2 · R$ 100,00; RB-6 cancelada fica fora.
 *  - pagas sem NFS-e (últimos 60 dias): RB-1 e RB-7 (novembro), as duas da Alfa. RB-2 tem a marca.
 * Empresa 99: uma assinatura ativa (Gama, sem nota) e a RB-8 paga de R$ 999,00 sem nota.
 */
const MNC_TABELAS = [
    'contacts' => ['business_id', 'name', 'supplier_business_name', 'type'],
    'rb_plans' => ['business_id', 'fiscal_type'],
    'rb_subscriptions' => ['business_id', 'contact_id', 'plan_id', 'status', 'metadata', 'deleted_at'],
    'rb_invoices' => ['business_id', 'subscription_id', 'contact_id', 'numero_documento', 'valor', 'status', 'vencimento', 'pago_em', 'metadata', 'deleted_at'],
];

function mncCriarTabelas(): void
{
    foreach (MNC_TABELAS as $tabela => $colunas) {
        Schema::dropIfExists($tabela);
        Schema::create($tabela, function ($t) use ($colunas) {
            $t->increments('id');
            foreach ($colunas as $c) {
                match (true) {
                    str_ends_with($c, '_id') => $t->unsignedInteger($c)->nullable(),
                    $c === 'valor' => $t->decimal($c, 15, 2)->nullable(),
                    default => $t->text($c)->nullable(),
                };
            }
        });
    }
    $nota = json_encode(['nota' => ['tipo' => 'nfse', 'servico' => '17.14', 'descricao' => 'Mensalidade']]);
    DB::table('contacts')->insert([
        ['id' => 1, 'business_id' => 98, 'name' => 'Cliente Alfa', 'type' => 'customer'],
        ['id' => 2, 'business_id' => 98, 'name' => 'Cliente Beta', 'type' => 'customer'],
        ['id' => 3, 'business_id' => 99, 'name' => 'Cliente Gama', 'type' => 'customer'],
    ]);
    DB::table('rb_subscriptions')->insert([
        ['id' => 1, 'business_id' => 98, 'contact_id' => 1, 'status' => 'active', 'metadata' => $nota],
        ['id' => 2, 'business_id' => 98, 'contact_id' => 2, 'status' => 'active', 'metadata' => null],
        ['id' => 3, 'business_id' => 98, 'contact_id' => 2, 'status' => 'canceled', 'metadata' => null],
        ['id' => 4, 'business_id' => 99, 'contact_id' => 3, 'status' => 'active', 'metadata' => null],
    ]);
    $marca = json_encode(['nfse_despachada_em' => '2026-12-05T11:00:00-03:00']);
    foreach ([
        [1, 98, 1, 1, 'RB-1', 100, 'paid', '2026-12-10', '2026-12-10 10:00:00', null],
        [2, 98, 1, 1, 'RB-2', 100, 'paid', '2026-12-05', '2026-12-05 10:00:00', $marca],
        [3, 98, 2, 2, 'RB-3', 50, 'open', '2026-12-20', null, null],
        [4, 98, 2, 2, 'RB-4', 70, 'open', '2026-12-10', null, null],
        [5, 98, 2, 2, 'RB-5', 30, 'overdue', '2026-12-01', null, null],
        [6, 98, 2, 2, 'RB-6', 40, 'canceled', '2026-12-15', null, null],
        [7, 98, 1, 1, 'RB-7', 100, 'paid', '2026-11-10', '2026-11-10 09:00:00', null],
        [8, 99, 4, 3, 'RB-8', 999, 'paid', '2026-12-10', '2026-12-10 10:00:00', null],
    ] as [$id, $biz, $sub, $cid, $num, $valor, $status, $venc, $pago, $meta]) {
        DB::table('rb_invoices')->insert(['id' => $id, 'business_id' => $biz, 'subscription_id' => $sub, 'contact_id' => $cid,
            'numero_documento' => $num, 'valor' => $valor, 'status' => $status, 'vencimento' => $venc, 'pago_em' => $pago, 'metadata' => $meta]);
    }
}

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        $this->markTestSkipped('Cria tabelas sintéticas: só no sqlite em memória.');
    }
    $this->travelTo('2026-12-14 10:00:00');
    session()->flush();
    mncCriarTabelas();
    $this->pacote = [98 => true, 99 => true];
    $this->partialMock(ModuleUtil::class)
        ->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $permissao = null, ...$resto) => $permissao === 'recurringbilling_module' && ($this->pacote[(int) $biz] ?? false));
});

afterEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        foreach (array_keys(MNC_TABELAS) as $t) {
            Schema::dropIfExists($t);
        }
    }
});

function mncUsuario(string ...$pode): User
{
    $u = new class extends User
    {
        /** @var list<string> */
        public array $pode = [];

        public function can($abilities, $arguments = [])
        {
            return in_array($abilities, $this->pode, true);
        }
    };
    $u->forceFill(['id' => 10, 'business_id' => 98]);
    $u->pode = $pode;

    return $u;
}

it('UC-JUNICA-81 [T0]: dezembro vem com os números da conta feita à mão', function () {
    $r = (new MensalidadesNaConversaTool(98, 10))->ver(mncUsuario('recurringbilling.access'), '2026-12');

    expect($r['ok'])->toBeTrue()
        ->and($r['titulo'])->toBe('Mensalidades de dezembro de 2026')
        ->and($r['numeros'])->toBe([
            'Assinaturas ativas' => '2',
            'Faturas pagas' => '2 · '.Ficha::reais(200),
            'Faturas em aberto' => '1 · '.Ficha::reais(50),
            'Faturas vencidas' => '2 · '.Ficha::reais(100),
            'Pagas sem NFS-e' => '2: fatura RB-1 (Cliente Alfa), fatura RB-7 (Cliente Alfa)',
            'Assinaturas sem nota configurada' => '1: Cliente Beta',
        ])
        ->and($r['registros'])->toBe([['tipo' => 'mensalidades', 'id' => 202612]]);

    // Caminho 2: a ficha que a tela ao lado mostra dá os mesmos valores.
    $ficha = app(FichasAoLado::class)->abrir(mncUsuario('recurringbilling.access'), 98, 'mensalidades', 202612);
    expect(array_values($r['numeros']))->toBe(array_column($ficha->campos, 'valor'));
});

it('UC-JUNICA-81 [T0]: "sem nota configurada" segue a nota que vale: a da assinatura, senão a do plano da empresa', function () {
    DB::table('rb_plans')->insert([
        ['id' => 1, 'business_id' => 98, 'fiscal_type' => 'nfse'],
        ['id' => 2, 'business_id' => 99, 'fiscal_type' => 'nfse'],
    ]);
    DB::table('contacts')->insert([
        ['id' => 4, 'business_id' => 98, 'name' => 'Cliente Delta', 'type' => 'customer'],
        ['id' => 5, 'business_id' => 98, 'name' => 'Cliente Épsilon', 'type' => 'customer'],
    ]);
    DB::table('rb_subscriptions')->where('id', 2)->update(['plan_id' => 2]);
    DB::table('rb_subscriptions')->insert([
        ['id' => 5, 'business_id' => 98, 'contact_id' => 4, 'plan_id' => 1, 'status' => 'active', 'metadata' => null],
        ['id' => 6, 'business_id' => 98, 'contact_id' => 5, 'plan_id' => null, 'status' => 'active',
            'metadata' => json_encode(['nota' => ['tipo' => 'none', 'servico' => null, 'descricao' => null]])],
    ]);

    $n = (new MensalidadesNaConversaTool(98, 10))->ver(mncUsuario('recurringbilling.access'), '2026-12')['numeros'];

    // Delta herda a NFS-e do plano 1. Épsilon escolheu "sem nota" e isso é decisão, não falta.
    // Beta aponta para o plano 2, que é da 99, e segue sem nota.
    expect($n['Assinaturas ativas'])->toBe('4')
        ->and($n['Assinaturas sem nota configurada'])->toBe('1: Cliente Beta');
});

it('UC-JUNICA-81: sem mês dito é o mês atual; em novembro só a RB-7, paga', function () {
    $tool = new MensalidadesNaConversaTool(98, 10);
    $u = mncUsuario('recurringbilling.access');

    expect($tool->ver($u)['registros'])->toBe([['tipo' => 'mensalidades', 'id' => 202612]])
        ->and($tool->ver($u, 'dezembro')['titulo'])->toBe('Mensalidades de dezembro de 2026')
        ->and($tool->ver($u, '2026-11')['numeros']['Faturas pagas'])->toBe('1 · '.Ficha::reais(100))
        ->and($tool->ver($u, '2026-11')['numeros']['Faturas vencidas'])->toBe('0 · '.Ficha::reais(0));
});

it('UC-JUNICA-81 [T0]: a empresa 99 não vê nada da 98, e a 98 não vê a RB-8 da 99', function () {
    $u = mncUsuario('recurringbilling.access');
    $da99 = (new MensalidadesNaConversaTool(99, 10))->ver($u, '2026-12');
    $da98 = (new MensalidadesNaConversaTool(98, 10))->ver($u, '2026-12');
    $json98 = json_encode($da98, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    $json99 = json_encode($da99, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

    expect($da99['numeros'])->toBe([
        'Assinaturas ativas' => '1',
        'Faturas pagas' => '1 · '.Ficha::reais(999),
        'Faturas em aberto' => '0 · '.Ficha::reais(0),
        'Faturas vencidas' => '0 · '.Ficha::reais(0),
        'Pagas sem NFS-e' => '1: fatura RB-8 (Cliente Gama)',
        'Assinaturas sem nota configurada' => '1: Cliente Gama',
    ])
        ->and($json99)->not->toContain('Cliente Alfa')
        ->and($json99)->not->toContain('RB-1')
        ->and($json98)->not->toContain('Cliente Gama')
        ->and($json98)->not->toContain('RB-8');
});

it('UC-JUNICA-81 [T0]: sem a permissão ou sem o pacote da empresa, nenhum número', function () {
    $sem = ['ok' => false, 'erro' => 'Não consigo ver as mensalidades por aqui.'];
    $tool = new MensalidadesNaConversaTool(98, 10);

    expect($tool->ver(mncUsuario('financeiro.dashboard.view'), '2026-12'))->toBe($sem)
        ->and($tool->ver(mncUsuario('recurringbilling.invoices.view'), '2026-12'))->toBe($sem);

    // Controle positivo: a mesma pessoa com a permissão vê; tirando o pacote, deixa de ver.
    expect($tool->ver(mncUsuario('recurringbilling.access'), '2026-12')['ok'])->toBeTrue();
    $this->pacote[98] = false;
    expect($tool->ver(mncUsuario('recurringbilling.access'), '2026-12'))->toBe($sem);
});

it('UC-JUNICA-81: a consulta só lê — nenhuma fatura ou assinatura muda', function () {
    $antes = [DB::table('rb_invoices')->orderBy('id')->get()->toArray(), DB::table('rb_subscriptions')->orderBy('id')->get()->toArray()];
    (new MensalidadesNaConversaTool(98, 10))->ver(mncUsuario('recurringbilling.access'), '2026-12');

    expect([DB::table('rb_invoices')->orderBy('id')->get()->toArray(), DB::table('rb_subscriptions')->orderBy('id')->get()->toArray()])->toEqual($antes);
});

it('UC-JUNICA-81: as mensalidades citadas viram botão "Abrir ao lado", sem abrir sozinhas', function () {
    $json = json_encode((new MensalidadesNaConversaTool(98, 10))->ver(mncUsuario('recurringbilling.access'), '2026-12'), JSON_THROW_ON_ERROR);

    expect(RegistrosCitados::doResultado('MensalidadesNaConversaTool', $json))->toBe([['tipo' => 'mensalidades', 'id' => 202612]]);
});

it('UC-JUNICA-81: a tool e o trecho do prompt entram só com usuário na conversa; declara a permissão do módulo', function () {
    $agente = fn (?int $biz, ?int $user) => new ChatCopilotoAgent(new Conversa(['business_id' => $biz, 'user_id' => $user]));
    $dasMensalidades = fn (ChatCopilotoAgent $a) => array_values(array_filter(
        iterator_to_array($a->tools(), false),
        static fn ($t): bool => $t instanceof MensalidadesNaConversaTool,
    ));

    expect($dasMensalidades($agente(98, 10)))->toHaveCount(1)
        ->and($dasMensalidades($agente(98, null)))->toBe([])
        ->and($dasMensalidades($agente(null, 10)))->toBe([])
        ->and((string) $agente(98, 10)->instructions())->toContain('AS MENSALIDADES (responda na conversa, só leitura)')
        ->and((string) $agente(98, null)->instructions())->not->toContain('AS MENSALIDADES')
        ->and((new MensalidadesNaConversaTool(98, 10))->permission())->toBe('recurringbilling.access');
});

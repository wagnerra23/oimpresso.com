<?php

declare(strict_types=1);

use App\Contracts\Jana\Ficha;
use App\Contracts\Jana\FichaAoLado;
use App\Contracts\Jana\NotaParaLancar;
use App\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Financeiro\Services\Jana\ContaPagarDaNota;
use Modules\Jana\Ai\Agents\LeitorDeNotaAgent;
use Modules\Jana\Http\Controllers\TelaUnicaController;
use Modules\Jana\Services\Modulos\FichasAoLado;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(Tests\TestCase::class);

/**
 * Foto de nota (UC-JUNICA-65, RUNBOOK-tela-unica §4 etapa 7): a Jana lê a foto e a conta a pagar abre preenchida
 * ao lado, como RASCUNHO. A conta só existe depois do Salvar da tela do Financeiro (FinanceiroContaPagarDaNotaTest).
 *
 * IA falsa (LeitorDeNotaAgent::fake). Empresas fictícias 98 e 99 (ADR 0358). Tabela real dos rascunhos, no sqlite.
 */
const FDN_NOTA = ['fornecedor' => 'Lonas do Sul Fictícia', 'numero' => '3041', 'emissao' => '2026-12-10', 'vencimento' => '2026-12-28', 'valor_total' => 980.40, 'descricao' => '2 rolos de lona'];

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        $this->markTestSkipped('Recria jana_rascunhos: só no sqlite em memória.');
    }
    Schema::dropIfExists('jana_rascunhos');
    // As colunas da migration 2026_12_19_100000, sem a FK para business: no sqlite em memória a
    // tabela business não existe e o insert do rascunho falharia por ela.
    Schema::create('jana_rascunhos', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('user_id');
        $t->string('tipo', 40);
        $t->unsignedBigInteger('registro_id');
        $t->json('campos');
        $t->string('motivo', 280)->nullable();
        $t->string('estado', 12)->default('aberto');
        $t->timestamps();
    });
    app()->bind(NotaParaLancar::class, ContaPagarDaNota::class);
    app()->tag([ContaPagarDaNota::class], FichaAoLado::TAG);
});

afterEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        Schema::dropIfExists('jana_rascunhos');
    }
});

function fdnUsuario(int $id = 10, int $empresa = 98, string ...$pode): User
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
    $u->forceFill(['id' => $id, 'business_id' => $empresa]);
    $u->pode = $pode === [] ? ['financeiro.dashboard.view'] : $pode;

    return $u;
}

/** POST /ia/unica/nota como a tela manda, direto na ação (a sessão diz a empresa). */
function fdnMandar(User $u, int $empresa = 98): \Illuminate\Http\JsonResponse
{
    $r = Request::create('/ia/unica/nota', 'POST', [], [], ['foto' => UploadedFile::fake()->image('nota.jpg', 600, 800)]);
    $r->setLaravelSession($s = app('session')->driver('array'));
    $s->put('user.business_id', $empresa);
    $r->setUserResolver(fn () => $u);

    return app(TelaUnicaController::class)->lerNota($r, app(FichasAoLado::class));
}

it('UC-JUNICA-65 [T0] · lê a foto, guarda o rascunho da conta a pagar e o valor é o escrito na nota, sem gravar a conta', function () {
    LeitorDeNotaAgent::fake([FDN_NOTA])->preventStrayPrompts();
    $u = fdnUsuario();

    $res = fdnMandar($u);
    $j = $res->getData(true);
    $id = (int) $j['abrir']['id'];
    $tela = app(ContaPagarDaNota::class)->paraTela(98, 10, $id);
    $ficha = app(FichasAoLado::class)->abrir($u, 98, ContaPagarDaNota::TIPO, $id);
    $valor = collect($ficha->campos)->firstWhere('chave', 'valor')['valor'];

    // Dupla prova do valor: o que a nota diz (980,40) = o que vai para o campo da tela = o que a ficha e a frase mostram.
    expect($res->getStatusCode())->toBe(201)
        ->and($j['abrir'])->toMatchArray(['tipo' => ContaPagarDaNota::TIPO, 'rotulo' => 'Conta a pagar nova'])
        ->and($tela)->toMatchArray(['fornecedor' => 'Lonas do Sul Fictícia', 'valor_total' => 980.40, 'vencimento' => '2026-12-28'])
        ->and($tela['valor_total'])->toBe(round(980 + 0.40, 2))
        ->and($tela['observacoes'])->toContain('Nota nº 3041, emitida em 10/12/2026.')->toContain('2 rolos de lona')
        ->and($valor)->toBe(Ficha::reais(980.40))
        ->and($j['resposta'])->toContain($valor)->toContain('vence em 28/12/2026')->toContain('nada foi gravado')
        ->and(DB::table('jana_rascunhos')->where('id', $id)->first())->toMatchObject(['business_id' => 98, 'user_id' => 10, 'estado' => 'aberto', 'registro_id' => 0])
        // Nenhuma conta: a tabela de títulos nem existe neste teste, e nada a procurou.
        ->and(Schema::hasTable('fin_titulos'))->toBeFalse();
});

it('UC-JUNICA-65 [T0] · o rascunho é só da pessoa e da empresa dela', function () {
    LeitorDeNotaAgent::fake([FDN_NOTA]);
    $id = (int) fdnMandar(fdnUsuario())->getData(true)['abrir']['id'];
    $fichas = app(FichasAoLado::class);

    expect(app(ContaPagarDaNota::class)->paraTela(98, 11, $id))->toBeNull()
        ->and(app(ContaPagarDaNota::class)->paraTela(99, 10, $id))->toBeNull()
        ->and($fichas->abrir(fdnUsuario(11), 98, ContaPagarDaNota::TIPO, $id))->toBeNull()
        ->and($fichas->abrir(fdnUsuario(10, 99), 99, ContaPagarDaNota::TIPO, $id))->toBeNull()
        // Quem não lança conta a pagar não vê a ficha nem manda a foto.
        ->and($fichas->abrir(fdnUsuario(10, 98, 'financeiro.contas_receber.view'), 98, ContaPagarDaNota::TIPO, $id))->toBeNull()
        ->and(fn () => fdnMandar(fdnUsuario(10, 98, 'financeiro.contas_receber.view')))->toThrow(HttpException::class);
});

it('UC-JUNICA-65 · sem fornecedor ou valor lido, valor fora do que a tela aceita ou IA fora: pede outra foto e não guarda nada', function () {
    LeitorDeNotaAgent::fake([
        ['valor_total' => null] + FDN_NOTA,
        ['fornecedor' => null] + FDN_NOTA,
        ['valor_total' => 99999999999.0] + FDN_NOTA,
    ]);
    $u = fdnUsuario();

    foreach ([1, 2, 3] as $_) {
        $res = fdnMandar($u);
        expect($res->getStatusCode())->toBe(422)->and($res->getData(true)['erro'])->toContain('Tire outra foto');
    }
    LeitorDeNotaAgent::fake(fn () => throw new RuntimeException('provedor fora'));
    expect(fdnMandar($u)->getStatusCode())->toBe(503)
        ->and(DB::table('jana_rascunhos')->count())->toBe(0);
});

it('UC-JUNICA-65 · aceita só imagem de até 5 MB', function () {
    $r = Request::create('/ia/unica/nota', 'POST', [], [], ['foto' => UploadedFile::fake()->create('nota.pdf', 100, 'application/pdf')]);
    $r->setLaravelSession($s = app('session')->driver('array'));
    $s->put('user.business_id', 98);
    $r->setUserResolver(fn () => fdnUsuario());

    expect(fn () => app(TelaUnicaController::class)->lerNota($r, app(FichasAoLado::class)))->toThrow(ValidationException::class);
});

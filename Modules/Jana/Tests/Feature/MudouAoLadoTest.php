<?php

declare(strict_types=1);

use App\Contracts\Jana\Ficha;
use App\Contracts\Jana\FichaAoLado;
use App\Services\FeatureFlagService;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Jana\Ai\Agents\ChatCopilotoAgent;
use Modules\Jana\Entities\Conversa;
use Modules\Jana\Entities\Mensagem;
use Modules\Jana\Http\Controllers\TelaUnicaController;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\WithSeededTenant;

/**
 * UC-JUNICA-33: a pessoa salva na tela ao lado e a conversa sabe o que mudou.
 *
 * A ficha "de agora" vem do módulo dono, pela etiqueta, com a permissão da pessoa: aqui um módulo de teste
 * registrado na etiqueta (o mesmo caminho da rota). Empresa 98 contra 99 (ADR 0358).
 * ⚠️ SKIP em SQLite: leia assertions, não "0 failed" (LC-13).
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

final class FichaDeTesteAoLado implements FichaAoLado
{
    /** @var array<int, array<int, array{0: string, 1: string, 2: string}>> empresa => campos */
    public static array $campos = [];

    public function tipo(): string
    {
        return 'teste_ao_lado';
    }

    public function ficha(Authorizable $usuario, int $businessId, int $id): ?Ficha
    {
        if ($id !== 7 || ! $usuario->can('teste.ao_lado.ver') || ! isset(self::$campos[$businessId])) {
            return null;
        }

        return new Ficha('Teste › Registro', 'Registro 7', Ficha::campos(self::$campos[$businessId]), '/teste/7', 'Abrir');
    }
}

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Requer MySQL com o schema da Jana.');
    }
    try {
        $this->biz = $this->seededTenant();
        $this->outra = $this->seededSupportClientTenant();
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente: '.$e->getMessage());
    }
    $this->chaves = true;
    app()->instance(FeatureFlagService::class, new class($this) extends FeatureFlagService
    {
        public function __construct(private $teste) {}

        public function isOn(string $flag, array $attrs = []): bool
        {
            return $this->teste->chaves;
        }
    });
    app()->tag([FichaDeTesteAoLado::class], FichaAoLado::TAG);
    FichaDeTesteAoLado::$campos = [
        $this->biz->id => [['etapa', 'Etapa', 'Acabamento'], ['prazo', 'Prazo', '20/12/2026'], ['cliente', 'Cliente', 'Cliente Fictício']],
        $this->outra->id => [['etapa', 'Etapa', 'Entregue']],
    ];

    $this->pessoa = $this->usuarioComPermissoes(['teste.ao_lado.ver'], $this->biz);
    $this->conversa = Conversa::create([
        'business_id' => $this->biz->id, 'user_id' => $this->pessoa->id, 'titulo' => 'Teste', 'status' => 'ativa', 'iniciada_em' => now(),
    ]);
    $this->antes = [['chave' => 'etapa', 'valor' => 'Produção'], ['chave' => 'prazo', 'valor' => '18/12/2026'], ['chave' => 'cliente', 'valor' => 'Cliente Fictício']];
});

afterEach(function () {
    app()->forgetInstance(FeatureFlagService::class);
    FichaDeTesteAoLado::$campos = [];
});

/** @return array{0: int, 1: array<string, mixed>|null} status e corpo */
function malPost($t, \App\User $quem, int $conversa, array $dados): array
{
    $t->actingAs($quem);
    session(['user.business_id' => (int) $quem->business_id, 'business.id' => (int) $quem->business_id, 'user.id' => $quem->id]);
    $request = Request::create("/ia/unica/conversas/{$conversa}/mudou-ao-lado", 'POST', $dados);
    $request->setUserResolver(fn () => $quem);
    $request->setLaravelSession(app('session.store'));
    app()->instance('request', $request);
    try {
        $r = app()->call([app(TelaUnicaController::class), 'mudouAoLado'], ['request' => $request, 'id' => $conversa]);

        return [$r->getStatusCode(), $r->getData(true)];
    } catch (HttpException $e) {
        return [$e->getStatusCode(), null];
    } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
        return [404, null];
    }
}

function malNotas(Conversa $c): array
{
    return Mensagem::query()->where('conversa_id', $c->id)->where('role', 'system')->pluck('content')->all();
}

it('UC-JUNICA-33 [T0] · salvou na tela: a conversa guarda a linha só do que mudou, com o dado de agora', function () {
    [$status, $corpo] = malPost($this, $this->pessoa, $this->conversa->id, ['tipo' => 'teste_ao_lado', 'registro' => 7, 'antes' => $this->antes]);

    $linha = 'Salvo na tela ao lado, Registro 7: Etapa: Produção → Acabamento; Prazo: 18/12/2026 → 20/12/2026.';
    expect($status)->toBe(201)
        ->and($corpo['linha'])->toBe($linha)
        ->and(array_column($corpo['ficha']['campos'], 'valor', 'chave'))->toBe(['etapa' => 'Acabamento', 'prazo' => '20/12/2026', 'cliente' => 'Cliente Fictício'])
        ->and(malNotas($this->conversa))->toBe([$linha]);

    // Nada mudou (recarregou sem salvar): não guarda nada.
    $agora = [['chave' => 'etapa', 'valor' => 'Acabamento'], ['chave' => 'prazo', 'valor' => '20/12/2026'], ['chave' => 'cliente', 'valor' => 'Cliente Fictício']];
    [$status] = malPost($this, $this->pessoa, $this->conversa->id, ['tipo' => 'teste_ao_lado', 'registro' => 7, 'antes' => $agora]);
    expect($status)->toBe(200)->and(malNotas($this->conversa))->toHaveCount(1);
});

it('UC-JUNICA-33 · a Jana lê o que foi salvo depois da última resposta dela, e só isso', function () {
    Mensagem::create(['conversa_id' => $this->conversa->id, 'role' => 'assistant', 'content' => 'A OS está em produção.']);
    malPost($this, $this->pessoa, $this->conversa->id, ['tipo' => 'teste_ao_lado', 'registro' => 7, 'antes' => $this->antes]);

    $instrucoes = (string) (new ChatCopilotoAgent($this->conversa->fresh()))->instructions();
    expect($instrucoes)->toContain('SALVO PELA PESSOA NA TELA AO LADO')
        ->and($instrucoes)->toContain('Etapa: Produção → Acabamento');

    // Depois que a Jana respondeu, a nota já entrou na conversa: não volta ao prompt.
    Mensagem::create(['conversa_id' => $this->conversa->id, 'role' => 'assistant', 'content' => 'Anotado.']);
    expect((string) (new ChatCopilotoAgent($this->conversa->fresh()))->instructions())->not->toContain('SALVO PELA PESSOA NA TELA AO LADO');
});

it('UC-JUNICA-33 [T0] · conversa de outra pessoa, registro que a pessoa não vê ou chave desligada: 404 e nada guardado', function () {
    $colega = $this->usuarioComPermissoes(['teste.ao_lado.ver'], $this->biz);
    $semVer = $this->usuarioComPermissoes([], $this->biz);
    $deLa = $this->usuarioComPermissoes(['teste.ao_lado.ver'], $this->outra);
    $dados = ['tipo' => 'teste_ao_lado', 'registro' => 7, 'antes' => $this->antes];

    expect(malPost($this, $colega, $this->conversa->id, $dados)[0])->toBe(404)
        ->and(malPost($this, $deLa, $this->conversa->id, $dados)[0])->toBe(404);

    $minha = Conversa::create(['business_id' => $this->biz->id, 'user_id' => $semVer->id, 'titulo' => 'x', 'status' => 'ativa', 'iniciada_em' => now()]);
    expect(malPost($this, $semVer, $minha->id, $dados)[0])->toBe(404)
        ->and(malPost($this, $this->pessoa, $this->conversa->id, ['registro' => 8] + $dados)[0])->toBe(404);

    $this->chaves = false;
    expect(malPost($this, $this->pessoa, $this->conversa->id, $dados)[0])->toBe(404);

    expect(Mensagem::query()->whereIn('conversa_id', [$this->conversa->id, $minha->id])->where('role', 'system')->count())->toBe(0);
});

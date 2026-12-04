<?php

declare(strict_types=1);
// @covers-us US-NP-014

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\Fisio\Services\PortalTokenService;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\NucleoPaciente\Contracts\CartaoDoPortal;
use Modules\NucleoPaciente\Entities\Paciente;
use Modules\NucleoPaciente\Services\Portal\AcessoDoPortal;
use Modules\NucleoPaciente\Services\Portal\ExtensoesDoPortal;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * US-NP-014 · ADR 0485 D4 (etapa 1): o link + PIN do app do paciente é do NucleoPaciente.
 *
 * Contrato: um paciente sem ficha de fisioterapia recebe link e o link resolve para ele; o PIN trava
 * igual a antes; o link emitido pela tela do Fisio e o do núcleo são o mesmo (um link vivo por paciente);
 * empresa sem o pacote não abre o app; cartão de outro módulo entra pelo contrato do núcleo; e o token
 * da empresa 99 nunca resolve um paciente da 98 (Tier 0 · ADR 0093). Tenants 98 × 99 (ADR 0358).
 * ⚠️ SKIP em SQLite (LC-13: leia as assertions).
 */
beforeEach(function () {
    if ($motivo = F::motivoDeSkip(['np_pacientes', 'fisio_portal_tokens'])) {
        $this->markTestSkipped($motivo);
    }
    F::configurar();
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->u98 = $this->usuarioComPermissoes([], $this->seededTenant());
    F::pacote([$this->b98, $this->b99]);
    $this->acesso = app(AcessoDoPortal::class);
});

it('UC-NPP-01: paciente sem ficha de fisioterapia recebe link, e o link resolve para ele', function () {
    $paciente = Paciente::garantir($this->b98, F::contato($this->b98, (int) $this->u98->id, 'Paciente do App'));
    $emitido = $this->acesso->emitir($paciente);

    $resolvido = $this->acesso->paciente($emitido['token']);
    expect($resolvido)->not->toBeNull()
        ->and((int) $resolvido->id)->toBe((int) $paciente->id)
        ->and(app(PortalTokenService::class)->validar($emitido['token']))->toBeNull(); // sem ficha, as telas do Fisio não abrem
});

it('UC-NPP-02: o PIN trava depois das tentativas e o certo destrava a contagem', function () {
    $paciente = Paciente::garantir($this->b98, F::contato($this->b98, (int) $this->u98->id));
    $emitido = $this->acesso->emitir($paciente);
    $linha = $this->acesso->resolver($emitido['token']);
    $errado = $emitido['pin'] === '0000' ? '1111' : '0000';

    expect($this->acesso->conferirPin($linha, $errado)['resultado'])->toBe(AcessoDoPortal::PIN_INVALIDO)
        ->and($this->acesso->conferirPin($linha, $emitido['pin'])['resultado'])->toBe(AcessoDoPortal::PIN_OK)
        ->and($this->acesso->tentativasRestantes($linha->fresh()))->toBe(5);
    foreach (range(1, 5) as $_) {
        $ultimo = $this->acesso->conferirPin($linha, $errado);
    }
    expect($ultimo['resultado'])->toBe(AcessoDoPortal::PIN_BLOQUEADO)
        ->and($this->acesso->conferirPin($linha, $emitido['pin'])['resultado'])->toBe(AcessoDoPortal::PIN_BLOQUEADO);
});

it('UC-NPP-03: o link da tela do Fisio e o do núcleo são o mesmo — emitir pelo Fisio revoga o do núcleo', function () {
    $ficha = F::paciente($this->b98, (int) $this->u98->id);
    $paciente = Paciente::withoutGlobalScopes()->findOrFail($ficha->id);
    $doNucleo = $this->acesso->emitir($paciente);

    $doFisio = app(PortalTokenService::class)->emitir($ficha);

    expect($this->acesso->paciente($doNucleo['token']))->toBeNull()
        ->and((int) $this->acesso->paciente($doFisio['token'])->id)->toBe((int) $ficha->id)
        ->and((int) app(PortalTokenService::class)->validar($doFisio['token'])->id)->toBe((int) $ficha->id);
});

it('UC-NPP-04: empresa sem pacote não abre o app; cartão de outro módulo entra pelo contrato do núcleo', function () {
    $paciente = Paciente::garantir($this->b98, F::contato($this->b98, (int) $this->u98->id));
    $emitido = $this->acesso->emitir($paciente);

    $cartao = new class implements CartaoDoPortal
    {
        public function cartao(Paciente $paciente, string $token): ?array
        {
            return ['chave' => 'teste', 'titulo' => 'T', 'descricao' => 'D', 'href' => '/x/'.$paciente->id, 'alerta' => false];
        }
    };
    config(['nucleopaciente.portal_extensoes' => [get_class($cartao)]]);
    app()->instance(get_class($cartao), $cartao);
    expect(app(ExtensoesDoPortal::class)->cartoes($paciente, $emitido['token']))->toHaveCount(1);

    F::pacote([$this->b99]);
    expect($this->acesso->paciente($emitido['token']))->toBeNull();
});

it('UC-NPP-05: Tier 0 — token da empresa 99 nunca resolve paciente da 98', function () {
    $p98 = Paciente::garantir($this->b98, F::contato($this->b98, (int) $this->u98->id));
    $u99 = $this->usuarioComPermissoes([], $this->seededSupportClientTenant());
    $p99 = Paciente::garantir($this->b99, F::contato($this->b99, (int) $u99->id));
    $t99 = $this->acesso->emitir($p99)['token'];

    // Mesmo token com o payload trocado para a empresa 98 e o paciente dela: a assinatura não confere.
    [, $assinatura] = explode('.', $t99);
    $forjado = rtrim(strtr(base64_encode(json_encode(['b' => $this->b98, 'p' => (int) $p98->id, 'n' => str_repeat('a', 32)])), '+/', '-_'), '=').'.'.$assinatura;

    expect((int) $this->acesso->paciente($t99)->business_id)->toBe($this->b99)
        ->and($this->acesso->paciente($forjado))->toBeNull();
});

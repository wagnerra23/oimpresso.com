<?php

declare(strict_types=1);
// @covers-us US-DFIB-012
// Casos: Modules/DiagnosticoFibro/Resources/js/Pages/DiagnosticoFibro/Confirmacao.casos.md (UC-DFC-19..22)

use App\Contracts\Prontuario\RecebeAvaliacaoAssinada;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Modules\DiagnosticoFibro\Entities\Assinatura;
use Modules\DiagnosticoFibro\Entities\Avaliacao;
use Modules\DiagnosticoFibro\Http\Middleware\DfibMedico;
use Modules\DiagnosticoFibro\Services\DfibModos;
use Modules\DiagnosticoFibro\Tests\Support\DfibCenario as C;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * US-DFIB-012 (ADR 0458 D2/D6): o resultado só sai do módulo depois que o médico assina, só para o
 * prontuário (contrato App\Contracts\Prontuario\RecebeAvaliacaoAssinada), e nunca para o paciente.
 * O prontuário é um dublê que conta as entregas: a contagem antes da assinatura é a prova de que nada
 * saiu. Tenant 98 × 99 (ADR 0358). ⚠️ SKIP em SQLite (LC-13): roda na lane MySQL.
 */
function dfibProntuarioDuble(): object
{
    $duble = new class implements RecebeAvaliacaoAssinada
    {
        /** @var list<array{biz: int, contato: int, documento: array<string, mixed>}> */
        public array $entregas = [];

        public function receber(int $businessId, int $contactId, array $documento): array
        {
            $this->entregas[] = ['biz' => $businessId, 'contato' => $contactId, 'documento' => $documento];

            return ['entregue' => true, 'referencia' => 'PRONT-'.count($this->entregas), 'motivo' => null];
        }
    };
    app()->instance(RecebeAvaliacaoAssinada::class, $duble);

    return $duble;
}

/** Código PHP sem comentários: o que importa é referência executável, não menção em docblock. */
function dfibCodigo(string $arquivo): string
{
    $codigo = '';
    foreach (token_get_all((string) file_get_contents($arquivo)) as $t) {
        $codigo .= is_array($t) ? (in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true) ? ' ' : $t[1]) : $t;
    }

    return $codigo;
}

function dfibReferenciaResultado(string $arquivo): bool
{
    $c = dfibCodigo($arquivo);

    return str_contains($c, 'dfib_') || str_contains($c, 'Modules\\DiagnosticoFibro') || str_contains($c, 'RecebeAvaliacaoAssinada');
}

beforeEach(function () {
    if ($motivo = C::motivoDeSkip()) {
        $this->markTestSkipped($motivo);
    }
    if (! \Illuminate\Support\Facades\Schema::hasTable('dfib_assinaturas')) {
        $this->markTestSkipped('Exige a migration dfib_assinaturas (US-DFIB-012).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->modos = C::liberar([$this->b98, $this->b99]);
    C::pesquisa($this->modos, $this->b98);
    $this->medico = $this->usuarioComPermissoes([DfibModos::PERMISSAO], $this->seededTenant());
    C::crm($this->b98, $this->medico->id);
    $this->actingAs($this->medico);
    session(['user.business_id' => $this->b98]);
    $this->contato = (int) DB::table('contacts')->insertGetId([
        'business_id' => $this->b98, 'type' => 'customer', 'name' => 'Paciente DFIB '.uniqid(), 'contact_status' => 'active',
        'created_by' => $this->medico->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    // SUPERADMIN: fixture grava na empresa do argumento; o escopo é provado nos asserts.
    $this->avaliacao = Avaliacao::withoutGlobalScopes()->create(['business_id' => $this->b98, 'contact_id' => $this->contato, 'itens_paciente' => C::PACIENTE]);
    $this->url = fn (string $acao) => "/diagnostico-fibro/avaliacoes/{$this->avaliacao->id}/{$acao}";
    $this->registrar = fn () => $this->post(($this->url)('registro'), ['itens' => C::itens(), 'diferenciais' => C::diferenciais(), 'decisao' => 'concorda'])->assertSessionHasNoErrors();
});

it('UC-DFC-19 · sem assinatura nada sai: conferir, registrar e tentativas inválidas não entregam ao prontuário', function () {
    $pront = dfibProntuarioDuble();

    // Sem conclusão registrada, não há o que assinar.
    $this->post(($this->url)('assinatura'), ['confirmo' => true])->assertSessionHasErrors('assinatura');
    $this->post(($this->url)('conferir'), ['itens' => C::itens()])->assertSessionHasNoErrors();
    ($this->registrar)();
    expect($pront->entregas)->toBe([]);

    // Sem a confirmação explícita, recusa.
    $this->post(($this->url)('assinatura'), [])->assertSessionHasErrors('confirmo');
    // Outro médico da mesma empresa, com CRM ativo, não assina a conclusão alheia.
    $outro = $this->usuarioComPermissoes([DfibModos::PERMISSAO], $this->seededTenant());
    C::crm($this->b98, $outro->id);
    $this->actingAs($outro);
    $this->post(($this->url)('assinatura'), ['confirmo' => true])->assertSessionHasErrors('assinatura');

    expect($pront->entregas)->toBe([])
        ->and(Assinatura::query()->where('business_id', $this->b98)->where('avaliacao_id', $this->avaliacao->id)->exists())->toBeFalse();
});

it('UC-DFC-20 · depois da assinatura o prontuário recebe a decisão, o cálculo como anexo, nome e CRM', function () {
    $pront = dfibProntuarioDuble();
    ($this->registrar)();
    $this->post(($this->url)('assinatura'), ['confirmo' => true])->assertSessionHasNoErrors();

    expect($pront->entregas)->toHaveCount(1);
    $e = $pront->entregas[0];
    $doc = $e['documento'];
    expect($e['biz'])->toBe($this->b98)
        ->and($e['contato'])->toBe($this->contato)
        ->and($doc['decisao'])->toBe('concorda')
        ->and($doc['medico']['nome'])->toBe($this->medico->nome_exibicao)
        ->and($doc['medico']['crm_numero'])->toBe('000000')
        ->and($doc['medico']['crm_uf'])->toBe('SC')
        ->and($doc['anexo']['versao_nucleo'])->toBe(\Modules\DiagnosticoFibro\Services\DfibConfirmacao::VERSAO_NUCLEO)
        ->and($doc['anexo']['saida_nucleo']['wpi'])->toBe(7)
        ->and($doc['anexo']['saida_nucleo']['criterios_acr2016_atendidos'])->toBeTrue()
        ->and($doc['anexo']['itens'])->toHaveCount(26);

    $a = Assinatura::query()->where('business_id', $this->b98)->where('avaliacao_id', $this->avaliacao->id)->firstOrFail();
    expect($a->prontuario_entregue)->toBeTrue()
        ->and($a->prontuario_referencia)->toBe('PRONT-1')
        ->and($a->crm_numero)->toBe('000000')
        ->and($a->documento_hash)->toBe(hash('sha256', (string) json_encode($doc)));

    // A tela do médico mostra quem assinou.
    $this->get(($this->url)('confirmacao'))->assertOk()
        ->assertInertia(fn ($p) => $p->where('assinatura.crm_numero', '000000')->where('assinatura.prontuario_entregue', true));
});

it('UC-DFC-21 · assinar não se desfaz; sem prontuário ligado a assinatura vale e nada sai; a 99 não assina a da 98', function () {
    // Nenhum módulo implementa o contrato hoje (decisão [W] sobre o prontuário do Fisio).
    expect(app()->bound(RecebeAvaliacaoAssinada::class))->toBeFalse();
    ($this->registrar)();
    $this->post(($this->url)('assinatura'), ['confirmo' => true])->assertSessionHasNoErrors();
    $a = Assinatura::query()->where('business_id', $this->b98)->where('avaliacao_id', $this->avaliacao->id)->firstOrFail();
    expect($a->prontuario_entregue)->toBeFalse()->and($a->prontuario_motivo)->toBe('sem_prontuario');

    // Segunda assinatura recusada; o model e o banco recusam alterar e apagar.
    $this->post(($this->url)('assinatura'), ['confirmo' => true])->assertSessionHasErrors('assinatura');
    expect(fn () => $a->forceFill(['crm_numero' => '999999'])->save())->toThrow(LogicException::class)
        ->and(fn () => $a->delete())->toThrow(LogicException::class)
        ->and(fn () => DB::table('dfib_assinaturas')->where('business_id', $this->b98)->where('id', $a->id)->update(['crm_numero' => '999999']))->toThrow(\Illuminate\Database\QueryException::class)
        ->and(fn () => DB::table('dfib_assinaturas')->where('business_id', $this->b98)->where('id', $a->id)->delete())->toThrow(\Illuminate\Database\QueryException::class);

    $medico99 = $this->usuarioComPermissoes([DfibModos::PERMISSAO], $this->seededSupportClientTenant());
    C::pesquisa($this->modos, $this->b99);
    C::crm($this->b99, $medico99->id);
    $this->actingAs($medico99);
    session(['user.business_id' => $this->b99]);
    $this->post(($this->url)('assinatura'), ['confirmo' => true])->assertNotFound();
    expect(Assinatura::query()->where('business_id', $this->b99)->exists())->toBeFalse();
});

it('UC-DFC-22 · o payload do médico contém o resultado; nenhuma rota acessível ao paciente o alcança', function () {
    ($this->registrar)();
    // Âncora positiva: o médico vê o resultado do critério.
    $this->get(($this->url)('confirmacao'))->assertOk()
        ->assertInertia(fn ($p) => $p->where('registro.saida_nucleo.criterios_acr2016_atendidos', true));
    // Quem não é médico com CRM ativo na empresa: 403; sem login: /login.
    $semCrm = $this->usuarioComPermissoes([DfibModos::PERMISSAO], $this->seededTenant());
    $this->actingAs($semCrm);
    $this->get(($this->url)('confirmacao'))->assertForbidden();
    auth()->logout();
    $this->get(($this->url)('confirmacao'))->assertRedirect('/login');

    // Toda rota do módulo que mostra ou move o resultado passa pelo DfibMedico (só o médico).
    $doModulo = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with((string) $r->getName(), 'dfib.')
        // dfib.ficha_tecnica (US-DFIB-016) é do administrador e não carrega resultado de paciente — conferido abaixo.
        && ! in_array($r->getName(), ['dfib.medicos.store', 'dfib.discordancias', 'dfib.ficha_tecnica'], true));
    expect($doModulo->map->getName()->all())->toContain('dfib.confirmacao', 'dfib.assinar');
    $doModulo->each(fn ($r) => expect($r->gatherMiddleware())->toContain(DfibMedico::class));
    foreach (['Http/Controllers/FichaTecnicaController.php', 'Services/DfibFichaTecnica.php'] as $arq) {
        expect(file_get_contents(base_path('Modules/DiagnosticoFibro/'.$arq)))->not->toContain('criterios_acr2016_atendidos');
    }

    // Rotas acessíveis ao paciente = sem autenticação (portal do Fisio por token, links assinados...).
    $autenticada = fn (array $mw) => collect($mw)->contains(fn ($m) => is_string($m) && ($m === 'auth' || str_starts_with($m, 'auth:') || $m === \Illuminate\Auth\Middleware\Authenticate::class));
    $publicas = collect(Route::getRoutes()->getRoutes())->reject(fn ($r) => $autenticada($r->gatherMiddleware()));
    expect($publicas)->not->toBeEmpty();
    if (Route::has('fisio.portal.show')) {
        expect($publicas->map->getName()->all())->toContain('fisio.portal.show', 'fisio.portal.historico.json');
    }
    // Controle positivo: a varredura enxerga o resultado no controller do médico.
    expect(dfibReferenciaResultado((string) (new ReflectionClass(\Modules\DiagnosticoFibro\Http\Controllers\ConfirmacaoController::class))->getFileName()))->toBeTrue();
    $vazam = $publicas->map(fn ($r) => $r->getControllerClass())->filter()->unique()
        ->filter(fn ($c) => class_exists($c) && dfibReferenciaResultado((string) (new ReflectionClass($c))->getFileName()))->values()->all();
    expect($vazam)->toBe([]);

    // Fora do módulo, só o contrato cita o resultado: nenhum serviço do portal, mensagem ou PDF o lê.
    $fora = [];
    foreach (['app', 'Modules', 'routes'] as $raiz) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($raiz), FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            $rel = str_replace(base_path().DIRECTORY_SEPARATOR, '', $f->getPathname());
            if ($f->getExtension() === 'php' && ! str_starts_with($rel, 'Modules'.DIRECTORY_SEPARATOR.'DiagnosticoFibro') && dfibReferenciaResultado($f->getPathname())) {
                $fora[] = str_replace(DIRECTORY_SEPARATOR, '/', $rel);
            }
        }
    }
    expect($fora)->toBe(['app/Contracts/Prontuario/RecebeAvaliacaoAssinada.php']);

    // E o módulo não manda nada ao paciente: sem e-mail, notificação, WhatsApp nem PDF no código.
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('Modules/DiagnosticoFibro'), FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f->getExtension() !== 'php' || str_contains($f->getPathname(), DIRECTORY_SEPARATOR.'Tests'.DIRECTORY_SEPARATOR)) {
            continue;
        }
        $c = dfibCodigo($f->getPathname());
        // A ficha técnica (US-DFIB-016) gera PDF para o administrador, sem resultado de paciente (conferido acima).
        $permitidos = str_ends_with($f->getPathname(), 'FichaTecnicaController.php') ? ['Pdf::'] : [];
        foreach (array_diff(['Mail::', 'Notification::', '->notify(', 'AvisaClienteWhatsapp', 'Pdf::', 'Dompdf', 'Mpdf'], $permitidos) as $proibido) {
            expect(str_contains($c, $proibido))->toBeFalse("{$f->getPathname()} usa {$proibido}");
        }
    }
});

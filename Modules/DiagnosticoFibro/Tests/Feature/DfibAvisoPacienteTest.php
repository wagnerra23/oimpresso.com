<?php

declare(strict_types=1);
// @covers-us US-DFIB-015
// Casos: Modules/DiagnosticoFibro/Resources/js/Pages/DiagnosticoFibro/Confirmacao.casos.md (UC-DFC-23..25)

use App\Contracts\Prontuario\RecebeAvaliacaoAssinada;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Modules\DiagnosticoFibro\Entities\Avaliacao;
use Modules\DiagnosticoFibro\Services\DfibModos;
use Modules\DiagnosticoFibro\Tests\Support\DfibCenario as C;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * US-DFIB-015 (ADR 0458 D12/D6): o paciente sabe que houve apoio de software e não recebe o resultado.
 * Hoje nenhum documento chega ao paciente: o módulo só entrega ao prontuário pelo contrato
 * RecebeAvaliacaoAssinada (UC-DFC-22). Por isso o aviso vai nesse documento, em campo próprio
 * (`aviso_paciente`), separado do anexo técnico — é o único texto que quem materializar algo ao paciente
 * pode usar. Tenant 98 (ADR 0358). UC-DFC-23 ⚠️ SKIP em SQLite (LC-13): roda na lane MySQL.
 */

/** Palavras de escore, limiar e conclusão do critério que o aviso não pode ter (palavra inteira, sem caixa). */
const DFIB_AVISO_VEDADAS = [
    'wpi', 'sss', 'escore', 'pontuação', 'pontos', 'limiar', 'limiares', 'critério', 'critérios', 'acr',
    'atende', 'atendido', 'atendidos', 'atendida', 'preenche', 'positivo', 'positiva', 'negativo', 'negativa',
    'resultado', 'fibromialgia', 'concorda', 'discorda', 'índice', 'gravidade',
];

/** @return list<string> palavras de $lista presentes em $texto como palavra inteira */
function dfibAvisoAchados(string $texto, array $lista): array
{
    return array_values(array_filter($lista, fn (string $t) => preg_match('/(?<!\p{L})'.preg_quote($t, '/').'(?!\p{L})/iu', $texto) === 1));
}

it('UC-DFC-23 · o documento assinado entregue pelo contrato traz o aviso em campo próprio, fora do anexo', function () {
    if ($motivo = C::motivoDeSkip()) {
        $this->markTestSkipped($motivo);
    }
    if (! \Illuminate\Support\Facades\Schema::hasTable('dfib_assinaturas')) {
        $this->markTestSkipped('Exige a migration dfib_assinaturas (US-DFIB-012).');
    }
    $b98 = (int) $this->seededTenant()->id;
    C::pesquisa(C::liberar([$b98]), $b98);
    $medico = $this->usuarioComPermissoes([DfibModos::PERMISSAO], $this->seededTenant());
    C::crm($b98, $medico->id);
    $this->actingAs($medico);
    session(['user.business_id' => $b98]);
    $contato = (int) DB::table('contacts')->insertGetId([
        'business_id' => $b98, 'type' => 'customer', 'name' => 'Paciente DFIB '.uniqid(), 'contact_status' => 'active',
        'created_by' => $medico->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    // SUPERADMIN: fixture grava na empresa do argumento.
    $avaliacao = Avaliacao::withoutGlobalScopes()->create(['business_id' => $b98, 'contact_id' => $contato, 'itens_paciente' => C::PACIENTE]);

    $pront = new class implements RecebeAvaliacaoAssinada
    {
        /** @var list<array<string, mixed>> */
        public array $documentos = [];

        public function receber(int $businessId, int $contactId, array $documento): array
        {
            $this->documentos[] = $documento;

            return ['entregue' => true, 'referencia' => 'PRONT-AVISO', 'motivo' => null];
        }
    };
    app()->instance(RecebeAvaliacaoAssinada::class, $pront);

    $url = "/diagnostico-fibro/avaliacoes/{$avaliacao->id}";
    $this->post("{$url}/registro", ['itens' => C::itens(), 'diferenciais' => C::diferenciais(), 'decisao' => 'concorda'])->assertSessionHasNoErrors();
    $this->post("{$url}/assinatura", ['confirmo' => true])->assertSessionHasNoErrors();

    expect($pront->documentos)->toHaveCount(1);
    $doc = $pront->documentos[0];
    $aviso = (string) config('diagnosticofibro.aviso_paciente');
    // Âncora positiva: o anexo leva o resultado; o aviso, não.
    expect($doc['anexo']['saida_nucleo']['criterios_acr2016_atendidos'])->toBeTrue()
        ->and($doc['aviso_paciente'])->toBe($aviso)
        ->and($doc['anexo'])->not->toHaveKey('aviso_paciente');

    // Nenhum número do cálculo entregue aparece no aviso.
    $numeros = [];
    array_walk_recursive($doc['anexo']['saida_nucleo'], function ($v) use (&$numeros) {
        if (is_int($v) || is_float($v)) {
            $numeros[] = (string) $v;
        }
    });
    expect($numeros)->not->toBeEmpty();
    foreach ($numeros as $n) {
        expect(preg_match('/(?<!\d)'.preg_quote($n, '/').'(?!\d)/', $doc['aviso_paciente']))->toBe(0, "aviso contém {$n}");
    }
});

it('UC-DFC-24 · o aviso não tem escore, limiar, conclusão nem número, e não usa termo proibido', function () {
    $aviso = (string) config('diagnosticofibro.aviso_paciente');
    expect(mb_strlen($aviso))->toBeGreaterThan(40)
        ->and(dfibAvisoAchados($aviso, ['software', 'médico']))->toBe(['software', 'médico'])
        ->and(preg_match('/\d/', $aviso))->toBe(0)
        ->and(dfibAvisoAchados($aviso, DFIB_AVISO_VEDADAS))->toBe([])
        ->and(dfibAvisoAchados($aviso, (array) config('diagnosticofibro.termos_proibidos')))->toBe([])
        // Controle positivo: o detector acusa um aviso que vazasse o resultado.
        ->and(dfibAvisoAchados('Seu WPI foi 7 e o critério foi atendido.', DFIB_AVISO_VEDADAS))->toBe(['wpi', 'critério', 'atendido']);
});

it('UC-DFC-25 · o aviso não abre canal ao paciente: só a assinatura o lê, e o UC-DFC-22 segue valendo', function () {
    $semComentario = function (string $arquivo): string {
        $c = '';
        foreach (token_get_all((string) file_get_contents($arquivo)) as $t) {
            $c .= is_array($t) ? (in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true) ? ' ' : $t[1]) : $t;
        }

        return $c;
    };
    // Quem lê `aviso_paciente` no código: só DfibAssinatura (exceção futura conhecida: US-DFIB-017, laudo).
    $leitores = [];
    foreach (['app', 'Modules', 'routes'] as $raiz) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($raiz), FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            $rel = str_replace(DIRECTORY_SEPARATOR, '/', str_replace(base_path().DIRECTORY_SEPARATOR, '', $f->getPathname()));
            if ($f->getExtension() !== 'php' || str_contains($rel, '/Tests/') || str_ends_with($rel, '/Config/config.php')) {
                continue;
            }
            if (str_contains($semComentario($f->getPathname()), 'aviso_paciente')) {
                $leitores[] = $rel;
            }
        }
    }
    expect($leitores)->toBe(['Modules/DiagnosticoFibro/Services/DfibAssinatura.php']);

    // E a assinatura não manda nada ao paciente: sem e-mail, notificação, WhatsApp nem PDF.
    $assinatura = $semComentario(base_path('Modules/DiagnosticoFibro/Services/DfibAssinatura.php'));
    foreach (['Mail::', 'Notification::', '->notify(', 'AvisaClienteWhatsapp', 'Pdf::', 'Dompdf', 'Mpdf'] as $proibido) {
        expect(str_contains($assinatura, $proibido))->toBeFalse("DfibAssinatura usa {$proibido}");
    }
    // Nenhuma rota do módulo sem autenticação (o UC-DFC-22, em DfibAssinaturaTest, prova o resto).
    $doModulo = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with((string) $r->getName(), 'dfib.'));
    expect($doModulo->map->getName()->all())->toContain('dfib.assinar'); // controle: a varredura enxerga o módulo
    $publicas = $doModulo->reject(fn ($r) => in_array('auth', $r->gatherMiddleware(), true));
    expect($publicas->map->getName()->values()->all())->toBe([]);
});

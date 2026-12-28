<?php
// @covers-us US-COMVIS-024

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;
use Modules\ComunicacaoVisual\Tests\Support\CenarioDaGrafica;

/**
 * Dado torto (lista no lugar de data, texto no lugar de número, número enorme) em toda rota da API da gráfica vira aviso,
 * nunca erro 500. Contrato: `Index.casos.md` UC-CVHIG-04. Percorre as rotas registradas: rota nova entra sozinha.
 * Tenant 98 contra 99 (ADR 0358). Nunca biz=1 nem biz=4.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDaGrafica::class);

beforeEach(function () {
    $this->montarGrafica('comvis_recebimentos', array_diff(array_keys(RecursosDaGrafica::CATALOGO), ['aviso_pronto', 'ia_arte', 'ia_pedido', 'ia_da_rua', 'faturar_os']));
    foreach (['comvis.apontamento.create', 'comvis.campo'] as $p) {
        $this->user->givePermissionTo(Spatie\Permission\Models\Permission::findOrCreate($p, 'web'));
    }
});

afterEach(fn () => Carbon::setTestNow());

/** Um valor que passa na regra, para a rota chegar ao serviço com só um campo torto. */
function valorQuePassa(string $campo, array $regras): mixed
{
    $tem = fn (string $r) => collect($regras)->first(fn ($x) => is_string($x) && ($x === $r || str_starts_with($x, "{$r}:")));
    foreach ($regras as $r) {
        if ($r instanceof Illuminate\Validation\Rules\In || (is_string($r) && str_starts_with($r, 'in:'))) {
            return trim(explode(',', substr((string) $r, 3))[0], '"');
        }
    }

    return match (true) {
        $tem('array') !== null => [],
        $tem('date_format') !== null => now()->addDay()->format(substr($tem('date_format'), 12)),
        $tem('date') !== null => '2026-10-21',
        $tem('integer') !== null, $tem('numeric') !== null => 1,
        $tem('boolean') !== null => true,
        default => 'abc',
    };
}

it('UC-CVHIG-04 nenhuma rota da gráfica responde erro 500 a dado torto', function () {
    $regras = [];
    Validator::resolver(function ($t, $dados, $r, $mensagens, $nomes) use (&$regras) {
        $regras = $r;

        return new Illuminate\Validation\Validator($t, $dados, $r, $mensagens, $nomes);
    });
    $os = $this->novaOs('arte');
    $tudo = getenv('DADO_TORTO_TUDO') !== false; // varredura inteira, de uns 8 minutos, só à mão
    $tortos = ['lista' => ['x' => ['y']]] + ($tudo ? ['texto' => 'abc', 'dia que não existe' => '2026-02-31', 'enorme' => str_repeat('9', 40), 'negativo' => -1, 'verdadeiro' => true] : []);
    [$erros, $rotas, $chegou] = [[], 0, 0];
    $pedir = function (string $metodo, string $caminho, array $corpo, string $caso) use (&$erros, &$chegou) {
        $this->withoutMiddleware(Illuminate\Routing\Middleware\ThrottleRequests::class);
        DB::beginTransaction();
        $r = $this->api($metodo, $metodo === 'GET' ? $caminho.'?'.http_build_query($corpo) : $caminho, $metodo === 'GET' ? [] : $corpo);
        DB::rollBack();
        $chegou += in_array($r->status(), [200, 201, 422], true) ? 1 : 0;
        if ($r->status() >= 500) {
            $erros[] = "{$metodo} {$caminho} · {$caso}: ".($r->exception?->getMessage() ?? '').' em '.basename((string) $r->exception?->getFile()).':'.$r->exception?->getLine();
        }
    };
    foreach (Route::getRoutes() as $rota) {
        if (! str_starts_with($rota->uri(), 'comunicacao-visual/api/') || str_contains($rota->uri(), 'ia/')) {
            continue;
        }
        $rotas++;
        foreach (array_diff($rota->methods(), ['HEAD', 'OPTIONS']) as $metodo) {
            $caminho = preg_replace(['/\{os\??\}/', '/\{qual\??\}/', '/\{recurso\??\}/', '/\{[a-zA-Z_]+\??\}/'], [(string) $os, 'autorizados', 'painel_producao', '1'], substr($rota->uri(), strlen('comunicacao-visual/api/')));
            $regras = [];
            $pedir($metodo, $caminho, [], 'vazio');
            $daRota = array_map(fn ($r) => is_string($r) ? explode('|', $r) : (array) $r, array_filter($regras, fn ($k) => ! str_contains((string) $k, '.'), ARRAY_FILTER_USE_KEY));
            $bom = collect($daRota)->map(fn ($r, $campo) => valorQuePassa((string) $campo, $r))->all();
            $lidos = $metodo === 'GET' ? ['dia', 'mes', 'data', 'de', 'ate', 'q', 'busca', 'unidade'] : [];
            // Texto, número e sim-ou-não têm regra de tipo; data, lista e o que a rota lê sem regra é que já quebraram.
            $frageis = array_keys($tudo ? $daRota : array_filter($daRota, fn ($r) => array_intersect(['string', 'integer', 'numeric', 'boolean'], array_filter($r, 'is_string')) === []));
            foreach (array_unique([...$frageis, ...$lidos]) as $campo) {
                foreach ($tortos as $nome => $valor) {
                    $pedir($metodo, $caminho, [$campo => $valor] + $bom, "{$campo} = {$nome}");
                }
            }
        }
    }
    foreach (['painel', 'agenda', 'ordens', 'atencao', 'visitas', 'frota', 'materiais', 'minhas-instalacoes'] as $pagina) {
        $r = $this->como($this->user, 'GET', $pagina.'?'.http_build_query(array_fill_keys(['dia', 'mes', 'semana', 'os', 'q', 'busca', 'etapa', 'ordem', 'unidade', 'vista', 'pessoa'], [['y']])));
        $r->status() < 500 || $erros[] = "GET {$pagina}: ".$r->exception?->getMessage().' em '.basename((string) $r->exception?->getFile()).':'.$r->exception?->getLine();
    }
    expect($rotas)->toBeGreaterThan(80)->and($chegou)->toBeGreaterThan(200)->and($erros)->toBe([]);
});

it('UC-CVHIG-05 durante a publicação do sistema a recusa sai em português; mensagem própria continua', function () {
    Route::get('/_teste/publicando', fn () => abort(503));
    Route::get('/_teste/motivo', fn () => abort(503, 'Fila parada.'));
    $this->getJson('/_teste/publicando')->assertStatus(503)->assertJsonPath('message', App\Exceptions\Handler::MSG_ATUALIZANDO);
    $this->getJson('/_teste/motivo')->assertStatus(503)->assertJsonPath('message', 'Fila parada.');
});

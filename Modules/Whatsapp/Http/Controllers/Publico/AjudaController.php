<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Http\Controllers\Publico;

use App\Contracts\Artigos\ArtigosDaBase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Modules\Whatsapp\Services\Recursos\RecursosDoAtendimento;

/**
 * Artigos que a empresa liberou para o cliente ler sem entrar no sistema. O endereço tem um código
 * sorteado; empresa que não ligou responde 404, igual a código errado.
 */
class AjudaController extends Controller
{
    public function __construct(private readonly ArtigosDaBase $artigos, private readonly RecursosDoAtendimento $recursos) {}

    public function index(Request $r, string $codigo): Response
    {
        $biz = $this->empresa($codigo);
        $q = is_string($r->query('q')) ? mb_substr(trim($r->query('q')), 0, 80) : '';

        return $this->pagina($biz, $codigo, ['q' => $q, 'artigos' => $this->artigos->procurar($biz, $q, null, 50, true), 'artigo' => null]);
    }

    public function artigo(string $codigo, int $id): Response
    {
        $biz = $this->empresa($codigo);
        $a = $this->artigos->publico($biz, $id);
        abort_if($a === null, 404);

        return $this->pagina($biz, $codigo, ['q' => '', 'artigos' => [], 'artigo' => $a]);
    }

    /** @param array<string, mixed> $dados */
    private function pagina(int $biz, string $codigo, array $dados): Response
    {
        return response()->view('whatsapp::ajuda.index', $dados + ['codigo' => $codigo, 'empresa' => (string) DB::table('business')->where('id', $biz)->value('name')])
            ->header('X-Robots-Tag', 'noindex')->header('Cache-Control', 'no-store');
    }

    private function empresa(string $codigo): int
    {
        // SUPERADMIN: página pública; a empresa vem do código sorteado, conferido por inteiro.
        foreach ($this->recursos->empresasCom('artigos_publicos') as $biz) {
            if (hash_equals((string) $this->recursos->ajuste($biz, 'artigos_codigo'), $codigo)) {
                return $biz;
            }
        }
        abort(404);
    }
}

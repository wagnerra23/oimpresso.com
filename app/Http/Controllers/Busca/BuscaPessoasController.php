<?php

declare(strict_types=1);

namespace App\Http\Controllers\Busca;

use App\Contracts\Busca\FonteDePessoas;
use App\Services\Espaco\EspacoDaEmpresa;
use App\Support\Busca\LimiteDeBusca;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Busca global de pessoas (PR U2 · U2-02 · princípio 3 "busca em qualquer tela"): nome, CPF ou
 * telefone, só dentro da empresa da sessão e só do que o usuário pode ver. Quem decide o alcance é a
 * fonte do espaço, no módulo dono (`config/busca.php`); fora de um espaço não há busca de pessoas.
 * Busca por número tem limite por minuto ({@see LimiteDeBusca}).
 */
class BuscaPessoasController extends Controller
{
    public function __invoke(Request $request, EspacoDaEmpresa $espacos): JsonResponse
    {
        $user = $request->user();
        abort_if($user === null, 401);
        $biz = $espacos->empresaDe($user);
        $chave = $espacos->chave($biz);
        $classe = $chave !== null ? config("busca.fontes.{$chave}") : null;
        $busca = mb_substr(trim((string) $request->query('q', '')), 0, 60);

        if ($classe === null || ! class_exists((string) $classe)) {
            return response()->json(['disponivel' => false, 'resultados' => []]);
        }
        if (mb_strlen($busca) < 2) {
            return response()->json(['disponivel' => true, 'resultados' => []]);
        }
        LimiteDeBusca::exigir($user, $busca);
        /** @var FonteDePessoas $fonte */
        $fonte = app((string) $classe);

        return response()->json([
            'disponivel' => true,
            'resultados' => $fonte->buscar($user, $biz, $busca, (int) config('busca.limite', 8)),
        ]);
    }
}

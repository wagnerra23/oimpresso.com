<?php

declare(strict_types=1);

namespace Modules\Clinica\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Clinica\Entities\Interesse;

/**
 * Planos da clínica (PR C4 · ADR 0474 D8 · C4-07/12). Grátis: prontuário e tudo o que é clínico,
 * sem prazo. Gestão: "em breve" — o recurso pago abre uma tela que mostra o que a clínica ganha,
 * com "Quero saber quando sair" (lista de interesse). Sem preço, sem cobrança, e o prontuário nunca
 * trava por causa disso.
 */
class PlanosController extends Controller
{
    /** Recurso pago → permissão que abre a tela "em breve" (a recepção vê agenda e financeiro). */
    public const RECURSOS = ['agenda' => 'clinica.agenda', 'lembretes' => 'clinica.agenda', 'financeiro' => 'clinica.financeiro', 'nfse' => 'clinica.financeiro'];

    /** @return array{gratis: array<string, mixed>, pagos: list<array<string, mixed>>} */
    public static function vitrine(): array
    {
        $gestao = (array) config('clinica.planos.gestao');
        $recursos = [];
        foreach ((array) ($gestao['recursos'] ?? []) as $chave => $r) {
            $recursos[] = ['chave' => $chave, 'titulo' => $r['titulo'], 'ganho' => $r['ganho']];
        }

        return [
            'gratis' => (array) config('clinica.planos.gratis'),
            'pagos' => [['chave' => 'gestao', 'nome' => $gestao['nome'] ?? 'Gestão', 'resumo' => $gestao['resumo'] ?? '', 'em_breve' => true, 'recursos' => $recursos]],
        ];
    }

    public function emBreve(Request $request, string $recurso): Response
    {
        $perm = self::RECURSOS[$recurso] ?? null;
        abort_unless($perm !== null && $request->user()->can($perm), $perm === null ? 404 : 403);
        $biz = (int) $request->session()->get('user.business_id');

        return Inertia::render('Clinica/EmBreve', [
            'recurso' => ['chave' => $recurso] + (array) config('clinica.planos.gestao.recursos.'.$recurso),
            'planos' => self::vitrine(),
            'interessado' => Interesse::query()->where('business_id', $biz)->where('plano', 'gestao')->exists(),
            'pode_pedir' => $request->user()->can('clinica.plano'),
        ]);
    }

    public function interesse(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('clinica.plano'), 403);
        $d = \App\Support\Validacao\ValidacaoHumana::validar($request, ['plano' => ['required', 'in:gestao'], 'recurso' => ['nullable', 'in:'.implode(',', array_keys(self::RECURSOS))]],
            ['plano' => 'o plano', 'recurso' => 'o recurso']);
        $biz = (int) $request->session()->get('user.business_id');
        Interesse::query()->firstOrCreate(['business_id' => $biz, 'plano' => $d['plano']], ['user_id' => (int) $request->user()->id, 'recurso' => $d['recurso'] ?? null]);

        return response()->json(['interessado' => true]);
    }
}
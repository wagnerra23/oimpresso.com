<?php

declare(strict_types=1);

namespace Modules\Clinica\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Clinica\Services\PedidosDoTitular;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Quem abriu ou escreveu no prontuário, em todas as profissões que não têm registro próprio. As rotas
 * vêm de `clinica.acessos.rotas`: prefixo do endereço → de que tabela sai o paciente. Só conta o que deu
 * certo, de quem entrou com senha. Medicina, psicologia, linha de cuidado e laudo do serviço social já
 * gravam nas tabelas deles, e {@see PedidosDoTitular::acessos()} junta tudo.
 */
final class RegistraAcessoAoProntuario
{
    public function handle(Request $request, Closure $next): Response
    {
        $alvo = $this->alvo($request);
        // Descobre o paciente antes: numa exclusão, depois já não dá para saber de quem era.
        $contato = $alvo !== null ? $this->contato((int) $request->session()->get('user.business_id'), $alvo['tabela'], (int) $alvo['id']) : null;
        $r = $next($request);
        if ($contato !== null && $request->user() !== null && $this->deuCerto($request, $r) && ! $this->continuacao($request, $contato, $alvo['acao'], $alvo['origem'])) {
            try {
                PedidosDoTitular::registrarAcesso((int) $request->session()->get('user.business_id'), $contato, (int) $request->user()->getAuthIdentifier(), $alvo['acao'], $alvo['origem']);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $r;
    }

    /** @return array{tabela: string, id: int, acao: string, origem: string}|null */
    private function alvo(Request $request): ?array
    {
        $rota = $request->route();
        if ($rota === null || ! $request->hasSession()) {
            return null;
        }
        $uri = $rota->uri();
        foreach ((array) config('clinica.acessos.rotas', []) as $prefixo => [$tabela, $origem, $oque]) {
            if ($uri !== $prefixo && ! str_starts_with($uri, $prefixo.'/')) {
                continue;
            }
            preg_match('/\{(\w+)\??\}/', $prefixo, $m);
            $id = $rota->parameter($m[1] ?? '');
            if (! is_scalar($id) || (int) $id <= 0) {
                return null;
            }
            $resto = trim(substr($uri, strlen($prefixo)), '/');
            $acao = $request->isMethodSafe() ? (str_contains($uri, 'pdf') || str_contains($uri, 'arquivo') || str_contains($uri, 'exportar') ? 'baixou ' : 'abriu ').$oque : 'gravou em '.$oque;

            return ['tabela' => $tabela, 'id' => (int) $id, 'acao' => mb_substr($acao.($resto !== '' && ! str_contains($resto, '{') ? ' ('.str_replace(['.pdf', '.json', '-', '/'], ['', '', ' ', ' '], $resto).')' : ''), 0, 80), 'origem' => $origem];
        }

        return null;
    }

    /**
     * O que a tela já aberta carrega depois (lista adiada, "tentar de novo") entra na mesma abertura. Vale
     * para a mesma tela: outra tela e arquivo baixado têm sempre a própria linha.
     */
    private function continuacao(Request $request, int $contato, string $acao, string $origem): bool
    {
        return $request->isMethodSafe() && $request->headers->has('X-Inertia-Partial-Data') && ! str_starts_with($acao, 'baixou ')
            && DB::table('clinica_acessos')->where('business_id', (int) $request->session()->get('user.business_id'))->where('contact_id', $contato)
                ->where('user_id', (int) $request->user()?->getAuthIdentifier())->where('origem', $origem)->where('acao', $acao)->where('created_at', '>=', now()->subMinutes(30))->exists();
    }

    private function contato(int $businessId, string $tabela, int $id): ?int
    {
        if ($businessId <= 0) {
            return null;
        }
        $q = DB::table($tabela.' as x')->where('x.business_id', $businessId)->where('x.id', $id);
        $q = match (true) {
            in_array($tabela, ['fisio_patients', 'np_pacientes'], true) => $q,
            $tabela === 'lc_planos' => $q->join('np_pacientes as p', 'p.id', '=', 'x.paciente_id'),
            default => $q->join('fisio_patients as p', 'p.id', '=', 'x.patient_id'),
        };
        $v = $q->value(in_array($tabela, ['fisio_patients', 'np_pacientes'], true) ? 'x.contact_id' : 'p.contact_id');

        return $v !== null ? (int) $v : null;
    }

    private function deuCerto(Request $request, Response $r): bool
    {
        if ($r->isSuccessful()) {
            return true;
        }

        return ! $request->isMethodSafe() && $r->isRedirection() && ! $request->session()->has('errors');
    }
}

<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Celular;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;

/**
 * Acesso do dono pelo celular sem login longo (motor fase 4).
 *
 * - O link é uma rota assinada do Laravel (`URL::temporarySignedRoute`) com a empresa e o usuário
 *   do dono no caminho e validade curta (`projectmgmt.motor.celular_link_horas`, padrão 12 h).
 *   Trocar a empresa, o usuário ou a validade quebra a assinatura (403); passado o prazo, 403.
 * - Abrir o link NÃO faz login no sistema. A sessão ganha só uma permissão estreita
 *   (`forja_motor_celular`: empresa, usuário e até quando vale), que apenas as rotas
 *   `forja/motor/celular/*` leem. As outras telas continuam pedindo login.
 * - A permissão vence junto com o link e é conferida em todo pedido, com o dono conferido de novo
 *   (`DonoDaEmpresa`).
 *
 * Se o navegador já estava logado com OUTRO usuário ou outra empresa, a sessão é encerrada antes,
 * para que nada da sessão antiga se misture com a do dono.
 */
final class LinkDoCelular
{
    public const ROTA = 'forja.motor.celular.entrar';

    public const SESSAO = 'forja_motor_celular';

    public function __construct(private readonly DonoDaEmpresa $dono) {}

    public static function horas(): int
    {
        return max(1, min(24, (int) config('projectmgmt.motor.celular_link_horas', 12)));
    }

    /** O link do dono, válido por `horas()` a partir de agora. */
    public function gerar(int $businessId, int $userId): string
    {
        if ($businessId <= 0 || $userId <= 0) {
            throw new \InvalidArgumentException('Empresa e usuário são obrigatórios no link do celular.');
        }

        return URL::temporarySignedRoute(self::ROTA, now()->addHours(self::horas()), ['business' => $businessId, 'user' => $userId]);
    }

    /**
     * Chamado pela rota assinada (o middleware `signed` já conferiu assinatura e prazo).
     * Grava a permissão estreita na sessão. Falso = quem está no link não é mais o dono.
     */
    public function abrir(Request $request, int $businessId, int $userId): bool
    {
        if (! $this->dono->confere($businessId, $userId)) {
            return false;
        }

        $logado = Auth::guard('web')->user();
        $outraSessao = ($logado !== null && (int) $logado->getAuthIdentifier() !== $userId)
            || ((int) $request->session()->get('user.business_id') > 0 && (int) $request->session()->get('user.business_id') !== $businessId);
        if ($outraSessao) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
        }
        $request->session()->regenerate();

        // A validade vem da própria URL assinada (`expires`), que a assinatura protege.
        $expira = (int) $request->query('expires');
        $teto = now()->addHours(self::horas())->getTimestamp();
        $request->session()->put(self::SESSAO, [
            'business_id' => $businessId,
            'user_id'     => $userId,
            'expira_em'   => $expira > 0 ? min($expira, $teto) : $teto,
        ]);

        return true;
    }

    /**
     * Quem está usando a tela do celular agora, ou null. Vale a permissão do link (dentro do
     * prazo) ou o dono já logado no sistema nesta sessão. O dono é conferido de novo nos dois.
     *
     * @return array{business_id: int, user_id: int}|null
     */
    public function acesso(Request $request): ?array
    {
        $g = $request->session()->get(self::SESSAO);
        if (is_array($g)) {
            $biz = (int) ($g['business_id'] ?? 0);
            $user = (int) ($g['user_id'] ?? 0);
            $expira = (int) ($g['expira_em'] ?? 0);
            if ($expira <= now()->getTimestamp() || ! $this->dono->confere($biz, $user)) {
                $request->session()->forget(self::SESSAO);

                return null;
            }

            return ['business_id' => $biz, 'user_id' => $user];
        }

        $logado = Auth::guard('web')->user();
        $biz = (int) $request->session()->get('user.business_id');
        if ($logado !== null && $biz > 0 && $this->dono->confere($biz, (int) $logado->getAuthIdentifier())) {
            return ['business_id' => $biz, 'user_id' => (int) $logado->getAuthIdentifier()];
        }

        return null;
    }
}

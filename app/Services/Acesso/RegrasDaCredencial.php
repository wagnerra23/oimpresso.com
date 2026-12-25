<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * O que cada credencial de API pode: só ler, só algumas áreas, só de algumas redes, quantas chamadas
 * por minuto e até quando. Credencial sem linha em `acesso_credenciais` segue como sempre.
 */
final class RegrasDaCredencial
{
    /** Área => primeiros trechos da rota depois de `connector/api/` ou `api/app/`. O que não está aqui só abre sem limite de área. */
    public const AREAS = [
        'vendas' => ['titulo' => 'Vendas', 'rotas' => ['sell', 'sell-return', 'list-sell-return', 'update-shipping-status', 'new_sell', 'cash-register', 'types-of-service', 'table', 'app:venda', 'app:vendas', 'app:pedidos', 'app:orcamentos', 'app:os']],
        'contatos' => ['titulo' => 'Clientes e fornecedores', 'rotas' => ['contactapi', 'contactapi-payment', 'new_contactapi', 'crm', 'app:pessoas']],
        'produtos' => ['titulo' => 'Produtos e estoque', 'rotas' => ['product', 'variation', 'brand', 'unit', 'taxonomy', 'selling-price-group', 'new_product', 'product-stock-report', 'app:produtos', 'app:estoque']],
        'financeiro' => ['titulo' => 'Despesas, contas e resultado', 'rotas' => ['expense', 'expense-refund', 'expense-categories', 'payment-accounts', 'profit-loss-report', 'app:financeiro', 'app:pagamentos', 'app:fiscal', 'app:relatorios']],
        'equipe' => ['titulo' => 'Equipe e ponto', 'rotas' => ['user', 'get-attendance', 'clock-in', 'clock-out', 'holidays', 'field-force', 'app:equipe', 'app:ponto', 'ponto:']],
    ];

    /** Toda credencial precisa saber de que empresa é, as lojas, os impostos e as formas de pagamento. */
    private const SEMPRE = ['business-details', 'business-location', 'get-location', 'tax', 'payment-methods', 'active-subscription', 'user/loggedin'];

    /** A resposta pronta quando a credencial do acesso em uso não permite esta chamada. */
    public function resposta(Request $request, User $pessoa): ?JsonResponse
    {
        $client = TokenEmUso::de($pessoa)['client'];
        $recusa = $client > 0 ? $this->recusa($request, $client) : null;

        return $recusa === null ? null : response()->json(['success' => false, 'message' => $recusa['msg']], $recusa['codigo'],
            isset($recusa['espera']) ? ['Retry-After' => (string) $recusa['espera']] : []);
    }

    /** @return array{codigo: int, msg: string, espera?: int}|null null quando pode seguir */
    public function recusa(Request $request, int $clientId): ?array
    {
        $r = $this->de($clientId);
        if ($r === null) {
            return null;
        }
        if ($r['vale_ate'] !== null && $r['vale_ate'] <= now()->toDateTimeString()) {
            return ['codigo' => 401, 'msg' => 'Esta credencial venceu. Use a nova.'];
        }
        if ($r['redes'] !== [] && ! IpUtils::checkIp(EnderecoDeRede::de($request), $r['redes'])) {
            return ['codigo' => 403, 'msg' => 'Esta credencial não vale nesta rede.'];
        }
        if ($r['so_leitura'] && ! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return ['codigo' => 403, 'msg' => 'Esta credencial só lê.'];
        }
        if ($r['areas'] !== [] && ! $this->naArea($request, $r['areas'])) {
            return ['codigo' => 403, 'msg' => 'Esta credencial não alcança esta área.'];
        }
        if ($r['por_minuto'] !== null) {
            $chave = 'acesso.credencial.'.$clientId;
            if (RateLimiter::tooManyAttempts($chave, $r['por_minuto'])) {
                return ['codigo' => 429, 'msg' => 'Limite de chamadas desta credencial atingido. Tente de novo em instantes.', 'espera' => RateLimiter::availableIn($chave)];
            }
            RateLimiter::hit($chave, 60);
        }

        return null;
    }

    /** @return array{so_leitura: bool, areas: array<int, string>, redes: array<int, string>, por_minuto: ?int, vale_ate: ?string}|null */
    public function de(int $clientId): ?array
    {
        $r = Cache::remember($this->chave($clientId), 60, function () use ($clientId): array {
            try {
                $l = DB::table('acesso_credenciais')->where('client_id', $clientId)->first();
            } catch (\Illuminate\Database\QueryException) {
                return []; // tabela ainda não migrada: nenhuma regra
            }

            return $l === null ? [] : [
                'so_leitura' => (bool) $l->so_leitura,
                'areas' => array_values((array) json_decode((string) $l->areas, true)),
                'redes' => array_values((array) json_decode((string) $l->redes, true)),
                'por_minuto' => $l->por_minuto === null ? null : (int) $l->por_minuto,
                'vale_ate' => $l->vale_ate,
            ];
        });

        return $r === [] ? null : $r;
    }

    /** @param  array<string, mixed>  $regras */
    public function salvar(int $clientId, int $businessId, array $regras): void
    {
        $linha = array_intersect_key($regras, array_flip(['so_leitura', 'areas', 'redes', 'por_minuto', 'vale_ate']));
        foreach (['areas', 'redes'] as $c) {
            if (array_key_exists($c, $linha)) {
                $linha[$c] = json_encode(array_values((array) $linha[$c]));
            }
        }
        DB::table('acesso_credenciais')->updateOrInsert(['client_id' => $clientId], $linha + ['business_id' => $businessId, 'updated_at' => now()]);
        Cache::forget($this->chave($clientId));
    }

    public function esquecer(int $clientId): void
    {
        DB::table('acesso_credenciais')->where('client_id', $clientId)->delete();
        Cache::forget($this->chave($clientId));
    }

    /** @param  array<int, string>  $areas */
    private function naArea(Request $request, array $areas): bool
    {
        $caminho = $request->decodedPath();
        $inicio = match (true) {
            str_starts_with($caminho, 'connector/api/') => explode('/', $caminho = substr($caminho, 14))[0],
            str_starts_with($caminho, 'api/app/') => 'app:'.explode('/', $caminho)[2],
            str_starts_with($caminho, 'ponto/api/') => 'ponto:',
            default => $caminho,
        };
        if (in_array($caminho, self::SEMPRE, true) || in_array($inicio, self::SEMPRE, true)) {
            return true;
        }
        foreach ($areas as $a) {
            if (in_array($inicio, self::AREAS[$a]['rotas'] ?? [], true)) {
                return true;
            }
        }

        return false;
    }

    private function chave(int $clientId): string
    {
        return 'acesso.credencial.regras.'.$clientId;
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Clique duplo e reenvio (UC-VLOJ-604 e 605): a tela manda uma chave por tentativa no cabeçalho `X-Chave-De-Envio`
 * (Lib/enviarJson.ts), e o servidor grava uma vez só por chave.
 *
 * A chave fica em `app_idempotencia`, a tabela que o app das lojas já usa, com índice único por empresa, pessoa, rota e chave.
 * Ela é reservada na MESMA transação da gravação: o segundo envio espera o primeiro terminar e recebe a mesma resposta; se o
 * primeiro foi recusado, a chave some junto e a pessoa pode corrigir e tentar de novo.
 *
 * Só para o que cria dinheiro ou peça do nada a cada envio. O que muda o estado de algo (entregar, receber, cancelar) já é
 * recusado na segunda vez, com a linha travada.
 */
final class EnvioUnico
{
    public const CABECALHO = 'X-Chave-De-Envio';

    /**
     * Se o banco desfizer porque outra pessoa gravou no mesmo instante (UC-VNUM-03), roda de novo: a segunda vez já lê o que a
     * primeira deixou, e responde pela regra da tela em vez de "algo deu errado". Dentro de outra transação não repete.
     *
     * @param  callable(): JsonResponse  $gravar
     */
    public function rodar(Request $request, string $rota, callable $gravar): JsonResponse
    {
        for ($vez = 1; ; $vez++) {
            try {
                return $this->umaVez($request, $rota, $gravar);
            } catch (\Throwable $e) {
                if ($vez >= 3 || DB::transactionLevel() > 0 || \App\Support\GravacaoSimultanea::mensagemDe($e) === null) {
                    throw $e;
                }
            }
        }
    }

    /** @param  callable(): JsonResponse  $gravar */
    private function umaVez(Request $request, string $rota, callable $gravar): JsonResponse
    {
        $chave = trim((string) $request->header(self::CABECALHO));
        if (preg_match('/^[A-Za-z0-9._-]{8,100}$/', $chave) !== 1) {
            return $this->recusa('Esta tela está desatualizada. Recarregue a página e tente de novo.', 422);
        }
        $quem = ['business_id' => (int) $request->session()->get('user.business_id'), 'user_id' => (int) $request->user()?->id, 'rota' => 'loja.'.$rota, 'chave' => $chave];
        $corpo = hash('sha256', $request->path().'|'.json_encode($request->all()));
        if (($feito = DB::table('app_idempotencia')->where($quem)->first()) !== null) {
            return $this->repetida($feito, $corpo);
        }

        DB::beginTransaction();
        try {
            $id = DB::table('app_idempotencia')->insertGetId($quem + ['hash_corpo' => $corpo, 'created_at' => now(), 'updated_at' => now()]);
            $resposta = $gravar();
            if (! $resposta->isSuccessful()) {
                DB::rollBack();

                return $resposta;
            }
            DB::table('app_idempotencia')->where('id', $id)->update(['resposta' => $resposta->getContent(), 'updated_at' => now()]);
            DB::commit();

            return $resposta;
        } catch (UniqueConstraintViolationException $e) {
            DB::rollBack();
            // O outro envio com a mesma chave ganhou a corrida: o INSERT esperou ele terminar.
            $feito = DB::table('app_idempotencia')->where($quem)->first();

            return $feito === null ? throw $e : $this->repetida($feito, $corpo);
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }

    private function repetida(object $feito, string $corpo): JsonResponse
    {
        if (! hash_equals((string) $feito->hash_corpo, $corpo) || $feito->resposta === null) {
            return $this->recusa('Este envio já foi usado para outra gravação. Recarregue a página e confira antes de tentar de novo.', 409);
        }

        return JsonResponse::fromJsonString((string) $feito->resposta);
    }

    private function recusa(string $mensagem, int $codigo): JsonResponse
    {
        return response()->json(['message' => $mensagem], $codigo);
    }
}

<?php

declare(strict_types=1);

namespace Modules\Connector\Http\Middleware;

use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Quem integra pode repetir uma gravação sem medo: com o cabeçalho `Idempotency-Key`, a segunda chamada
 * igual recebe a resposta da primeira e não grava de novo. Sem o cabeçalho, nada muda.
 *
 * A chave fica em `app_idempotencia`, a tabela que o app das lojas usa, por pessoa e rota. Resposta com
 * erro libera a chave, para a chamada corrigida poder passar.
 */
final class RepeticaoSegura
{
    public const CABECALHO = 'Idempotency-Key';

    private const PRESA_MINUTOS = 10;

    public function handle(Request $request, Closure $next): Response
    {
        $chave = (string) $request->header(self::CABECALHO);
        $pessoa = $request->user();
        if ($chave === '' || $pessoa === null || ! in_array($request->method(), ['POST', 'PUT', 'PATCH'], true)) {
            return $next($request);
        }
        if (preg_match('/^[A-Za-z0-9._:-]{8,100}$/', $chave) !== 1) {
            return response()->json(['message' => self::CABECALHO.' precisa ter de 8 a 100 letras, números ou . _ : -'], 422);
        }

        $quem = ['business_id' => (int) $pessoa->business_id, 'user_id' => (int) $pessoa->id,
            'rota' => 'api.'.substr(sha1($request->method().' '.$request->path()), 0, 40), 'chave' => $chave];
        $corpo = hash('sha256', $request->getContent());
        try {
            $id = DB::table('app_idempotencia')->insertGetId($quem + ['hash_corpo' => $corpo, 'created_at' => now(), 'updated_at' => now()]);
        } catch (UniqueConstraintViolationException) {
            return $this->repetida(DB::table('app_idempotencia')->where($quem)->first(), $corpo);
        }

        try {
            $resposta = $next($request);
        } catch (\Throwable $e) {
            DB::table('app_idempotencia')->where('id', $id)->delete();
            throw $e;
        }
        if ($resposta->isSuccessful()) {
            DB::table('app_idempotencia')->where('id', $id)->update(['updated_at' => now(),
                'resposta' => json_encode(['status' => $resposta->getStatusCode(), 'corpo' => json_decode((string) $resposta->getContent(), true)])]);
        } else {
            DB::table('app_idempotencia')->where('id', $id)->delete();
        }

        return $resposta;
    }

    private function repetida(?object $feita, string $corpo): JsonResponse
    {
        if ($feita !== null && $feita->hash_corpo !== $corpo) {
            return response()->json(['message' => 'Esta chave já foi usada com outros dados. Mande uma chave nova.'], 409);
        }
        $r = $feita?->resposta ? json_decode((string) $feita->resposta, true) : null;
        if ($r === null && $feita?->updated_at !== null && now()->diffInMinutes($feita->updated_at, true) >= self::PRESA_MINUTOS) {
            // O servidor parou no meio: pode ter gravado ou não. Repetir por conta própria faria a venda sair duas vezes.
            return response()->json(['message' => 'A primeira chamada com esta chave foi interrompida e pode ter gravado. Confira se o registro existe; se não existir, mande de novo com uma chave nova.',
                'interrompida' => true], 409);
        }
        if ($r === null) {
            return response()->json(['message' => 'A primeira chamada com esta chave ainda está gravando. Tente de novo em instantes.'], 409);
        }

        return response()->json($r['corpo'], (int) $r['status'], ['Idempotency-Replayed' => 'true']);
    }
}

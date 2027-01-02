<?php

declare(strict_types=1);

namespace App\Services\Sells;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Venda sem internet no caixa (US-SELL-054) — o lado do servidor.
 *
 * O navegador gera uma chave por venda (`offline_uuid`) no momento em que ela é
 * finalizada sem rede, e reenvia o MESMO payload até receber resposta. Aqui:
 *  - `jaRecebida` devolve a venda já gravada com aquela chave (o reenvio vira no-op);
 *  - `registrar` grava a chave DENTRO da transação da venda. O UNIQUE da tabela
 *    garante que dois reenvios simultâneos não gravam duas vendas: o segundo insert
 *    falha, a transação inteira volta (sem venda e sem baixa de estoque) e o
 *    próximo reenvio cai em `jaRecebida`.
 *
 * Não recalcula nada: o total, os pagamentos e o estoque seguem o store() de sempre.
 * Tier 0: toda leitura e escrita leva o business_id explícito.
 */
final class VendaOffline
{
    public static function habilitado(int $businessId): bool
    {
        // UC-VLOJ-368: a empresa liga sozinha pela chave da loja; a configuração do servidor segue valendo.
        if (self::pelaLoja($businessId)) {
            return true;
        }
        if (! config('sells.offline.enabled')) {
            return false;
        }

        $empresas = (array) config('sells.offline.business_ids', []);

        return empty($empresas) || in_array($businessId, $empresas, true);
    }

    /** UC-VLOJ-549: a fila na tela, a marca do envio e a anotação são da chave da loja, e não da configuração do servidor. */
    public static function pelaLoja(int $businessId): bool
    {
        return app(\App\Services\Loja\RegrasDaLoja::class)->ligada($businessId, 'venda_sem_internet');
    }

    /** Chave da venda offline, ou null se a flag está desligada ou a chave é inválida. */
    public static function chave(Request $request, int $businessId): ?string
    {
        $uuid = (string) $request->input('offline_uuid', '');

        return $uuid !== '' && Str::isUuid($uuid) && self::habilitado($businessId) ? $uuid : null;
    }

    /**
     * Chave do envio COM internet (`envio_uuid`). A venda segue o caminho normal, com todas as conferências; a chave só
     * fica anotada. Se a rede caiu no meio e o caixa reenviar pela fila, `jaRecebida` acha esta venda e nada se repete.
     */
    public static function chaveDoEnvio(Request $request, int $businessId): ?string
    {
        $uuid = (string) $request->input('envio_uuid', '');

        return $uuid !== '' && ! $request->filled('offline_uuid') && Str::isUuid($uuid)
            && (self::pelaLoja($businessId) || app(\App\Services\Loja\FrenteDeCaixa::class)->veioDaqui($businessId, $request->only('origem_tela'))) ? $uuid : null;
    }

    public static function jaRecebida(int $businessId, string $uuid): ?int
    {
        $id = DB::table('vendas_offline_recebidas')
            ->where('business_id', $businessId)
            ->where('offline_uuid', $uuid)
            ->value('transaction_id');

        return $id ? (int) $id : null;
    }

    public static function registrar(int $businessId, string $uuid, int $transactionId, ?string $vendidaEm): void
    {
        DB::table('vendas_offline_recebidas')->insert([
            'business_id'    => $businessId,
            'offline_uuid'   => $uuid,
            'transaction_id' => $transactionId,
            'vendida_em'     => (self::feitaEm(request()) ?? ($vendidaEm ? \Illuminate\Support\Carbon::createFromTimestamp((int) strtotime($vendidaEm), date_default_timezone_get()) : null))?->format('Y-m-d H:i:s'),
            'created_at'     => now(),
            'updated_at'     => now(),
        ]);
    }

    /**
     * Quando a venda guardada foi feita, no relógio do SERVIDOR: agora menos o tempo que ela esperou na fila (UC-VLOJ-713).
     * O tempo de espera é o mesmo em qualquer fuso e com o relógio adiantado. Nulo = a data veio escolhida pela pessoa, ou a
     * venda já estava na fila antes de o navegador mandar o tempo: segue a data do envio.
     */
    public static function feitaEm(Request $request): ?\Illuminate\Support\Carbon
    {
        $espera = $request->input('offline_ha_segundos');
        if (! $request->filled('offline_uuid') || ! is_numeric($espera)) {
            return null;
        }

        return now()->subSeconds(max(0, min((int) $espera, self::ESPERA_MAXIMA)));
    }

    /**
     * Venda feita COM internet numa tela que abriu da cópia guardada (UC-VLOJ-821): a data que ela traz é a do dia da cópia.
     * Se a pessoa não escolheu a data, vale a hora do servidor. Nulo = a venda de sempre, com a data da tela.
     */
    public static function horaDaTelaGuardada(Request $request, int $businessId): ?\Illuminate\Support\Carbon
    {
        return $request->boolean('data_automatica') && self::chaveDoEnvio($request, $businessId) !== null ? now() : null;
    }

    /** 90 dias: mais que isso é relógio do computador trocado, não venda esperando internet. */
    private const ESPERA_MAXIMA = 90 * 86400;

    /** Resposta para o reenvio do caixa: JSON simples, sem redirect. */
    public static function resposta(bool $sucesso, ?int $transactionId, string $msg, bool $duplicada = false): array
    {
        return [
            'success'        => $sucesso ? 1 : 0,
            'msg'            => $msg,
            'transaction_id' => $transactionId,
            'duplicada'      => $duplicada,
        ];
    }
}

<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Models\NfeLocalEmissor;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Modules\NfeBrasil\Services\NfeService;
use RuntimeException;

/**
 * A nota de teste vai sempre para a homologação da SEFAZ, seja qual for o ambiente da empresa, e leva a marca
 * `metadata.teste`. A marca vale para tudo o que vier depois dela (cancelar, corrigir, retransmitir).
 *
 * Três travas, uma depois da outra: a série 889 é só de teste, então a numeração de verdade não anda; o pedido
 * é recusado se tiver venda, então estoque, Financeiro e cliente não são tocados; e, na última linha antes de
 * enviar, `conferir()` lê o ambiente da conexão e do XML assinado e recusa se um deles não for homologação.
 */
final class NotaDeTeste
{
    /** Última das séries da empresa: de 890 em diante são reservadas (MOC, campo `serie`). */
    public const SERIE = '889';

    public const HOMOLOGACAO = 2;

    /**
     * @param array<string,mixed> $dados
     * @return array<string,mixed> o pedido com o ambiente, a série e a marca de teste, que quem chama não escolhe
     */
    public static function preparar(int $businessId, array $dados): array
    {
        if (! FuncoesDoFiscal::ligada($businessId, 'notas_de_teste')) {
            throw new RuntimeException('As notas de teste estão desligadas nesta empresa.');
        }
        if (isset($dados['transaction_id'])) {
            throw new RuntimeException('Nota de teste não sai de venda.');
        }
        if (self::serieEmUso($businessId)) {
            throw new RuntimeException('Esta empresa usa a série ' . self::SERIE . ' nas notas de verdade. As notas de teste não podem usar a mesma.');
        }

        return [
            'serie' => self::SERIE,
            'emit' => ['ambiente' => self::HOMOLOGACAO] + (array) ($dados['emit'] ?? []),
            'metadata' => ['teste' => true] + (array) ($dados['metadata'] ?? []),
        ] + array_diff_key($dados, ['numero' => 1, 'location_id' => 1]);
    }

    public static function eh(?NfeEmissao $e): bool
    {
        return $e !== null && (((array) ($e->metadata ?? []))['teste'] ?? null) === true;
    }

    /** O que muda no emitente para falar da nota com a SEFAZ: na de teste, o ambiente. @return array<string,int> */
    public static function emitente(NfeEmissao $e): array
    {
        return self::eh($e) ? ['ambiente' => self::HOMOLOGACAO] : [];
    }

    /** Marca que o evento da nota guarda, para não aparecer em tela nem relatório. @return array<string,bool> */
    public static function marca(NfeEmissao $e): array
    {
        return self::eh($e) ? ['teste' => true] : [];
    }

    /** A faixa é da série de teste quando já saiu nota de teste nela. */
    public static function serie(int $businessId, string $modelo, string $serie): bool
    {
        return $serie === self::SERIE && NfeEmissao::withoutGlobalScopes() // SUPERADMIN: roda em fila sem sessão; empresa explícita no where.
            ->where('business_id', $businessId)->where('modelo', $modelo)->where('serie', $serie)->where('metadata->teste', true)->exists();
    }

    /**
     * Última trava antes da SEFAZ. `$configJson` é o que a conexão usa; `$xml`, o que vai ser enviado.
     *
     * @throws RuntimeException e nada é enviado
     */
    public static function conferir(string $configJson, ?string $xml = null): void
    {
        $daConexao = (int) (json_decode($configJson, true)['tpAmb'] ?? 0);
        $doXml = $xml === null ? [] : (preg_match_all('/<(?:\w+:)?tpAmb>\s*(\d)\s*</', $xml, $m) ? array_unique($m[1]) : ['0']);
        if ($daConexao !== self::HOMOLOGACAO || ($xml !== null && $doXml !== [(string) self::HOMOLOGACAO])) {
            throw new RuntimeException('Nota de teste a caminho da produção: nada foi enviado.');
        }
    }

    private static function serieEmUso(int $businessId): bool
    {
        $b = DB::table('business')->where('id', $businessId)->first();
        if (NfeService::serieDoNegocio($b, '55') === self::SERIE || NfeService::serieDoNegocio($b, '65') === self::SERIE) {
            return true;
        }
        // SUPERADMIN: a série de teste vale para a empresa do argumento, também fora de sessão (comando); o where a fixa.
        if (NfeEmissao::withoutGlobalScopes()->withTrashed()->where('business_id', $businessId)->where('serie', self::SERIE)->whereNull('metadata->teste')->exists()) {
            return true;
        }

        // SUPERADMIN: mesma razão, empresa fixada no where.
        return Schema::hasTable('nfe_locais_emissores') && NfeLocalEmissor::withoutGlobalScopes()->where('business_id', $businessId)->get()
            ->contains(fn (NfeLocalEmissor $l) => $l->seriePara('55') === self::SERIE || $l->seriePara('65') === self::SERIE);
    }
}

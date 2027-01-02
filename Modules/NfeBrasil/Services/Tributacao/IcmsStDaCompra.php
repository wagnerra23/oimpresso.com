<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Tributacao;

use App\Support\BR\CodigoDaCidade;
use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Models\NfeDfeEvento;
use Modules\NfeBrasil\Models\NfeDfeRecebido;

/**
 * O que as notas dos fornecedores dizem sobre o ICMS-ST de um NCM (UC-NFTR-119). Antes de perguntar ao contador se o
 * imposto já veio retido, o sistema olha o CST ou CSOSN que o fornecedor declarou. Só lê.
 */
final class IcmsStDaCompra
{
    public const MESES = 12;

    /** Fim do CFOP de venda do fornecedor. Devolução, remessa, brinde e transferência não provam nada. */
    private const VENDA = ['101', '102', '103', '104', '105', '106', '116', '117', '118', '119', '120', '401', '402', '403', '404', '405'];

    /** ICMS-ST cobrado nesta nota: vale também quando o fornecedor é de outro estado. */
    private const COBRADO = ['10', '30', '70', '201', '202', '203'];

    /** ICMS-ST recolhido antes, para o estado do fornecedor: só serve se for o mesmo estado. */
    private const RETIDO_ANTES = ['60', '500'];

    private const SEM_ST = ['00', '20', '40', '41', '50', '51', '101', '102', '103', '300', '400'];

    /**
     * @param list<string> $ncms
     * @return array<string,array{resposta:string,notas:int}> por NCM; resposta: retido, sem ou misto. NCM sem prova não vem.
     */
    public static function de(int $businessId, array $ncms, string $uf): array
    {
        $cUf = (string) (CodigoDaCidade::ESTADOS[$uf] ?? '');
        $votos = [];
        $itens = DB::table('nfe_dfe_itens as i')->join('nfe_dfe_recebidos as d', fn ($j) => $j->on('d.id', '=', 'i.dfe_recebido_id')->on('d.business_id', '=', 'i.business_id'))
            ->where('i.business_id', $businessId)->whereIn('i.ncm', $ncms)->whereNotNull('i.cst_csosn')
            ->where('d.data_emissao', '>=', now()->subMonths(self::MESES))
            ->whereNotIn('d.status_manifestacao', [NfeDfeRecebido::STATUS_DESCONHECIDA, NfeDfeRecebido::STATUS_NAO_REALIZADA])
            ->whereNotExists(fn ($q) => $q->from('nfe_dfe_eventos as e')->whereColumn('e.dfe_recebido_id', 'd.id')->whereColumn('e.business_id', 'd.business_id')
                ->where('e.tipo', NfeDfeEvento::TIPO_CANCELADA_PELO_FORNECEDOR))
            ->get(['i.ncm', 'i.cfop', 'i.cst_csosn', 'i.icms_valor', 'i.dfe_recebido_id', 'd.chave_44']);
        foreach ($itens as $i) {
            $voto = self::voto((string) $i->cfop, self::codigo((string) $i->cst_csosn, $i->icms_valor !== null), $cUf !== '' && str_starts_with((string) $i->chave_44, $cUf));
            if ($voto !== null) {
                $votos[(string) $i->ncm][$voto][(int) $i->dfe_recebido_id] = true;
            }
        }

        return array_map(fn (array $v): array => [
            'resposta' => count($v) > 1 ? 'misto' : (string) array_key_first($v),
            'notas' => count(array_replace(...array_values($v))),
        ], $votos);
    }

    private static function voto(string $cfop, string $codigo, bool $mesmoEstado): ?string
    {
        if (! in_array($cfop[0] ?? '', ['5', '6'], true) || ! in_array(substr($cfop, 1), self::VENDA, true)) {
            return null;
        }
        if (in_array($codigo, self::COBRADO, true)) {
            return 'retido';
        }
        if (! $mesmoEstado) {
            return null; // sem ST na nota de fora não quer dizer que o nosso estado não cobre
        }

        return match (true) {
            in_array($codigo, self::RETIDO_ANTES, true) => 'retido',
            in_array($codigo, self::SEM_ST, true) => 'sem',
            default => null,
        };
    }

    /**
     * O leitor da nota grava o CST com a origem na frente (0 + 60 = 060) e o CSOSN como veio. "500" pode ser os dois:
     * com ICMS destacado é origem 5 e CST 00; sem, é o CSOSN de imposto já retido.
     */
    private static function codigo(string $c, bool $destacado): string
    {
        $csosn = in_array($c, ['101', '102', '103', '201', '202', '203', '300', '400', '500', '900'], true);

        return strlen($c) === 3 && (! $csosn || ($c === '500' && $destacado)) ? substr($c, 1) : $c;
    }
}

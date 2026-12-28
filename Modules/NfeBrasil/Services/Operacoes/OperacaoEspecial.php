<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Operacoes;

use Modules\NfeBrasil\Services\Tributacao\IbsCbsDoItem;
use RuntimeException;

/**
 * As contas das notas que levam dado que a venda não tem: importação e Zona Franca. Só conta: não lê banco nem relógio.
 *
 * Importação (LC 87/1996, art. 13, V e § 1º): a base do ICMS é o valor aduaneiro mais o imposto de importação, o IPI, o
 * PIS, a COFINS, as despesas aduaneiras e o próprio ICMS. Os tributos vêm da declaração, item por item; daqui só sai o ICMS.
 * Zona Franca (Convênio ICM 65/1988): sem ICMS, com o valor dele descontado do preço. PIS e COFINS em zero (Lei 10.996/2004,
 * art. 2º) e IBS e CBS em zero (LC 214/2025, art. 445), com o que seria devido fora dela no grupo da tributação regular.
 */
final class OperacaoEspecial
{
    /** Estados das áreas de livre comércio; o Amazonas é a Zona Franca. */
    private const AREAS = ['AM' => '200022', 'AC' => '200024', 'AP' => '200024', 'RO' => '200024', 'RR' => '200024'];

    /**
     * @param array{dets:list<array<string,mixed>>,total:array<string,float>} $itens
     * @param list<array<string,mixed>> $pedidos com `extra` por item
     * @param array<string,string> $extra
     * @return array{dets:list<array<string,mixed>>,total:array<string,float>}
     */
    public static function importacao(array $itens, array $pedidos, array $extra, bool $normal, bool $fabricado): array
    {
        $di = self::declaracao($extra);
        $soma = array_fill_keys(['v_ii', 'v_ipi', 'v_pis', 'v_cofins', 'v_outro', 'v_bc_icms', 'v_icms', 'v_ibs', 'v_cbs'], 0.0);
        foreach ($itens['dets'] as $k => &$det) {
            $e = $pedidos[$k]['extra'] ?? [];
            $v = fn (string $campo): float => round(self::numero($e[$campo] ?? 0), 2);
            $aduaneiro = round((float) $det['vprod'], 2);
            [$ii, $ipi, $pis, $cofins, $despesas] = [$v('ii'), $v('ipi'), $v('pis'), $v('cofins'), $v('despesas')];
            $p = self::numero($e['icms'] ?? 0);
            if ($p <= 0 || $p >= 100) {
                throw new RuntimeException("Item {$det['xprod']}: informe a alíquota do ICMS da importação. Com ICMS diferido ou isento, quem diz como sai é o contador.");
            }
            $base = round(($aduaneiro + $ii + $ipi + $pis + $cofins + $despesas) / (1 - $p / 100), 2);
            $icms = round($base * $p / 100, 2);
            $outro = round($pis + $cofins + $despesas + $icms, 2);
            $pct = fn (float $valor, float $sobre): float => $sobre > 0 ? round($valor / $sobre * 100, 4) : 0.0;
            $ibscbs = self::ibsCbs($det['ibscbs'] ?? [], round($aduaneiro + $ii + $despesas, 2)); // LC 214/2025, art. 69
            $det = [
                'icms' => ['cst_csosn' => $normal ? '00' : '900', 'orig' => 1, 'vbc' => $base, 'picms' => $p, 'vicms' => $icms, 'pred_bc' => 0.0, 'st' => null],
                'ipi' => $ipi > 0 ? ['c_enq' => '999', 'cst' => $fabricado ? '00' : '49', 'vbc' => $aduaneiro + $ii, 'pipi' => $pct($ipi, $aduaneiro + $ii), 'vipi' => $ipi] : null,
                'ii' => ['vbc' => $aduaneiro, 'despesas' => $despesas, 'vii' => $ii],
                'pis' => ['cst' => '98', 'vbc' => $aduaneiro, 'ppis' => $pct($pis, $aduaneiro), 'vpis' => $pis],
                'cofins' => ['cst' => '98', 'vbc' => $aduaneiro, 'pcofins' => $pct($cofins, $aduaneiro), 'vcofins' => $cofins],
                'voutro' => $outro, 'difal' => null, 'cbenef' => null, 'ibscbs' => $ibscbs,
                'di' => $di + ['adicao' => (int) ($e['adicao'] ?? 1) ?: 1, 'item' => $k + 1, 'fabricante' => mb_substr(trim((string) ($e['fabricante'] ?? '')), 0, 60) ?: $di['exportador']],
            ] + $det;
            foreach (['v_ii' => $ii, 'v_ipi' => $ipi, 'v_pis' => $pis, 'v_cofins' => $cofins, 'v_outro' => $outro, 'v_bc_icms' => $base, 'v_icms' => $icms,
                'v_ibs' => (float) ($ibscbs['valor_ibs'] ?? 0), 'v_cbs' => (float) ($ibscbs['valor_cbs'] ?? 0)] as $c => $x) {
                $soma[$c] = round($soma[$c] + $x, 2);
            }
        }
        unset($det);
        $prod = (float) $itens['total']['v_prod'];
        $itens['total'] = $soma + ['v_prod' => $prod, 'v_nf' => round($prod + $soma['v_ii'] + $soma['v_ipi'] + $soma['v_outro'], 2)] + array_fill_keys(array_keys($itens['total']), 0.0);

        return $itens;
    }

    /**
     * O imposto dispensado é o da alíquota interestadual (Resolução do Senado 22/1989): 7% de quem sai do Sul e do Sudeste,
     * menos o Espírito Santo, e 12% dos outros.
     *
     * @param array{dets:list<array<string,mixed>>,total:array<string,float>} $itens
     * @return array{dets:list<array<string,mixed>>,total:array<string,float>}
     */
    public static function zonaFranca(array $itens, string $origem, string $uf, bool $normal): array
    {
        $classe = self::AREAS[$uf] ?? throw new RuntimeException('A venda para a Zona Franca vale para AM, AC, AP, RO e RR. O cliente é de outro estado.');
        if (! $normal) {
            throw new RuntimeException('No Simples, a venda para a Zona Franca não tem o desconto do ICMS. Emita como venda comum, com o contador.');
        }
        $aliquota = in_array($origem, ['SP', 'RJ', 'MG', 'PR', 'SC', 'RS'], true) ? 0.07 : 0.12;
        $desconto = 0.0;
        foreach ($itens['dets'] as &$det) {
            $icms = round(((float) $det['vprod'] - (float) ($det['vdesc'] ?? 0)) * $aliquota, 2);
            if (! in_array((int) ($det['icms']['orig'] ?? 0), [0, 3, 4, 5], true)) {
                throw new RuntimeException("{$det['xprod']}: o benefício é só para produto nacional, e este está cadastrado como importado.");
            }
            if (! empty($det['ipi'])) {
                throw new RuntimeException("{$det['xprod']}: produto com IPI sai com suspensão para a Zona Franca, e o enquadramento é do contador.");
            }
            $partes = $det['ibscbs']['partes'] ?? null;
            $base = round((float) $det['vprod'] - (float) ($det['vdesc'] ?? 0) - $icms, 2);
            $det = [
                'icms' => ['cst_csosn' => '40', 'orig' => (int) ($det['icms']['orig'] ?? 0), 'vbc' => 0.0, 'picms' => 0.0, 'vicms' => 0.0, 'pred_bc' => 0.0, 'st' => null,
                    'xml' => ['vICMSDeson' => number_format($icms, 2, '.', ''), 'motDesICMS' => '7', 'indDeduzDeson' => '1']],
                'pis' => ['cst' => '06', 'vbc' => 0.0, 'ppis' => 0.0, 'vpis' => 0.0],
                'cofins' => ['cst' => '06', 'vbc' => 0.0, 'pcofins' => 0.0, 'vcofins' => 0.0],
                'difal' => null,
                'ibscbs' => ($partes['base'] ?? null) === null ? ($det['ibscbs'] ?? []) : self::ibsCbsZero($partes, $base, $classe),
            ] + $det;
            $desconto = round($desconto + $icms, 2);
        }
        unset($det);
        $t = $itens['total'];
        $itens['total'] = ['v_bc_icms' => 0.0, 'v_icms' => 0.0, 'v_pis' => 0.0, 'v_cofins' => 0.0, 'v_ibs' => 0.0, 'v_cbs' => 0.0, 'v_icms_uf_dest' => 0.0, 'v_fcp_uf_dest' => 0.0,
            'v_icms_deson' => $desconto, 'v_nf' => round((float) $t['v_nf'] - $desconto, 2)] + $t;

        return $itens;
    }

    /** @param array<string,float|null> $p @return array<string,mixed> */
    private static function ibsCbsZero(array $p, float $base, string $classe): array
    {
        $regular = IbsCbsDoItem::campos('000', $base, ['uf' => (float) $p['p_uf'], 'mun' => (float) $p['p_mun'], 'cbs' => (float) $p['p_cbs']]);
        $zero = IbsCbsDoItem::campos('200', $base, ['uf' => (float) $p['p_uf'], 'mun' => (float) $p['p_mun'], 'cbs' => (float) $p['p_cbs'], 'red' => 1.0]);

        return ['cst' => '200', 'cst_cbs' => '200', 'c_class_trib' => $classe, 'vbc' => $base, 'partes' => $zero['ibs_cbs'], 'regular' => ['cst' => '000', 'classe' => '000001', 'v_cbs' => $regular['valor_cbs']] + $regular['ibs_cbs']]
            + array_intersect_key($zero, array_flip(['aliquota_ibs', 'aliquota_cbs', 'valor_ibs', 'valor_cbs']));
    }

    /** O mesmo CST e as mesmas alíquotas da regra, sobre a base da importação. @param array<string,mixed> $i @return array<string,mixed> */
    private static function ibsCbs(array $i, float $base): array
    {
        $p = $i['partes'] ?? null;
        if (empty($i['cst']) || ($p['base'] ?? null) === null) {
            return $i;
        }
        $novo = IbsCbsDoItem::campos((string) $i['cst'], $base, ['uf' => (float) $p['p_uf'], 'mun' => (float) $p['p_mun'], 'cbs' => (float) $p['p_cbs'], 'red' => (float) $p['red']]);

        return ['vbc' => $base, 'partes' => $novo['ibs_cbs']] + array_intersect_key($novo, array_flip(['aliquota_ibs', 'aliquota_cbs', 'valor_ibs', 'valor_cbs'])) + $i;
    }

    /** @param array<string,string> $e @return array{numero:string,data:string,local:string,uf:string,desembaraco:string,via:int,afrmm:float,exportador:string} */
    private static function declaracao(array $e): array
    {
        $numero = strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', $e['di_numero'] ?? ''));
        if ($numero === '' || strlen($numero) > 15) {
            throw new RuntimeException('Informe o número da DI ou da Duimp, com até 15 letras e números.');
        }
        $via = (int) ($e['di_via'] ?? 0);
        if ($via < 1 || $via > 13) {
            throw new RuntimeException('Informe o meio de transporte da importação: 1 marítimo, 4 aéreo, 7 rodoviário.');
        }
        $afrmm = round(self::numero($e['di_afrmm'] ?? 0), 2);

        return ['numero' => $numero, 'data' => self::dia($e['di_data'] ?? '', 'registro da declaração'), 'local' => mb_substr(self::obrigatorio($e, 'di_local', 'o local do desembaraço'), 0, 60),
            'uf' => self::uf($e['di_uf'] ?? '', 'do desembaraço'), 'desembaraco' => self::dia($e['di_desembaraco'] ?? '', 'desembaraço'), 'via' => $via, 'afrmm' => $afrmm,
            'exportador' => mb_substr(self::obrigatorio($e, 'di_exportador', 'o código do exportador na declaração'), 0, 60)];
    }

    /** @param array<string,string> $e */
    public static function obrigatorio(array $e, string $campo, string $nome): string
    {
        $v = trim((string) ($e[$campo] ?? ''));

        return $v !== '' ? $v : throw new RuntimeException("Informe {$nome}.");
    }

    public static function uf(string $v, string $de): string
    {
        $v = strtoupper(trim($v));

        return preg_match('/^(A[CLMP]|BA|CE|DF|ES|GO|M[AGST]|P[ABEIR]|R[JNORS]|S[CEP]|TO)$/', $v) === 1 ? $v : throw new RuntimeException("Informe o estado {$de}, com duas letras.");
    }

    private static function dia(string $v, string $de): string
    {
        $v = trim($v);
        $d = \DateTimeImmutable::createFromFormat(str_contains($v, '/') ? '!d/m/Y' : '!Y-m-d', $v);

        return $d !== false && in_array($v, [$d->format('d/m/Y'), $d->format('Y-m-d')], true) ? $d->format('Y-m-d') : throw new RuntimeException("Informe a data do {$de} (dia/mês/ano).");
    }

    /** "1.234,56" e "1234.56" valem o mesmo. */
    private static function numero(mixed $v): float
    {
        $v = trim((string) $v);

        return max(0.0, (float) (str_contains($v, ',') ? str_replace(['.', ','], ['', '.'], $v) : $v));
    }
}

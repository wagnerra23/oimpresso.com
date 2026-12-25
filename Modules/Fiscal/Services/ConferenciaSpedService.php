<?php

declare(strict_types=1);

namespace Modules\Fiscal\Services;

/**
 * As notas do mês contra o arquivo do SPED, antes de entregar. Os dois lados saem de fontes diferentes: a
 * nota, do XML autorizado; o arquivo, do gerador. Só lê, e não libera a trava do download.
 */
final class ConferenciaSpedService
{
    /** coluna do relatório das notas => posição no C100 (Guia Prático, bloco C) */
    private const CAMPOS = ['Valor' => 11, 'Base ICMS' => 20, 'ICMS' => 21, 'ICMS ST' => 23, 'IPI' => 24, 'PIS' => 25, 'COFINS' => 26];

    public function __construct(
        private readonly ConferenciaDoMesService $notas,
        private readonly SpedIcmsIpiGeneratorService $sped,
    ) {}

    /**
     * @return array{notas:int,no_sped:int,diferencas:list<array{nota:string,chave:string,problema:string,campos:list<array{campo:string,nota:float,sped:float}>}>}
     */
    public function conferir(int $businessId, int $ano, int $mes): array
    {
        $sped = $this->c100($this->sped->gerar($businessId, $ano, $mes));
        $notas = $this->notas->notas($businessId, sprintf('%04d-%02d', $ano, $mes));
        $diferencas = [];
        $vistas = [];

        foreach ($notas as $n) {
            $chave = (string) $n['Chave'];
            $vistas[$chave] = true;
            $nome = "{$n['Modelo']} {$n['Número']}, série {$n['Série']}";
            $c = $sped[$chave] ?? null;
            $cancelada = $n['Situação'] === 'Cancelada';
            if ($c === null) {
                $diferencas[] = self::diferenca($nome, $chave, $cancelada ? 'Nota cancelada que não está no SPED' : 'Nota que não está no SPED');
                continue;
            }
            if ($cancelada !== ($c['situacao'] === '02')) {
                $diferencas[] = self::diferenca($nome, $chave, $cancelada ? 'Cancelada na SEFAZ e normal no SPED' : 'Autorizada na SEFAZ e cancelada no SPED');
                continue;
            }
            if ($cancelada) {
                continue; // cancelada vai ao SPED sem valores
            }
            $campos = [];
            foreach (self::CAMPOS as $campo => $_) {
                if (abs((float) $n[$campo] - $c[$campo]) >= 0.005) {
                    $campos[] = ['campo' => $campo, 'nota' => (float) $n[$campo], 'sped' => $c[$campo]];
                }
            }
            if ($campos !== []) {
                $diferencas[] = self::diferenca($nome, $chave, 'Valor diferente', $campos);
            }
        }
        foreach (array_diff_key($sped, $vistas) as $chave => $c) {
            $diferencas[] = self::diferenca("Nota {$c['numero']}, série {$c['serie']}", (string) $chave, 'Está no SPED e não nas notas do mês');
        }

        return ['notas' => count($notas), 'no_sped' => count($sped), 'diferencas' => $diferencas];
    }

    /** @return array<string,array<string,mixed>> por chave */
    private function c100(string $arquivo): array
    {
        $r = [];
        foreach (preg_split('/\r\n|\n/', $arquivo) ?: [] as $linha) {
            $c = explode('|', trim($linha, '|'));
            if ($c[0] !== 'C100') {
                continue;
            }
            $valores = array_map(fn (int $i): float => (float) str_replace(',', '.', $c[$i] ?? '0'), self::CAMPOS);
            $r[$c[8] ?? ''] = $valores + ['situacao' => $c[5] ?? '', 'serie' => $c[6] ?? '', 'numero' => $c[7] ?? ''];
        }

        return $r;
    }

    /**
     * @param list<array{campo:string,nota:float,sped:float}> $campos
     * @return array{nota:string,chave:string,problema:string,campos:list<array{campo:string,nota:float,sped:float}>}
     */
    private static function diferenca(string $nota, string $chave, string $problema, array $campos = []): array
    {
        return ['nota' => $nota, 'chave' => $chave, 'problema' => $problema, 'campos' => $campos];
    }
}

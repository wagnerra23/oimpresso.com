<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use Modules\Financeiro\Services\DreService;

/** Consultas sobre as linhas do resultado: os números são os da tela do resultado, lidos do mesmo lugar (US-FIN-105). */
abstract class ConsultaDoResultado extends Consulta
{
    /** @return array<string, array{rotulo: string, centavos: int}> seção e conta => o que a tela mostra no mês */
    public static function linhas(int $biz, string $mes): array
    {
        $saida = [];
        $secao = '';
        foreach (app(DreService::class)->montar($biz, 'mes', $mes)['linhas'] as $l) {
            $conta = ($l['type'] ?? '') === 'i';
            $secao = $conta ? $secao : (string) $l['label'];
            $saida[$conta ? "{$secao} › {$l['label']}" : $secao] = ['rotulo' => $conta ? '   '.$l['label'] : $secao, 'centavos' => self::centavos($l['v'])];
        }

        return $saida;
    }

    /** @return list<string> */
    public function permissoes(): array
    {
        return ['financeiro.relatorios.view'];
    }

    /** @return list<array{id: string, texto: string}> as linhas do template da tela, sem as contas */
    protected static function secoes(): array
    {
        return array_values(array_map(fn (array $t) => ['id' => (string) $t['dre_linha'], 'texto' => (string) $t['label']],
            array_filter(DreService::DRE_TEMPLATE, fn (array $t) => $t['type'] === 'h')));
    }
}

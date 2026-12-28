<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

/**
 * O que perguntar em cada tipo de visita (US-COMVIS-062). As perguntas são iguais em todas as empresas: a resposta que
 * falta aparece antes de concluir, para o técnico não voltar por esquecimento.
 */
final class RoteiroDaVisita
{
    public const TIPOS = [
        'fachada' => 'Fachada', 'luminoso' => 'Luminoso ou letreiro', 'vitrine' => 'Vitrine', 'veiculo' => 'Veículo',
        'interna' => 'Sinalização interna', 'outro' => 'Outro',
    ];

    /** A ida de um chamado que ainda não tem OS. Nasce em Manutenção, por isso não é opção ao marcar visita. */
    public const MANUTENCAO = 'manutencao';

    public static function nome(string $tipo): string
    {
        return $tipo === self::MANUTENCAO ? 'Manutenção' : (self::TIPOS[$tipo] ?? $tipo);
    }

    /** @var array<string, array{0: string, 1: 'texto'|'numero'|'sim_nao'|list<string>}> */
    private const PERGUNTAS = [
        'superficie' => ['Superfície', ['alvenaria', 'metal', 'vidro', 'madeira', 'gesso', 'outra']],
        'altura_do_chao_m' => ['Altura do chão, em metros', 'numero'],
        'energia_no_ponto' => ['Tem ponto de energia no lugar?', 'sim_nao'],
        'acesso' => ['Como a equipe chega (escada, andaime, munck, calçada estreita)', 'texto'],
        'retirar_antigo' => ['Tem material antigo para retirar?', 'sim_nao'],
        'horario_permitido' => ['Horário em que pode instalar', 'texto'],
        'estado_da_pintura' => ['Estado da pintura', ['boa', 'riscada', 'repintada', 'descascando']],
        'lado_do_vidro' => ['Aplica por dentro ou por fora do vidro', ['por dentro', 'por fora']],
    ];

    private const POR_TIPO = [
        'fachada' => ['superficie', 'altura_do_chao_m', 'acesso', 'retirar_antigo', 'energia_no_ponto', 'horario_permitido'],
        'luminoso' => ['superficie', 'altura_do_chao_m', 'energia_no_ponto', 'acesso', 'retirar_antigo', 'horario_permitido'],
        'vitrine' => ['lado_do_vidro', 'retirar_antigo', 'horario_permitido'],
        'veiculo' => ['estado_da_pintura', 'retirar_antigo'],
        'interna' => ['superficie', 'horario_permitido'],
        'outro' => ['superficie', 'acesso'],
        self::MANUTENCAO => [],
    ];

    /** @return list<array{chave: string, pergunta: string, opcoes: 'texto'|'numero'|'sim_nao'|list<string>}> */
    public static function perguntas(string $tipo): array
    {
        return array_map(fn (string $c) => ['chave' => $c, 'pergunta' => self::PERGUNTAS[$c][0], 'opcoes' => self::PERGUNTAS[$c][1]], self::POR_TIPO[$tipo] ?? self::POR_TIPO['outro']);
    }

    /**
     * Só as respostas deste tipo, no formato certo. Resposta vazia apaga a anterior.
     *
     * @param  array<string, mixed>  $respostas
     * @return array<string, string|float|bool|null>
     *
     * @throws \DomainException resposta fora das opções
     */
    public static function limpar(string $tipo, array $respostas): array
    {
        $saida = [];
        foreach (self::perguntas($tipo) as ['chave' => $c, 'pergunta' => $p, 'opcoes' => $o]) {
            if (! array_key_exists($c, $respostas)) {
                continue;
            }
            $v = $respostas[$c];
            if ($v === null || (is_string($v) && trim($v) === '')) {
                $saida[$c] = null;

                continue;
            }
            $saida[$c] = match (true) {
                $o === 'numero' => is_numeric($v) && (float) $v >= 0 && (float) $v < 1000 ? round((float) $v, 2) : throw new \DomainException("{$p}: use um número."),
                $o === 'sim_nao' => filter_var($v, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? throw new \DomainException("{$p}: responda sim ou não."),
                is_array($o) => in_array($v, $o, true) ? $v : throw new \DomainException("{$p}: escolha uma das opções."),
                default => mb_substr(trim((string) $v), 0, 255),
            };
        }

        return $saida;
    }

    /** @param array<string, mixed> $respostas @return list<string> as perguntas ainda sem resposta */
    public static function faltam(string $tipo, array $respostas): array
    {
        return array_values(array_map(fn ($q) => $q['pergunta'], array_filter(self::perguntas($tipo), fn ($q) => ($respostas[$q['chave']] ?? null) === null)));
    }
}

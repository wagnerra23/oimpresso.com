<?php

declare(strict_types=1);

namespace Modules\Fisio\Services\Questionarios;

use Modules\Fisio\Services\ConfiguracaoClinica;

/**
 * O que cada clínica escolheu nos questionários (US-FISIO-011), em `fisio_settings`:
 *  - `questionarios_ativos`: quais a clínica usa (ausente = todos os do produto);
 *  - `questionario_texto.<codigo>`: o texto da versão brasileira validada que o profissional colou,
 *    com a confirmação de que é o original, quem confirmou e quando.
 *
 * O texto é da clínica e de quem confirmou: o sistema só confere se está completo (todas as frases,
 * os rótulos da LEFS, o enunciado da PSFS) e guarda uma impressão digital dele junto de cada resposta.
 * Tudo por `business_id` explícito (ADR 0093).
 */
final class QuestionariosDaClinica
{
    public const CHAVE_ATIVOS = 'questionarios_ativos';

    public const PREFIXO_TEXTO = 'questionario_texto.';

    public function __construct(private readonly ConfiguracaoClinica $config) {}

    /**
     * @return array{textos: array<string, array<string, mixed>>, ativos: list<string>|null}
     */
    public function doBusiness(int $businessId): array
    {
        $codigos = array_keys(CatalogoQuestionarios::todos());
        $chaves = [self::CHAVE_ATIVOS, ...array_map(fn (string $c) => self::PREFIXO_TEXTO.$c, $codigos)];
        $valores = $this->config->varias($businessId, $chaves);

        $textos = [];
        foreach ($codigos as $c) {
            $t = $valores[self::PREFIXO_TEXTO.$c] ?? null;
            if (is_array($t)) {
                $textos[$c] = $t;
            }
        }
        $ativos = $valores[self::CHAVE_ATIVOS] ?? null;

        return ['textos' => $textos, 'ativos' => is_array($ativos) ? array_values(array_map('strval', $ativos)) : null];
    }

    /**
     * Grava o texto que o profissional colou e confirmou. Devolve o erro (o que falta) ou null.
     *
     * @param  array{instrucao?: string|null, itens?: array<int|string, string|null>, opcoes?: array<int|string, string|null>|null, ancoras?: list<string|null>|null}  $dados
     */
    public function gravarTexto(int $businessId, string $codigo, array $dados, int $userId, string $nome): ?string
    {
        $texto = [
            'instrucao' => self::limpo($dados['instrucao'] ?? null),
            'itens' => self::porNumero($dados['itens'] ?? []),
            'opcoes' => isset($dados['opcoes']) ? self::porNumero($dados['opcoes']) : null,
            'ancoras' => isset($dados['ancoras']) ? array_map(fn ($a) => self::limpo($a) ?? '', $dados['ancoras']) : null,
        ];
        if (($erro = CatalogoQuestionarios::faltaNoTexto($codigo, $texto)) !== null) {
            return $erro;
        }

        $texto += [
            'conferido_por' => $nome,
            'conferido_por_id' => $userId,
            'conferido_em' => now()->toDateString(),
            'impressao' => self::impressao($texto),
        ];
        $this->config->gravar($businessId, self::PREFIXO_TEXTO.$codigo, $texto, $userId);

        return null;
    }

    /** Tira o texto: o questionário volta a não ir pelo link (o que já foi respondido fica). */
    public function removerTexto(int $businessId, string $codigo, int $userId): void
    {
        $this->config->gravar($businessId, self::PREFIXO_TEXTO.$codigo, null, $userId);
    }

    /** @param  list<string>  $ativos */
    public function gravarAtivos(int $businessId, array $ativos, int $userId): void
    {
        $this->config->gravar($businessId, self::CHAVE_ATIVOS, array_values(array_unique($ativos)), $userId);
    }

    /**
     * Impressão digital do texto (sha256 curto): vai junto da resposta, para saber depois com qual
     * texto o paciente respondeu, mesmo que a clínica troque o texto.
     *
     * @param  array<string, mixed>  $texto
     */
    public static function impressao(array $texto): string
    {
        $base = ['instrucao' => $texto['instrucao'] ?? null, 'itens' => $texto['itens'] ?? [], 'opcoes' => $texto['opcoes'] ?? null, 'ancoras' => $texto['ancoras'] ?? null];

        return substr(hash('sha256', (string) json_encode($base, JSON_UNESCAPED_UNICODE)), 0, 16);
    }

    private static function limpo(mixed $v): ?string
    {
        $s = trim((string) ($v ?? ''));

        return $s === '' ? null : mb_substr($s, 0, 1000);
    }

    /**
     * @param  array<int|string, mixed>  $lista
     * @return array<int, string>
     */
    private static function porNumero(array $lista): array
    {
        $out = [];
        foreach ($lista as $n => $v) {
            if (is_numeric($n) && ($s = self::limpo($v)) !== null) {
                $out[(int) $n] = $s;
            }
        }
        ksort($out);

        return $out;
    }
}

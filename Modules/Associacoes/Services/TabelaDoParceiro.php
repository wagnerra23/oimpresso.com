<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\ParceiroExame;

/**
 * Tabela de preços do parceiro colada de uma vez (US-ASSOC-050), em vez de uma linha por especialidade.
 *
 * Cada linha: procedimento, preço da associação e, opcional, preço particular. Separador: tab (colado
 * da planilha), ponto e vírgula ou barra vertical. Vírgula NÃO separa coluna: é o decimal.
 *
 * Preço (regra mestre de valor, proibicoes.md): lido em pt-BR, sem ambiguidade.
 *  - com vírgula: vírgula é o decimal e ponto é milhar ("1.234,56" = 1234.56; "400,00" = 400);
 *  - sem vírgula: ponto só é milhar quando seguido de grupos de 3 dígitos ("1.200" = 1200);
 *    caso contrário é decimal ("400.5" = 400.5);
 *  - "R$" e espaços são ignorados; texto, negativo ou acima do teto vira erro DAQUELA linha.
 * Com qualquer linha com erro, nada é gravado: a tela mostra a prévia com os erros e o que muda.
 *
 * Procedimento que já existe no mesmo parceiro e associação é ATUALIZADO (só os preços), não duplicado:
 * a prévia mostra o preço de antes e o de depois.
 */
final class TabelaDoParceiro
{
    public const MAX_LINHAS = 300;

    private const TETO = 99999999;

    public function __construct(private readonly DescontosDaAssociacao $descontos) {}

    /**
     * @return array{linhas: list<array{linha: int, exame: string, preco_desconto: float, preco_particular: float|null}>, erros: list<string>}
     */
    public static function ler(string $texto): array
    {
        $linhas = [];
        $erros = [];
        $brutas = preg_split('/\r\n|\r|\n/', trim($texto)) ?: [];
        foreach ($brutas as $i => $bruta) {
            $n = $i + 1;
            if (trim($bruta) === '') {
                continue;
            }
            $cols = array_map('trim', preg_split('/\t|;|\|/', $bruta) ?: []);
            $exame = $cols[0] ?? '';
            $desconto = self::preco($cols[1] ?? '');
            // Cabeçalho na 1ª linha ("Procedimento; Preço associação; ..."): pula.
            if ($n === 1 && $desconto === false && preg_match('/pre[çc]o|valor/iu', $cols[1] ?? '') === 1) {
                continue;
            }
            if ($exame === '' || mb_strlen($exame) > 191) {
                $erros[] = "Linha {$n}: informe o procedimento (até 191 letras).";

                continue;
            }
            if ($desconto === false || $desconto === null) {
                $erros[] = "Linha {$n}: o preço da associação não é um valor válido.";

                continue;
            }
            $particular = self::preco($cols[2] ?? '');
            if ($particular === false) {
                $erros[] = "Linha {$n}: o preço particular não é um valor válido.";

                continue;
            }
            $linhas[] = ['linha' => $n, 'exame' => $exame, 'preco_desconto' => $desconto, 'preco_particular' => $particular];
        }
        if (count($linhas) > self::MAX_LINHAS) {
            $erros[] = 'São no máximo '.self::MAX_LINHAS.' linhas por vez.';
        }
        if ($linhas === [] && $erros === []) {
            $erros[] = 'Cole pelo menos uma linha: procedimento, preço da associação e, se quiser, preço particular.';
        }

        return ['linhas' => $linhas, 'erros' => $erros];
    }

    /** null = vazio; false = inválido. */
    public static function preco(string $s): float|false|null
    {
        $s = trim(str_ireplace('R$', '', $s));
        $s = preg_replace('/\s+/u', '', $s) ?? '';
        if ($s === '') {
            return null;
        }
        if (str_contains($s, ',')) {
            if (! preg_match('/^\d{1,3}(\.\d{3})*,\d{1,2}$|^\d+,\d{1,2}$/', $s)) {
                return false;
            }
            $s = str_replace(['.', ','], ['', '.'], $s);
        } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $s)) {
            $s = str_replace('.', '', $s);
        } elseif (! preg_match('/^\d+(\.\d{1,2})?$/', $s)) {
            return false;
        }
        $v = round((float) $s, 2);

        return $v > self::TETO ? false : $v;
    }

    /**
     * O que a tabela colada vai fazer, sem gravar: cada linha com o preço atual (se já existe) e o novo.
     *
     * @return array{linhas: list<array<string, mixed>>, erros: list<string>, criar: int, atualizar: int}
     */
    public function previa(Associacao $associacao, string $parceiro, string $texto): array
    {
        $lido = self::ler($texto);
        $atuais = $this->atuais($associacao, $parceiro);
        $linhas = array_map(function (array $l) use ($atuais) {
            $a = $atuais[mb_strtolower($l['exame'])] ?? null;

            return $l + [
                'acao' => $a === null ? 'criar' : 'atualizar',
                'antes_desconto' => $a?->preco_desconto !== null ? (float) $a->preco_desconto : null,
                'antes_particular' => $a?->preco_particular !== null ? (float) $a->preco_particular : null,
            ];
        }, $lido['linhas']);

        return [
            'linhas' => $linhas,
            'erros' => $lido['erros'],
            'criar' => count(array_filter($linhas, fn ($l) => $l['acao'] === 'criar')),
            'atualizar' => count(array_filter($linhas, fn ($l) => $l['acao'] === 'atualizar')),
        ];
    }

    /**
     * Grava a tabela. Lê de novo o texto no servidor (a prévia não é confiada); com erro, não grava nada.
     *
     * @return array{criados: int, atualizados: int, erros: list<string>}
     */
    public function gravar(Associacao $associacao, string $parceiro, string $tipo, bool $exigeAprovacao, string $texto, int $userId): array
    {
        $lido = self::ler($texto);
        if ($lido['erros'] !== []) {
            return ['criados' => 0, 'atualizados' => 0, 'erros' => $lido['erros']];
        }
        $atuais = $this->atuais($associacao, $parceiro);
        $criados = 0;
        $atualizados = 0;
        foreach ($lido['linhas'] as $l) {
            $a = $atuais[mb_strtolower($l['exame'])] ?? null;
            if ($a !== null) {
                $a->forceFill(['preco_desconto' => $l['preco_desconto'], 'preco_particular' => $l['preco_particular'], 'tipo' => $tipo, 'exige_aprovacao' => $exigeAprovacao])->save();
                $atualizados++;

                continue;
            }
            $novo = $this->descontos->salvar($associacao, [
                'parceiro' => $parceiro, 'tipo' => $tipo, 'exame' => $l['exame'],
                'preco_desconto' => $l['preco_desconto'], 'preco_particular' => $l['preco_particular'],
                'exige_aprovacao' => $exigeAprovacao,
            ], $userId);
            $atuais[mb_strtolower($l['exame'])] = $novo;
            $criados++;
        }

        return ['criados' => $criados, 'atualizados' => $atualizados, 'erros' => []];
    }

    /** @return array<string, ParceiroExame> procedimentos já cadastrados do parceiro, pela chave em minúsculas */
    private function atuais(Associacao $associacao, string $parceiro): array
    {
        $out = [];
        ParceiroExame::withoutGlobalScopes() // SUPERADMIN: a associação já foi alcançada pela empresa da sessão; filtra pela empresa dela.
            ->where('business_id', (int) $associacao->business_id)
            ->where('associacao_id', (int) $associacao->id)
            ->where('parceiro', trim($parceiro))
            ->get()->each(function (ParceiroExame $p) use (&$out) {
                $out[mb_strtolower((string) $p->exame)] ??= $p;
            });

        return $out;
    }
}

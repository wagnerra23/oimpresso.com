<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Gerente;

use Carbon\CarbonImmutable;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\GastoDeIa;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\IaDoTrabalhador;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\RelatorioDoTrabalho;
use Modules\Forja\Services\Motor\ResumoDaManha;

/**
 * Pedir uma mudança num artefato (UC-JUNICA-61): a IA refaz a versão atual a partir do pedido do dono
 * e o resultado vira uma versão nova, de origem "mudanca". A anterior continua.
 *
 * A IA só pode tirar, reordenar, filtrar ou renomear o que já está no arquivo (ADR 0496: a IA escreve,
 * os números vêm dos dados). A conferência é desta classe, não da IA: célula que não existia na versão
 * atual, linha a mais ou número na frase que não está no arquivo derrubam a mudança inteira, e o
 * arquivo fica como estava. Conta no teto de gasto de IA do dia ({@see GastoDeIa}).
 *
 * Tier 0 (ADR 0093): a versão é lida e gravada com o `business_id` explícito.
 */
final class MudancaNoArtefato
{
    public const MAX_TABELAS = 5;

    public const MAX_COLUNAS = 12;

    public const MAX_TITULO = 120;

    public function __construct(
        private readonly ArtefatosDoDono $artefatos,
        private readonly IaDoTrabalhador $ia,
        private readonly GastoDeIa $gasto,
    ) {}

    /**
     * @return array{ok: bool, mensagem: string}
     */
    public function aplicar(int $businessId, int $artefatoId, string $pedido, ?int $userId, CarbonImmutable $agora): array
    {
        $atual = $this->artefatos->versaoAtual($businessId, $artefatoId);
        if ($atual === null) {
            return ['ok' => false, 'mensagem' => 'Não achei mais o arquivo.'];
        }
        if (! $this->ia->disponivel()) {
            return ['ok' => false, 'mensagem' => 'A IA está fora agora. O arquivo ficou como estava.'];
        }
        if (! $this->gasto->cabe($businessId, $agora)) {
            return ['ok' => false, 'mensagem' => 'Cheguei ao limite de uso da IA de hoje. O arquivo ficou como estava.'];
        }
        $base = $atual['relatorio'];
        $arquivo = ['frase' => (string) ($base['frase'] ?? ''), 'tabelas' => array_values((array) ($base['tabelas'] ?? []))];
        $r = $this->ia->mudar($businessId, $pedido, $arquivo);
        if ($r === null) {
            return ['ok' => false, 'mensagem' => 'A IA não respondeu. O arquivo ficou como estava.'];
        }
        $this->gasto->registrar($businessId, $agora, (float) $r['custo']);

        $tabelas = self::conferir($arquivo, $r['frase'], $r['tabelas'], ArtefatosDoDono::maxFrase($base));
        if ($tabelas === null) {
            return ['ok' => false, 'mensagem' => 'A mudança usaria um dado que não está no arquivo. Ficou como estava.'];
        }
        if ($r['frase'] === $arquivo['frase'] && $tabelas === self::comoTexto($arquivo['tabelas'])) {
            return ['ok' => false, 'mensagem' => 'Não consegui fazer essa mudança só com o que está no arquivo. Ficou como estava.'];
        }

        $numero = $atual['numero'] + 1;
        $this->artefatos->salvarVersao($businessId, $artefatoId, $numero, ArtefatosDoDono::MUDANCA, $userId, [
            ...$base, 'frase' => $r['frase'], 'tabelas' => $tabelas, 'numeros' => [], 'redigido_por' => 'ia', 'barrado' => false,
        ], $agora);

        return ['ok' => true, 'mensagem' => "Salvei como versão {$numero} em Artefatos."];
    }

    /**
     * As tabelas da IA, em texto, se só usam o que está no arquivo; null quando não.
     *
     * @param  array{frase: string, tabelas: list<array<string, mixed>>}  $arquivo
     * @return list<array{titulo: string, colunas: list<string>, linhas: list<list<string>>}>|null
     */
    public static function conferir(array $arquivo, string $frase, mixed $tabelas, int $maxFrase = RelatorioDoTrabalho::MAX_FRASE): ?array
    {
        if ($frase === '' || mb_strlen($frase) > $maxFrase || ! is_array($tabelas) || count($tabelas) > self::MAX_TABELAS) {
            return null;
        }
        $celulas = [];
        $linhasNoArquivo = 0;
        foreach (self::comoTexto($arquivo['tabelas']) as $t) {
            foreach ($t['linhas'] as $l) {
                $linhasNoArquivo++;
                foreach ($l as $c) {
                    $celulas[$c] = true;
                }
            }
        }
        if (! ResumoDaManha::numerosConferem($frase, $arquivo['frase']."\n".implode("\n", array_keys($celulas)))) {
            return null;
        }

        $saida = [];
        $linhas = 0;
        foreach ($tabelas as $t) {
            $colunas = is_array($t) && is_array($t['colunas'] ?? null) ? array_values($t['colunas']) : null;
            if ($colunas === null || $colunas === [] || count($colunas) > self::MAX_COLUNAS || ! is_array($t['linhas'] ?? null)) {
                return null;
            }
            $titulo = trim(is_scalar($t['titulo'] ?? null) ? (string) $t['titulo'] : '');
            $colunas = array_map(static fn ($c): string => trim(is_scalar($c) ? (string) $c : ''), $colunas);
            if (mb_strlen($titulo) > self::MAX_TITULO || array_filter($colunas, static fn (string $c): bool => $c === '' || mb_strlen($c) > self::MAX_TITULO) !== []) {
                return null;
            }
            $novas = [];
            foreach ($t['linhas'] as $l) {
                if (! is_array($l) || count($l) !== count($colunas) || ++$linhas > $linhasNoArquivo) {
                    return null;
                }
                $l = array_map(static fn ($c): string => trim(is_scalar($c) ? (string) $c : ''), array_values($l));
                foreach ($l as $c) {
                    if ($c !== '' && ! isset($celulas[$c])) {
                        return null;
                    }
                }
                $novas[] = $l;
            }
            $saida[] = ['titulo' => $titulo, 'colunas' => $colunas, 'linhas' => $novas];
        }

        return $saida;
    }

    /**
     * @param  array<array-key, mixed>  $tabelas
     * @return list<array{titulo: string, colunas: list<string>, linhas: list<list<string>>}>
     */
    private static function comoTexto(array $tabelas): array
    {
        $texto = static fn ($v): string => trim(is_scalar($v) ? (string) $v : '');

        return array_map(static fn ($t): array => [
            'titulo'  => $texto(((array) $t)['titulo'] ?? ''),
            'colunas' => array_map($texto, array_values((array) (((array) $t)['colunas'] ?? []))),
            'linhas'  => array_map(static fn ($l): array => array_map($texto, array_values((array) $l)), array_values((array) (((array) $t)['linhas'] ?? []))),
        ], array_values($tabelas));
    }
}

<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Modules\ComunicacaoVisual\Entities\Orcamento;

/**
 * Orçamento de gráfica pedido na conversa da Jana (RUNBOOK-tela-unica, etapa 7) — a parte da
 * Comunicação Visual: achar no catálogo DESTA empresa o material e os acabamentos que o dono falou,
 * calcular pelo {@see OrcamentoCalculator} e, só depois do sim dele, gravar pelo {@see OrcamentoGravador}.
 *
 * REGRA MESTRE de valor: nenhum número vem da IA além de medidas e quantidades. O preço por m² é
 * lido do cadastro (`comvis_materiais.preco_venda_m2`) com `business_id` explícito e entra no
 * Calculator como preço do item, como no app das lojas (AppOrcamentoRapidoController): o Calculator
 * nunca faz o lookup de Material pelo escopo da sessão, que não filtra nada sem sessão (fila, CLI).
 * Mínimo por peça, perda, emenda e acabamentos seguem a regra do Calculator, também por empresa.
 *
 * Área falada ("10 m² de adesivo") vira uma peça de `área × 1 m`, quantidade 1: a conta por m² é a
 * mesma; o mínimo por peça e a emenda passam a valer para essa peça única (o cartão avisa).
 *
 * Tier 0 (ADR 0093): material e acabamento de outra empresa não são achados; nada aqui lê a sessão.
 */
class OrcamentoPelaConversa
{
    public const LIMITE_ITENS = 10;

    /** Medida em metros aceita da conversa (a coluna é decimal 8,3). */
    public const MEDIDA_MAXIMA = 9999.0;

    public const QUANTIDADE_MAXIMA = 99999;

    /** Quantos nomes do catálogo a pergunta mostra quando não acha ou acha vários. */
    private const NOMES_NA_PERGUNTA = 6;

    public function __construct(
        private readonly OrcamentoCalculator $calculator,
        private readonly OrcamentoGravador $gravador,
    ) {}

    /**
     * Acha no catálogo da empresa os itens falados. Volta a pergunta quando falta algo ou há dúvida.
     *
     * @param  list<array<string, mixed>>  $itens  material (nome), largura_m/altura_m ou area_m2, quantidade, acabamentos (nomes)
     * @return array{ok: true, itens: list<array<string, mixed>>}|array{ok: false, pergunta: string}
     */
    public function resolver(int $businessId, array $itens): array
    {
        if ($businessId <= 0) {
            throw new InvalidArgumentException('business_id obrigatório no orçamento pela conversa.');
        }
        if ($itens === []) {
            return self::pergunta('Diga o que vai no orçamento: o material, a medida (largura × altura em metros, ou a área em m²) e a quantidade.');
        }
        if (count($itens) > self::LIMITE_ITENS) {
            return self::pergunta('Pela conversa eu monto até '.self::LIMITE_ITENS.' itens. Para mais, use a tela de orçamento da Comunicação Visual.');
        }
        if (! Schema::hasTable('comvis_materiais')) {
            return self::pergunta('A Comunicação Visual ainda não tem o catálogo de materiais nesta instalação.');
        }

        $materiais = DB::table('comvis_materiais')
            ->where('business_id', $businessId)
            ->where('ativo', true)
            ->whereNull('deleted_at')
            ->orderBy('nome')
            ->get(['id', 'nome', 'preco_venda_m2'])
            ->map(fn ($m) => ['id' => (int) $m->id, 'nome' => (string) $m->nome, 'preco' => (float) $m->preco_venda_m2])
            ->all();
        $acabamentos = Schema::hasTable('cv_acabamentos')
            ? DB::table('cv_acabamentos')
                ->where('business_id', $businessId)
                ->where('ativo', true)
                ->whereNull('deleted_at')
                ->orderBy('nome')
                ->get(['id', 'nome'])
                ->map(fn ($a) => ['id' => (int) $a->id, 'nome' => (string) $a->nome])
                ->all()
            : [];
        if ($materiais === []) {
            return self::pergunta('Sua empresa ainda não tem material cadastrado na Comunicação Visual. Cadastre o material com o preço por m² e peça de novo.');
        }

        $saida = [];
        foreach (array_values($itens) as $n => $item) {
            $item = is_array($item) ? $item : [];
            $rotulo = count($itens) > 1 ? 'No item '.($n + 1).': ' : '';

            $falado = trim((string) ($item['material'] ?? ''));
            if ($falado === '') {
                return self::pergunta($rotulo.'qual é o material? Os que tenho: '.self::nomes($materiais).'.');
            }
            $achados = self::procurar($materiais, $falado);
            if ($achados === []) {
                return self::pergunta($rotulo.'não achei o material "'.$falado.'" no seu catálogo. Os que tenho: '.self::nomes($materiais).'.');
            }
            if (count($achados) > 1) {
                return self::pergunta($rotulo.'achei mais de um material para "'.$falado.'": '.self::nomes($achados).'. Qual deles?');
            }
            $material = $achados[0];
            if ($material['preco'] <= 0) {
                return self::pergunta($rotulo.'o material "'.$material['nome'].'" está sem preço por m² no cadastro. Ajuste o preço e peça de novo.');
            }

            $quantidade = self::quantidade($item['quantidade'] ?? null);
            if ($quantidade === null) {
                return self::pergunta($rotulo.'a quantidade precisa ser um número inteiro de 1 a '.self::QUANTIDADE_MAXIMA.'.');
            }

            $largura = self::medida($item['largura_m'] ?? null);
            $altura = self::medida($item['altura_m'] ?? null);
            $area = self::medida($item['area_m2'] ?? null);
            $porArea = false;
            if ($largura === null || $altura === null) {
                if ($area === null) {
                    return self::pergunta($rotulo.'faltou a medida de "'.$material['nome'].'": diga largura × altura em metros (ex.: 3 x 1,5) ou a área em m².');
                }
                [$largura, $altura, $porArea] = [$area, 1.0, true];
            }

            $acab = [];
            foreach ((array) ($item['acabamentos'] ?? []) as $pedido) {
                $nome = trim(is_array($pedido) ? (string) ($pedido['nome'] ?? '') : (string) $pedido);
                if ($nome === '') {
                    continue;
                }
                $doCatalogo = self::procurar($acabamentos, $nome);
                if ($doCatalogo === []) {
                    return self::pergunta($rotulo.'não achei o acabamento "'.$nome.'" no seu catálogo'.($acabamentos !== [] ? '. Os que tenho: '.self::nomes($acabamentos) : '').'.');
                }
                if (count($doCatalogo) > 1) {
                    return self::pergunta($rotulo.'achei mais de um acabamento para "'.$nome.'": '.self::nomes($doCatalogo).'. Qual deles?');
                }
                $qtdAcab = is_array($pedido) && isset($pedido['quantidade']) ? self::medida($pedido['quantidade']) : null;
                $acab[] = ['acabamento_id' => $doCatalogo[0]['id'], 'nome' => $doCatalogo[0]['nome'], 'quantidade' => $qtdAcab];
            }

            $descricao = trim((string) ($item['descricao'] ?? ''));
            $saida[] = [
                'material_id' => $material['id'],
                'material'    => $material['nome'],
                'descricao'   => mb_substr($descricao !== '' ? $descricao : $material['nome'], 0, 255),
                'largura_m'   => $largura,
                'altura_m'    => $altura,
                'quantidade'  => $quantidade,
                'por_area'    => $porArea,
                'acabamentos' => $acab,
            ];
        }

        return ['ok' => true, 'itens' => $saida];
    }

    /**
     * Calcula AGORA, com o preço do cadastro de agora, os itens já resolvidos. É chamado ao montar o
     * cartão, ao conferir o sim e ao gravar: o hash do resultado diz se algo mudou no caminho.
     *
     * @param  list<array<string, mixed>>  $itens  saída de {@see resolver}
     * @return array<string, mixed> saída do OrcamentoCalculator
     *
     * @throws InvalidArgumentException material saiu do cadastro, sem preço, ou medida inválida
     */
    public function calcular(int $businessId, ?int $clienteId, ?int $vendedorId, array $itens, ?string $observacoes = null): array
    {
        if ($businessId <= 0) {
            throw new InvalidArgumentException('business_id obrigatório no orçamento pela conversa.');
        }
        $ids = array_values(array_unique(array_map(fn (array $i): int => (int) ($i['material_id'] ?? 0), $itens)));
        $precos = DB::table('comvis_materiais')
            ->where('business_id', $businessId)
            ->where('ativo', true)
            ->whereNull('deleted_at')
            ->whereIn('id', $ids)
            ->pluck('preco_venda_m2', 'id')
            ->map(fn ($v) => (float) $v)
            ->all();

        $paraCalculo = [];
        foreach ($itens as $i) {
            $preco = $precos[(int) ($i['material_id'] ?? 0)] ?? null;
            if ($preco === null) {
                throw new InvalidArgumentException('O material "'.($i['material'] ?? '').'" saiu do cadastro da empresa.');
            }
            if ($preco <= 0) {
                throw new InvalidArgumentException('O material "'.($i['material'] ?? '').'" está sem preço por m² no cadastro.');
            }
            $paraCalculo[] = [
                'material_id'       => (int) $i['material_id'],
                'descricao'         => (string) $i['descricao'],
                'largura_m'         => (float) $i['largura_m'],
                'altura_m'          => (float) $i['altura_m'],
                'quantidade'        => (int) $i['quantidade'],
                'preco_unitario_m2' => $preco,
                'acabamentos'       => array_map(
                    fn (array $a): array => array_filter(['acabamento_id' => (int) $a['acabamento_id'], 'quantidade' => $a['quantidade'] ?? null], fn ($v) => $v !== null),
                    (array) ($i['acabamentos'] ?? []),
                ),
            ];
        }

        return $this->calculator->calcular([
            'data_emissao'  => now()->toDateString(),
            'data_validade' => null,
            'contato_id'    => $clienteId,
            'vendedor_id'   => $vendedorId,
            'observacoes'   => $observacoes,
            'itens'         => $paraCalculo,
        ], $businessId);
    }

    /**
     * Grava o orçamento JÁ calculado, em rascunho (nada é enviado ao cliente, sem link de aceite).
     * Idempotente pela marca nas observações: a mesma marca não grava duas vezes.
     *
     * @param  array<string, mixed>  $calculado  saída de {@see calcular}, com `observacoes` = a marca
     * @return array{id: int, numero: string, total: float, ja_existia: bool}
     */
    public function gravar(int $businessId, array $calculado, string $marca): array
    {
        $ja = $this->jaGravado($businessId, $marca);
        if ($ja !== null) {
            return $ja + ['ja_existia' => true];
        }
        $calculado['observacoes'] = $marca;
        $orc = $this->gravador->gravar($businessId, $calculado, 'rascunho');

        return ['id' => (int) $orc->id, 'numero' => (string) $orc->numero, 'total' => (float) $orc->total, 'ja_existia' => false];
    }

    /** @return array{id: int, numero: string, total: float}|null */
    public function jaGravado(int $businessId, string $marca): ?array
    {
        // SUPERADMIN: o escopo da CV lê a sessão (a gravação roda pela fila também); filtro explícito.
        $o = Orcamento::withoutGlobalScopes()
            ->where('business_id', $businessId)
            ->where('observacoes', $marca)
            ->first(['id', 'numero', 'total']);

        return $o === null ? null : ['id' => (int) $o->id, 'numero' => (string) $o->numero, 'total' => (float) $o->total];
    }

    /**
     * Itens do catálogo cujo nome tem TODAS as palavras faladas (palavra inteira, sem acento, plural
     * simples). Nome exato vence.
     *
     * @param  list<array{id: int, nome: string}>  $catalogo
     * @return list<array{id: int, nome: string}>
     */
    public static function procurar(array $catalogo, string $falado): array
    {
        $palavras = self::palavras($falado);
        if ($palavras === []) {
            return [];
        }
        $exatos = [];
        $parecidos = [];
        foreach ($catalogo as $c) {
            $doNome = self::palavras($c['nome']);
            if ($doNome === $palavras) {
                $exatos[] = $c;

                continue;
            }
            if (array_diff($palavras, $doNome) === []) {
                $parecidos[] = $c;
            }
        }

        return $exatos !== [] ? $exatos : $parecidos;
    }

    /** @return list<string> palavras sem acento, sem "de/da/do" e no singular simples */
    public static function palavras(string $texto): array
    {
        $t = Str::lower(Str::ascii($texto));
        $t = (string) preg_replace('/[^a-z0-9]+/', ' ', $t);
        $saida = [];
        foreach (explode(' ', trim($t)) as $p) {
            if ($p === '' || in_array($p, ['de', 'da', 'do', 'das', 'dos', 'em', 'e', 'com', 'o', 'a'], true)) {
                continue;
            }
            if (mb_strlen($p) > 3 && str_ends_with($p, 's')) {
                $p = substr($p, 0, -1);
            }
            if (! in_array($p, $saida, true)) {
                $saida[] = $p;
            }
        }
        sort($saida);

        return $saida;
    }

    /** Medida em metros (número ou texto com vírgula ou ponto, até 3 casas), ou null se inválida. */
    public static function medida(mixed $v): ?float
    {
        if (is_int($v) || is_float($v)) {
            $f = (float) $v;
        } elseif (is_string($v) && preg_match('/^\s*\d{1,4}(?:[.,]\d{1,3})?\s*$/', $v) === 1) {
            $f = (float) str_replace(',', '.', trim($v));
        } else {
            return null;
        }
        $f = round($f, 3, PHP_ROUND_HALF_UP);

        return $f > 0 && $f <= self::MEDIDA_MAXIMA ? $f : null;
    }

    /** Quantidade inteira; vazia = 1. */
    private static function quantidade(mixed $v): ?int
    {
        if ($v === null || $v === '') {
            return 1;
        }
        if (is_float($v) && floor($v) === $v) {
            $v = (int) $v;
        }
        if (is_string($v) && preg_match('/^\s*\d{1,5}\s*$/', $v) === 1) {
            $v = (int) trim($v);
        }

        return is_int($v) && $v >= 1 && $v <= self::QUANTIDADE_MAXIMA ? $v : null;
    }

    /** @param  list<array{nome: string}>  $lista */
    private static function nomes(array $lista): string
    {
        $nomes = array_map(fn (array $c): string => $c['nome'], array_slice($lista, 0, self::NOMES_NA_PERGUNTA));

        return implode(', ', $nomes).(count($lista) > self::NOMES_NA_PERGUNTA ? ' e outros' : '');
    }

    /** @return array{ok: false, pergunta: string} */
    private static function pergunta(string $texto): array
    {
        return ['ok' => false, 'pergunta' => $texto];
    }
}

<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Gerente;

use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Modules\Forja\Entities\Motor\Trabalho;
use Modules\Forja\Services\Motor\Gerente\Receitas\MudarArtefatoReceita;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\RelatorioDoTrabalho;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\TrabalhoLongoReceita;

/**
 * Artefatos da tela única da Jana (UC-JUNICA-54, etapa 6): tudo o que ela terminou, o mais novo
 * primeiro. Um artefato é o resultado de uma tarefa longa feita (a frase e as tabelas que ficam no
 * cartão da tarefa) ou o que ela montou pela conversa a pedido (UC-JUNICA-63,
 * {@see ArtefatoDaConversa}), guardado como trabalho feito do tipo {@see self::TIPO_CONVERSA}.
 *
 * "Novo" vale até a pessoa abrir o artefato, e só para o que terminou nos últimos dias
 * ({@see self::DIAS_DE_NOVO}): o que já era velho quando Artefatos chegou não acende como novo.
 *
 * Corrigir e versões (UC-JUNICA-60): cada
 * correção salva uma versão nova em `forja_motor_artefato_versoes`; a versão 1, a da Jana, continua
 * no trabalho, intocada. Nada se apaga.
 *
 * Tier 0 (ADR 0093): toda leitura e escrita passa `business_id` explícito; artefato de outra
 * empresa não aparece nem se marca.
 */
final class ArtefatosDoDono
{
    /** Por quantos dias um artefato não aberto ainda conta como novo. */
    public const DIAS_DE_NOVO = 14;


    /** Tamanho máximo de uma célula corrigida. */
    public const MAX_CELULA = 200;

    private const VERSOES = 'forja_motor_artefato_versoes';

    /** Origens de uma versão: correção do dono ou mudança pedida à Jana (UC-JUNICA-61). */
    public const CORRECAO = 'correcao';

    public const MUDANCA = 'mudanca';

    private const NAO_BATE = 'A tabela mudou desde que você abriu. Abra o artefato de novo e corrija.';

    /** O que a Jana montou pela conversa (UC-JUNICA-63): trabalho já feito, fora de Tarefas. */
    public const TIPO_CONVERSA = 'artefato_conversa';

    /** Os tipos de trabalho que são artefato. */
    public const TIPOS = [TrabalhoLongoReceita::TIPO, self::TIPO_CONVERSA];

    /** Quantos artefatos a lista traz. */
    public const LIMITE = 50;

    /**
     * Ligado para toda empresa válida. As chaves por empresa (useJanaArtefatos, useJanaArtefatosCorrigir
     * e useJanaArtefatosMudanca) saíram por decisão [W] em 2026-12-17: "retire a chave e ligue para todos".
     */
    public static function ligada(int $businessId): bool
    {
        return $businessId > 0;
    }

    /** Corrigir e versões (UC-JUNICA-60): onde Artefatos vale. */
    public static function corrigirLigada(int $businessId): bool
    {
        return self::ligada($businessId);
    }

    /** Pedir uma mudança (UC-JUNICA-61): onde Artefatos vale; a IA no ar é conferida por quem chama. */
    public static function mudancaLigada(int $businessId): bool
    {
        return self::ligada($businessId);
    }

    /**
     * @return list<array{id: int, titulo: string, terminado_em: string|null, novo: bool, relatorio: array<string, mixed>}>
     */
    public function lista(int $businessId, CarbonImmutable $hoje): array
    {
        if ($businessId <= 0) {
            return [];
        }
        $corte = $hoje->subDays(self::DIAS_DE_NOVO)->startOfDay();

        return Trabalho::query()->where('business_id', $businessId)
            ->whereIn('tipo', self::TIPOS)
            ->where('estado', Trabalho::FEITO)
            ->orderByDesc('concluido_em')->orderByDesc('id')
            ->limit(self::LIMITE * 2)->get()
            ->filter(static fn (Trabalho $t): bool => is_array(((array) ($t->dados ?? []))['relatorio'] ?? null))
            ->take(self::LIMITE)
            ->map(static function (Trabalho $t) use ($corte): array {
                $dados = (array) ($t->dados ?? []);

                return [
                    'id'           => (int) $t->id,
                    'titulo'       => (string) $t->titulo,
                    'terminado_em' => $t->concluido_em?->toIso8601String(),
                    'novo'         => ! isset($dados['artefato_aberto_em']) && $t->concluido_em !== null && $t->concluido_em->greaterThanOrEqualTo($corte),
                    'relatorio'    => (array) $dados['relatorio'],
                    'max_frase'    => self::maxFrase((array) $dados['relatorio']),
                ];
            })
            ->values()->all();
    }

    /** A pessoa abriu o artefato: deixa de ser novo. Devolve false quando não é artefato desta empresa. */
    public function marcarAberto(int $businessId, int $trabalhoId, CarbonImmutable $agora): bool
    {
        if ($businessId <= 0) {
            return false;
        }
        $t = Trabalho::query()->where('business_id', $businessId)->whereKey($trabalhoId)
            ->whereIn('tipo', self::TIPOS)->where('estado', Trabalho::FEITO)->first();
        if ($t === null) {
            return false;
        }
        $dados = (array) ($t->dados ?? []);
        // Já aberto antes: guarda a primeira vez, não a última.
        if (array_key_exists('artefato_aberto_em', $dados)) {
            return true;
        }
        $t->dados = [...$dados, 'artefato_aberto_em' => $agora->toIso8601String()];
        $t->save();

        return true;
    }

    /** Quantas letras cabem na frase: o texto montado pela conversa é maior que a frase da tarefa. */
    public static function maxFrase(array $relatorio): int
    {
        return ($relatorio['de_conversa'] ?? false) === true ? ArtefatoDaConversa::MAX_TEXTO : RelatorioDoTrabalho::MAX_FRASE;
    }

    /**
     * Guarda em Artefatos o que a Jana montou na resposta (UC-JUNICA-63), quando o pedido mandou
     * montar um arquivo. Uma vez por mensagem: a mesma resposta não vira dois arquivos. Devolve o
     * id e o nome, ou null quando a resposta não é arquivo.
     *
     * @return array{id: int, titulo: string}|null
     */
    public function guardarDaConversa(int $businessId, int $userId, int $mensagemId, string $pedido, string $resposta, CarbonImmutable $agora): ?array
    {
        if ($businessId <= 0 || $mensagemId <= 0 || ! self::ligada($businessId) || ! ArtefatoDaConversa::ehPedidoDeMontar($pedido)) {
            return null;
        }
        $relatorio = ArtefatoDaConversa::daResposta($resposta);
        if ($relatorio === null) {
            return null;
        }
        $titulo = ArtefatoDaConversa::titulo($pedido);
        $t = Trabalho::query()->where('business_id', $businessId)->firstOrCreate(
            ['business_id' => $businessId, 'chave' => 'mensagem:'.$mensagemId],
            [
                'user_id'      => $userId > 0 ? $userId : null,
                'origem'       => Trabalho::ORIGEM_CONVERSA,
                'origem_id'    => $mensagemId,
                'tipo'         => self::TIPO_CONVERSA,
                'titulo'       => $titulo,
                'pedido'       => mb_substr($pedido, 0, 2000),
                'estado'       => Trabalho::FEITO,
                'resultado'    => mb_substr((string) $relatorio['frase'], 0, 400),
                'passos'       => [],
                'dados'        => ['relatorio' => $relatorio],
                'concluido_em' => $agora,
            ],
        );

        return ['id' => (int) $t->id, 'titulo' => (string) $t->titulo];
    }

    /**
     * Põe em cada artefato da lista as versões (a 1 é a da Jana) e troca o resultado pela versão atual.
     *
     * @param  list<array<string, mixed>>  $lista
     * @return list<array<string, mixed>>
     */
    public function comVersoes(int $businessId, array $lista): array
    {
        if ($businessId <= 0 || $lista === []) {
            return $lista;
        }
        $salvas = DB::table(self::VERSOES)->where('business_id', $businessId)
            ->whereIn('trabalho_id', array_column($lista, 'id'))->orderBy('numero')
            ->get(['trabalho_id', 'numero', 'origem', 'relatorio', 'created_at'])->groupBy('trabalho_id');

        return array_map(static function (array $a) use ($salvas): array {
            $versoes = [['numero' => 1, 'origem' => 'jana', 'em' => $a['terminado_em'], 'relatorio' => $a['relatorio']]];
            foreach ($salvas->get($a['id'], collect()) as $v) {
                $versoes[] = [
                    'numero'    => (int) $v->numero,
                    'origem'    => (string) $v->origem,
                    'em'        => $v->created_at === null ? null : CarbonImmutable::parse((string) $v->created_at)->toIso8601String(),
                    'relatorio' => (array) json_decode((string) $v->relatorio, true),
                ];
            }
            $a['relatorio'] = $versoes[count($versoes) - 1]['relatorio'];
            $a['versoes'] = $versoes;

            return $a;
        }, $lista);
    }

    /**
     * Marca em cada artefato que dá para pedir mudança e qual pedido ainda está sendo feito.
     *
     * @param  list<array<string, mixed>>  $lista
     * @return list<array<string, mixed>>
     */
    public function comMudancas(int $businessId, array $lista): array
    {
        $andando = [];
        if ($businessId > 0 && $lista !== []) {
            foreach (Trabalho::query()->where('business_id', $businessId)->where('tipo', MudarArtefatoReceita::TIPO)
                ->whereIn('estado', [Trabalho::TRABALHANDO, Trabalho::PRECISA_DE_VOCE])->orderBy('id')->get(['pedido', 'dados']) as $m) {
                $andando[(int) (((array) ($m->dados ?? []))['artefato_id'] ?? 0)] = (string) $m->pedido;
            }
        }

        return array_map(static fn (array $a): array => [...$a, 'pedir_mudanca' => true, 'mudando' => $andando[$a['id']] ?? null], $lista);
    }

    /**
     * O dono corrigiu a frase e as células da versão atual: vira uma versão nova; a anterior fica.
     * Colunas e número de linhas não mudam por aqui. Devolve o número da versão nova, 0 quando nada
     * mudou e null quando não é artefato desta empresa.
     *
     * @param  array{frase?: mixed, tabelas?: mixed}  $novo
     *
     * @throws \InvalidArgumentException com a frase para a pessoa
     */
    public function corrigir(int $businessId, int $trabalhoId, int $userId, array $novo, CarbonImmutable $agora): ?int
    {
        $atual = $this->versaoAtual($businessId, $trabalhoId);
        if ($atual === null) {
            return null;
        }
        $base = $atual['relatorio'];
        $numero = $atual['numero'] + 1;

        $frase = trim((string) (is_scalar($novo['frase'] ?? null) ? $novo['frase'] : ''));
        if ($frase === '') {
            throw new \InvalidArgumentException('A frase não pode ficar vazia.');
        }
        if (mb_strlen($frase) > self::maxFrase($base)) {
            throw new \InvalidArgumentException('A frase passou de '.self::maxFrase($base).' letras.');
        }
        [$tabelas, $mudou] = self::celulasCorrigidas((array) ($base['tabelas'] ?? []), $novo['tabelas'] ?? []);
        if (! $mudou && $frase === trim((string) ($base['frase'] ?? ''))) {
            return 0;
        }

        // Os números foram mudados à mão: a ligação "de onde veio cada número" deixa de valer.
        $this->salvarVersao($businessId, $trabalhoId, $numero, self::CORRECAO, $userId, [...$base, 'frase' => $frase, 'tabelas' => $tabelas, 'numeros' => [], 'redigido_por' => 'dono', 'barrado' => false], $agora);

        return $numero;
    }

    /**
     * A versão de agora de um artefato desta empresa (a 1 é a da Jana); null quando não é artefato dela.
     *
     * @return array{numero: int, relatorio: array<string, mixed>}|null
     */
    public function versaoAtual(int $businessId, int $trabalhoId): ?array
    {
        $t = $businessId <= 0 ? null : Trabalho::query()->where('business_id', $businessId)->whereKey($trabalhoId)
            ->whereIn('tipo', self::TIPOS)->where('estado', Trabalho::FEITO)->first();
        $original = $t === null ? null : (((array) ($t->dados ?? []))['relatorio'] ?? null);
        if (! is_array($original)) {
            return null;
        }
        $ultima = DB::table(self::VERSOES)->where('business_id', $businessId)->where('trabalho_id', $trabalhoId)
            ->orderByDesc('numero')->first(['numero', 'relatorio']);

        return $ultima === null
            ? ['numero' => 1, 'relatorio' => $original]
            : ['numero' => (int) $ultima->numero, 'relatorio' => (array) json_decode((string) $ultima->relatorio, true)];
    }

    /**
     * Grava uma versão nova (só acrescenta). O número é único por artefato: quem chegar depois com o
     * mesmo número recebe a frase para tentar de novo.
     *
     * @param  array<string, mixed>  $relatorio
     *
     * @throws \InvalidArgumentException
     */
    public function salvarVersao(int $businessId, int $trabalhoId, int $numero, string $origem, ?int $userId, array $relatorio, CarbonImmutable $agora): void
    {
        try {
            DB::table(self::VERSOES)->insert([
                'business_id' => $businessId,
                'trabalho_id' => $trabalhoId,
                'numero'      => $numero,
                'origem'      => $origem,
                'user_id'     => $userId !== null && $userId > 0 ? $userId : null,
                'relatorio'   => json_encode($relatorio, JSON_UNESCAPED_UNICODE),
                'created_at'  => $agora->toDateTimeString(),
            ]);
        } catch (QueryException) {
            throw new \InvalidArgumentException('Outra versão foi salva agora. Abra o artefato de novo e tente outra vez.');
        }
    }

    /**
     * As células recebidas, no formato da versão atual. A célula igual guarda o valor de antes (o
     * número continua número na planilha).
     *
     * @param  array<int, mixed>  $tabelas
     * @return array{0: array<int, mixed>, 1: bool}
     */
    private static function celulasCorrigidas(array $tabelas, mixed $recebidas): array
    {
        $recebidas = is_array($recebidas) ? array_values($recebidas) : [];
        if (count($recebidas) !== count($tabelas)) {
            throw new \InvalidArgumentException(self::NAO_BATE);
        }
        $mudou = false;
        foreach (array_values($tabelas) as $i => $tab) {
            $linhas = array_values((array) ($tab['linhas'] ?? []));
            $novas = is_array($recebidas[$i]) ? array_values($recebidas[$i]) : [];
            if (count($novas) !== count($linhas)) {
                throw new \InvalidArgumentException(self::NAO_BATE);
            }
            foreach ($linhas as $y => $linha) {
                $linha = array_values((array) $linha);
                $nova = is_array($novas[$y]) ? array_values($novas[$y]) : [];
                if (count($nova) !== count($linha)) {
                    throw new \InvalidArgumentException(self::NAO_BATE);
                }
                foreach ($linha as $x => $antes) {
                    $depois = trim(is_scalar($nova[$x]) ? (string) $nova[$x] : '');
                    if (mb_strlen($depois) > self::MAX_CELULA) {
                        throw new \InvalidArgumentException('Uma célula passou de '.self::MAX_CELULA.' letras.');
                    }
                    if ($depois !== trim(is_scalar($antes) ? (string) $antes : '')) {
                        $linha[$x] = $depois;
                        $mudou = true;
                    }
                }
                $linhas[$y] = $linha;
            }
            $tabelas[$i]['linhas'] = $linhas;
        }

        return [$tabelas, $mudou];
    }
}

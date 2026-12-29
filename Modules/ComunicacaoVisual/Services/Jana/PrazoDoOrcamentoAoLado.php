<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services\Jana;

use App\Contracts\Jana\PreencheAoLado;
use App\Services\Jana\RascunhosAoLado;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Http\Controllers\OrcamentoController;
use Modules\ComunicacaoVisual\Http\Middleware\ComunicacaoVisualLiberado;

/**
 * A Jana propõe o prazo de entrega e o desconto de um orçamento já gravado, e a pessoa salva na calculadora ao
 * lado da conversa (`/comunicacao-visual?orcamento={id}`) · UC-JUNICA-34/35/36.
 *
 * Mesma regra do Salvar da calculadora (`OrcamentoController::update`): quem cria orçamento, pacote da
 * empresa ativo, orçamento ainda editável (`EDITAVEIS`) e sem OS; prazo a partir de hoje (o Salvar manda
 * `data_emissao` = hoje e o prazo não pode ser antes dela). O prazo não muda o valor.
 *
 * O desconto é a entrada da calculadora, em reais (o campo "Desconto (R$)"). A Jana só propõe o número; o total
 * sai do `OrcamentoCalculator` na tela e o Salvar grava o total que a tela mostrou (UC-JUNICA-36). Não passa do
 * valor do orçamento sem desconto, para o total não ficar negativo, e não tem Desfazer depois de salvo.
 *
 * Nas peças a Jana muda só as entradas de uma peça que já existe, pela posição na calculadora: quantidade, largura
 * e altura (UC-JUNICA-36). Preço, acabamentos e total saem da conta de sempre; também sem Desfazer depois de salvo.
 * Peça e desconto no mesmo pedido não: o valor sem desconto muda com as peças.
 * Não grava nada: devolve a proposta. Tier 0 (ADR 0093): `business_id` explícito em toda consulta.
 */
final class PrazoDoOrcamentoAoLado implements PreencheAoLado
{
    public const TIPO = 'orcamento_grafica';

    public function tipo(): string
    {
        return self::TIPO;
    }

    public function campos(): string
    {
        return 'prazo: data de entrega prometida ao cliente, AAAA-MM-DD; desconto: valor em reais, como 50 ou 50,00 (não é porcentagem); '
            .'item_N_quantidade, item_N_largura, item_N_altura: a peça N do orçamento (1 é a primeira), quantidade inteira e medidas em metros, como 1,5';
    }

    /** "ORC-2026-00012" exato, ou só o número ("12", "orçamento 12"): vale se houver um orçamento só com ele. */
    public function achar(int $businessId, string $referencia): ?int
    {
        $ref = trim($referencia);
        if ($businessId <= 0 || $ref === '') {
            return null;
        }
        $base = fn () => DB::table('comvis_orcamentos')->where('business_id', $businessId)->whereNull('deleted_at');
        $exato = $base()->where('numero', mb_strtoupper($ref))->pluck('id');
        if ($exato->count() === 1) {
            return (int) $exato->first();
        }
        if (preg_match('/(\d{1,5})\s*$/', $ref, $m) !== 1) {
            return null;
        }
        $achados = $base()->where('numero', 'like', 'ORC-%-'.str_pad($m[1], 5, '0', STR_PAD_LEFT))->limit(2)->pluck('id');

        return $achados->count() === 1 ? (int) $achados->first() : null;
    }

    public function propor(Authorizable $usuario, int $businessId, int $id, array $pedido): array
    {
        $naoAchei = ['ok' => false, 'erro' => 'Não encontrei esse orçamento para você mudar.'];
        $pode = $usuario->can('superadmin') || $usuario->can('comvis.orcamento.create');
        if ($businessId <= 0 || $id <= 0 || ! $pode || ! ComunicacaoVisualLiberado::pacoteAtivo($businessId)) {
            return $naoAchei;
        }
        $o = DB::table('comvis_orcamentos')
            ->where('business_id', $businessId)
            ->where('id', $id)
            ->whereNull('deleted_at')
            ->first(['numero', 'status', 'data_prazo', 'desconto', 'total']);
        if ($o === null) {
            return $naoAchei;
        }
        $temOs = DB::table('comvis_os')->where('business_id', $businessId)->where('orcamento_id', $id)->whereNull('deleted_at')->exists();
        if (! in_array($o->status, OrcamentoController::EDITAVEIS, true) || $temOs) {
            return ['ok' => false, 'erro' => "O orçamento {$o->numero} está {$o->status} e não pode mais ser alterado."];
        }

        $campos = [];
        if (array_key_exists('prazo', $pedido)) {
            $para = self::data($pedido['prazo']);
            if ($para === null) {
                return ['ok' => false, 'erro' => 'Diga a data de entrega, com dia, mês e ano.'];
            }
            if ($para->lt(Carbon::today())) {
                return ['ok' => false, 'erro' => 'O prazo de entrega não pode ser antes de hoje.'];
            }
            $de = $o->data_prazo ? Carbon::parse($o->data_prazo)->toDateString() : null;
            $campos[] = [
                'campo' => 'prazo',
                'rotulo' => 'Prazo de entrega',
                'de' => $de,
                'para' => $para->toDateString(),
                'de_rotulo' => $de ? Carbon::parse($de)->format('d/m/Y') : 'sem prazo',
                'para_rotulo' => $para->format('d/m/Y'),
            ];
        }
        if (array_key_exists('desconto', $pedido)) {
            $para = self::reais($pedido['desconto']);
            if ($para === null) {
                return ['ok' => false, 'erro' => 'Diga o desconto em reais, como 50 ou 50,00. A calculadora não guarda desconto em porcentagem.'];
            }
            $de = round((float) $o->desconto, 2);
            // Sem desconto, o orçamento vale o total gravado mais o desconto que já tinha.
            $semDesconto = round((float) $o->total + $de, 2);
            if ($para > $semDesconto) {
                return ['ok' => false, 'erro' => 'O desconto não pode passar do valor do orçamento sem desconto, '.self::rotuloReais($semDesconto).'.'];
            }
            $campos[] = [
                'campo' => 'desconto',
                'rotulo' => 'Desconto',
                'de' => number_format($de, 2, '.', ''),
                'para' => number_format($para, 2, '.', ''),
                'de_rotulo' => self::rotuloReais($de),
                'para_rotulo' => self::rotuloReais($para),
                'sem_volta' => 'Depois de salvo, o desconto não volta pelo Desfazer: para voltar, mude o desconto de novo no orçamento.',
            ];
        }

        $pecas = self::pecas($businessId, $id, $pedido);
        if (isset($pecas['erro'])) {
            return ['ok' => false, 'erro' => $pecas['erro']];
        }
        if ($pecas !== [] && array_key_exists('desconto', $pedido)) {
            return ['ok' => false, 'erro' => 'Peça e desconto juntos não: o valor sem desconto muda com as peças. Salve as peças e peça o desconto depois.'];
        }
        $campos = [...$campos, ...$pecas];

        return $campos === []
            ? ['ok' => false, 'erro' => 'Neste orçamento a Jana preenche o prazo de entrega, o desconto e a quantidade e as medidas das peças.']
            : ['ok' => true, 'campos' => $campos];
    }

    /**
     * O rascunho aberto desta pessoa para este orçamento, no formato da calculadora: `{id, motivo, de, para,
     * para_rotulo, desconto, itens, vencido}`. `de`/`para` são o prazo (null quando a Jana não preencheu prazo);
     * `desconto` é `{de, para}` em reais, ou null; `itens` são as peças mudadas, `{posicao, campo, de, para}`, com
     * `campo` sendo a coluna da calculadora. `vencido` quando o prazo, o desconto ou uma peça gravada já não é o `de`
     * que a Jana viu (ou a peça sumiu): aí nada é trocado na tela. Null sem rascunho.
     *
     * @param  array<int, array<string, mixed>>  $itensGravados  as peças do orçamento, na ordem da calculadora
     * @return array{id: int, motivo: string|null, de: string|null, para: string|null, para_rotulo: string|null, desconto: array{de: float, para: float}|null, itens: list<array{posicao: int, campo: string, de: float, para: float}>, vencido: bool}|null
     */
    public static function paraTela(int $businessId, int $userId, int $orcamentoId, ?string $prazoGravado, float $descontoGravado = 0.0, array $itensGravados = []): ?array
    {
        $r = app(RascunhosAoLado::class)->aberto($businessId, $userId, self::TIPO, $orcamentoId);
        $campos = collect($r['campos'] ?? []);
        $prazo = $campos->firstWhere('campo', 'prazo');
        $prazo = is_string($prazo['para'] ?? null) ? $prazo : null;
        $desconto = $campos->firstWhere('campo', 'desconto');
        $desconto = is_numeric($desconto['para'] ?? null) && is_numeric($desconto['de'] ?? null) ? $desconto : null;
        $itens = [];
        $pecaMudou = false;
        foreach ($campos as $c) {
            if (preg_match(self::PECA, (string) ($c['campo'] ?? ''), $m) !== 1 || ! is_numeric($c['de'] ?? null) || ! is_numeric($c['para'] ?? null)) {
                continue;
            }
            $coluna = self::MEDIDAS[$m[2]][0];
            $gravada = $itensGravados[(int) $m[1] - 1][$coluna] ?? null;
            $pecaMudou = $pecaMudou || ! is_numeric($gravada) || abs((float) $gravada - (float) $c['de']) >= 0.0005;
            $itens[] = ['posicao' => (int) $m[1], 'campo' => $coluna, 'de' => (float) $c['de'], 'para' => (float) $c['para']];
        }
        if ($r === null || ($prazo === null && $desconto === null && $itens === [])) {
            return null;
        }
        $vencido = ($prazo !== null && ($prazo['de'] ?? null) !== $prazoGravado)
            || ($desconto !== null && abs(round((float) $desconto['de'], 2) - round($descontoGravado, 2)) >= 0.005)
            || $pecaMudou;

        return [
            'id' => (int) $r['id'],
            'motivo' => $r['motivo'],
            'de' => $prazo['de'] ?? null,
            'para' => $prazo['para'] ?? null,
            'para_rotulo' => $prazo === null ? null : (string) ($prazo['para_rotulo'] ?? $prazo['para']),
            'desconto' => $desconto === null ? null : ['de' => round((float) $desconto['de'], 2), 'para' => round((float) $desconto['para'], 2)],
            'itens' => $itens,
            'vencido' => $vencido,
        ];
    }

    /**
     * O que mudou no orçamento gravado depois que a Jana preencheu (UC-JUNICA-37): cada campo do rascunho cujo `de`
     * já não é o valor gravado (prazo, desconto ou a medida de uma peça, ou a peça que sumiu). O Salvar chama dentro
     * da trava do orçamento; lista vazia quando nada mudou. Tier 0: `business_id` explícito.
     *
     * @phpstan-impure
     *
     * @param  list<array<string, mixed>>  $campos  os campos do rascunho
     * @return list<array{campo: string, rotulo: string, era_rotulo: string, agora_rotulo: string}>
     */
    public static function mudouDesde(int $businessId, int $orcamentoId, array $campos): array
    {
        $o = DB::table('comvis_orcamentos')->where('business_id', $businessId)->where('id', $orcamentoId)->first(['data_prazo', 'desconto']);
        if ($o === null) {
            return [];
        }
        $pecas = DB::table('comvis_orcamento_itens')->where('business_id', $businessId)->where('orcamento_id', $orcamentoId)
            ->orderBy('ordem')->orderBy('id')->get(['largura_m', 'altura_m', 'quantidade'])->values();
        $mudou = [];
        foreach ($campos as $c) {
            $campo = (string) ($c['campo'] ?? '');
            $de = $c['de'] ?? null;
            $agora = null;
            if ($campo === 'prazo') {
                $gravado = $o->data_prazo ? Carbon::parse($o->data_prazo)->toDateString() : null;
                $agora = $gravado === $de ? null : ($gravado ? Carbon::parse($gravado)->format('d/m/Y') : 'sem prazo');
            } elseif ($campo === 'desconto') {
                $gravado = round((float) $o->desconto, 2);
                $agora = is_numeric($de) && abs(round((float) $de, 2) - $gravado) < 0.005 ? null : self::rotuloReais($gravado);
            } elseif (preg_match(self::PECA, $campo, $m) === 1) {
                $coluna = self::MEDIDAS[$m[2]][0];
                $peca = $pecas[(int) $m[1] - 1] ?? null;
                $gravado = $peca === null ? null : (float) $peca->{$coluna};
                $agora = $gravado !== null && is_numeric($de) && abs($gravado - (float) $de) < 0.0005 ? null
                    : ($gravado === null ? 'a peça não existe mais'
                        : self::semZeros($coluna === 'quantidade' ? (string) (int) $gravado : number_format($gravado, 3, ',', '').' m'));
            }
            if ($agora !== null) {
                $mudou[] = ['campo' => $campo, 'rotulo' => (string) ($c['rotulo'] ?? $campo), 'era_rotulo' => (string) ($c['de_rotulo'] ?? $de), 'agora_rotulo' => $agora];
            }
        }

        return $mudou;
    }

    private const PECA = '/^item_(\d{1,3})_(quantidade|largura|altura)$/';

    /** @var array<string, array{0: string, 1: string}> campo do pedido => [coluna da peça, nome falado] */
    private const MEDIDAS = ['quantidade' => ['quantidade', 'quantidade'], 'largura' => ['largura_m', 'largura'], 'altura' => ['altura_m', 'altura']];

    /**
     * As mudanças nas peças que já existem, na ordem da calculadora (`ordem`, depois `id`, como `OrcamentoController::paraTela`).
     *
     * @param  array<string, mixed>  $pedido
     * @return array<int, array<string, string>>|array{erro: string}
     */
    private static function pecas(int $businessId, int $orcamentoId, array $pedido): array
    {
        $pedidas = array_filter(array_keys($pedido), fn ($k) => preg_match(self::PECA, (string) $k) === 1);
        if ($pedidas === []) {
            return [];
        }
        $gravadas = DB::table('comvis_orcamento_itens')->where('business_id', $businessId)->where('orcamento_id', $orcamentoId)
            ->orderBy('ordem')->orderBy('id')->get(['descricao', 'largura_m', 'altura_m', 'quantidade'])->values();
        $campos = [];
        foreach ($pedidas as $chave) {
            preg_match(self::PECA, $chave, $m);
            $n = (int) $m[1];
            [$coluna, $nome] = self::MEDIDAS[$m[2]];
            $peca = $gravadas[$n - 1] ?? null;
            if ($n < 1 || $peca === null) {
                return ['erro' => "Este orçamento não tem a peça {$n}: ele tem {$gravadas->count()}. A Jana muda só peça que já existe."];
            }
            $para = $coluna === 'quantidade' ? self::inteiro($pedido[$chave]) : self::metros($pedido[$chave]);
            if ($para === null) {
                return ['erro' => $coluna === 'quantidade'
                    ? "Diga a quantidade da peça {$n} com um número inteiro, como 10."
                    : "Diga a {$nome} da peça {$n} em metros, como 1,5."];
            }
            $de = $coluna === 'quantidade' ? (int) $peca->quantidade : round((float) $peca->{$coluna}, 3);
            $rotulo = fn (int|float $v) => $coluna === 'quantidade' ? (string) $v : number_format((float) $v, 3, ',', '') .' m';
            $campos[] = [
                'campo' => $chave,
                'rotulo' => "Peça {$n} ({$peca->descricao}), {$nome}",
                'de' => (string) $de,
                'para' => (string) $para,
                'de_rotulo' => self::semZeros($rotulo($de)),
                'para_rotulo' => self::semZeros($rotulo($para)),
            ];
        }
        $campos[0]['sem_volta'] = 'Depois de salvo, a mudança nas peças não volta pelo Desfazer: para voltar, mude a peça de novo no orçamento.';

        return $campos;
    }

    /** Quantidade de peça: inteiro de 1 a 99999. */
    private static function inteiro(mixed $valor): ?int
    {
        $t = is_scalar($valor) ? trim((string) $valor) : '';

        return preg_match('/^\d{1,5}$/', $t) === 1 && (int) $t >= 1 ? (int) $t : null;
    }

    /** Medida em metros como a pessoa fala: "2", "1,5", "0.75 m". Até 3 casas (milímetro), maior que zero, até 999 m. */
    private static function metros(mixed $valor): ?float
    {
        $t = is_scalar($valor) ? preg_replace('/\s*m$/iu', '', trim((string) $valor)) : '';
        if (preg_match('/^\d{1,3}(?:[.,]\d{1,3})?$/', (string) $t) !== 1) {
            return null;
        }
        $v = round((float) str_replace(',', '.', (string) $t), 3);

        return $v > 0 ? $v : null;
    }

    /** "1,500 m" → "1,5 m"; "2,000 m" → "2 m". */
    private static function semZeros(string $rotulo): string
    {
        return preg_replace('/,?0+( m)$/', '$1', $rotulo) ?? $rotulo;
    }

    /**
     * Reais como a pessoa fala: "50", "50,5", "50,00", "R$ 1.250,50", "1250.50". Ponto seguido de três dígitos é
     * milhar (o separador de milhar tem sempre três); com vírgula e ponto juntos, o último é o dos centavos.
     * Vírgula seguida de três dígitos sem centavos ("1,250") é ambíguo: null, e a Jana pergunta.
     * Porcentagem, negativo, mais de dois centavos ou texto: null.
     */
    private static function reais(mixed $valor): ?float
    {
        if (! is_string($valor) && ! is_int($valor) && ! is_float($valor)) {
            return null;
        }
        $t = preg_replace('/^r\$\s*/iu', '', trim((string) $valor)) ?? '';
        if (preg_match('/^\d{1,3}(?:\.\d{3})+(?:,\d{1,2})?$/', $t) === 1) {
            $t = str_replace(['.', ','], ['', '.'], $t);
        } elseif (preg_match('/^\d{1,3}(?:,\d{3})+\.\d{1,2}$/', $t) === 1) {
            $t = str_replace(',', '', $t);
        } elseif (preg_match('/^\d+(?:[.,]\d{1,2})?$/', $t) === 1) {
            $t = str_replace(',', '.', $t);
        } else {
            return null;
        }

        return round((float) $t, 2);
    }

    private static function rotuloReais(float $v): string
    {
        return 'R$ '.number_format($v, 2, ',', '.');
    }

    /** AAAA-MM-DD ou DD/MM/AAAA, só data que existe no calendário. */
    private static function data(mixed $valor): ?Carbon
    {
        if (! is_string($valor)) {
            return null;
        }
        foreach (['Y-m-d', 'd/m/Y'] as $formato) {
            $d = \DateTimeImmutable::createFromFormat('!'.$formato, trim($valor));
            if ($d !== false && $d->format($formato) === trim($valor)) {
                return Carbon::instance($d)->startOfDay();
            }
        }

        return null;
    }
}

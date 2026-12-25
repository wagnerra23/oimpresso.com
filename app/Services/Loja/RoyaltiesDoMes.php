<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Contracts\Financeiro\ContaAReceberDaOrigem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * O fechamento do mês do franqueado (caso G13, chave `franquia`, UC-VLOJ-690 a 694).
 *
 *   base      = vendas finalizadas − devoluções do mês (a devolução conta no mês em que volta), nunca menos que zero. É o mesmo
 *               "vendido" de Comparar lojas e das Metas: o franqueado confere na tela dele;
 *   royalties = o maior entre base × % e o mínimo do contrato. No mês em que o contrato começa ou acaba, o mínimo é
 *               proporcional aos dias;
 *   fundo     = base × % do fundo de propaganda, sem mínimo;
 *   total     = royalties + fundo.
 *
 * Tudo em centavos inteiros, meio centavo para cima. Fechar congela a conta e os percentuais e lança UMA conta a receber; desfazer
 * só enquanto ninguém pagou. Venda lançada depois num mês fechado não muda nada sozinha: a tela diz a diferença.
 * Tier 0: empresa sempre explícita.
 */
final class RoyaltiesDoMes
{
    public const ORIGEM = 'franquia_mes';

    private const VENDAS = ['vendas', 'venda', 'valor', 'total', 'vendido', 'valor total', 'faturamento'];

    private const DEVOLUCOES = ['devolucoes', 'devolucao', 'devolvido', 'trocas', 'estornos'];

    private const DATA = ['data', 'dia', 'date', 'emissao', 'data da venda'];

    public function __construct(private readonly ContaAReceberDaOrigem $contas, private readonly LerTabela $tabela, private readonly FranqueadosDaRede $franqueados) {}

    /**
     * A conta de cada franqueado no mês: a congelada, se fechou, ou a prévia.
     *
     * @param  list<array<string, mixed>>  $franqueados  de FranqueadosDaRede::lista
     * @return list<array<string, mixed>>
     */
    public function doMes(int $biz, array $franqueados, string $mes): array
    {
        $fechados = DB::table('loja_franquia_fechamentos')->where('business_id', $biz)->where('mes', $mes)->where('vigente', 1)->get()->keyBy('franqueado_id');
        $contas = $this->contas->situacoes($biz, self::ORIGEM, $fechados->pluck('id')->map(fn ($i) => (int) $i)->values()->all());
        $saida = [];
        foreach ($franqueados as $f) {
            if (! $this->noContrato($f, $mes)) {
                continue;
            }
            $agora = $this->conta($biz, $f, $mes);
            $x = $fechados->get($f['id']);
            $linha = ['franqueado_id' => $f['id'], 'nome' => $f['nome'], 'relatorio' => $agora['relatorio'], 'falta_relatorio' => $agora['falta_relatorio'], 'vencimento' => $this->vencimento($f, $mes), 'pode_fechar' => $x === null && $mes < now()->format('Y-m') && ! $agora['falta_relatorio']];
            if ($x === null) {
                $saida[] = $linha + ['fechado' => null] + $agora['conta'];

                continue;
            }
            $conta = ['vendas' => (float) $x->vendas, 'devolucoes' => (float) $x->devolucoes, 'base' => (float) $x->base, 'royalties_pct' => (float) $x->royalties_pct, 'fundo_pct' => (float) $x->fundo_pct, 'minimo' => (float) $x->minimo,
                'pelo_minimo' => (bool) $x->pelo_minimo, 'royalties' => (float) $x->royalties, 'fundo' => (float) $x->fundo, 'total' => (float) $x->total, 'partes' => (array) json_decode((string) $x->partes, true)];
            $saida[] = ['vencimento' => (string) $x->vencimento] + $linha + ['fechado' => ['id' => (int) $x->id, 'quando' => (string) $x->created_at, 'conta' => $contas[(int) $x->id] ?? null,
                'mudou' => round($agora['conta']['base'] - (float) $x->base, 2)]] + $conta;
        }

        return $saida;
    }

    /** Fecha o mês: congela e cobra, uma vez. O segundo pedido igual devolve o mesmo fechamento. */
    public function fechar(int $biz, int $franqueado, string $mes, int $userId): int
    {
        if ($mes >= now()->format('Y-m')) {
            throw new LojaException('Este mês ainda não acabou. Feche a partir do dia 1º do mês seguinte.');
        }

        return DB::transaction(function () use ($biz, $franqueado, $mes, $userId) {
            DB::table('loja_franqueados')->where('business_id', $biz)->where('id', $franqueado)->lockForUpdate()->first(['id']) ?? abort(404);
            $ja = DB::table('loja_franquia_fechamentos')->where('business_id', $biz)->where('franqueado_id', $franqueado)->where('mes', $mes)->where('vigente', 1)->value('id');
            if ($ja !== null) {
                return (int) $ja;
            }
            $f = $this->franqueados->lista($biz, [$franqueado])[0];
            if (! $this->noContrato($f, $mes)) {
                throw new LojaException('O contrato não estava valendo neste mês.');
            }
            $c = $this->conta($biz, $f, $mes);
            if ($c['falta_relatorio']) {
                throw new LojaException('Falta o relatório de vendas da loja de fora neste mês.');
            }
            $conta = $c['conta'];
            $vence = $this->vencimento($f, $mes);
            $id = (int) DB::table('loja_franquia_fechamentos')->insertGetId(['business_id' => $biz, 'franqueado_id' => $franqueado, 'mes' => $mes, 'partes' => json_encode($conta['partes'], JSON_UNESCAPED_UNICODE), 'vencimento' => $vence, 'fechado_por' => $userId, 'created_at' => now(), 'updated_at' => now()]
                + array_diff_key($conta, ['partes' => 1]));
            if ($conta['total'] > 0) {
                $descricao = 'Franquia '.substr($mes, 5).'/'.substr($mes, 0, 4).': royalties '.self::brl($conta['royalties']).' e fundo de propaganda '.self::brl($conta['fundo']);
                if (! $this->contas->lancar($biz, self::ORIGEM, $id, $f['contact_id'], $conta['total'], $vence, $mes, $descricao, $userId)) {
                    throw new LojaException('O Financeiro não está ligado, então não há onde lançar a cobrança.');
                }
            }

            return $id;
        });
    }

    public function desfazer(int $biz, int $id, string $motivo, int $userId): void
    {
        DB::transaction(function () use ($biz, $id, $motivo, $userId) {
            $x = DB::table('loja_franquia_fechamentos')->where('business_id', $biz)->where('id', $id)->lockForUpdate()->first();
            abort_if($x === null, 404);
            if ($x->vigente === null) {
                return; // clique duplo
            }
            $recusa = $this->contas->cancelar($biz, self::ORIGEM, $id, 'Fechamento desfeito: '.$motivo, $userId);
            if ($recusa !== null) {
                throw new LojaException($recusa);
            }
            DB::table('loja_franquia_fechamentos')->where('id', $id)->update(['vigente' => null, 'desfeito_por' => $userId, 'desfeito_em' => now(), 'motivo' => mb_substr($motivo, 0, 200), 'updated_at' => now()]);
        });
    }

    /** A venda da loja que não usa este sistema, digitada. Mês fechado não muda. */
    public function relatorio(int $biz, int $franqueado, string $mes, float $vendas, float $devolucoes, string $origem, int $userId): void
    {
        $f = $this->franqueados->um($biz, $franqueado);
        if (! $f->de_fora) {
            throw new LojaException('Este franqueado não tem loja de fora: a venda dele já é a do sistema.');
        }
        if ($mes > now()->format('Y-m')) {
            throw new LojaException('Este mês ainda não começou.');
        }
        DB::transaction(function () use ($biz, $franqueado, $mes, $vendas, $devolucoes, $origem, $userId) {
            DB::table('loja_franqueados')->where('id', $franqueado)->lockForUpdate()->first(['id']);
            if (DB::table('loja_franquia_fechamentos')->where('franqueado_id', $franqueado)->where('mes', $mes)->where('vigente', 1)->exists()) {
                throw new LojaException('Este mês já foi fechado. Desfaça o fechamento para mudar o relatório.');
            }
            DB::table('loja_franquia_relatorios')->upsert([['business_id' => $biz, 'franqueado_id' => $franqueado, 'mes' => $mes, 'vendas' => round($vendas, 2), 'devolucoes' => round($devolucoes, 2), 'origem' => $origem, 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]],
                ['franqueado_id', 'mes'], ['vendas', 'devolucoes', 'origem', 'created_by', 'updated_at']);
        });
    }

    /** O arquivo da loja de fora: colunas Data e Vendas (e Devoluções, se tiver). Valor negativo em Vendas é devolução. @return array{vendas: float, devolucoes: float, linhas: int, fora: int} */
    public function importar(int $biz, int $franqueado, string $mes, UploadedFile $arquivo, int $userId): array
    {
        $linhas = $this->tabela->linhas($arquivo);
        [$inicio, $cData, $cVendas, $cDevolucoes] = $this->colunas($linhas);
        $v = $d = $n = $fora = 0;
        foreach (array_slice($linhas, $inicio) as $l) {
            if (array_filter($l, fn ($c) => trim((string) $c) !== '') === []) {
                continue;
            }
            $dia = LerTabela::data($l[$cData] ?? null);
            $venda = LerTabela::numero($l[$cVendas] ?? null);
            if ($dia === null || $venda === null || substr($dia, 0, 7) !== $mes) {
                $fora++; // linha de total, de outro mês ou que não se lê

                continue;
            }
            $venda >= 0 ? $v += (int) round($venda * 100) : $d += (int) round(-$venda * 100);
            $d += (int) round(abs($cDevolucoes === null ? 0.0 : (LerTabela::numero($l[$cDevolucoes] ?? null) ?? 0.0)) * 100);
            $n++;
        }
        if ($n === 0) {
            throw new LojaException('Nenhuma venda deste mês no arquivo. Confira o mês escolhido e as colunas Data e Vendas.');
        }
        $this->relatorio($biz, $franqueado, $mes, $v / 100, $d / 100, 'arquivo', $userId);

        return ['vendas' => $v / 100, 'devolucoes' => $d / 100, 'linhas' => $n, 'fora' => $fora];
    }

    /** O que o fundo de propaganda arrecadou no ano: é dinheiro com destino, e o franqueado pode perguntar. @param list<int> $franqueados */
    public function fundoDoAno(int $biz, array $franqueados, string $ano): float
    {
        return round((float) DB::table('loja_franquia_fechamentos')->where('business_id', $biz)->whereIn('franqueado_id', $franqueados)->where('vigente', 1)->where('mes', 'like', $ano.'-%')->sum('fundo'), 2);
    }

    /** @param array<string, mixed> $f @return array{conta: array<string, mixed>, relatorio: ?array<string, mixed>, falta_relatorio: bool} */
    private function conta(int $biz, array $f, string $mes): array
    {
        [$de, $ate] = $this->periodo($f, $mes);
        $partes = [];
        $v = $d = 0;
        if ($f['lojas'] !== []) {
            $soma = fn (string $tipo) => DB::table('transactions')->where('business_id', $biz)->where('type', $tipo)->whereIn('location_id', array_column($f['lojas'], 'id'))->whereBetween('transaction_date', [$de->copy()->startOfDay(), $ate->copy()->endOfDay()])->groupBy('location_id');
            $vendas = $soma('sell')->where('status', 'final')->selectRaw('location_id, SUM(final_total) as t')->pluck('t', 'location_id');
            $voltou = $soma('sell_return')->where('status', '<>', 'cancelled')->selectRaw('location_id, SUM(final_total) as t')->pluck('t', 'location_id');
            foreach ($f['lojas'] as $l) {
                [$a, $b] = [(int) round((float) ($vendas[$l['id']] ?? 0) * 100), (int) round((float) ($voltou[$l['id']] ?? 0) * 100)];
                $partes[] = ['de' => $l['nome'], 'vendas' => $a / 100, 'devolucoes' => $b / 100];
                $v += $a;
                $d += $b;
            }
        }
        $r = $f['de_fora'] ? DB::table('loja_franquia_relatorios')->where('business_id', $biz)->where('franqueado_id', $f['id'])->where('mes', $mes)->first() : null;
        if ($r !== null) {
            $partes[] = ['de' => 'Relatório da loja de fora', 'vendas' => (float) $r->vendas, 'devolucoes' => (float) $r->devolucoes];
            $v += (int) round((float) $r->vendas * 100);
            $d += (int) round((float) $r->devolucoes * 100);
        }
        $base = max(0, $v - $d);
        $minimo = self::parte((int) round($f['minimo'] * 100), (int) $de->diffInDays($ate) + 1, Carbon::parse($mes.'-01')->daysInMonth);
        $peloPct = self::parte($base, (int) round($f['royalties_pct'] * 100), 10000);
        $royalties = max($peloPct, $minimo);
        $fundo = self::parte($base, (int) round($f['fundo_pct'] * 100), 10000);

        return ['conta' => ['vendas' => $v / 100, 'devolucoes' => $d / 100, 'base' => $base / 100, 'royalties_pct' => $f['royalties_pct'], 'fundo_pct' => $f['fundo_pct'], 'minimo' => $minimo / 100, 'pelo_minimo' => $minimo > $peloPct,
            'royalties' => $royalties / 100, 'fundo' => $fundo / 100, 'total' => ($royalties + $fundo) / 100, 'partes' => $partes],
            'relatorio' => $r === null ? null : ['vendas' => (float) $r->vendas, 'devolucoes' => (float) $r->devolucoes, 'origem' => (string) $r->origem], 'falta_relatorio' => $f['de_fora'] && $r === null];
    }

    /** `$valor` × `$parte` ÷ `$todo`, em inteiros, meio para cima. */
    private static function parte(int $valor, int $parte, int $todo): int
    {
        return $parte >= $todo ? $valor : intdiv($valor * $parte * 2 + $todo, $todo * 2);
    }

    /** @param array<string, mixed> $f @return array{0: Carbon, 1: Carbon} os dias do mês em que o contrato vale */
    private function periodo(array $f, string $mes): array
    {
        $de = Carbon::parse($mes.'-01');
        $ate = $de->copy()->endOfMonth()->startOfDay();
        $inicio = Carbon::parse($f['inicio']);
        $fim = $f['fim'] === null ? null : Carbon::parse($f['fim']);

        return [$inicio->gt($de) ? $inicio : $de, $fim !== null && $fim->lt($ate) ? $fim : $ate];
    }

    /** @param array<string, mixed> $f */
    private function noContrato(array $f, string $mes): bool
    {
        [$de, $ate] = $this->periodo($f, $mes);

        return $de->lte($ate) && $de->format('Y-m') === $mes && $ate->format('Y-m') === $mes;
    }

    /** O dia do contrato no mês seguinte; se já passou, hoje: a conta não nasce atrasada. @param array<string, mixed> $f */
    private function vencimento(array $f, string $mes): string
    {
        $dia = Carbon::parse($mes.'-01')->addMonthNoOverflow()->day(min(28, max(1, (int) $f['dia_vencimento'])));

        return $dia->lt(Carbon::today()) ? Carbon::today()->toDateString() : $dia->toDateString();
    }

    /** @param list<list<mixed>> $linhas @return array{int, int, int, ?int} */
    private function colunas(array $linhas): array
    {
        foreach (array_slice($linhas, 0, 30) as $n => $l) {
            $titulos = array_map(LerTabela::titulo(...), $l);
            $qual = fn (array $nomes): ?int => ($achado = array_keys(array_intersect($titulos, $nomes))) === [] ? null : (int) $achado[0];
            if (($data = $qual(self::DATA)) !== null && ($vendas = $qual(self::VENDAS)) !== null) {
                return [$n + 1, $data, $vendas, $qual(self::DEVOLUCOES)];
            }
        }
        throw new LojaException('Não achei as colunas. O arquivo precisa de um título em cada uma: Data e Vendas (e Devoluções, se tiver).');
    }

    private static function brl(float $v): string
    {
        return 'R$ '.number_format($v, 2, ',', '.');
    }
}

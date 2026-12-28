<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Pessoas que entraram por hora e quantas compraram (caso G19, chave `entradas_na_loja`, UC-VLOJ-569 a 571).
 *
 * O número vem de três jeitos: digitado, do arquivo do contador ou do próprio contador pela API do Connector. A mesma hora
 * mandada de novo troca o número, não soma: reenviar não duplica gente.
 *
 * Conversão = vendas de balcão ÷ entradas, só nas horas que têm contagem. Venda em hora sem contagem fica fora da conta e
 * aparece à parte. Só leitura das vendas. Tier 0: empresa e lojas sempre recebidas.
 */
final class EntradasNaLoja
{
    public const CHAVE = 'entradas_na_loja';

    private const DATA = ['data', 'dia', 'date', 'data hora', 'data e hora', 'datetime', 'inicio', 'periodo', 'timestamp'];

    private const HORA = ['hora', 'horario', 'time', 'hour'];

    private const ENTRADAS = ['entradas', 'entrada', 'pessoas', 'visitantes', 'visitas', 'fluxo', 'in', 'enter', 'visitors', 'qtd', 'quantidade'];

    public function __construct(private readonly LerTabela $tabela) {}

    /**
     * Grava o número de cada hora. Nulo apaga a hora.
     *
     * @param  array<string, ?int>  $horas  "Y-m-d H" => entradas
     */
    public function gravar(int $biz, int $loja, array $horas, string $origem, ?int $userId): int
    {
        $n = 0;
        DB::transaction(function () use ($biz, $loja, $horas, $origem, $userId, &$n) {
            $grava = [];
            foreach ($horas as $quando => $entradas) {
                [$dia, $hora] = explode(' ', (string) $quando);
                if ($entradas === null) {
                    DB::table('loja_entradas')->where('business_id', $biz)->where('location_id', $loja)->where('dia', $dia)->where('hora', (int) $hora)->delete();

                    continue;
                }
                $grava[] = ['business_id' => $biz, 'location_id' => $loja, 'dia' => $dia, 'hora' => (int) $hora, 'entradas' => $entradas, 'origem' => $origem, 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()];
            }
            foreach (array_chunk($grava, 500) as $parte) {
                DB::table('loja_entradas')->upsert($parte, ['location_id', 'dia', 'hora'], ['entradas', 'origem', 'created_by', 'updated_at']);
            }
            $n = count($grava);
        });

        return $n;
    }

    /**
     * Soma as leituras que caem na mesma hora (o contador costuma mandar de 15 em 15 minutos).
     *
     * @param  list<array{quando: string, entradas: int}>  $leituras  quando = Y-m-d H:i
     * @return array<string, int>
     */
    public static function porHora(array $leituras): array
    {
        $horas = [];
        foreach ($leituras as $l) {
            $h = substr($l['quando'], 0, 13);
            $horas[$h] = ($horas[$h] ?? 0) + $l['entradas'];
        }

        return $horas;
    }

    /** @return array{horas: int, pessoas: int, recusadas: int} */
    public function importar(int $biz, int $loja, UploadedFile $arquivo, int $userId): array
    {
        $linhas = $this->tabela->linhas($arquivo);
        [$inicio, $cData, $cHora, $cEntradas] = $this->colunas($linhas);
        $leituras = [];
        $recusadas = 0;
        foreach (array_slice($linhas, $inicio) as $l) {
            if (array_filter($l, fn ($c) => trim((string) $c) !== '') === []) {
                continue;
            }
            $data = LerTabela::data($l[$cData] ?? null);
            $hora = $cHora === null ? null : self::hora($l[$cHora] ?? null);
            $n = LerTabela::numero($l[$cEntradas] ?? null);
            if ($data === null || ($cHora !== null && $hora === null) || $n === null || $n < 0 || $n > 100000 || floor($n) !== $n || $data > now()->addHour()->format('Y-m-d H:i')) {
                $recusadas++;

                continue;
            }
            $leituras[] = ['quando' => $hora === null ? $data : substr($data, 0, 10).' '.sprintf('%02d:00', $hora), 'entradas' => (int) $n];
        }
        if ($leituras === []) {
            throw new LojaException('Nenhuma linha com data, hora e entradas. O arquivo precisa das colunas Data, Hora e Entradas.');
        }

        return ['horas' => $this->gravar($biz, $loja, self::porHora($leituras), 'arquivo', $userId), 'pessoas' => array_sum(array_column($leituras, 'entradas')), 'recusadas' => $recusadas];
    }

    /** @return array<int, int> hora => entradas do dia, para a pessoa digitar por cima */
    public function doDia(int $biz, int $loja, string $dia): array
    {
        return DB::table('loja_entradas')->where('business_id', $biz)->where('location_id', $loja)->where('dia', $dia)->orderBy('hora')->pluck('entradas', 'hora')->map(fn ($n) => (int) $n)->all();
    }

    /**
     * @param  array<int, string>  $lojas  id => nome
     * @return array{horas: list<array<string, mixed>>, lojas: list<array<string, mixed>>, total: array<string, mixed>, vendas_sem_contagem: int}
     */
    public function painel(int $biz, array $lojas, string $de, string $ate): array
    {
        $entradas = DB::table('loja_entradas')->where('business_id', $biz)->whereIn('location_id', array_keys($lojas))->whereBetween('dia', [$de, $ate])->get(['location_id', 'dia', 'hora', 'entradas']);
        $vendas = DB::table('transactions as t')->where('t.business_id', $biz)->whereIn('t.location_id', array_keys($lojas))->where('t.type', 'sell')->where('t.status', 'final')
            ->whereBetween('t.transaction_date', [Carbon::parse($de)->startOfDay(), Carbon::parse($ate)->endOfDay()])
            // Pedido do site e do marketplace não entrou pela porta.
            ->whereNull('t.woocommerce_order_id')->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('mkt_orders as o')->whereColumn('o.transaction_id', 't.id'))
            ->groupByRaw('t.location_id, DATE(t.transaction_date), HOUR(t.transaction_date)')->selectRaw('t.location_id, DATE(t.transaction_date) as dia, HOUR(t.transaction_date) as hora, COUNT(*) as n, SUM(t.final_total) as valor')
            ->get()->keyBy(fn (object $v) => $v->location_id.'|'.$v->dia.'|'.(int) $v->hora);
        $porHora = $porLoja = [];
        $total = $zero = ['entradas' => 0, 'vendas' => 0, 'valor' => 0.0];
        $usadas = 0;
        foreach ($entradas as $e) {
            $v = $vendas->get($e->location_id.'|'.substr((string) $e->dia, 0, 10).'|'.(int) $e->hora);
            $usadas += (int) ($v->n ?? 0);
            $porHora[(int) $e->hora] ??= $zero;
            $porLoja[(int) $e->location_id] ??= $zero;
            foreach ([&$porHora[(int) $e->hora], &$porLoja[(int) $e->location_id], &$total] as &$x) {
                $x['entradas'] += (int) $e->entradas;
                $x['vendas'] += (int) ($v->n ?? 0);
                $x['valor'] = round($x['valor'] + (float) ($v->valor ?? 0), 2);
            }
            unset($x);
        }
        ksort($porHora);
        $conta = fn (array $x): array => $x + ['conversao' => $x['entradas'] > 0 ? round($x['vendas'] / $x['entradas'] * 100, 1) : null];

        return [
            'horas' => array_map(fn (int $h, array $x) => ['hora' => $h] + $conta($x), array_keys($porHora), $porHora),
            'lojas' => array_map(fn (int $id, array $x) => ['id' => $id, 'nome' => $lojas[$id]] + $conta($x), array_keys($porLoja), $porLoja),
            'total' => $conta($total),
            'vendas_sem_contagem' => (int) $vendas->sum('n') - $usadas,
        ];
    }

    /** @param list<list<mixed>> $linhas @return array{int, int, ?int, int} */
    private function colunas(array $linhas): array
    {
        foreach (array_slice($linhas, 0, 30) as $n => $l) {
            $titulos = array_map(LerTabela::titulo(...), $l);
            $qual = function (array $nomes) use ($titulos): ?int {
                foreach ($titulos as $i => $t) {
                    if (in_array($t, $nomes, true)) {
                        return $i;
                    }
                }

                return null;
            };
            $data = $qual(self::DATA);
            $entradas = $qual(self::ENTRADAS);
            if ($data !== null && $entradas !== null) {
                return [$n + 1, $data, $qual(self::HORA), $entradas];
            }
        }
        throw new LojaException('Não achei as colunas. O arquivo precisa de um título em cada uma: Data, Hora e Entradas.');
    }

    /** "14", "14:30", "14h" ou o número da planilha (0,583 = 14h). */
    private static function hora(mixed $v): ?int
    {
        if (is_float($v) && $v > 0 && $v < 1) {
            return (int) floor($v * 24 + 0.0001);
        }

        return preg_match('/^(\d{1,2})(?:$|[:hH])/', trim((string) $v), $m) === 1 && (int) $m[1] < 24 ? (int) $m[1] : null;
    }
}

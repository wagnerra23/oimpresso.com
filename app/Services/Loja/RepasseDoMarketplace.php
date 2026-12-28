<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Conferir o repasse do marketplace (caso M36, chave `repasse_do_marketplace`, UC-VLOJ-562 a 565).
 *
 * O extrato que o canal deixa baixar entra por arquivo, com as colunas que a pessoa apontar, e é casado com os pedidos do
 * canal pelo número. Só confere: nada aqui cria venda, recebimento ou lançamento no Financeiro.
 *
 * Um pedido pode ter várias linhas (pagamento, estorno): vale a soma. Tier 0: empresa sempre explícita.
 */
final class RepasseDoMarketplace
{
    public const CHAVE = 'repasse_do_marketplace';

    /** campo => [nome na tela, títulos que os extratos costumam usar] */
    public const CAMPOS = [
        'pedido' => ['Número do pedido', ['numero do pedido', 'id do pedido', 'pedido', 'n do pedido', 'no do pedido', 'n de venda', 'numero da venda', 'order id', 'order_id', 'order']],
        'bruto' => ['Valor da venda', ['valor bruto', 'valor da venda', 'valor do pedido', 'valor do produto', 'bruto', 'total', 'gross amount']],
        'comissao' => ['Comissão', ['comissao', 'tarifa de venda', 'taxa de comissao', 'tarifas', 'fee', 'taxa']],
        'frete' => ['Frete cobrado de você', ['frete', 'tarifa de envio', 'custo de envio', 'shipping']],
        'liquido' => ['Valor repassado', ['liquido', 'valor liquido', 'valor repassado', 'repasse', 'valor recebido', 'net amount']],
        'data' => ['Data do repasse', ['data do repasse', 'data de liberacao', 'data do pagamento', 'data', 'release date']],
    ];

    public const OBRIGATORIOS = ['pedido', 'bruto', 'liquido'];

    public const SITUACOES = ['nao_pago' => 'Não pago', 'comissao' => 'Comissão diferente', 'valor' => 'Valor diferente', 'devolvido' => 'Devolvido', 'no_prazo' => 'Ainda no prazo', 'pago' => 'Pago certo'];

    private const LIMITE = 300;

    public function __construct(private readonly LerTabela $tabela) {}

    /** @return array<string, string> */
    public function canais(): array
    {
        return DB::table('mkt_marketplaces')->where('ativo', 1)->orderBy('id')->pluck('nome', 'slug')->map(fn ($n) => (string) $n)->all();
    }

    /** @return array{colunas: array<string, string>, comissao_pct: ?float, comissao_fixa: float, prazo_dias: int} */
    public function modelo(int $biz, string $canal): array
    {
        $m = DB::table('loja_repasse_modelos')->where('business_id', $biz)->where('canal', $canal)->first();

        return ['colunas' => (array) json_decode((string) ($m->colunas ?? '{}'), true), 'comissao_pct' => ($m->comissao_pct ?? null) === null ? null : (float) $m->comissao_pct,
            'comissao_fixa' => (float) ($m->comissao_fixa ?? 0), 'prazo_dias' => (int) ($m->prazo_dias ?? 30)];
    }

    /** O que foi combinado com o canal. @param array{comissao_pct: ?float, comissao_fixa: float, prazo_dias: int} $d */
    public function combinar(int $biz, string $canal, array $d): void
    {
        $this->gravarModelo($biz, $canal, $d);
    }

    /**
     * Mostra os títulos e um pedaço do arquivo, com a sugestão de colunas (a guardada, ou pelo nome do título).
     *
     * @return array{linha: int, titulos: list<string>, exemplos: list<list<string>>, colunas: array<string, string>}
     */
    public function ler(int $biz, string $canal, UploadedFile $arquivo, ?int $linhaDoTitulo): array
    {
        $linhas = $this->tabela->linhas($arquivo);
        $n = $linhaDoTitulo !== null ? $linhaDoTitulo - 1 : $this->ondeEstaoOsTitulos($linhas);
        $titulos = $this->titulos($linhas[$n] ?? []);
        if (count(array_filter($titulos)) < 2) {
            throw new LojaException('Não achei os títulos das colunas nesta linha. Informe em que linha eles estão.');
        }
        $guardadas = $this->modelo($biz, $canal)['colunas'];
        $colunas = [];
        foreach (self::CAMPOS as $campo => [, $nomes]) {
            $achado = isset($guardadas[$campo]) && in_array($guardadas[$campo], $titulos, true) ? $guardadas[$campo] : null;
            foreach ($achado === null ? $nomes : [] as $nome) {
                foreach ($titulos as $t) {
                    if ($achado === null && $t !== '' && LerTabela::titulo($t) === LerTabela::titulo($nome) && ! in_array($t, $colunas, true)) {
                        $achado = $t;
                    }
                }
            }
            if ($achado !== null) {
                $colunas[$campo] = $achado;
            }
        }

        return ['linha' => $n + 1, 'titulos' => array_values(array_filter($titulos)), 'colunas' => $colunas,
            // Só as colunas com título, na mesma ordem delas.
            'exemplos' => array_map(fn (array $l) => array_map(fn (int $c) => mb_substr(trim((string) ($l[$c] ?? '')), 0, 60), array_keys(array_filter($titulos))), array_slice($linhas, $n + 1, 3))];
    }

    /**
     * Grava as linhas do extrato. A mesma linha enviada de novo não entra outra vez.
     *
     * @param  array<string, ?string>  $colunas  campo => título
     * @return array{novas: int, repetidas: int, recusadas: list<array{linha: int, motivo: string}>, importacao: ?int}
     */
    public function importar(int $biz, string $canal, UploadedFile $arquivo, int $linhaDoTitulo, array $colunas, int $userId): array
    {
        $colunas = array_filter($colunas);
        foreach (self::OBRIGATORIOS as $campo) {
            if (! isset($colunas[$campo])) {
                throw new LojaException('Aponte a coluna de "'.self::CAMPOS[$campo][0].'".');
            }
        }
        if (count(array_unique($colunas)) !== count($colunas)) {
            throw new LojaException('A mesma coluna está em dois campos. Confira.');
        }
        $linhas = $this->tabela->linhas($arquivo);
        $indice = array_flip(array_filter($this->titulos($linhas[$linhaDoTitulo - 1] ?? [])));
        foreach ($colunas as $campo => $titulo) {
            if (! isset($indice[$titulo])) {
                throw new LojaException("A coluna \"{$titulo}\" não está neste arquivo.");
            }
        }
        $boas = [];
        $recusadas = [];
        $vezes = [];
        foreach (array_slice($linhas, $linhaDoTitulo, null, true) as $n => $l) {
            $v = fn (string $campo) => isset($colunas[$campo]) ? ($l[$indice[$colunas[$campo]]] ?? null) : null;
            $pedido = self::pedido($v('pedido'));
            $bruto = LerTabela::numero($v('bruto'));
            $liquido = LerTabela::numero($v('liquido'));
            if ($pedido === '' && $bruto === null && $liquido === null) {
                continue; // linha em branco
            }
            if ($pedido === '' || $bruto === null || $liquido === null) {
                $recusadas[] = ['linha' => $n + 1, 'motivo' => $pedido === '' ? 'Sem número do pedido (pode ser a linha do total).' : 'Valor que não entendi.'];

                continue;
            }
            // Cada canal escreve custo com um sinal: aqui custo é positivo na venda e negativo no estorno.
            $sinal = $bruto != 0.0 ? ($bruto < 0 ? -1 : 1) : ($liquido > 0 ? -1 : 1);
            $custo = fn (string $campo): float => round(abs((float) LerTabela::numero($v($campo))) * $sinal, 2);
            $dado = ['canal' => $canal, 'pedido' => mb_substr($pedido, 0, 191), 'data' => ($d = LerTabela::data($v('data'))) === null ? null : substr($d, 0, 10),
                'bruto' => round($bruto, 2), 'comissao' => $custo('comissao'), 'frete' => $custo('frete'), 'liquido' => round($liquido, 2)];
            $base = implode('|', array_map('strval', $dado));
            $vezes[$base] = ($vezes[$base] ?? 0) + 1; // duas linhas iguais no mesmo arquivo são duas
            $boas[] = $dado + ['business_id' => $biz, 'impressao' => sha1($base.'#'.$vezes[$base]), 'created_at' => now(), 'updated_at' => now()];
        }
        if ($boas === []) {
            throw new LojaException('Nenhuma linha com número de pedido e valor. Confira as colunas.');
        }

        return DB::transaction(function () use ($biz, $canal, $arquivo, $userId, $colunas, $boas, $recusadas) {
            $this->gravarModelo($biz, $canal, ['colunas' => json_encode($colunas, JSON_UNESCAPED_UNICODE)]);
            $id = DB::table('loja_repasse_importacoes')->insertGetId(['business_id' => $biz, 'canal' => $canal, 'arquivo' => mb_substr($arquivo->getClientOriginalName(), 0, 150),
                'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]);
            $novas = 0;
            foreach (array_chunk($boas, 500) as $parte) {
                $novas += DB::table('loja_repasses')->insertOrIgnore(array_map(fn (array $l) => $l + ['importacao_id' => $id], $parte));
            }
            if ($novas === 0) {
                DB::table('loja_repasse_importacoes')->where('id', $id)->delete();
            } else {
                DB::table('loja_repasse_importacoes')->where('id', $id)->update(['linhas' => $novas]);
            }

            return ['novas' => $novas, 'repetidas' => count($boas) - $novas, 'recusadas' => array_slice($recusadas, 0, 20), 'importacao' => $novas === 0 ? null : (int) $id];
        });
    }

    /** Coluna errada: tira o que aquele arquivo trouxe. */
    public function desfazer(int $biz, int $importacao): void
    {
        DB::transaction(function () use ($biz, $importacao) {
            abort_if(DB::table('loja_repasse_importacoes')->where('business_id', $biz)->where('id', $importacao)->delete() === 0, 404);
            DB::table('loja_repasses')->where('business_id', $biz)->where('importacao_id', $importacao)->delete();
        });
    }

    /** @return list<array{id: int, arquivo: string, linhas: int, quando: string}> */
    public function importacoes(int $biz, string $canal): array
    {
        return DB::table('loja_repasse_importacoes')->where('business_id', $biz)->where('canal', $canal)->orderByDesc('id')->limit(10)->get()
            ->map(fn (object $i) => ['id' => (int) $i->id, 'arquivo' => (string) $i->arquivo, 'linhas' => (int) $i->linhas, 'quando' => Carbon::parse($i->created_at)->format('Y-m-d H:i')])->all();
    }

    /**
     * Pedidos do canal no período, com o que foi repassado de cada um.
     *
     * @param  list<int>  $lojas  as da pessoa
     * @return array{resumo: array<string, array{n: int, valor: float}>, totais: array<string, float>, linhas: list<array<string, mixed>>, sem_venda: list<array<string, mixed>>, sem_venda_n: int}
     */
    public function conferir(int $biz, string $canal, string $de, string $ate, array $lojas, ?string $so = null): array
    {
        $m = $this->modelo($biz, $canal);
        $pagos = DB::table('loja_repasses')->where('business_id', $biz)->where('canal', $canal)->groupBy('pedido')
            ->selectRaw('pedido, SUM(bruto) as bruto, SUM(comissao) as comissao, SUM(frete) as frete, SUM(liquido) as liquido, MAX(data) as data');
        $pedidos = $this->pedidos($biz, $canal, $lojas)->leftJoinSub($pagos, 'r', 'r.pedido', '=', 'o.order_id_external')
            ->whereRaw('DATE(COALESCE(o.date_created_external, o.created_at)) BETWEEN ? AND ?', [$de, $ate])
            ->orderByRaw('COALESCE(o.date_created_external, o.created_at)')->limit(5000)
            ->get(['o.order_id_external as pedido', 'o.total_amount', 'o.total_fee', 'o.status_external', 'o.transaction_id', 't.invoice_no', 't.final_total',
                DB::raw('COALESCE(o.date_created_external, o.created_at) as dia'), 'r.pedido as pago', 'r.bruto', 'r.comissao', 'r.frete', 'r.liquido', 'r.data',
                DB::raw("(SELECT COALESCE(SUM(d.final_total), 0) FROM transactions d WHERE d.business_id = o.business_id AND d.type = 'sell_return' AND d.return_parent_id = o.transaction_id) as devolvido")]);
        $resumo = array_map(fn () => ['n' => 0, 'valor' => 0.0], self::SITUACOES);
        $totais = ['vendido' => 0.0, 'comissao' => 0.0, 'frete' => 0.0, 'liquido' => 0.0, 'comissao_a_mais' => 0.0];
        $linhas = [];
        foreach ($pedidos as $p) {
            $l = $this->linha($p, $m);
            $resumo[$l['situacao']]['n']++;
            $resumo[$l['situacao']]['valor'] = round($resumo[$l['situacao']]['valor'] + $l['diferenca'], 2);
            foreach (['vendido', 'comissao', 'frete', 'liquido'] as $c) {
                $totais[$c] = round($totais[$c] + (float) $l[$c], 2);
            }
            $totais['comissao_a_mais'] = round($totais['comissao_a_mais'] + max(0.0, (float) $l['comissao_dif']), 2);
            if ($so === null || $so === $l['situacao']) {
                $linhas[] = $l;
            }
        }
        // Dinheiro que veio de pedido que o sistema não conhece. O número é da empresa: não some por causa da loja da pessoa.
        $semVenda = DB::table('loja_repasses as r')->where('r.business_id', $biz)->where('r.canal', $canal)
            ->where(fn ($q) => $q->whereNull('r.data')->orWhereBetween('r.data', [$de, $ate]))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('mkt_orders as o')->join('mkt_marketplaces as k', 'k.id', '=', 'o.marketplace_id')
                ->whereColumn('o.business_id', 'r.business_id')->where('k.slug', $canal)->whereColumn('r.pedido', 'o.order_id_external'))
            ->groupBy('r.pedido')->orderBy('r.pedido')->get(['r.pedido', DB::raw('SUM(r.bruto) as bruto'), DB::raw('SUM(r.liquido) as liquido')]);
        $ordem = array_flip(array_keys(self::SITUACOES));
        usort($linhas, fn ($a, $b) => [$ordem[$a['situacao']], $a['dia'], $a['pedido']] <=> [$ordem[$b['situacao']], $b['dia'], $b['pedido']]);

        return ['resumo' => $resumo, 'totais' => $totais, 'linhas' => array_slice($linhas, 0, self::LIMITE), 'sem_venda_n' => $semVenda->count(),
            'sem_venda' => $semVenda->take(100)->map(fn (object $s) => ['pedido' => (string) $s->pedido, 'bruto' => (float) $s->bruto, 'liquido' => (float) $s->liquido])->values()->all()];
    }

    /** @param array{comissao_pct: ?float, comissao_fixa: float, prazo_dias: int} $m */
    private function linha(object $p, array $m): array
    {
        $venda = round((float) ($p->total_amount ?? $p->final_total ?? 0), 2);
        $veio = $p->pago !== null;
        [$bruto, $comissao, $frete, $liquido] = $veio ? array_map(fn ($v) => round((float) $v, 2), [$p->bruto, $p->comissao, $p->frete, $p->liquido]) : [0.0, 0.0, 0.0, 0.0];
        // Combinado: a tarifa que o canal informou no pedido; sem ela, o percentual e o fixo que a loja escreveu.
        $certa = $p->total_fee !== null ? round((float) $p->total_fee, 2) : ($m['comissao_pct'] === null ? null : round($bruto * $m['comissao_pct'] / 100 + ($bruto > 0 ? $m['comissao_fixa'] : 0), 2));
        $dif = $veio && $certa !== null ? round($comissao - $certa, 2) : 0.0;
        $voltou = round((float) $p->devolvido, 2);
        $cancelado = preg_match('/cancel|refund|devol|returned|charged/i', (string) $p->status_external) === 1;
        $dia = substr((string) $p->dia, 0, 10);
        [$situacao, $diferenca] = match (true) {
            // Devolvido por inteiro: o certo é não sobrar repasse. O que sobrou aparece como diferença.
            $cancelado || ($voltou > 0 && $voltou >= $venda) || ($veio && $bruto <= 0) => ['devolvido', $liquido],
            ! $veio && Carbon::parse($dia)->addDays($m['prazo_dias'])->isFuture() => ['no_prazo', $venda],
            ! $veio => ['nao_pago', $venda],
            abs($bruto - $venda) > 0.01 && abs($bruto - round($venda - $voltou, 2)) > 0.01 => ['valor', round($venda - $voltou - $bruto, 2)],
            abs($dif) > 0.01 => ['comissao', $dif],
            default => ['pago', $liquido],
        };

        return ['pedido' => (string) $p->pedido, 'venda_id' => $p->transaction_id === null ? null : (int) $p->transaction_id, 'numero' => $p->invoice_no, 'dia' => $dia, 'vendido' => $venda, 'devolvido' => $voltou,
            'bruto' => $bruto, 'comissao' => $comissao, 'comissao_certa' => $certa, 'comissao_dif' => $dif, 'frete' => $frete, 'liquido' => $liquido,
            // O que o canal tirou e não explicou como comissão nem frete.
            'outros' => round($bruto - $comissao - $frete - $liquido, 2), 'pago_em' => $p->data, 'situacao' => $situacao, 'diferenca' => $diferenca];
    }

    /** @param list<int> $lojas */
    private function pedidos(int $biz, string $canal, array $lojas): Builder
    {
        return DB::table('mkt_orders as o')->join('mkt_marketplaces as k', 'k.id', '=', 'o.marketplace_id')->leftJoin('mkt_account_credentials as a', 'a.id', '=', 'o.account_id')
            ->leftJoin('transactions as t', fn ($j) => $j->on('t.id', '=', 'o.transaction_id')->on('t.business_id', '=', 'o.business_id'))
            ->where('o.business_id', $biz)->where('k.slug', $canal)
            ->where(fn ($q) => $q->whereRaw('COALESCE(t.location_id, a.location_id) IS NULL')->orWhereIn(DB::raw('COALESCE(t.location_id, a.location_id)'), $lojas));
    }

    /** @param array<string, mixed> $d */
    private function gravarModelo(int $biz, string $canal, array $d): void
    {
        DB::table('loja_repasse_modelos')->updateOrInsert(['business_id' => $biz, 'canal' => $canal], $d + ['updated_at' => now()]);
    }

    /** A linha com mais títulos escritos nas primeiras 30 (o extrato costuma ter cabeçalho antes). @param list<list<mixed>> $linhas */
    private function ondeEstaoOsTitulos(array $linhas): int
    {
        $melhor = [0, 0];
        foreach (array_slice($linhas, 0, 30) as $n => $l) {
            $q = count(array_filter($l, fn ($c) => trim((string) $c) !== '' && LerTabela::numero($c) === null && LerTabela::data($c) === null));
            $melhor = $q > $melhor[1] ? [$n, $q] : $melhor;
        }

        return $melhor[0];
    }

    /** Título repetido ganha o número da coluna, para a escolha não ficar ambígua. @param list<mixed> $linha @return list<string> */
    private function titulos(array $linha): array
    {
        $saida = [];
        foreach ($linha as $n => $c) {
            $t = mb_substr(trim((string) $c), 0, 100);
            $saida[] = $t !== '' && in_array($t, $saida, true) ? $t.' ('.($n + 1).')' : $t;
        }

        return $saida;
    }

    private static function pedido(mixed $v): string
    {
        return ltrim(trim(is_float($v) ? number_format($v, 0, '', '') : (string) $v), "#' ");
    }
}

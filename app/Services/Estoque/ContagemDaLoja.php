<?php

declare(strict_types=1);

namespace App\Services\Estoque;

use App\Exceptions\PurchaseSellMismatch;
use App\Services\Loja\RegrasDaLoja;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use App\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Compras\Services\CurvaAbcReposicao;

/**
 * A contagem de estoque como a loja usa (chave `contagem_de_estoque`, UC-VLOJ-116 a 129), por cima do
 * `ContagemInventarioService`, que soma as leituras e é o único que mexe no saldo.
 *
 *  - Setor: categoria, marca, coleção ou a sugestão do dia. Peça de fora do setor é recusada na leitura, e a loja vende
 *    enquanto conta: o saldo de cada peça fica congelado na primeira leitura dela.
 *  - Peça que ninguém leu não aparece como diferença. Por isso a tela lista as que faltam contar, e quem conta diz
 *    quando elas são zero.
 *  - Quem contou não aprova, salvo o administrador da empresa.
 *  - Duas regras por empresa (US-ESTOQUE-008): contar de novo o item com diferença grande antes de fechar, e quem abriu
 *    não aprova, nem sendo administrador.
 *
 * Tier 0: a empresa é sempre explícita.
 */
final class ContagemDaLoja
{
    /** Dias de venda que a sugestão olha, itens por sugestão e por quantos dias um item contado fica de fora. */
    private const SUGESTAO_DIAS = 90;

    private const SUGESTAO_ITENS = 50;

    private const SUGESTAO_DESCANSO = 7;

    public function __construct(
        private readonly ContagemInventarioService $contagem,
        private readonly RegrasDaLoja $regrasDaLoja,
        private readonly RegrasDeSuprimentos $regras,
    ) {}

    /** A mesma tela serve à loja e ao estoque em geral: basta uma das duas chaves da empresa. */
    public function ligada(int $businessId): bool
    {
        return $this->regrasDaLoja->ligada($businessId, 'contagem_de_estoque') || $this->regras->ligada($businessId, 'contagem_de_estoque');
    }

    /**
     * @param  array{category_id?:?int, brand_id?:?int, colecao?:?string, sugestao?:bool}  $setor
     */
    public function abrir(int $businessId, int $locationId, int $userId, ?string $descricao, array $setor): int
    {
        $grava = [];
        if (! empty($setor['sugestao'])) {
            // UC-VLOJ-468: com a contagem rotativa ligada, a sugestão é a lista do dia pela curva ABC.
            $rotativa = app(\App\Services\Loja\ContagemRotativa::class);
            $rotativa = $rotativa->ligada($businessId) ? $rotativa : null;
            $itens = $rotativa ? $rotativa->doDia($businessId, $locationId)['itens'] : $this->sugestaoDoDia($businessId, $locationId);
            if ($itens === []) {
                throw new ContagemInventarioException('sem_sugestao', $rotativa ? 'Nada para contar hoje: todas as peças desta loja estão com a contagem em dia.' : 'Nada a sugerir hoje: os itens que mais venderam já foram contados nos últimos '.self::SUGESTAO_DESCANSO.' dias, ou a loja não vendeu nos últimos '.self::SUGESTAO_DIAS.'.');
            }
            $grava['variacoes_alvo'] = (string) json_encode($itens);
            $descricao = $rotativa ? mb_substr('Contagem rotativa '.now()->format('d/m/Y').($descricao ? ' · '.$descricao : ''), 0, 191) : ($descricao ?: 'Sugestão do dia '.now()->format('d/m/Y'));
        } else {
            if (! empty($setor['category_id'])) {
                $this->daEmpresa($businessId, 'categories', (int) $setor['category_id'], 'Categoria não encontrada.');
                $grava['category_id'] = (int) $setor['category_id'];
            }
            if (! empty($setor['brand_id'])) {
                $this->daEmpresa($businessId, 'brands', (int) $setor['brand_id'], 'Marca não encontrada.');
                $grava['brand_id'] = (int) $setor['brand_id'];
            }
            if (! empty($setor['colecao']) && self::temColecao()) {
                $grava['colecao'] = (string) $setor['colecao'];
            }
        }

        return $this->contagem->abrir($businessId, $locationId, $userId, $descricao, $grava);
    }

    /** Leitura do coletor ou código digitado: soma na peça. */
    public function ler(int $businessId, object $contagem, string $codigo, string $quantidade, int $userId, ?string $chave): array
    {
        $variacao = $this->contagem->resolverCodigo($businessId, $codigo);
        if ($variacao === null) {
            throw new ContagemInventarioException('codigo_desconhecido', "Código {$codigo} não encontrado. Confira a etiqueta.");
        }
        $this->exigirNoSetor($businessId, $contagem, $variacao);
        $this->contagem->registrar($businessId, (int) $contagem->id, $variacao, $quantidade, $userId, ContagemInventarioService::MODO_SOMAR, $chave);

        return $this->comoFicou($businessId, (int) $contagem->id, $variacao);
    }

    /** @return array{variation_id:int, produto:string, grade:?string, sku:string, qtd_contada:float, contado_por:string} */
    private function comoFicou(int $businessId, int $contagemId, int $variacao): array
    {
        return $this->contados($businessId, $contagemId, $variacao)[0]
            ?? throw new ContagemInventarioException('recontar', 'Esta peça foi marcada para contar de novo. Leia outra vez.');
    }

    /** Corrige o número digitado de uma peça já lida (não conta de novo: o saldo congelado continua o da primeira leitura). */
    public function corrigir(int $businessId, object $contagem, int $variacao, string $quantidade, int $userId): array
    {
        $this->contagem->registrar($businessId, (int) $contagem->id, $variacao, $quantidade, $userId, ContagemInventarioService::MODO_SUBSTITUIR);

        return $this->comoFicou($businessId, (int) $contagem->id, $variacao);
    }

    /**
     * Tira a peça da contagem para contar do zero: a próxima leitura congela o saldo daquela hora.
     *
     * @param  list<int>  $variacoes
     */
    public function recontar(int $businessId, int $contagemId, array $variacoes, int $userId): void
    {
        DB::transaction(function () use ($businessId, $contagemId, $variacoes, $userId) {
            $this->travada($businessId, $contagemId, ['aberta'], 'Esta contagem não está aberta.');
            $itens = DB::table('estoque_contagem_itens')->where('business_id', $businessId)->where('contagem_id', $contagemId)
                ->whereIn('variation_id', $variacoes)->get(['id', 'variation_id', 'qtd_contada']);
            foreach ($itens as $i) {
                DB::table('estoque_contagem_leituras')->insert(['business_id' => $businessId, 'contagem_id' => $contagemId,
                    'variation_id' => $i->variation_id, 'user_id' => $userId, 'modo' => ContagemInventarioService::MODO_RECONTAR,
                    'quantidade' => $i->qtd_contada, 'created_at' => now()]);
            }
            DB::table('estoque_contagem_itens')->whereIn('id', $itens->pluck('id'))->delete();
        });
    }

    /** As peças do setor com saldo que ninguém leu são zero na prateleira. Devolve quantas entraram. */
    public function zerarFaltantes(int $businessId, int $contagemId, int $userId): int
    {
        return DB::transaction(function () use ($businessId, $contagemId, $userId) {
            $contagem = $this->travada($businessId, $contagemId, ['aberta'], 'Esta contagem não está aberta.');
            $agora = now()->toDateTimeString();
            $faltam = $this->faltantes($businessId, $contagem)->get(['v.id', 'v.product_id', 's.saldo']);
            foreach ($faltam->chunk(500) as $lote) {
                $comum = ['business_id' => $businessId, 'contagem_id' => $contagemId, 'created_at' => $agora];
                DB::table('estoque_contagem_itens')->insert($lote->map(fn ($f) => $comum + ['product_id' => $f->product_id, 'variation_id' => $f->id,
                    'qtd_contada' => 0, 'saldo_no_momento' => $f->saldo, 'contado_por' => $userId, 'contado_em' => $agora, 'updated_at' => $agora])->values()->all());
                DB::table('estoque_contagem_leituras')->insert($lote->map(fn ($f) => $comum + ['variation_id' => $f->id, 'user_id' => $userId,
                    'modo' => ContagemInventarioService::MODO_SUBSTITUIR, 'quantidade' => 0])->values()->all());
            }

            return $faltam->count();
        });
    }

    /**
     * Volta a contar uma contagem fechada, com as peças marcadas a contar do zero.
     *
     * @param  list<int>  $variacoes
     */
    public function reabrir(int $businessId, int $contagemId, array $variacoes, int $userId): void
    {
        DB::transaction(function () use ($businessId, $contagemId, $variacoes, $userId) {
            $contagem = $this->travada($businessId, $contagemId, ['fechada'], 'Só uma contagem fechada pode voltar a contar.');
            $outra = DB::table('estoque_contagens')->where('business_id', $businessId)->where('location_id', $contagem->location_id)
                ->where('status', 'aberta')->lockForUpdate()->value('id');
            if ($outra) {
                throw new ContagemInventarioException('ja_aberta', "Já existe a contagem #{$outra} aberta nesta loja. Feche ou cancele antes.");
            }
            DB::table('estoque_contagens')->where('id', $contagemId)->update(['status' => 'aberta', 'fechada_por' => null, 'fechada_em' => null, 'updated_at' => now()]);
            $this->recontar($businessId, $contagemId, $variacoes, $userId);
        });
    }

    /**
     * Fecha a contagem. Com a regra `recontar_acima_de` (% do saldo), o item com diferença maior precisa ter sido contado
     * de novo ou corrigido: a mensagem diz qual, sem dizer o saldo.
     */
    public function fechar(int $businessId, int $contagemId, int $userId): void
    {
        $limite = $this->regras->valor($businessId, 'recontar_acima_de');
        if ($limite !== null) {
            $nomes = DB::table('estoque_contagem_itens as i')->join('products as p', 'p.id', '=', 'i.product_id')
                ->where('i.business_id', $businessId)->where('i.contagem_id', $contagemId)
                ->whereRaw('ABS(i.qtd_contada - i.saldo_no_momento) > ABS(i.saldo_no_momento) * ? / 100', [(int) $limite])
                ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('estoque_contagem_leituras as l')->whereColumn('l.contagem_id', 'i.contagem_id')
                    ->whereColumn('l.variation_id', 'i.variation_id')
                    ->whereIn('l.modo', [ContagemInventarioService::MODO_RECONTAR, ContagemInventarioService::MODO_SUBSTITUIR]))
                ->orderBy('p.name')->pluck('p.name')->all();
            if ($nomes !== []) {
                $resto = count($nomes) - 3;
                throw new ContagemInventarioException('recontar', 'Conte de novo antes de fechar: '.implode(', ', array_slice($nomes, 0, 3)).($resto > 0 ? " e mais {$resto}" : '').'. A diferença passa do limite da empresa.');
            }
        }
        $this->contagem->fechar($businessId, $contagemId, $userId);
    }

    /** Desiste da contagem sem mexer no saldo. */
    public function cancelar(int $businessId, int $contagemId): void
    {
        DB::transaction(function () use ($businessId, $contagemId) {
            $this->travada($businessId, $contagemId, ['aberta', 'fechada'], 'Esta contagem já foi aprovada ou cancelada.');
            DB::table('estoque_contagens')->where('id', $contagemId)->update(['status' => 'cancelada', 'updated_at' => now()]);
        });
    }

    /** @return array<string, mixed> o resultado do ajuste */
    public function aprovar(int $businessId, int $contagemId, User $usuario): array
    {
        $recusa = $this->recusaDeAprovar($businessId, $contagemId, $usuario);
        if ($recusa !== null) {
            throw new ContagemInventarioException('quem_contou', $recusa);
        }
        try {
            return $this->contagem->aprovar($businessId, $contagemId, (int) $usuario->id);
        } catch (PurchaseSellMismatch) {
            // Falta maior que o saldo de agora: a peça vendeu depois de contada. Nada foi gravado.
            throw new ContagemInventarioException('sem_saldo', 'A falta de uma das peças é maior que o saldo de agora: ela vendeu depois de contada. Conte essas peças de novo.');
        }
    }

    /**
     * Quem contou (qualquer leitura, mesmo que outro tenha corrigido depois) não aprova; o administrador, sim. Mandar
     * recontar não é contar.
     */
    public function recusaDeAprovar(int $businessId, int $contagemId, User $usuario): ?string
    {
        if ($this->regras->ligada($businessId, 'contagem_aprovada_por_outro')
            && DB::table('estoque_contagens')->where('business_id', $businessId)->where('id', $contagemId)->where('aberta_por', $usuario->id)->exists()) {
            return 'Quem abriu a contagem não aprova. Peça a outra pessoa com permissão.';
        }
        if ($usuario->hasRole('Admin#'.$businessId)) {
            return null;
        }
        $contou = DB::table('estoque_contagem_leituras')->where('business_id', $businessId)->where('contagem_id', $contagemId)->where('user_id', $usuario->id)
            ->where('modo', '<>', ContagemInventarioService::MODO_RECONTAR)->exists()
            || DB::table('estoque_contagem_itens')->where('business_id', $businessId)->where('contagem_id', $contagemId)->where('contado_por', $usuario->id)->exists();

        return $contou ? 'Quem contou não aprova a própria contagem. Peça a outra pessoa com permissão ou ao administrador da empresa.' : null;
    }

    // ── Leitura ──────────────────────────────────────────────────────────────────────────────

    public function buscar(int $businessId, int $contagemId): ?object
    {
        return DB::table('estoque_contagens')->where('business_id', $businessId)->where('id', $contagemId)->first();
    }

    /**
     * O que já foi contado, sem o saldo do sistema: quem conta não deve ver o número que "tem de dar".
     *
     * @return list<array{variation_id:int, produto:string, grade:?string, sku:string, qtd_contada:float, contado_por:string}>
     */
    public function contados(int $businessId, int $contagemId, ?int $variacao = null, int $limite = 300): array
    {
        return DB::table('estoque_contagem_itens as i')
            ->join('variations as v', 'v.id', '=', 'i.variation_id')->join('products as p', 'p.id', '=', 'i.product_id')
            ->leftJoin('users as u', 'u.id', '=', 'i.contado_por')
            ->where('i.business_id', $businessId)->where('i.contagem_id', $contagemId)
            ->when($variacao !== null, fn ($q) => $q->where('i.variation_id', $variacao))
            ->orderByDesc('i.contado_em')->orderByDesc('i.id')->limit($limite)
            ->get(['i.variation_id', 'i.qtd_contada', 'p.name', 'p.type', 'v.name as grade', 'v.sub_sku', 'u.first_name'])
            ->map(fn ($i) => ['variation_id' => (int) $i->variation_id, 'produto' => (string) $i->name, 'grade' => self::grade($i->type, $i->grade),
                'sku' => (string) $i->sub_sku, 'qtd_contada' => round((float) $i->qtd_contada, 4), 'contado_por' => (string) $i->first_name])
            ->values()->all();
    }

    /** Peças do setor com saldo na loja que ninguém leu ainda. */
    public function faltantes(int $businessId, object $contagem): Builder
    {
        return $this->setor($businessId, $contagem)
            ->joinSub(DB::table('variation_location_details')->where('location_id', $contagem->location_id)
                ->groupBy('variation_id')->selectRaw('variation_id, SUM(qty_available) as saldo'), 's', 's.variation_id', '=', 'v.id')
            ->where('s.saldo', '<>', 0)
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('estoque_contagem_itens as i')
                ->whereColumn('i.variation_id', 'v.id')->where('i.contagem_id', $contagem->id));
    }

    /** @return list<array{variation_id:int, produto:string, grade:?string, sku:string}> */
    public function listaDeFaltantes(int $businessId, object $contagem, int $limite = 100): array
    {
        return $this->faltantes($businessId, $contagem)->orderBy('p.name')->orderBy('v.id')->limit($limite)
            ->get(['v.id', 'p.name', 'p.type', 'v.name as grade', 'v.sub_sku'])
            ->map(fn ($f) => ['variation_id' => (int) $f->id, 'produto' => (string) $f->name, 'grade' => self::grade($f->type, $f->grade), 'sku' => (string) $f->sub_sku])
            ->values()->all();
    }

    /** O setor em palavras, para a lista e o topo da tela. */
    public function nomeDoSetor(int $businessId, object $contagem): string
    {
        if ($contagem->variacoes_alvo !== null) {
            $n = count((array) json_decode((string) $contagem->variacoes_alvo, true));

            return (str_starts_with((string) $contagem->descricao, 'Contagem rotativa') ? 'Contagem rotativa' : 'Mais vendidos')." ({$n} ".($n === 1 ? 'item' : 'itens').')';
        }
        $partes = array_filter([
            $contagem->category_id ? DB::table('categories')->where('business_id', $businessId)->where('id', $contagem->category_id)->value('name') : null,
            $contagem->brand_id ? DB::table('brands')->where('business_id', $businessId)->where('id', $contagem->brand_id)->value('name') : null,
            $contagem->colecao ? 'Coleção '.$contagem->colecao : null,
        ]);

        return $partes === [] ? 'Loja inteira' : implode(' · ', $partes);
    }

    /**
     * Classe A da loja: os itens que somam 80% do faturamento dos últimos 90 dias, na ordem de venda, sem os que já
     * foram contados há poucos dias (senão a sugestão repetiria os mesmos).
     *
     * O corte é o da `CurvaAbcReposicao`; a consulta é própria porque lá a curva é da empresa inteira e calcula
     * fornecedor, prazo e sugestão de compra item a item.
     *
     * @return list<int>
     */
    public function sugestaoDoDia(int $businessId, int $locationId): array
    {
        $vendas = DB::table('transaction_sell_lines as l')
            ->join('transactions as t', 't.id', '=', 'l.transaction_id')
            ->join('variations as v', 'v.id', '=', 'l.variation_id')->join('products as p', 'p.id', '=', 'v.product_id')
            ->where('t.business_id', $businessId)->where('t.location_id', $locationId)
            ->where('p.business_id', $businessId)->where('p.enable_stock', 1)->whereNull('v.deleted_at')
            ->where('t.type', 'sell')->where('t.status', 'final')->whereNull('l.parent_sell_line_id')
            ->where('t.transaction_date', '>=', now()->subDays(self::SUGESTAO_DIAS)->startOfDay())
            ->groupBy('l.variation_id')
            ->selectRaw('l.variation_id, SUM((l.quantity - l.quantity_returned) * l.unit_price_inc_tax) as faturamento')
            ->havingRaw('faturamento > 0')->orderByDesc('faturamento')->orderBy('l.variation_id')->get();
        $total = (float) $vendas->sum('faturamento');
        $classeA = [];
        $acumulado = 0.0;
        foreach ($vendas as $v) {
            // Como na curva: o item que cruza os 80% ainda é A.
            if ($acumulado / $total * 100 >= CurvaAbcReposicao::LIMITE_A) {
                break;
            }
            $classeA[] = (int) $v->variation_id;
            $acumulado += (float) $v->faturamento;
        }
        $contados = DB::table('estoque_contagem_itens as i')->join('estoque_contagens as c', 'c.id', '=', 'i.contagem_id')
            ->where('c.business_id', $businessId)->where('c.location_id', $locationId)->where('c.status', '<>', 'cancelada')
            ->where('i.contado_em', '>=', now()->subDays(self::SUGESTAO_DESCANSO))->whereIn('i.variation_id', $classeA)
            ->pluck('i.variation_id')->map(fn ($id) => (int) $id)->all();

        return array_slice(array_values(array_diff($classeA, $contados)), 0, self::SUGESTAO_ITENS);
    }

    /** @return list<string> coleções cadastradas nos produtos; vazio se o cadastro não tem o campo */
    public function colecoes(int $businessId): array
    {
        return self::temColecao()
            ? DB::table('products')->where('business_id', $businessId)->whereNotNull('colecao')->where('colecao', '<>', '')->distinct()->orderBy('colecao')->pluck('colecao')->all()
            : [];
    }

    // ── Conferências ─────────────────────────────────────────────────────────────────────────

    /** Peças da empresa que controlam estoque, dentro do setor da contagem. */
    private function setor(int $businessId, object $contagem): Builder
    {
        return DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->where('p.business_id', $businessId)->where('p.enable_stock', 1)->whereNull('v.deleted_at')
            ->when($contagem->category_id, fn ($q, $id) => $q->where(fn ($w) => $w->where('p.category_id', $id)->orWhere('p.sub_category_id', $id)))
            ->when($contagem->brand_id, fn ($q, $id) => $q->where('p.brand_id', $id))
            ->when($contagem->colecao, fn ($q, $nome) => $q->where('p.colecao', $nome))
            ->when($contagem->variacoes_alvo !== null, fn ($q) => $q->whereIn('v.id', (array) json_decode((string) $contagem->variacoes_alvo, true) ?: [0]));
    }

    /**
     * Das peças recebidas, as que são do setor da contagem (leitura em lote por RFID, UC-VLOJ-566).
     *
     * @param  list<int>  $variacoes
     * @return list<int>
     */
    public function noSetor(int $businessId, object $contagem, array $variacoes): array
    {
        return $variacoes === [] ? [] : $this->setor($businessId, $contagem)->whereIn('v.id', $variacoes)->pluck('v.id')->map(fn ($id) => (int) $id)->all();
    }

    private function exigirNoSetor(int $businessId, object $contagem, int $variacao): void
    {
        $lojaInteira = $contagem->category_id === null && $contagem->brand_id === null && $contagem->colecao === null && $contagem->variacoes_alvo === null;
        if (! $lojaInteira && ! $this->setor($businessId, $contagem)->where('v.id', $variacao)->exists()) {
            $nome = (string) DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $businessId)->where('v.id', $variacao)->value('p.name');
            throw new ContagemInventarioException('fora_do_setor', "{$nome} não é do setor desta contagem ({$this->nomeDoSetor($businessId, $contagem)}). Separe para outra contagem.");
        }
    }

    /** @param  list<string>  $estados */
    private function travada(int $businessId, int $contagemId, array $estados, string $mensagem): object
    {
        $contagem = DB::table('estoque_contagens')->where('business_id', $businessId)->where('id', $contagemId)->lockForUpdate()->first();
        if ($contagem === null) {
            throw new ContagemInventarioException('nao_encontrada', 'Contagem não encontrada.');
        }
        if (! in_array($contagem->status, $estados, true)) {
            throw new ContagemInventarioException('estado', $mensagem);
        }

        return $contagem;
    }

    private function daEmpresa(int $businessId, string $tabela, int $id, string $mensagem): void
    {
        if (! DB::table($tabela)->where('business_id', $businessId)->where('id', $id)->whereNull('deleted_at')->exists()) {
            throw new ContagemInventarioException('setor_invalido', $mensagem);
        }
    }

    private static function temColecao(): bool
    {
        return Schema::hasColumn('products', 'colecao');
    }

    private static function grade(string $tipo, ?string $nome): ?string
    {
        return $tipo === 'variable' && $nome !== 'DUMMY' ? $nome : null;
    }
}

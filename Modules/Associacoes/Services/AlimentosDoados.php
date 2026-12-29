<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use App\Product;
use App\Services\Suprimentos\MovimentoInterno;
use App\Unit;
use App\Utils\ProductUtil;
use DomainException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Alimento doado que entra com validade e sai em cesta, o que vence antes primeiro (US-ASSOC-061).
 *
 * O estoque geral fica fora do espaço da associação (ADR 0475) e continua fora: aqui a associação só vê alimento,
 * cesta e família. Por baixo o saldo e o lote são os do núcleo, movidos só pelo {@see MovimentoInterno}: cada
 * alimento é um produto fora de venda e cada doação é um lote. Custo zero: doação não vira compra nem conta a pagar.
 *
 * Ordem das travas: família, alimentos (pelo id), saldo. Tier 0 (ADR 0093): `$biz` explícito em todo método.
 * Quem recebe cesta é dado sensível: nome cifrado, e nunca no documento de estoque, na trilha ou no endereço.
 */
final class AlimentosDoados
{
    public const PERMISSAO = 'associacoes.alimentos';

    public const PERMISSAO_FAMILIAS = 'associacoes.alimentos_familias';

    public const PERMISSAO_AUTORIZAR = 'associacoes.alimentos_autorizar';

    public const PERDAS = ['vencido' => 'Venceu', 'estragado' => 'Estragou'];

    private const SALDO = '(l.quantity - (l.quantity_sold + l.quantity_adjusted + l.quantity_returned + l.mfg_quantity_used))';

    public function __construct(private readonly MovimentoInterno $estoque, private readonly ProductUtil $produtos) {}

    // ---- alimento e entrada ------------------------------------------------

    public function cadastrar(int $biz, int $autor, string $nome): int
    {
        $nome = $this->nome($nome, 'Diga o nome do alimento.');

        return DB::transaction(function () use ($biz, $autor, $nome): int {
            // A linha da empresa segura dois cadastros do mesmo nome ao mesmo tempo.
            DB::table('business')->where('id', $biz)->lockForUpdate()->first(['id']);
            if (DB::table('assoc_alimentos')->where('business_id', $biz)->where('nome', $nome)->exists()) {
                throw new DomainException('Este alimento já está na lista.');
            }
            $local = DB::table('business_locations')->where('business_id', $biz)->where('is_active', 1)->whereNull('deleted_at')->orderBy('id')->value('id');
            if ($local === null) {
                throw new DomainException('A associação ainda não tem um local cadastrado. Peça ao suporte.');
            }
            $unidade = Unit::query()->where('business_id', $biz)->whereNull('base_unit_id')->orderByRaw("CASE WHEN LOWER(short_name) IN ('un', 'und', 'unid') THEN 0 ELSE 1 END")->orderBy('id')->value('id')
                ?? Unit::query()->create(['business_id' => $biz, 'actual_name' => 'Unidade', 'short_name' => 'un', 'allow_decimal' => 0, 'created_by' => $autor])->getKey();
            $p = Product::create(['name' => $nome, 'business_id' => $biz, 'created_by' => $autor, 'type' => 'single', 'unit_id' => (int) $unidade, 'sku' => ' ', 'barcode_type' => 'C128', 'tax_type' => 'exclusive', 'enable_stock' => 1, 'not_for_selling' => 1]);
            $id = (int) $p->getKey();
            $sku = DB::table('business')->where('id', $biz)->value('sku_prefix').str_pad((string) $id, 4, '0', STR_PAD_LEFT);
            $p->forceFill(['sku' => $sku])->save();
            $p->product_locations()->sync([(int) $local]);
            $this->produtos->createSingleProductVariation($id, $sku, 0, 0, 0, 0, 0);

            return $this->inserir('assoc_alimentos', $biz, ['nome' => $nome, 'product_id' => $id, 'variation_id' => (int) DB::table('variations')->where('product_id', $id)->value('id'), 'location_id' => (int) $local, 'created_by' => $autor]);
        });
    }

    /** @param  string|null  $validade  AAAA-MM-DD; vazio é alimento sem data */
    public function receber(int $biz, int $autor, int $alimento, int $quantidade, ?string $validade, string $doador, ?int $contato = null): int
    {
        if ($quantidade < 1) {
            throw new DomainException('Diga quantos chegaram.');
        }
        if ($validade !== null && (! Carbon::hasFormat($validade, 'Y-m-d') || $validade < today()->toDateString())) {
            throw new DomainException('Este alimento já está vencido. Não receba.');
        }
        if ($contato !== null) {
            $doador = (string) (DB::table('contacts')->where('business_id', $biz)->whereNull('deleted_at')->where('id', $contato)->value('name') ?? throw new DomainException('Doador não encontrado.'));
        }
        $doador = $this->nome($doador, 'Diga quem doou.', 160);

        return DB::transaction(function () use ($biz, $autor, $alimento, $quantidade, $validade, $doador, $contato): int {
            $a = $this->travarAlimentos($biz, [$alimento])->first();
            $t = $this->estoque->entrar($biz, (int) $a->location_id, [['variation_id' => (int) $a->variation_id, 'quantidade' => $quantidade, 'custo' => 0, 'validade' => $validade]], 'Doação de alimento', $autor);

            return $this->inserir('assoc_alimento_entradas', $biz, ['alimento_id' => $alimento, 'contact_id' => $contato, 'doador' => $doador, 'purchase_line_id' => (int) DB::table('purchase_lines')->where('transaction_id', $t->getKey())->value('id'),
                'quantidade' => $quantidade, 'validade' => $validade, 'recebida_em' => today()->toDateString(), 'created_by' => $autor]);
        });
    }

    /** Entrada digitada errada: some do estoque, desde que nada dela tenha saído. */
    public function cancelarEntrada(int $biz, int $autor, int $entrada): void
    {
        $this->comEntrada($biz, $entrada, function (object $e) use ($biz, $autor): void {
            if (abs((float) $e->saldo - (float) $e->quantidade) > 0.00005) {
                throw new DomainException('Parte desta doação já saiu. Não dá para cancelar.');
            }
            $this->estoque->sair($biz, (int) $e->location_id, [$this->doLote($e, (float) $e->saldo)], 'Doação de alimento cancelada', $autor);
            DB::table('assoc_alimento_entradas')->where('id', $e->id)->update(['cancelada_em' => now(), 'updated_at' => now()]);
        });
    }

    /** Tira do estoque o que venceu ou estragou, daquele lote. Sem quantidade, tira tudo o que resta. */
    public function retirar(int $biz, int $autor, int $entrada, string $motivo, ?int $quantidade = null): void
    {
        $this->comEntrada($biz, $entrada, function (object $e) use ($biz, $autor, $motivo, $quantidade): void {
            if (! array_key_exists($motivo, self::PERDAS)) {
                throw new DomainException('Diga se venceu ou estragou.');
            }
            if ($motivo === 'vencido' && ($e->validade === null || $e->validade >= today()->toDateString())) {
                throw new DomainException('Este lote ainda não venceu.');
            }
            $q = $quantidade ?? (float) $e->saldo;
            if ($q <= 0 || $q > (float) $e->saldo + 0.00005) {
                throw new DomainException((float) $e->saldo > 0 ? 'Restam '.$this->n((float) $e->saldo).' deste lote.' : 'Não resta nada deste lote.');
            }
            $t = $this->estoque->sair($biz, (int) $e->location_id, [$this->doLote($e, (float) $q)], $motivo === 'vencido' ? 'Alimento vencido' : 'Alimento estragado', $autor);
            $this->inserir('assoc_alimento_perdas', $biz, ['entrada_id' => (int) $e->id, 'quantidade' => $q, 'motivo' => $motivo, 'transaction_id' => (int) $t->getKey(), 'created_by' => $autor]);
        });
    }

    // ---- cesta e família ---------------------------------------------------

    public function criarCesta(int $biz, int $autor, string $nome): int
    {
        $nome = $this->nome($nome, 'Dê um nome à cesta.');
        if (DB::table('assoc_cestas')->where('business_id', $biz)->where('nome', $nome)->exists()) {
            throw new DomainException('Já existe uma cesta com este nome.');
        }

        return $this->inserir('assoc_cestas', $biz, ['nome' => $nome, 'created_by' => $autor]);
    }

    /** Quanto de um alimento vai em cada cesta. Zero tira o alimento. Não muda o que já foi entregue. */
    public function porItem(int $biz, int $cesta, int $alimento, int $quantidade): void
    {
        if (! DB::table('assoc_cestas')->where('business_id', $biz)->where('id', $cesta)->exists() || ! DB::table('assoc_alimentos')->where('business_id', $biz)->where('id', $alimento)->exists()) {
            throw new DomainException('Cesta ou alimento não encontrado.');
        }
        if ($quantidade < 0 || $quantidade > 1000) {
            throw new DomainException('Confira a quantidade.');
        }
        if ($quantidade === 0) {
            DB::table('assoc_cesta_itens')->where('business_id', $biz)->where('cesta_id', $cesta)->where('alimento_id', $alimento)->delete();

            return;
        }
        DB::table('assoc_cesta_itens')->upsert([['business_id' => $biz, 'cesta_id' => $cesta, 'alimento_id' => $alimento, 'quantidade' => $quantidade, 'created_at' => now(), 'updated_at' => now()]], ['cesta_id', 'alimento_id'], ['quantidade', 'updated_at']);
    }

    public function cadastrarFamilia(int $biz, int $autor, string $nome, ?string $telefone, ?int $pessoas): int
    {
        $nome = $this->nome($nome, 'Diga o nome de quem responde pela família.', 160);
        $fone = substr((string) preg_replace('/\D/', '', (string) $telefone), 0, 20);
        $chave = hash_hmac('sha256', $biz.'|'.mb_strtolower($nome).'|'.$fone, (string) config('app.key'));

        return DB::transaction(function () use ($biz, $autor, $nome, $fone, $pessoas, $chave): int {
            DB::table('business')->where('id', $biz)->lockForUpdate()->first(['id']);
            $ja = DB::table('assoc_familias')->where('business_id', $biz)->where('chave', $chave)->first(['id', 'encerrada_em']);
            if ($ja !== null && $ja->encerrada_em === null) {
                throw new DomainException('Esta família já está cadastrada.');
            }
            if ($ja !== null) {
                DB::table('assoc_familias')->where('id', $ja->id)->update(['encerrada_em' => null, 'pessoas' => $pessoas, 'updated_at' => now()]);

                return (int) $ja->id;
            }

            return $this->inserir('assoc_familias', $biz, ['nome' => encrypt($nome, false), 'telefone' => $fone === '' ? null : encrypt($fone, false), 'chave' => $chave, 'pessoas' => $pessoas, 'created_by' => $autor]);
        });
    }

    public function encerrarFamilia(int $biz, int $familia): void
    {
        if (DB::table('assoc_familias')->where('business_id', $biz)->where('id', $familia)->whereNull('encerrada_em')->update(['encerrada_em' => now(), 'updated_at' => now()]) === 0) {
            throw new DomainException('Família não encontrada.');
        }
    }

    // ---- entrega -----------------------------------------------------------

    /**
     * Entrega uma cesta e baixa os itens, do lote que vence antes para o que vence depois. Vencido não sai.
     * A segunda no mês para a mesma família só sai com `$autoriza` e motivo.
     */
    public function entregar(int $biz, int $autor, int $familia, int $cesta, bool $autoriza, string $motivo = '', string $quemRecebeu = ''): int
    {
        $itens = DB::table('assoc_cesta_itens as i')->join('assoc_cestas as c', 'c.id', '=', 'i.cesta_id')->where('c.business_id', $biz)->where('c.id', $cesta)->pluck('i.quantidade', 'i.alimento_id')->all();
        if ($itens === []) {
            throw new DomainException('Esta cesta ainda não tem alimentos.');
        }

        return DB::transaction(function () use ($biz, $autor, $familia, $cesta, $autoriza, $motivo, $quemRecebeu, $itens): int {
            if (DB::table('assoc_familias')->where('business_id', $biz)->where('id', $familia)->whereNull('encerrada_em')->lockForUpdate()->first(['id']) === null) {
                throw new DomainException('Família não encontrada.');
            }
            $alimentos = $this->travarAlimentos($biz, array_keys($itens));
            $mes = today()->format('Y-m');
            $segunda = DB::table('assoc_cesta_entregas')->where('business_id', $biz)->where('familia_id', $familia)->where('competencia', $mes)->whereNull('cancelada_em')->exists();
            if ($segunda && ! $autoriza) {
                throw new DomainException('Esta família já recebeu cesta neste mês. Peça a autorização da coordenação.');
            }
            if ($segunda && trim($motivo) === '') {
                throw new DomainException('Esta família já recebeu cesta neste mês. Escreva o motivo da segunda.');
            }
            $id = $this->inserir('assoc_cesta_entregas', $biz, ['familia_id' => $familia, 'cesta_id' => $cesta, 'competencia' => $mes, 'entregue_em' => today()->toDateString(),
                'autorizada_por' => $segunda ? $autor : null, 'motivo' => $segunda ? encrypt(mb_substr(trim($motivo), 0, 500), false) : null, 'created_by' => $autor] + $this->recibo($quemRecebeu));
            $saem = [];
            foreach ($alimentos as $a) {
                $saem = array_merge($saem, $this->lotesQueSaem($biz, $a, (int) $itens[$a->id]));
            }
            $locais = $alimentos->pluck('location_id')->unique();
            if ($locais->count() > 1) {
                throw new DomainException('Os alimentos desta cesta estão em locais diferentes.');
            }
            $t = $this->estoque->sair($biz, (int) $locais->first(), $saem, 'Cesta, entrega nº '.$id, $autor);
            DB::table('assoc_cesta_entregas')->where('id', $id)->update(['transaction_id' => (int) $t->getKey()]);

            return $id;
        });
    }

    /** A família recebeu: quem assinou por ela. */
    public function confirmar(int $biz, int $entrega, string $quemRecebeu): void
    {
        if (trim($quemRecebeu) === '') {
            throw new DomainException('Diga quem recebeu.');
        }
        if (DB::table('assoc_cesta_entregas')->where('business_id', $biz)->where('id', $entrega)->whereNull('cancelada_em')->whereNull('confirmada_em')->update($this->recibo($quemRecebeu) + ['updated_at' => now()]) === 0) {
            throw new DomainException('Esta entrega já foi confirmada ou cancelada.');
        }
    }

    /** Cancela uma vez só: os alimentos voltam para os mesmos lotes. */
    public function cancelarEntrega(int $biz, int $autor, int $entrega): void
    {
        DB::transaction(function () use ($biz, $autor, $entrega): void {
            $e = DB::table('assoc_cesta_entregas')->where('business_id', $biz)->where('id', $entrega)->lockForUpdate()->first();
            if ($e === null || $e->cancelada_em !== null) {
                throw new DomainException('Esta entrega já foi cancelada.');
            }
            DB::table('assoc_alimentos')->where('business_id', $biz)->orderBy('id')->lockForUpdate()->get(['id']);
            $this->estoque->desfazerSaida($biz, (int) $e->transaction_id);
            DB::table('assoc_cesta_entregas')->where('id', $entrega)->update(['cancelada_em' => now(), 'cancelada_por' => $autor, 'transaction_id' => null, 'updated_at' => now()]);
        });
    }

    // ---- leitura -----------------------------------------------------------

    /**
     * Recebido − perdido − entregue = em estoque. O estoque vem do saldo do núcleo, e não desta conta.
     *
     * @return list<array{id: int, nome: string, recebido: float, perdido: float, entregue: float, estoque: float, vencido: float, vence_logo: float, bom: float}>
     */
    public function alimentos(int $biz, int $diasAviso): array
    {
        $hoje = today()->toDateString();
        $logo = today()->addDays($diasAviso)->toDateString();
        $lotes = $this->entradas($biz)->groupBy('e.alimento_id')->selectRaw('e.alimento_id, SUM(e.quantidade) as recebido, SUM(CASE WHEN e.validade < ? THEN '.self::SALDO.' ELSE 0 END) as vencido, SUM(CASE WHEN e.validade BETWEEN ? AND ? THEN '.self::SALDO.' ELSE 0 END) as logo', [$hoje, $hoje, $logo])->get()->keyBy('alimento_id');
        $perdas = DB::table('assoc_alimento_perdas as p')->join('assoc_alimento_entradas as e', 'e.id', '=', 'p.entrada_id')->where('p.business_id', $biz)->groupBy('e.alimento_id')->selectRaw('e.alimento_id, SUM(p.quantidade) as q')->pluck('q', 'alimento_id');
        $entregue = $this->entregues($biz)->groupBy('e.alimento_id')->selectRaw('e.alimento_id, SUM(m.quantity) as q')->pluck('q', 'alimento_id');

        return DB::table('assoc_alimentos as a')->leftJoin('variation_location_details as s', fn ($j) => $j->on('s.variation_id', '=', 'a.variation_id')->on('s.location_id', '=', 'a.location_id'))
            ->where('a.business_id', $biz)->orderBy('a.nome')->limit(500)->get(['a.id', 'a.nome', 's.qty_available'])
            ->map(function ($a) use ($lotes, $perdas, $entregue) {
                $l = $lotes[$a->id] ?? null;
                $estoque = (float) $a->qty_available;
                $vencido = (float) ($l->vencido ?? 0);

                return ['id' => (int) $a->id, 'nome' => (string) $a->nome, 'recebido' => (float) ($l->recebido ?? 0), 'perdido' => (float) ($perdas[$a->id] ?? 0), 'entregue' => (float) ($entregue[$a->id] ?? 0),
                    'estoque' => $estoque, 'vencido' => $vencido, 'vence_logo' => (float) ($l->logo ?? 0), 'bom' => max(0.0, round($estoque - $vencido, 4))];
            })->all();
    }

    /** Doações que ainda têm saldo ou chegaram há pouco. @return Collection<int, \stdClass> */
    public function lotes(int $biz): Collection
    {
        return $this->entradas($biz)->join('assoc_alimentos as a', 'a.id', '=', 'e.alimento_id')
            ->where(fn ($q) => $q->whereRaw(self::SALDO.' > 0.00005')->orWhere('e.recebida_em', '>=', today()->subDays(90)->toDateString()))
            ->orderByRaw(self::SALDO.' > 0.00005 DESC')->orderByRaw('e.validade IS NULL')->orderBy('e.validade')->orderBy('e.id')->limit(500)
            ->get(['e.id', 'a.nome as alimento', 'e.doador', 'e.quantidade', 'e.validade', 'e.recebida_em', DB::raw(self::SALDO.' as saldo')]);
    }

    /** Quantas unidades vencidas esperam sair e quantas vencem logo. Só contagem, para o Início. @return array{vencido: float, vence_logo: float} */
    public function avisos(int $biz, int $diasAviso): array
    {
        $l = $this->alimentos($biz, $diasAviso);

        return ['vencido' => (float) array_sum(array_column($l, 'vencido')), 'vence_logo' => (float) array_sum(array_column($l, 'vence_logo'))];
    }

    /**
     * Prestação de contas ao doador, do ano: o que chegou, o que foi entregue, o que se perdeu e o que resta.
     * Diz quantas famílias, nunca quais.
     */
    public function prestacao(int $biz, int $entrada, int $ano): string
    {
        $d = DB::table('assoc_alimento_entradas')->where('business_id', $biz)->where('id', $entrada)->first(['contact_id', 'doador']) ?? throw new DomainException('Doação não encontrada.');
        $doDoador = fn (Builder $q) => ($d->contact_id !== null ? $q->where('e.contact_id', $d->contact_id) : $q->whereNull('e.contact_id')->where('e.doador', $d->doador))->whereBetween('e.recebida_em', [$ano.'-01-01', $ano.'-12-31']);
        $chegou = $doDoador($this->entradas($biz))->join('assoc_alimentos as a', 'a.id', '=', 'e.alimento_id')->groupBy('a.id', 'a.nome')->orderBy('a.nome')->selectRaw('a.id, a.nome, SUM(e.quantidade) as q, SUM('.self::SALDO.') as resta')->get();
        if ($chegou->isEmpty()) {
            throw new DomainException('Nenhuma doação deste doador em '.$ano.'.');
        }
        $entregue = $doDoador($this->entregues($biz))->groupBy('e.alimento_id')->selectRaw('e.alimento_id, SUM(m.quantity) as q')->pluck('q', 'alimento_id');
        $perdido = $doDoador(DB::table('assoc_alimento_perdas as p')->join('assoc_alimento_entradas as e', 'e.id', '=', 'p.entrada_id')->where('p.business_id', $biz))->groupBy('e.alimento_id')->selectRaw('e.alimento_id, SUM(p.quantidade) as q')->pluck('q', 'alimento_id');
        $familias = (int) $doDoador($this->entregues($biz))->distinct()->count('x.familia_id');
        $linhas = $chegou->map(fn ($c) => "{$c->nome}: recebemos {$this->n((float) $c->q)}, entregamos {$this->n((float) ($entregue[$c->id] ?? 0))}, perdemos {$this->n((float) ($perdido[$c->id] ?? 0))}, restam {$this->n((float) $c->resta)}.")->implode("\n");

        return "Prestação de contas de {$ano} para {$d->doador}\n\n{$linhas}\n\n".($familias === 0 ? 'Ainda não foi entregue em cestas.' : ($familias === 1 ? 'Chegou a 1 família.' : "Chegou a {$familias} famílias."))."\nObrigado pela doação.";
    }

    // ------------------------------------------------------------------

    /** Doações de pé com o lote do estoque do núcleo ao lado. */
    private function entradas(int $biz): Builder
    {
        return DB::table('assoc_alimento_entradas as e')->join('purchase_lines as l', 'l.id', '=', 'e.purchase_line_id')->where('e.business_id', $biz)->whereNull('e.cancelada_em');
    }

    /** O que saiu em cesta, ligado ao lote de onde saiu. */
    private function entregues(int $biz): Builder
    {
        return DB::table('assoc_cesta_entregas as x')->join('stock_adjustment_lines as s', 's.transaction_id', '=', 'x.transaction_id')->join('transaction_sell_lines_purchase_lines as m', 'm.stock_adjustment_line_id', '=', 's.id')
            ->join('assoc_alimento_entradas as e', 'e.purchase_line_id', '=', 'm.purchase_line_id')->where('x.business_id', $biz)->where('e.business_id', $biz)->whereNull('x.cancelada_em');
    }

    /** @param  list<int>  $ids  @return Collection<int, \stdClass> */
    private function travarAlimentos(int $biz, array $ids): Collection
    {
        $l = DB::table('assoc_alimentos')->where('business_id', $biz)->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
        if ($l->count() !== count(array_unique($ids))) {
            throw new DomainException('Alimento não encontrado.');
        }

        return $l;
    }

    /** @return list<array<string, mixed>> um item por lote, o que vence antes primeiro */
    private function lotesQueSaem(int $biz, object $alimento, int $precisa): array
    {
        $lotes = $this->entradas($biz)->where('e.alimento_id', $alimento->id)->whereRaw(self::SALDO.' > 0.00005')->where(fn ($q) => $q->whereNull('e.validade')->orWhere('e.validade', '>=', today()->toDateString()))
            ->orderByRaw('e.validade IS NULL')->orderBy('e.validade')->orderBy('e.id')->get(['e.purchase_line_id', DB::raw(self::SALDO.' as saldo')]);
        $tem = (float) $lotes->sum('saldo');
        if ($tem + 0.00005 < $precisa) {
            throw new DomainException("Falta {$alimento->nome}: a cesta leva {$precisa} e só há {$this->n($tem)} na validade.");
        }
        $falta = (float) $precisa;
        $saem = [];
        foreach ($lotes as $l) {
            $q = min($falta, (float) $l->saldo);
            $saem[] = ['variation_id' => (int) $alimento->variation_id, 'quantidade' => $q, 'custo' => 0, 'lote_id' => (int) $l->purchase_line_id];
            $falta = round($falta - $q, 4);
            if ($falta <= 0.00005) {
                break;
            }
        }

        return $saem;
    }

    /** Trava o alimento, relê o lote e entrega a doação a `$fn`. */
    private function comEntrada(int $biz, int $entrada, \Closure $fn): void
    {
        $alimento = (int) (DB::table('assoc_alimento_entradas')->where('business_id', $biz)->where('id', $entrada)->value('alimento_id') ?? throw new DomainException('Doação não encontrada.'));
        DB::transaction(function () use ($biz, $entrada, $alimento, $fn): void {
            $a = $this->travarAlimentos($biz, [$alimento])->first();
            $e = $this->entradas($biz)->where('e.id', $entrada)->first(['e.*', DB::raw(self::SALDO.' as saldo')]) ?? throw new DomainException('Esta doação já foi cancelada.');
            $e->variation_id = $a->variation_id;
            $e->location_id = $a->location_id;
            $fn($e);
        });
    }

    /** @return array<string, mixed> */
    private function doLote(object $e, float $quantidade): array
    {
        return ['variation_id' => (int) $e->variation_id, 'quantidade' => $quantidade, 'custo' => 0, 'lote_id' => (int) $e->purchase_line_id];
    }

    /** @return array<string, mixed> */
    private function recibo(string $quem): array
    {
        return trim($quem) === '' ? [] : ['confirmada_em' => now(), 'quem_recebeu' => encrypt(mb_substr(trim($quem), 0, 160), false)];
    }

    private function nome(string $v, string $falta, int $max = 120): string
    {
        $v = trim((string) preg_replace('/\s+/', ' ', $v));
        if ($v === '') {
            throw new DomainException($falta);
        }

        return mb_substr($v, 0, $max);
    }

    /** @param  array<string, mixed>  $d */
    private function inserir(string $tabela, int $biz, array $d): int
    {
        return (int) DB::table($tabela)->insertGetId($d + ['business_id' => $biz, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function n(float $v): string
    {
        return rtrim(rtrim(number_format($v, 4, ',', '.'), '0'), ',');
    }
}

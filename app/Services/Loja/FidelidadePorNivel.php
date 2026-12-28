<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Services\Pessoas\PessoaEscopo;
use App\Transaction;
use App\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fidelidade por nível (G16, chave `fidelidade_por_nivel`, UC-VLOJ-510 a 514), sobre os pontos que o sistema já tem.
 *
 *   comprado = vendas finalizadas − devolvido, nos últimos N meses (N é o valor da chave; 12 se só ligou);
 *   nível    = o de maior mínimo que o comprado alcança; abaixo do primeiro não há nível e o ponto vale 1;
 *   pontos   = parte inteira de (valor da venda ÷ valor por ponto × multiplicador), até o teto por venda da empresa.
 *
 * Vale o nível que a cliente tinha ANTES da venda: a compra que faz subir já conta na próxima. O multiplicador fica guardado na
 * venda, e editar ou devolver refaz os pontos com ele. Resgate, validade e valor do ponto não mudam. Nível é da empresa inteira.
 * Tier 0: empresa sempre recebida.
 */
final class FidelidadePorNivel
{
    public const REGRA = 'fidelidade_por_nivel';

    public const LIMITE = 100;

    public function __construct(private readonly RegrasDaLoja $regras) {}

    public function ligada(int $biz): bool
    {
        return $this->regras->ligada($biz, self::REGRA);
    }

    public function meses(int $biz): int
    {
        $valor = $this->regras->valor($biz, self::REGRA);

        return is_numeric($valor) && (int) $valor >= 1 ? min(60, (int) $valor) : 12;
    }

    /** @return list<array{nome: string, minimo: float, multiplicador: float}> do menor para o maior */
    public function niveis(int $biz): array
    {
        return DB::table('loja_niveis')->where('business_id', $biz)->orderBy('minimo')->get(['nome', 'minimo', 'multiplicador'])
            ->map(fn ($n) => ['nome' => (string) $n->nome, 'minimo' => (float) $n->minimo, 'multiplicador' => (float) $n->multiplicador])->all();
    }

    /** Troca a lista inteira. @param list<array{nome: string, minimo: float, multiplicador: float}> $niveis */
    public function salvar(int $biz, array $niveis, int $userId): void
    {
        usort($niveis, fn ($a, $b) => $a['minimo'] <=> $b['minimo']);
        foreach ($niveis as $i => $n) {
            if ($i > 0 && abs($n['minimo'] - $niveis[$i - 1]['minimo']) < 0.005) {
                throw new LojaException("{$n['nome']} e {$niveis[$i - 1]['nome']} começam no mesmo valor.");
            }
            if ($i > 0 && $n['multiplicador'] < $niveis[$i - 1]['multiplicador']) {
                throw new LojaException("{$n['nome']} pede mais compra que {$niveis[$i - 1]['nome']} e dá menos pontos.");
            }
        }
        DB::transaction(function () use ($biz, $niveis, $userId) {
            DB::table('loja_niveis')->where('business_id', $biz)->delete();
            DB::table('loja_niveis')->insert(array_map(fn ($n) => ['business_id' => $biz, 'nome' => $n['nome'], 'minimo' => $n['minimo'], 'multiplicador' => $n['multiplicador'],
                'updated_by' => $userId, 'created_at' => now(), 'updated_at' => now()], $niveis));
        });
    }

    /**
     * Quanto multiplica os pontos desta venda. Venda que já tem o nível guardado, da mesma cliente, usa o guardado.
     * Desligada, ou venda sem cliente cadastrada: 1.
     */
    public function multiplicador(int $biz, int $cliente, ?Transaction $venda = null): float
    {
        if ($cliente <= 0) {
            return 1.0;
        }
        $ligada = $this->ligada($biz);
        // O guardado vale mesmo depois de desligar: senão devolver uma peça tiraria pontos que não eram dela.
        if ($venda !== null && ($ligada || ((int) $venda->rp_earned > 0 && Schema::hasTable('loja_nivel_da_venda')))) {
            $guardado = DB::table('loja_nivel_da_venda')->where('business_id', $biz)->where('transaction_id', $venda->id)->where('contact_id', $cliente)->value('multiplicador');
            if ($guardado !== null) {
                return (float) $guardado;
            }
            // Finalizada antes de a loja ligar o nível: os pontos dela continuam os de quando foi feita.
            if ((string) $venda->getOriginal('status') === 'final' && (int) $venda->getOriginal('contact_id') === $cliente) {
                return 1.0;
            }
        }

        return $ligada ? $this->nivel($biz, $cliente, $venda?->id)['multiplicador'] ?? 1.0 : 1.0;
    }

    /** Guarda na venda o nível com que os pontos foram contados. Chamar depois de gravar a venda. */
    public function guardar(Transaction $venda): void
    {
        $biz = (int) $venda->business_id;
        if ((string) $venda->status !== 'final' || $venda->type !== 'sell' || (int) $venda->contact_id <= 0 || ! $this->ligada($biz)) {
            return;
        }
        $ja = DB::table('loja_nivel_da_venda')->where('transaction_id', $venda->id)->value('contact_id');
        if ($ja !== null && (int) $ja === (int) $venda->contact_id) {
            return;
        }
        $nivel = $this->nivel($biz, (int) $venda->contact_id, (int) $venda->id);
        DB::table('loja_nivel_da_venda')->updateOrInsert(['transaction_id' => $venda->id], ['business_id' => $biz, 'contact_id' => $venda->contact_id, 'nome' => $nivel['nome'] ?? null,
            'multiplicador' => $nivel['multiplicador'] ?? 1, 'created_at' => now()]);
    }

    /** @return array{nome: string, minimo: float, multiplicador: float}|null */
    private function nivel(int $biz, int $cliente, ?int $menosEsta = null): ?array
    {
        if (DB::table('contacts')->where('business_id', $biz)->where('id', $cliente)->where('is_default', 0)->doesntExist()) {
            return null;
        }
        $comprado = (float) $this->comprado($biz, now()->subMonthsNoOverflow($this->meses($biz)))->where('t.contact_id', $cliente)
            ->when($menosEsta, fn (Builder $q) => $q->where('t.id', '<>', $menosEsta)->where(fn ($w) => $w->whereNull('t.return_parent_id')->orWhere('t.return_parent_id', '<>', $menosEsta)))->value('comprado');

        return $this->doValor($this->niveis($biz), $comprado);
    }

    /** @param list<array{nome: string, minimo: float, multiplicador: float}> $niveis @return array{nome: string, minimo: float, multiplicador: float}|null */
    private function doValor(array $niveis, float $comprado): ?array
    {
        $nivel = null;
        foreach ($niveis as $n) {
            $nivel = $comprado + 0.005 >= $n['minimo'] ? $n : $nivel;
        }

        return $nivel;
    }

    /**
     * As clientes que mais compraram no período, com o nível e quanto falta para o próximo.
     *
     * @return array{clientes: list<array<string, mixed>>, por_nivel: array<string, int>, cortou: bool}
     */
    public function clientes(int $biz, User $user, string $busca): array
    {
        $niveis = $this->niveis($biz);
        $like = '%'.addcslashes(trim($busca), '%_\\').'%';
        $q = DB::table('contacts')->joinSub($this->comprado($biz, now()->subMonthsNoOverflow($this->meses($biz)))->groupBy('t.contact_id')->addSelect('t.contact_id'), 'x', 'x.contact_id', '=', 'contacts.id')
            ->where('contacts.business_id', $biz)->whereNull('contacts.deleted_at')->where('contacts.is_default', 0)->where('x.comprado', '>', 0);
        PessoaEscopo::viewOwn($q, 'customer', $user);
        $porNivel = [];
        foreach ((clone $q)->pluck('x.comprado') as $v) {
            $nome = $this->doValor($niveis, (float) $v)['nome'] ?? 'Sem nível';
            $porNivel[$nome] = ($porNivel[$nome] ?? 0) + 1;
        }
        $linhas = $q->when(trim($busca) !== '', fn ($w) => $w->where(fn ($x) => $x->where('contacts.name', 'like', $like)->orWhere('contacts.mobile', 'like', $like)))
            ->orderByDesc('x.comprado')->orderBy('contacts.id')->limit(self::LIMITE + 1)->get(['contacts.id', 'contacts.name', 'contacts.total_rp', 'x.comprado']);

        return ['por_nivel' => $porNivel, 'cortou' => $linhas->count() > self::LIMITE, 'clientes' => $linhas->take(self::LIMITE)->map(function ($c) use ($niveis) {
            $comprado = round((float) $c->comprado, 2);
            $nivel = $this->doValor($niveis, $comprado);
            $proximo = collect($niveis)->first(fn ($n) => $n['minimo'] > $comprado + 0.005);

            return ['id' => (int) $c->id, 'nome' => (string) $c->name, 'comprado' => $comprado, 'pontos' => (int) $c->total_rp, 'nivel' => $nivel['nome'] ?? null, 'multiplicador' => $nivel['multiplicador'] ?? 1.0,
                'proximo' => $proximo['nome'] ?? null, 'falta' => $proximo === null ? null : round($proximo['minimo'] - $comprado, 2)];
        })->values()->all()];
    }

    /** Vendido − devolvido no período, sem agrupar. */
    private function comprado(int $biz, CarbonInterface $de): Builder
    {
        return DB::table('transactions as t')->where('t.business_id', $biz)->where('t.transaction_date', '>=', $de)->where('t.transaction_date', '<=', now()->endOfDay())
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('t.type', 'sell')->where('t.status', 'final'))->orWhere(fn ($w) => $w->where('t.type', 'sell_return')->where('t.status', '<>', 'cancelled')))
            ->selectRaw("COALESCE(SUM(IF(t.type = 'sell', t.final_total, -t.final_total)), 0) as comprado");
    }
}

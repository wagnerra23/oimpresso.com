<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Services\LancamentoDeTitulo;
use Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro;

/**
 * Uma rotina do Financeiro (US-FIN-100): a pessoa preenche os campos, vê a prévia e só então confirma. A mesma tela serve
 * a todas. Cada uma é uma função de `RecursosDoFinanceiro::CATALOGO`, desligada por empresa.
 *
 * Tier 0 (ADR 0093): `$biz` é sempre recebido e filtrado; id de outra empresa não aparece na lista nem é aceito.
 * Recusa vira \DomainException, com a frase para a tela.
 */
abstract class Rotina
{
    /** Chave no catálogo de funções. */
    abstract public function chave(): string;

    /**
     * Campos da tela, na ordem. tipo: texto, valor, numero, data, mes, escolha, varios ou area.
     *
     * @return list<array{nome: string, rotulo: string, tipo: string, obrigatorio?: bool, padrao?: mixed, dica?: string, opcoes?: list<array{id: int|string, texto: string}>}>
     */
    abstract public function campos(int $biz): array;

    /**
     * O que vai acontecer, sem gravar nada.
     *
     * @param  array<string, mixed>  $d
     * @return array{colunas: list<string>, linhas: list<list<string>>, resumo: list<array{0: string, 1: string}>, avisos: list<string>}
     */
    abstract public function previa(int $biz, array $d, User $quem): array;

    /**
     * Grava. Já roda dentro da transação.
     *
     * @param  array<string, mixed>  $d
     * @return string a frase do que foi feito
     */
    abstract public function fazer(int $biz, array $d, User $quem): string;

    /** Só mostra: a tela não oferece confirmar, e gravar é recusado. */
    public function soConsulta(): bool
    {
        return $this instanceof Consulta;
    }

    /** O mês escolhido (aaaa-mm), com o primeiro e o último dia. @return array{0: string, 1: string, 2: string} */
    protected static function mesInteiro(array $d, string $campo = 'mes'): array
    {
        $mes = (string) ($d[$campo] ?? '');
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes)) {
            throw new \DomainException('Escolha o mês.');
        }
        $inicio = \Carbon\CarbonImmutable::parse($mes.'-01');

        return [$mes, $inicio->toDateString(), $inicio->endOfMonth()->toDateString()];
    }

    /** Baixas em que o dinheiro andou no período, com o título. O valor é principal + juros + multa − desconto; estorno abate. */
    protected function dinheiro(int $biz, string $de, string $ate): \Illuminate\Database\Query\Builder
    {
        return DB::table('fin_titulo_baixas as b')->join('fin_titulos as t', 't.id', '=', 'b.titulo_id')->where('b.business_id', $biz)->where('t.business_id', $biz)
            ->whereBetween('b.data_baixa', [$de, $ate])
            ->where(fn ($q) => $q->whereNull('b.meio_pagamento')->orWhereNotIn('b.meio_pagamento', [...\Modules\Financeiro\Models\TituloBaixa::MEIOS_FORA_DO_CAIXA, 'retencao']));
    }

    protected const DINHEIRO = 'SUM(b.valor_baixa + b.juros + b.multa - b.desconto)';

    /** @return list<string> para a rotina aparecer; basta uma */
    public function permissoes(): array
    {
        return ['financeiro.dashboard.view'];
    }

    /**
     * A permissão da ação que a rotina faz, além da de cima; basta uma. Vazio só para quem não grava. Não tem padrão de
     * propósito: rotina nova sem dizer a dela não compila.
     *
     * @return list<string>
     */
    abstract public function paraFazer(): array;

    /** Arquivos que a rotina montou, para baixar na tela. @return list<array{nome: string, situacao: string, url: string|null}> */
    public function arquivos(int $biz): array
    {
        return [];
    }

    public function nome(): string
    {
        return RecursosDoFinanceiro::CATALOGO[$this->chave()][0];
    }

    public function descricao(): string
    {
        return RecursosDoFinanceiro::CATALOGO[$this->chave()][1];
    }

    /** @param list<string> $colunas @param list<list<string>> $linhas @param list<array{0: string, 1: string}> $resumo @param list<string> $avisos */
    protected function quadro(array $colunas, array $linhas, array $resumo = [], array $avisos = []): array
    {
        return ['colunas' => $colunas, 'linhas' => $linhas, 'resumo' => $resumo, 'avisos' => $avisos];
    }

    protected static function reais(int $centavos): string
    {
        return ($centavos < 0 ? '-' : '').'R$ '.number_format(abs($centavos) / 100, 2, ',', '.');
    }

    protected static function centavos(mixed $valor): int
    {
        return (int) round(((float) $valor) * 100);
    }

    protected static function dia(mixed $data): string
    {
        return \Carbon\CarbonImmutable::parse((string) $data)->format('d/m/Y');
    }

    protected static function data(array $d, string $campo): \Carbon\CarbonImmutable
    {
        $v = (string) ($d[$campo] ?? '');
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            throw new \DomainException('Informe a data.');
        }

        return \Carbon\CarbonImmutable::parse($v)->startOfDay();
    }

    /** @param iterable<\Modules\Financeiro\Models\Titulo> $titulos @throws \DomainException a multa e os juros devidos sumiriam (UC-VLOJ-782) */
    protected static function semPerderAtraso(iterable $titulos, string $novo, \App\User $quem, string $oQue, int $cobrado = 0): void
    {
        $recusa = app(\Modules\Financeiro\Services\RecebimentoComAcrescimo::class)->recusaDeNovoPrazo($titulos, $novo, $quem, $oQue, $cobrado);
        if ($recusa !== null) {
            throw new \DomainException($recusa);
        }
    }

    /** Divide em partes iguais, em centavos: a sobra vai para as primeiras, e a soma fecha. @return list<int> */
    protected static function dividir(int $centavos, int $partes): array
    {
        $cada = intdiv($centavos, $partes);
        $sobra = $centavos - $cada * $partes;

        return array_map(fn (int $i) => $cada + ($i < $sobra ? 1 : 0), range(0, $partes - 1));
    }

    /**
     * Títulos em aberto da empresa, pelos ids escolhidos, travados. Um que não serve recusa tudo.
     *
     * @return Collection<int, Titulo>
     */
    protected function abertos(int $biz, mixed $ids, ?string $tipo = null): Collection
    {
        $ids = array_values(array_unique(array_map('intval', (array) $ids)));
        if ($ids === []) {
            throw new \DomainException('Escolha ao menos uma conta.');
        }
        $titulos = $this->daPessoa($biz)->whereIn('id', $ids)->when($tipo, fn ($q) => $q->where('tipo', $tipo))
            ->whereIn('status', ['aberto', 'parcial'])->where('valor_aberto', '>=', 0.01)->orderBy('fin_titulos.vencimento')->orderBy('fin_titulos.id')->lockForUpdate()->get()->toBase();
        if ($titulos->count() !== count($ids)) {
            throw new \DomainException('Uma das contas escolhidas não está mais em aberto. Abra a rotina de novo.');
        }

        return $titulos;
    }

    /**
     * As contas que a pessoa pode ver: com a função por loja ligada, só as das lojas dela.
     *
     * @return \Illuminate\Database\Eloquent\Builder<Titulo>
     */
    protected function daPessoa(int $biz): \Illuminate\Database\Eloquent\Builder
    {
        $quem = auth()->user();

        return app(\Modules\Financeiro\Services\Recursos\ContasDaLoja::class)->limitar(Titulo::query()->where('fin_titulos.business_id', $biz), $biz, $quem instanceof User ? $quem : null);
    }

    /** Quantas contas a lista mostra de uma vez. */
    protected const LISTA = 300;

    /** @return list<array{id: int, texto: string}> */
    protected function opcoesDeTitulos(int $biz, string $tipo, ?\Closure $filtro = null): array
    {
        return $this->daPessoa($biz)->where('tipo', $tipo)->whereIn('status', ['aberto', 'parcial'])->where('valor_aberto', '>=', 0.01)
            ->when($filtro, $filtro)->orderBy('vencimento')->limit(self::LISTA)->get()
            ->map(fn (Titulo $t) => ['id' => (int) $t->id, 'texto' => ($t->cliente_descricao ?: 'Sem nome').' · '.$t->numero.' · vence '.self::dia($t->vencimento).' · '.self::reais(self::centavos($t->valor_aberto))])->all();
    }

    /** @return list<int> */
    private function contasReservadas(int $biz): array
    {
        $quem = auth()->user();

        return app(\App\Contracts\Financeiro\ContasDaPessoa::class)->bloqueadas($biz, $quem instanceof User ? $quem : null);
    }

    /** @return list<array{id: int, texto: string}> */
    protected function opcoesDeContas(int $biz): array
    {
        return DB::table('fin_contas_bancarias as c')->join('accounts as a', 'a.id', '=', 'c.account_id')->where('c.business_id', $biz)->where('a.business_id', $biz)
            ->whereNotIn('c.account_id', $this->contasReservadas($biz))->whereNull('c.deleted_at')->whereNull('a.deleted_at')->orderBy('a.name')->get(['c.id', 'a.name'])->map(fn ($c) => ['id' => (int) $c->id, 'texto' => (string) $c->name])->all();
    }

    protected function contaDaEmpresa(int $biz, mixed $id): int
    {
        $ok = DB::table('fin_contas_bancarias')->where('business_id', $biz)->where('id', (int) $id)->whereNotIn('account_id', $this->contasReservadas($biz))->whereNull('deleted_at')->exists();

        return $ok ? (int) $id : throw new \DomainException('Escolha a conta bancária.');
    }

    /** @param list<string> $tipos @return list<array{id: int, texto: string}> */
    protected function opcoesDePlanos(int $biz, array $tipos): array
    {
        return DB::table('fin_planos_conta')->where('business_id', $biz)->whereIn('tipo', $tipos)->where('ativo', true)->where('aceita_lancamento', true)->whereNull('deleted_at')
            ->orderBy('codigo')->get(['id', 'codigo', 'nome'])->map(fn ($p) => ['id' => (int) $p->id, 'texto' => "{$p->codigo} {$p->nome}"])->all();
    }

    protected function planoDaEmpresa(int $biz, mixed $id): ?int
    {
        if (! $id) {
            return null;
        }
        $ok = DB::table('fin_planos_conta')->where('business_id', $biz)->where('id', (int) $id)->where('ativo', true)->whereNull('deleted_at')->exists();

        return $ok ? (int) $id : throw new \DomainException('Escolha o plano de contas da lista.');
    }

    /** @param list<string> $tipos @return list<array{id: int, texto: string}> */
    protected function opcoesDeContatos(int $biz, array $tipos): array
    {
        return DB::table('contacts')->where('business_id', $biz)->whereIn('type', $tipos)->whereNull('deleted_at')->orderBy('name')->limit(1000)
            ->get(['id', 'name', 'supplier_business_name'])->map(fn ($c) => ['id' => (int) $c->id, 'texto' => (string) ($c->name ?: $c->supplier_business_name)])->all();
    }

    protected function contatoDaEmpresa(int $biz, mixed $id): object
    {
        return DB::table('contacts')->where('business_id', $biz)->where('id', (int) $id)->whereNull('deleted_at')->first(['id', 'name', 'supplier_business_name'])
            ?? throw new \DomainException('Escolha a pessoa da lista.');
    }

    /** @param array<string, mixed> $dados */
    protected function lancar(int $biz, string $tipo, int $centavos, string $pessoa, string $vencimento, User $quem, array $dados = []): Titulo
    {
        return app(LancamentoDeTitulo::class)->criar(array_filter($dados, fn ($v) => $v !== null) + ['business_id' => $biz, 'tipo' => $tipo,
            'valor_total' => number_format($centavos / 100, 2, '.', ''), 'cliente_descricao' => $pessoa, 'vencimento' => $vencimento,
            'competencia_mes' => substr($vencimento, 0, 7), 'created_by' => $quem->id, 'updated_by' => $quem->id]);
    }

    /** Baixa sem dinheiro (compensação, retenção) da conta, no valor dado: o resto segue em aberto na mesma conta. */
    protected function abater(Titulo $t, int $centavos, string $meio, string $porque, User $quem): void
    {
        $aberto = self::centavos($t->valor_aberto) - $centavos;
        if ($aberto < 0) {
            throw new \DomainException('O valor passa do que está em aberto na conta '.$t->numero.'.');
        }
        \Modules\Financeiro\Models\TituloBaixa::create(['business_id' => $t->business_id, 'titulo_id' => $t->id, 'conta_bancaria_id' => null, 'valor_baixa' => $centavos / 100,
            'data_baixa' => now()->toDateString(), 'meio_pagamento' => $meio, 'idempotency_key' => (string) \Illuminate\Support\Str::uuid(),
            'observacoes' => $porque, 'created_by' => $quem->id]);
        $t->fill(['valor_aberto' => $aberto / 100, 'status' => $aberto === 0 ? 'quitado' : 'parcial', 'updated_by' => $quem->id])->save();
    }
}

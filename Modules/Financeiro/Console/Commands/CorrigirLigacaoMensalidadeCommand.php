<?php

declare(strict_types=1);

namespace Modules\Financeiro\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Listeners\BaixarTituloDaFaturaRecorrente;

/**
 * US-FIN-058: a mensalidade do sistema antigo deixa de apontar para a fatura de outro cliente.
 *
 * Na carga de 2026-06-07 o `origem_id` do título recebeu a linha do arquivo, e não o id da fatura. Quem baixa, cancela ou
 * muda o vencimento de uma fatura acha o título por `origem = recurring` + `origem_id`: pagar a fatura de um cliente pode
 * fechar a conta de outro. A linha do arquivo vai muito além do último id de fatura, então cada fatura nova pode cair
 * em mais um título.
 *
 *   (padrão)  simula: mostra a tabela antes e depois. Não grava nada.
 *   --lista   mostra também cada título em aberto que muda.
 *   --apply   grava. Só depois da simulação aprovada (Regra Mestre de valor).
 *
 * A prova de qual é a fatura certa está nela: a carga gravou o id do título no número dela, `RB-{contrato}-{mês}-L{título}`.
 *
 *   certa     já aponta para a própria fatura. Não muda.
 *   religar   tem fatura própria, do mesmo cliente e vencimento, e aponta para outra. Passa a apontar para a dela.
 *   soltar    não tem fatura. Fica sem `origem_id`.
 *   conferir  a prova falha ou se contradiz. Não muda, sai na lista.
 *
 * Só `origem_id` muda. A `origem` segue `recurring`, porque o título é mesmo uma mensalidade: virar `manual` o somaria no
 * resumo da empresa (`ContasDaEmpresa`). Valor, baixa, situação e cliente ficam como estão, e a ligação antiga vai para
 * `metadata.ligacao_desfeita`.
 *
 * Dois caminhos: o "depois" é previsto pela classificação; depois de gravar, a busca que os ouvintes fazem é refeita no
 * banco, e os valores são somados de novo. Se algo não bater, nada é gravado.
 */
class CorrigirLigacaoMensalidadeCommand extends Command
{
    private const LOTE = 500;

    private const CERTA = 'certa';

    private const RELIGAR = 'religar';

    private const SOLTAR = 'soltar';

    private const CONFERIR = 'conferir';

    protected $signature = 'financeiro:corrigir-ligacao-mensalidade
        {--business= : business_id (obrigatório — Tier 0)}
        {--lista : mostra cada título em aberto que muda}
        {--apply : grava (padrão: só simula)}';

    protected $description = 'US-FIN-058: mensalidade importada deixa de apontar para a fatura de outro cliente (simula por padrão)';

    public function handle(): int
    {
        $businessId = (int) $this->option('business');
        if ($businessId <= 0) {
            $this->error('--business=N é obrigatório (Tier 0 — ADR 0093).');

            return self::FAILURE;
        }
        $aplicar = (bool) $this->option('apply');
        $this->info(sprintf('empresa %d · %s', $businessId, $aplicar ? 'APPLY' : 'SIMULAÇÃO, nada é gravado'));

        try {
            return $aplicar
                ? DB::transaction(fn (): int => $this->corrigir($businessId, true))
                : $this->corrigir($businessId, false);
        } catch (\RuntimeException $e) {
            $this->error('Nada foi gravado: '.$e->getMessage().'.');

            return self::FAILURE;
        }
    }

    private function corrigir(int $businessId, bool $aplicar): int
    {
        $faturas = $this->faturas($businessId);
        $titulos = $this->classificados($businessId, $faturas, $aplicar);
        $mudam = $titulos->whereIn('classe', [self::RELIGAR, self::SOLTAR]);

        $this->mostrar($titulos, $faturas);
        if ($this->option('lista')) {
            $this->listar($mudam);
        }
        if ($mudam->isEmpty()) {
            $this->info('Nenhuma ligação a corrigir.');

            return self::SUCCESS;
        }
        if (! $aplicar) {
            $this->line('Para gravar: repita com --apply, depois de aprovada a simulação.');

            return self::SUCCESS;
        }

        $valores = $this->valores($businessId);
        $this->gravar($businessId, $mudam);
        if ($this->valores($businessId) !== $valores) {
            throw new \RuntimeException('a soma dos valores mudou');
        }
        if ($this->achadosNoBanco($businessId) !== $this->achados($titulos, 'depois')) {
            throw new \RuntimeException('o título que cada fatura acha não bateu com a simulação');
        }
        $this->info(sprintf('Gravado: %d título(s). A busca dos ouvintes acha o previsto, e os valores são os mesmos.', $mudam->count()));

        return self::SUCCESS;
    }

    /** @return Collection<int, object> faturas da empresa, com o título que o número de cada uma aponta */
    private function faturas(int $businessId): Collection
    {
        return DB::table('rb_invoices')->where('business_id', $businessId)->whereNull('deleted_at')
            ->orderBy('id')->get(['id', 'contact_id', 'vencimento', 'numero_documento'])
            ->each(function (object $f): void {
                $f->titulo = preg_match('/^RB-\d+-\d{4}-\d{2}-L(\d+)$/', (string) $f->numero_documento, $m) === 1 ? (int) $m[1] : null;
            })->keyBy('id');
    }

    /**
     * @param  Collection<int, object>  $faturas
     * @return Collection<int, object> títulos importados com `classe` e `depois` (o `origem_id` previsto)
     */
    private function classificados(int $businessId, Collection $faturas, bool $travar): Collection
    {
        $titulos = DB::table('fin_titulos')->where('business_id', $businessId)->where('origem', 'recurring')
            ->whereNotNull('legacy_id')->whereNotNull('origem_id')->whereNull('origem_chave')->whereNull('deleted_at')
            ->when($travar, fn ($q) => $q->lockForUpdate())->orderBy('id')
            ->selectRaw("id, tipo, status, cliente_id, vencimento, valor_aberto, origem_id,
                (JSON_EXTRACT(metadata, '$.fatura_paga') IS NOT NULL OR JSON_EXTRACT(metadata, '$.fatura_cancelada') IS NOT NULL) AS marcado")
            ->get()->keyBy('id');

        $proprias = $faturas->whereNotNull('titulo')->groupBy('titulo');
        $baixados = DB::table('fin_titulo_baixas')->where('business_id', $businessId)
            ->where('observacoes', 'like', BaixarTituloDaFaturaRecorrente::OBSERVACAO.'%')->pluck('titulo_id')->flip();
        foreach ($titulos as $t) {
            $t->antes = (int) $t->origem_id;
            [$t->classe, $t->depois] = $this->classe($t, $proprias->get($t->id), $faturas->get($t->antes), $baixados->has($t->id));
        }

        // Fatura que já tem outro título, dos que não mudam, não recebe um segundo.
        $deFora = DB::table('fin_titulos')->where('business_id', $businessId)->where('origem', 'recurring')->whereNotNull('origem_id')
            ->where(fn ($q) => $q->whereNull('legacy_id')->orWhereNotNull('origem_chave')->orWhereNotNull('deleted_at'))->pluck('origem_id');
        do {
            $ocupadas = $deFora->concat($titulos->whereIn('classe', [self::CERTA, self::CONFERIR])->pluck('antes'))->map(fn ($id) => (int) $id)->flip();
            $semVaga = $titulos->filter(fn (object $t) => $t->classe === self::RELIGAR && $ocupadas->has($t->depois));
            foreach ($semVaga as $t) {
                [$t->classe, $t->depois] = [self::CONFERIR, $t->antes];
            }
        } while ($semVaga->isNotEmpty());

        return $titulos;
    }

    /**
     * @param  Collection<int, object>|null  $proprias  faturas cujo número aponta para este título
     * @return array{0: string, 1: int|null} a classe e o `origem_id` depois
     */
    private function classe(object $t, ?Collection $proprias, ?object $apontada, bool $baixadoPelaFatura): array
    {
        $fica = [self::CONFERIR, $t->antes];
        if ($proprias !== null) {
            $f = $proprias->first();
            $provada = $proprias->count() === 1 && $t->tipo === 'receber' && $t->cliente_id !== null
                && (int) $f->contact_id === (int) $t->cliente_id && substr((string) $f->vencimento, 0, 10) === substr((string) $t->vencimento, 0, 10);
            if (! $provada) {
                return $fica;
            }
            if ((int) $f->id === $t->antes) {
                return [self::CERTA, $t->antes];
            }
        }
        // Uma fatura já mexeu neste título: desfazer a ligação esconderia o que aconteceu.
        if ((bool) $t->marcado || $baixadoPelaFatura) {
            return $fica;
        }
        if ($proprias !== null) {
            return [self::RELIGAR, (int) $f->id];
        }
        // Do mesmo cliente, e a fatura não diz de que título é: pode ser a dele.
        $podeSerDele = $apontada !== null && $apontada->titulo === null
            && $t->cliente_id !== null && (int) $apontada->contact_id === (int) $t->cliente_id;

        return $podeSerDele ? $fica : [self::SOLTAR, null];
    }

    /**
     * @param  Collection<int, object>  $titulos
     * @param  Collection<int, object>  $faturas
     */
    private function mostrar(Collection $titulos, Collection $faturas): void
    {
        $textos = [
            self::CERTA => ['a própria fatura', 'a própria fatura'],
            self::RELIGAR => ['fatura errada', 'a própria fatura'],
            self::SOLTAR => ['fatura errada', 'nenhuma'],
            self::CONFERIR => ['a conferir à mão', 'sem mudar'],
        ];
        $this->table(['classe', 'títulos', 'em aberto', 'valor em aberto', 'aponta antes', 'aponta depois'], array_map(function (string $classe) use ($titulos, $textos): array {
            $da = $titulos->where('classe', $classe);
            $abertos = $da->whereIn('status', ['aberto', 'parcial']);
            $centavos = $abertos->sum(fn (object $t) => (int) round((float) $t->valor_aberto * 100));

            return [$classe, $da->count(), $abertos->count(), number_format($centavos / 100, 2, ',', '.'), ...$textos[$classe]];
        }, array_keys($textos)));

        $linhas = [];
        foreach (['antes', 'depois'] as $quando) {
            $conta = ['dela' => 0, 'alheio' => 0, 'aberto' => 0];
            foreach ($this->achados($titulos, $quando) as $fatura => $ids) {
                $ids = array_filter($ids, fn (int $id) => $titulos[$id]->classe !== self::CONFERIR);
                if ($ids === [] || ! $faturas->has($fatura)) {
                    continue;
                }
                $alheios = array_filter($ids, fn (int $id) => $faturas[$fatura]->titulo !== $id);
                $conta['dela'] += $alheios === [] ? 1 : 0;
                $conta['alheio'] += $alheios === [] ? 0 : 1;
                $conta['aberto'] += array_filter($alheios, fn (int $id) => in_array($titulos[$id]->status, ['aberto', 'parcial'], true)) === [] ? 0 : 1;
            }
            $linhas[] = [$quando, ...array_values($conta)];
        }
        $this->table(['', 'faturas que acham só o título delas', 'que acham título alheio', 'alheio em aberto'], $linhas);

        $ultima = (int) $faturas->keys()->max();
        $this->line(sprintf('Títulos à espera de uma fatura futura com o mesmo número: %d antes, %d depois.',
            $titulos->filter(fn (object $t) => $t->antes > $ultima)->count(), $titulos->filter(fn (object $t) => $t->depois > $ultima)->count()));
        $aConferir = $titulos->where('classe', self::CONFERIR);
        if ($aConferir->isNotEmpty()) {
            $this->warn('A conferir (título · fatura): '.$aConferir->take(50)->map(fn (object $t) => "{$t->id} · {$t->antes}")->implode(', ').($aConferir->count() > 50 ? ' …' : ''));
        }
    }

    /** @param  Collection<int, object>  $mudam */
    private function listar(Collection $mudam): void
    {
        $this->table(['título', 'vencimento', 'em aberto', 'fatura antes', 'fatura depois'], $mudam->whereIn('status', ['aberto', 'parcial'])->map(fn (object $t) => [
            $t->id, substr((string) $t->vencimento, 0, 10), number_format((float) $t->valor_aberto, 2, ',', '.'), $t->antes, $t->depois ?? '—',
        ])->values()->all());
    }

    /**
     * A mesma busca dos ouvintes, prevista: fatura => títulos a receber com o número dela.
     *
     * @param  Collection<int, object>  $titulos
     * @return array<int, list<int>>
     */
    private function achados(Collection $titulos, string $quando): array
    {
        $achados = [];
        foreach ($titulos as $t) {
            if ($t->tipo === 'receber' && $t->{$quando} !== null) {
                $achados[$t->{$quando}][] = (int) $t->id;
            }
        }
        ksort($achados);

        return $achados;
    }

    /** @return array<int, list<int>> a busca dos ouvintes, lida do banco */
    private function achadosNoBanco(int $businessId): array
    {
        $achados = [];
        $linhas = DB::table('fin_titulos')->where('business_id', $businessId)->where('tipo', 'receber')->where('origem', 'recurring')
            ->whereNotNull('legacy_id')->whereNotNull('origem_id')->whereNull('origem_chave')->whereNull('deleted_at')->orderBy('id')->get(['id', 'origem_id']);
        foreach ($linhas as $l) {
            $achados[(int) $l->origem_id][] = (int) $l->id;
        }
        ksort($achados);

        return $achados;
    }

    /** @return array<string, string> o que não pode mudar, somado no banco */
    private function valores(int $businessId): array
    {
        $soma = DB::table('fin_titulos')->where('business_id', $businessId)->groupBy('origem', 'tipo', 'status')->orderBy('origem')->orderBy('tipo')->orderBy('status')
            ->selectRaw("CONCAT_WS('/', origem, tipo, status) AS chave, CONCAT_WS('/', COUNT(*), SUM(valor_total), SUM(valor_aberto), COUNT(cliente_id)) AS soma")
            ->pluck('soma', 'chave')->all();
        $soma['baixas'] = (string) DB::table('fin_titulo_baixas')->where('business_id', $businessId)->selectRaw("CONCAT_WS('/', COUNT(*), SUM(valor_baixa)) AS s")->value('s');

        return $soma;
    }

    /**
     * UPDATE direto, sem evento do modelo. Primeiro solta todos, depois religa: a fatura de um título pode estar, até ali,
     * com outro, e `uk_titulo_origem` não aceita os dois.
     *
     * @param  Collection<int, object>  $mudam
     */
    private function gravar(int $businessId, Collection $mudam): void
    {
        $soltos = 0;
        foreach ($mudam->chunk(self::LOTE) as $lote) {
            $soltos += DB::table('fin_titulos')->where('business_id', $businessId)->whereIn('id', $lote->pluck('id')->all())->where('origem', 'recurring')
                ->whereNotNull('legacy_id')->whereNotNull('origem_id')
                // A ordem importa: o banco lê `origem_id` para o metadata antes de apagá-lo.
                ->update([
                    'metadata' => DB::raw("JSON_SET(COALESCE(metadata, '{}'), '$.ligacao_desfeita', JSON_OBJECT('origem', origem, 'origem_id', origem_id, 'em', '".now()->toIso8601String()
                        ."', 'por', 'financeiro:corrigir-ligacao-mensalidade', 'motivo', 'US-FIN-058: o número era a linha do arquivo da carga, não a fatura'))"),
                    'origem_id' => null,
                    'updated_at' => now(),
                ]);
        }
        $religados = 0;
        $religar = $mudam->where('classe', self::RELIGAR);
        foreach ($religar->chunk(self::LOTE) as $lote) {
            $casos = $lote->map(fn (object $t) => sprintf('WHEN %d THEN %d', $t->id, $t->depois))->implode(' ');
            $religados += DB::table('fin_titulos')->where('business_id', $businessId)->whereIn('id', $lote->pluck('id')->all())->whereNull('origem_id')
                ->update(['origem_id' => DB::raw("CASE id {$casos} END")]);
        }
        if ($soltos !== $mudam->count() || $religados !== $religar->count()) {
            throw new \RuntimeException('a quantidade gravada não bateu com a simulação');
        }
    }
}

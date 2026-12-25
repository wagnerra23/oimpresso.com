<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Financeiro\Models\Concerns\BusinessScopeImpl;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Services\Recursos\MesFechado;

/** Medição de um contrato (US-FIN-101): lança a conta da parte medida e, à parte, a garantia que fica para o fim. Não passa do saldo. */
final class Medicao extends Rotina
{
    public function chave(): string
    {
        return 'contratos';
    }

    public function nome(): string
    {
        return 'Medição de contrato';
    }

    public function campos(int $biz): array
    {
        return [
            ['nome' => 'contrato', 'rotulo' => 'Contrato', 'tipo' => 'escolha', 'obrigatorio' => true, 'opcoes' => DB::table('fin_contratos')->where('business_id', $biz)->orderBy('numero')->get()
                ->map(fn ($c) => ['id' => (int) $c->id, 'texto' => "{$c->numero} · {$c->objeto} · falta medir ".self::reais(self::centavos($c->valor) - self::medido((int) $c->id))])->all()],
            ['nome' => 'valor', 'rotulo' => 'Valor medido', 'tipo' => 'valor', 'obrigatorio' => true],
            ['nome' => 'vencimento', 'rotulo' => 'Vence em', 'tipo' => 'data', 'obrigatorio' => true],
        ];
    }

    private static function medido(int $contrato, bool $travado = false): int
    {
        // A medição cuja conta foi cancelada deixa de contar: o valor volta a faltar medir.
        return self::centavos(DB::table('fin_medicoes as m')->join('fin_titulos as t', fn ($j) => $j->on('t.id', '=', 'm.titulo_id')->on('t.business_id', '=', 'm.business_id'))
            ->where('m.contrato_id', $contrato)->where('t.status', '!=', 'cancelado')->whereNull('t.deleted_at')->when($travado, fn ($q) => $q->lockForUpdate())->sum('m.valor'));
    }

    /**
     * A conta da medição e a garantia andam juntas: cancelada a conta, a garantia ainda não paga sai; reativada, volta, se
     * couber no contrato. O valor delas é o que foi medido: para mudar, cancela-se e mede-se de novo.
     */
    public static function vigiar(): void
    {
        Titulo::updating(function (Titulo $t): void {
            if (empty($t->metadata['medicao']) || $t->titulo_pai_id !== null || MesFechado::estaPagando()) {
                return;
            }
            if (abs((float) $t->valor_total - (float) $t->getRawOriginal('valor_total')) > 0.004) {
                self::recusar('O valor desta conta é o da medição do contrato. Para mudar, exclua a conta e lance a medição de novo.');
            }
            if ($t->getRawOriginal('status') !== 'cancelado' || $t->status === 'cancelado') {
                return;
            }
            $m = DB::table('fin_medicoes')->where('business_id', $t->business_id)->where('contrato_id', $t->metadata['contrato_id'])->where('numero', $t->metadata['medicao'])->first();
            if ($m === null) {
                return;
            }
            if ((int) $m->titulo_id !== (int) $t->id) {
                if (! self::$voltando) {
                    self::recusar('A garantia volta junto com a medição: reative a conta da medição.');
                }

                return;
            }
            $c = DB::table('fin_contratos')->where('business_id', $t->business_id)->where('id', $m->contrato_id)->lockForUpdate()->first(['valor']);
            $falta = self::centavos($c->valor ?? 0) - self::medido((int) $m->contrato_id, true); // a foto do começo da transação pode ser velha
            if (self::centavos($m->valor) > $falta) {
                self::recusar('Esta medição não cabe mais no contrato: falta medir '.self::reais($falta).'.');
            }
        });
        Titulo::updated(function (Titulo $t): void {
            if (! $t->wasChanged('status') || empty($t->metadata['medicao']) || $t->status === 'cancelado' || $t->getPrevious()['status'] !== 'cancelado'
                || ! DB::table('fin_medicoes')->where('business_id', $t->business_id)->where('titulo_id', $t->id)->exists()) {
                return;
            }
            self::$voltando = true;
            try {
                self::garantias($t)->where('status', 'cancelado')->whereNotNull('metadata->saiu_com_a_medicao')->get()
                    ->each(fn (Titulo $g) => $g->fill(['status' => 'aberto', 'metadata' => array_diff_key((array) $g->metadata, ['saiu_com_a_medicao' => 1]), 'updated_by' => $t->updated_by])->save());
            } finally {
                self::$voltando = false;
            }
        });
        Titulo::updated(function (Titulo $t): void {
            if (! $t->wasChanged('status') || $t->status !== 'cancelado' || empty($t->metadata['medicao']) || ! DB::table('fin_medicoes')->where('business_id', $t->business_id)->where('titulo_id', $t->id)->exists()) {
                return;
            }
            self::garantias($t)->where('status', 'aberto')->get()
                ->each(fn (Titulo $g) => $g->fill(['status' => 'cancelado', 'metadata' => ['saiu_com_a_medicao' => true] + (array) $g->metadata, 'updated_by' => $t->updated_by])->save());
        });
    }

    private static bool $voltando = false;

    /** @return \Illuminate\Database\Eloquent\Builder<Titulo> */
    private static function garantias(Titulo $t): \Illuminate\Database\Eloquent\Builder
    {
        // SUPERADMIN: a empresa é a da própria conta.
        return Titulo::withoutGlobalScope(BusinessScopeImpl::class)->where('business_id', $t->business_id)->where('id', '!=', $t->id)->whereNull('titulo_pai_id')
            ->where('metadata->contrato_id', $t->metadata['contrato_id'])->where('metadata->medicao', $t->metadata['medicao']);
    }

    private static function recusar(string $frase): never
    {
        session()->flash('error', $frase);

        throw ValidationException::withMessages(['medicao' => $frase]);
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [$c, $valor, $garantia, $venc, $saldo, $n] = $this->conta($biz, $d);
        $linhas = [["Medição {$n}", $venc->format('d/m/Y'), self::reais($valor - $garantia)]];
        if ($garantia > 0) {
            $linhas[] = ['Garantia retida', self::dia($c->fim), self::reais($garantia)];
        }

        return $this->quadro(['O que lança', 'Vence em', 'Valor'], $linhas, [['Contrato', (string) $c->numero], ['Faltava medir', self::reais($saldo)], ['Falta depois', self::reais($saldo - $valor)]]);
    }

    public function fazer(int $biz, array $d, User $quem): string
    {
        [$c, $valor, $garantia, $venc, $saldo, $n] = $this->conta($biz, $d);
        $p = $this->contatoDaEmpresa($biz, $c->contato_id);
        $conta = fn (int $v, string $quando, string $oque) => $this->lancar($biz, $c->tipo, $v, (string) ($p->name ?: $p->supplier_business_name), $quando, $quem, ['cliente_id' => $p->id, 'competencia_mes' => now()->format('Y-m'),
            'plano_conta_id' => $c->plano_conta_id, 'observacoes' => "Contrato {$c->numero}, {$oque}", 'metadata' => ['contrato_id' => (int) $c->id, 'medicao' => $n]]);
        $t = $conta($valor - $garantia, $venc->toDateString(), "medição {$n}");
        if ($garantia > 0) {
            $conta($garantia, (string) $c->fim, "garantia da medição {$n}");
        }
        DB::table('fin_medicoes')->insert(['business_id' => $biz, 'contrato_id' => $c->id, 'numero' => $n, 'valor' => $valor / 100, 'titulo_id' => $t->id, 'created_by' => $quem->id, 'created_at' => now(), 'updated_at' => now()]);

        return "Medição {$n} do contrato {$c->numero}: ".self::reais($valor).'. Falta medir '.self::reais($saldo - $valor).'.';
    }

    /** @return array{0: object, 1: int, 2: int, 3: \Carbon\CarbonImmutable, 4: int, 5: int} */
    private function conta(int $biz, array $d): array
    {
        $c = DB::table('fin_contratos')->where('business_id', $biz)->where('id', (int) ($d['contrato'] ?? 0))->lockForUpdate()->first() ?? throw new \DomainException('Escolha o contrato.');
        $valor = self::centavos($d['valor'] ?? 0);
        $saldo = self::centavos($c->valor) - self::medido((int) $c->id, true);
        if ($valor < 1 || $valor > $saldo) {
            throw new \DomainException('O valor medido precisa ser maior que zero e caber no que falta medir: '.self::reais($saldo).'.');
        }

        return [$c, $valor, (int) round($valor * (float) $c->retencao / 100), self::data($d, 'vencimento'), $saldo, DB::table('fin_medicoes')->where('contrato_id', $c->id)->count() + 1];
    }
}

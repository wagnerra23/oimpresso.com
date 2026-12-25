<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Models\Concerns\BusinessScopeImpl;
use Modules\Financeiro\Models\Titulo;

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

    private static function medido(int $contrato): int
    {
        // A medição cuja conta foi cancelada deixa de contar: o valor volta a faltar medir.
        return self::centavos(DB::table('fin_medicoes as m')->join('fin_titulos as t', fn ($j) => $j->on('t.id', '=', 'm.titulo_id')->on('t.business_id', '=', 'm.business_id'))
            ->where('m.contrato_id', $contrato)->where('t.status', '!=', 'cancelado')->whereNull('t.deleted_at')->sum('m.valor'));
    }

    /** Cancelada a conta da medição, a garantia dela, se ainda não foi paga, sai junto. */
    public static function vigiar(): void
    {
        Titulo::updated(function (Titulo $t): void {
            if (! $t->wasChanged('status') || $t->status !== 'cancelado' || empty($t->metadata['medicao']) || ! DB::table('fin_medicoes')->where('business_id', $t->business_id)->where('titulo_id', $t->id)->exists()) {
                return;
            }
            // SUPERADMIN: a empresa é a da própria conta.
            Titulo::withoutGlobalScope(BusinessScopeImpl::class)->where('business_id', $t->business_id)->where('id', '!=', $t->id)->where('status', 'aberto')
                ->where('metadata->contrato_id', $t->metadata['contrato_id'])->where('metadata->medicao', $t->metadata['medicao'])->get()
                ->each(fn (Titulo $g) => $g->fill(['status' => 'cancelado', 'updated_by' => $t->updated_by])->save());
        });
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
        $saldo = self::centavos($c->valor) - self::medido((int) $c->id);
        if ($valor < 1 || $valor > $saldo) {
            throw new \DomainException('O valor medido precisa ser maior que zero e caber no que falta medir: '.self::reais($saldo).'.');
        }

        return [$c, $valor, (int) round($valor * (float) $c->retencao / 100), self::data($d, 'vencimento'), $saldo, DB::table('fin_medicoes')->where('contrato_id', $c->id)->count() + 1];
    }
}

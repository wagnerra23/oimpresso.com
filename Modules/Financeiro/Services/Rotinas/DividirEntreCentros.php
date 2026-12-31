<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Services\RateioService;

/** Reparte uma conta entre centros de custo. A regra da soma é a do RateioService, que já existia sem tela (US-FIN-100). */
final class DividirEntreCentros extends Rotina
{
    public function chave(): string
    {
        return 'centros_de_custo';
    }

    public function paraFazer(): array
    {
        return ['financeiro.lancamentos.create'];
    }

    public function campos(int $biz): array
    {
        return [
            ['nome' => 'titulo', 'rotulo' => 'Conta', 'tipo' => 'escolha', 'obrigatorio' => true, 'opcoes' => [...$this->opcoesDeTitulos($biz, 'pagar'), ...$this->opcoesDeTitulos($biz, 'receber')]],
            ['nome' => 'centros', 'rotulo' => 'Percentual de cada centro', 'tipo' => 'pares', 'sufixo' => '%', 'obrigatorio' => true, 'opcoes' => DB::table('fin_centros_custo')->where('business_id', $biz)->where('ativo', true)
                ->whereNull('deleted_at')->orderBy('nome')->get(['id', 'nome'])->map(fn ($c) => ['id' => (int) $c->id, 'texto' => (string) $c->nome])->all()],
        ];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [$t, $linhas] = $this->conta($biz, $d);
        $nomes = DB::table('fin_centros_custo')->where('business_id', $biz)->pluck('nome', 'id');

        return $this->quadro(['Centro', 'Percentual', 'Valor'], array_map(fn (array $l) => [(string) ($nomes[$l['centro_custo_id']] ?? ''), number_format((float) $l['percentual'], 2, ',', '.').'%',
            self::reais(self::centavos($l['valor']))], app(RateioService::class)->distribuir((string) $t->valor_total, RateioService::MODO_PERCENTUAL, $linhas)),
            [['Valor da conta', self::reais(self::centavos($t->valor_total))]]);
    }

    public function fazer(int $biz, array $d, User $quem): string
    {
        [$t, $linhas] = $this->conta($biz, $d);
        app(RateioService::class)->salvar($t, $biz, RateioService::MODO_PERCENTUAL, $linhas);

        return "Conta {$t->numero} dividida entre ".count($linhas).(count($linhas) === 1 ? ' centro.' : ' centros.');
    }

    /** @return array{0: Titulo, 1: list<array{centro_custo_id: int, percentual: float}>} */
    private function conta(int $biz, array $d): array
    {
        $linhas = [];
        foreach ((array) ($d['centros'] ?? []) as $id => $pct) {
            if ((float) $pct > 0) {
                $linhas[] = ['centro_custo_id' => (int) $id, 'percentual' => (float) $pct];
            }
        }
        if (abs(array_sum(array_column($linhas, 'percentual')) - 100) > 0.0001) {
            throw new \DomainException('Os percentuais precisam somar 100%.');
        }
        if (DB::table('fin_centros_custo')->where('business_id', $biz)->where('ativo', true)->whereNull('deleted_at')->whereIn('id', array_column($linhas, 'centro_custo_id'))->count() !== count($linhas)) {
            throw new \DomainException('Escolha os centros da lista.');
        }

        return [$this->abertos($biz, [$d['titulo'] ?? 0])->first(), $linhas];
    }
}

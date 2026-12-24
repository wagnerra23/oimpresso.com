<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;

/** Provisão para perda por faixa de atraso, com o percentual que a empresa usa em cada faixa (US-FIN-101). Não lança nada. */
final class ProvisaoParaPerda extends Consulta
{
    /** @var array<string, array{0: string, 1: int, 2: int, 3: float}> campo => [faixa, de, até, percentual sugerido] */
    private const FAIXAS = ['ate30' => ['1 a 30 dias', 1, 30, 1], 'ate60' => ['31 a 60 dias', 31, 60, 5], 'ate90' => ['61 a 90 dias', 61, 90, 15],
        'ate180' => ['91 a 180 dias', 91, 180, 40], 'mais' => ['Mais de 180 dias', 181, 100000, 100]];

    public function chave(): string
    {
        return 'provisao';
    }

    public function campos(int $biz): array
    {
        return array_values(array_map(fn (string $c, array $f) => ['nome' => $c, 'rotulo' => "Perda esperada, {$f[0]} (%)", 'tipo' => 'numero', 'padrao' => $f[3]], array_keys(self::FAIXAS), self::FAIXAS));
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        $porDia = DB::table('fin_titulos')->where('business_id', $biz)->where('tipo', 'receber')->whereIn('status', ['aberto', 'parcial'])->whereNull('deleted_at')->where('vencimento', '<', now()->toDateString())
            ->groupBy('vencimento')->selectRaw('DATEDIFF(?, vencimento) AS dias, SUM(valor_aberto) AS soma, COUNT(*) AS n', [now()->toDateString()])->get();
        $linhas = [];
        [$divida, $total] = [0, 0];
        foreach (self::FAIXAS as $campo => [$nome, $de, $ate, $padrao]) {
            $pct = (float) ($d[$campo] ?? $padrao);
            if ($pct < 0 || $pct > 100) {
                throw new \DomainException('Os percentuais vão de 0 a 100.');
            }
            $faixa = $porDia->whereBetween('dias', [$de, $ate]);
            $soma = $faixa->sum(fn ($x) => self::centavos($x->soma));
            $perda = (int) round($soma * $pct / 100);
            $divida += $soma;
            $total += $perda;
            $linhas[] = [$nome, (string) $faixa->sum('n'), self::reais($soma), number_format($pct, 2, ',', '.').'%', self::reais($perda)];
        }

        return $this->quadro(['Faixa', 'Contas', 'Vencido', 'Perda esperada', 'Provisão'], $linhas, [['Vencido no total', self::reais($divida)], ['Provisão', self::reais($total)]],
            ['Os percentuais são um ponto de partida. Use os da sua experiência ou os do contador.']);
    }
}

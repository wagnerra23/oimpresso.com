<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\Recursos\MesFechado;

/** Fecha o mês: conta, pagamento e venda daquele mês não entram nem mudam mais (US-FIN-100). A trava mora em MesFechado. */
final class FecharMes extends Rotina
{
    public function chave(): string
    {
        return 'fechar_mes';
    }

    public function paraFazer(): array
    {
        return ['business_settings.access'];
    }

    public function campos(int $biz): array
    {
        return [['nome' => 'mes', 'rotulo' => 'Fechar até o mês', 'tipo' => 'mes', 'obrigatorio' => true, 'padrao' => now()->subMonthNoOverflow()->format('Y-m'), 'dica' => 'Os meses anteriores também ficam fechados.']];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        $mes = $this->mes($biz, $d);
        $fim = \Carbon\CarbonImmutable::parse($mes.'-01')->endOfMonth()->toDateString();
        $aberto = fn (string $tipo) => DB::table('fin_titulos')->where('business_id', $biz)->where('tipo', $tipo)->whereIn('status', ['aberto', 'parcial'])->whereNull('deleted_at')->where('vencimento', '<=', $fim)
            ->selectRaw('COUNT(*) AS n, COALESCE(SUM(valor_aberto), 0) AS soma')->first();
        $semConta = DB::table('fin_bank_statement_lines')->where('business_id', $biz)->whereNull('deleted_at')->whereIn('status', ['pendente', 'sugerido'])->where('data_movimento', '<=', $fim.' 23:59:59')->count();
        [$r, $p] = [$aberto('receber'), $aberto('pagar')];

        return $this->quadro(['O que ainda está pendente', 'Quantidade', 'Valor'], [
            ['Contas a receber vencidas', (string) $r->n, self::reais(self::centavos($r->soma))],
            ['Contas a pagar vencidas', (string) $p->n, self::reais(self::centavos($p->soma))],
            ['Linhas do extrato sem conferir', (string) $semConta, ''],
        ], [], ['Elas continuam podendo ser pagas depois, com a data do pagamento. O que trava é lançar ou mudar algo com data até '.self::dia($fim).'.']);
    }

    public function fazer(int $biz, array $d, User $quem): string
    {
        $mes = $this->mes($biz, $d);
        app(MesFechado::class)->fechar($biz, $mes, (int) $quem->id, ConsultaDoResultado::linhas($biz, $mes));

        return "Fechado até {$mes}.";
    }

    private function mes(int $biz, array $d): string
    {
        $mes = (string) ($d['mes'] ?? '');
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes) || $mes >= now()->format('Y-m')) {
            throw new \DomainException('Escolha um mês que já terminou.');
        }
        if ($mes <= (string) app(MesFechado::class)->ultimo($biz)) {
            throw new \DomainException('Este mês já está fechado.');
        }

        return $mes;
    }
}

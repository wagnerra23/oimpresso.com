<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\DdaService;

/** Boletos que o banco avisou que foram emitidos contra a empresa (US-FIN-102): lançar a pagar ou descartar. */
final class BoletosRecebidos extends Rotina
{
    public function chave(): string
    {
        return 'boletos_recebidos';
    }

    public function paraFazer(): array
    {
        return ['financeiro.lancamentos.create', 'financeiro.contas_pagar.create'];
    }

    public function campos(int $biz): array
    {
        return [
            ['nome' => 'acao', 'rotulo' => 'O que fazer', 'tipo' => 'escolha', 'obrigatorio' => true, 'padrao' => 'lancar', 'opcoes' => [['id' => 'lancar', 'texto' => 'Lançar a pagar'], ['id' => 'descartar', 'texto' => 'Descartar: não é da empresa']]],
            ['nome' => 'boletos', 'rotulo' => 'Boletos', 'tipo' => 'varios', 'obrigatorio' => true, 'opcoes' => $this->esperando($biz)->orderBy('vencimento')->limit(300)->get()
                ->map(fn ($b) => ['id' => (int) $b->id, 'texto' => "{$b->beneficiario_nome} · vence ".self::dia($b->vencimento).' · '.self::reais(self::centavos($b->valor))])->all()],
        ];
    }

    private function esperando(int $biz): \Illuminate\Database\Query\Builder
    {
        return DB::table('fin_dda_boletos')->where('business_id', $biz)->where('status', \Modules\Financeiro\Models\DdaBoleto::STATUS_SUGERIDO);
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [$boletos, $acao] = $this->conta($biz, $d);
        // A mesma conta já lançada à mão: avisa, e a pessoa descarta o boleto.
        $ja = DB::table('fin_titulos')->where('business_id', $biz)->where('tipo', 'pagar')->where('status', '!=', 'cancelado')->whereNull('deleted_at')->whereIn('vencimento', $boletos->pluck('vencimento'))->get(['numero', 'vencimento', 'valor_total']);

        return $this->quadro(['Quem cobra', 'Vence em', 'Valor', 'Conta parecida já lançada'], $boletos->map(fn (object $b): array => [(string) $b->beneficiario_nome, self::dia($b->vencimento), self::reais(self::centavos($b->valor)),
            (string) ($ja->first(fn ($t) => $t->vencimento === $b->vencimento && self::centavos($t->valor_total) === self::centavos($b->valor))->numero ?? 'Nenhuma')])->values()->all(),
            [['Total', self::reais($boletos->sum(fn ($b) => self::centavos($b->valor)))], ['O que fazer', $acao === 'lancar' ? 'Lançar a pagar' : 'Descartar']]);
    }

    public function fazer(int $biz, array $d, User $quem): string
    {
        [$boletos, $acao] = $this->conta($biz, $d);
        foreach ($boletos as $b) {
            $acao === 'lancar' ? app(DdaService::class)->aceitar($biz, (int) $b->id, (int) $quem->id) : app(DdaService::class)->descartar($biz, (int) $b->id, (int) $quem->id);
        }

        return $boletos->count().' boleto(s) '.($acao === 'lancar' ? 'lançado(s) a pagar.' : 'descartado(s).');
    }

    /** @return array{0: \Illuminate\Support\Collection<int, \stdClass>, 1: string} */
    private function conta(int $biz, array $d): array
    {
        $ids = array_values(array_unique(array_map('intval', (array) ($d['boletos'] ?? []))));
        $boletos = $this->esperando($biz)->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
        if ($ids === [] || $boletos->count() !== count($ids) || ! in_array($d['acao'] ?? '', ['lancar', 'descartar'], true)) {
            throw new \DomainException('Escolha o que fazer e os boletos da lista.');
        }

        return [$boletos, $d['acao']];
    }
}

<?php

declare(strict_types=1);

namespace Modules\Associacoes\Console;

use App\Services\Funcoes\FuncoesDaEmpresa;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Services\DoacoesDaAssociacao;
use Modules\Associacoes\Services\MensalidadesDaAssociada;

/**
 * Todo dia: volta ao valor cheio quem teve o desconto vencido e prevê a doação do mês. Só nas empresas
 * que ligaram as funções. Com --desligadas, lista quem já saiu e ainda tem cobrança ativa; encerrar
 * pede --gravar.
 */
class AcertarMensalidadesCommand extends Command
{
    protected $signature = 'associacoes:acertar {--empresa= : só uma empresa} {--desligadas : procurar cobrança ativa de quem já saiu} {--gravar : com --desligadas, encerra a cobrança encontrada}';

    protected $description = 'Acerta o valor da mensalidade de quem mudou de categoria ou desconto e prevê as doações do mês';

    public function handle(FuncoesDaEmpresa $funcoes, MensalidadesDaAssociada $mensalidades, DoacoesDaAssociacao $doacoes): int
    {
        // SUPERADMIN: comando sem sessão; percorre as empresas uma a uma, sempre com o filtro explícito.
        $empresas = $this->option('empresa') ? [(int) $this->option('empresa')] : DB::table('assoc_associacoes')->distinct()->pluck('business_id')->map(fn ($b) => (int) $b)->all();
        if ($this->option('desligadas')) {
            return $this->desligadas($empresas, $mensalidades);
        }
        foreach ($empresas as $biz) {
            if ($funcoes->ligada($biz, 'associacoes', 'categorias')) {
                $n = ['igual' => 0, 'mudou' => 0, 'encerrou' => 0];
                Associada::withoutGlobalScopes()->where('business_id', $biz)->where('situacao', 'ativa')->where(fn ($q) => $q->whereNotNull('categoria_id')->orWhereNotNull('desconto_pct')) // SUPERADMIN: empresa explícita.
                    ->chunkById(200, function ($lote) use (&$n, $mensalidades) {
                        foreach ($lote as $a) {
                            $n[$mensalidades->ajustar($a)]++;
                        }
                    });
                $this->line("Empresa {$biz}: {$n['mudou']} valores acertados, {$n['encerrou']} isentos sem cobrança.");
            }
            if ($funcoes->ligada($biz, 'associacoes', 'doacoes')) {
                $this->line("Empresa {$biz}: ".$doacoes->prever($biz, now()).' doações previstas.');
            }
        }

        return self::SUCCESS;
    }

    /** @param  list<int>  $empresas */
    private function desligadas(array $empresas, MensalidadesDaAssociada $mensalidades): int
    {
        $gravar = (bool) $this->option('gravar');
        foreach ($empresas as $biz) {
            $ids = DB::table('assoc_associadas as a')->join('rb_subscriptions as s', fn ($j) => $j->on('s.contact_id', '=', 'a.contact_id')->on('s.business_id', '=', 'a.business_id'))->join('rb_plans as p', 'p.id', '=', 's.plan_id')
                ->where('a.business_id', $biz)->where('a.situacao', 'desligada')->where('s.status', '!=', 'canceled')->where('p.slug', 'like', MensalidadesDaAssociada::PREFIXO_PLANO.'%')->distinct()->pluck('a.id');
            foreach ($ids as $id) {
                $gravar && $mensalidades->encerrar(Associada::withoutGlobalScopes()->where('business_id', $biz)->findOrFail((int) $id)); // SUPERADMIN: empresa explícita.
            }
            $ids->isNotEmpty() && $this->line("Empresa {$biz}: {$ids->count()} que já saíram com cobrança ativa".($gravar ? ', encerrada.' : '. Use --gravar para encerrar.'));
        }

        return self::SUCCESS;
    }
}

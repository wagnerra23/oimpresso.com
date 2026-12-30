<?php

declare(strict_types=1);

namespace Modules\Juridico\Services\Escritorio;

use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Financeiro\Contracts\CriaTituloAReceber;
use Modules\Financeiro\Contracts\RecebeTituloDaOrigem;
use Modules\Financeiro\Dto\NovoTituloAReceber;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Services\RegistroDeAcesso;

/**
 * Honorário fixo, por mês, por êxito e por hora; despesa a reembolsar; dinheiro do cliente em conta separada;
 * divisão e resultado. Toda cobrança entra no Financeiro uma vez só. Contas em centavos inteiros.
 *
 * Código de Ética da OAB (Resolução 02/2015): o êxito somado à sucumbência não passa do que o cliente ganhou
 * (art. 50) e a fatura de honorário não vai a protesto (art. 52). Por isso o título leva `sem_protesto`.
 */
final class HonorariosDoCaso
{
    public const ORIGEM = 'jr_cobranca';

    public const TIPOS = ['fixo' => 'Valor fixo', 'mensal' => 'Por mês', 'exito' => 'Por êxito', 'hora' => 'Por hora'];

    public function __construct(private readonly RegistroDeAcesso $registro) {}

    /** @param  array{tipo: string, valor?: ?float, parcelas?: ?int, percentual?: ?float, teto?: ?float, dia?: ?int, inicio: Carbon, fim?: ?Carbon}  $d */
    public function contratar(Caso $c, array $d, Authenticatable $quem): int
    {
        $t = $d['tipo'];
        $v = round((float) ($d['valor'] ?? 0), 2);
        $erro = match (true) {
            ! isset(self::TIPOS[$t]) => 'Escolha como o honorário é cobrado.',
            $t !== 'exito' && $v <= 0 => 'Informe o valor.',
            $t === 'fixo' && (($d['parcelas'] ?? 1) < 1 || ($d['parcelas'] ?? 1) > 60 || $v < ($d['parcelas'] ?? 1) * 0.01) => 'Faça de 1 a 60 parcelas.',
            $t === 'mensal' && (($d['dia'] ?? 0) < 1 || $d['dia'] > 28) => 'Escolha o dia do vencimento, de 1 a 28.',
            $t === 'exito' && (($d['percentual'] ?? 0) <= 0 || $d['percentual'] > 100) => 'Informe a porcentagem do êxito.',
            isset($d['fim']) && $d['fim']->lt($d['inicio']) => 'O fim vem depois do começo.',
            default => null,
        };
        if ($erro !== null) {
            throw new DomainException($erro);
        }

        return DB::transaction(function () use ($c, $d, $t, $v, $quem) {
            Caso::query()->whereKey($c->id)->lockForUpdate()->first(['id']);
            if (DB::table('jr_contratos')->where('caso_id', $c->id)->where('tipo', $t)->whereNull('fim')->exists()) {
                throw new DomainException('Já existe um contrato deste tipo em vigor neste caso. Encerre o anterior antes.');
            }
            $id = (int) DB::table('jr_contratos')->insertGetId(['business_id' => (int) $c->business_id, 'caso_id' => $c->id, 'tipo' => $t, 'valor' => $t === 'exito' ? null : $v, 'parcelas' => $t === 'fixo' ? ($d['parcelas'] ?? 1) : null, 'percentual' => $t === 'exito' ? $d['percentual'] : null, 'teto' => $t === 'exito' ? ($d['teto'] ?? null) : null,
                'dia' => $t === 'mensal' ? $d['dia'] : null, 'inicio' => $d['inicio']->toDateString(), 'fim' => isset($d['fim']) ? $d['fim']->toDateString() : null, 'created_by' => (int) $quem->getAuthIdentifier(), 'created_at' => now(), 'updated_at' => now()]);
            if ($t === 'fixo') {
                $n = (int) ($d['parcelas'] ?? 1);
                $cent = (int) round($v * 100);
                foreach (range(1, $n) as $i) {
                    // O centavo que sobra vai nas primeiras parcelas: a soma é sempre o valor do contrato.
                    $this->cobrar($c, $id, 'parcela', "parcela:{$id}:{$i}", 'Honorário, parcela '.$i.' de '.$n, intdiv($cent, $n) + ($i <= $cent % $n ? 1 : 0), $d['inicio']->copy()->addMonthsNoOverflow($i - 1), $quem);
                }
            }
            $this->registro->doCaso($c, $quem, 'contrato_criado', ['contrato_id' => $id, 'tipo' => $t]);

            return $id;
        });
    }

    /** Honorário do mês de cada contrato mensal em vigor. Repetir não duplica. @return array{criadas: int, total: float} */
    public function gerarMes(int $businessId, Carbon $mes, ?Authenticatable $quem = null): array
    {
        $r = ['criadas' => 0, 'c' => 0];
        $ini = $mes->copy()->startOfMonth();
        foreach (DB::table('jr_contratos as k')->join('jr_casos as c', 'c.id', '=', 'k.caso_id')->where('k.business_id', $businessId)->where('k.tipo', 'mensal')->where('c.situacao', '!=', 'encerrado')->where('k.inicio', '<=', $ini->copy()->endOfMonth()->toDateString())
            ->where(fn ($q) => $q->whereNull('k.fim')->orWhere('k.fim', '>=', $ini->toDateString()))->orderBy('k.id')->get(['k.*']) as $k) {
            // SUPERADMIN: roda também no comando; caso da mesma empresa do contrato.
            $c = Caso::withoutGlobalScopes()->where('business_id', $businessId)->findOrFail((int) $k->caso_id);
            $cent = (int) round(((float) $k->valor) * 100);
            if (DB::transaction(fn () => $this->cobrar($c, (int) $k->id, 'mensal', "mensal:{$k->id}:".$ini->format('Y-m'), 'Honorário de '.$ini->format('m/Y'), $cent, $ini->copy()->day((int) $k->dia), $quem, $ini->format('Y-m'))) !== null) {
                $r['criadas']++;
                $r['c'] += $cent;
            }
        }

        return ['criadas' => $r['criadas'], 'total' => $r['c'] / 100];
    }

    /** O que o êxito vale para um recebimento do cliente. */
    public static function calcularExito(float $recebido, float $percentual, ?float $teto, float $jaCobrado = 0): float
    {
        $c = (int) floor(round($recebido * 100) * round($percentual * 100) / 10000 + 0.5);
        if ($teto !== null) {
            $c = min($c, max(0, (int) round($teto * 100) - (int) round($jaCobrado * 100)));
        }

        return $c / 100;
    }

    /** @return float o honorário cobrado */
    public function exito(Caso $c, float $recebido, float $sucumbencia, Carbon $dia, Authenticatable $quem): float
    {
        return DB::transaction(function () use ($c, $recebido, $sucumbencia, $dia, $quem) {
            Caso::query()->whereKey($c->id)->lockForUpdate()->first(['id']);
            $k = DB::table('jr_contratos')->where('caso_id', $c->id)->where('tipo', 'exito')->orderByDesc('id')->first() ?? throw new DomainException('Este caso não tem contrato por êxito.');
            if ($recebido <= 0 || $sucumbencia < 0 || $dia->isFuture()) {
                throw new DomainException('Informe quanto o cliente recebeu e o dia, até hoje.');
            }
            $chave = $this->chaveLivre((int) $c->business_id, "exito:{$k->id}:".$dia->toDateString().':'.(int) round($recebido * 100)) ?? throw new DomainException('Este recebimento já foi lançado.');
            // Conta cancelada no Financeiro não gasta o limite do contrato.
            $fora = $this->canceladas((int) $c->business_id, (int) $c->id);
            $ja = (float) DB::table('jr_cobrancas')->where('contrato_id', $k->id)->whereNotIn('id', $fora)->sum('valor');
            $v = self::calcularExito($recebido, (float) $k->percentual, $k->teto !== null ? (float) $k->teto : null, $ja);
            if (round($v + $sucumbencia, 2) > round($recebido, 2)) {
                throw new DomainException('O êxito com a sucumbência passa do que o cliente recebeu. O Código de Ética da OAB (art. 50) não permite.');
            }
            if ($v <= 0) {
                throw new DomainException('O limite do contrato já foi cobrado.');
            }
            $this->cobrar($c, (int) $k->id, 'exito', $chave, 'Honorário de êxito', (int) round($v * 100), today(), $quem);
            $this->registro->doCaso($c, $quem, 'exito_cobrado', ['contrato_id' => (int) $k->id]);

            return $v;
        });
    }

    public function hora(Caso $c, int $userId, Carbon $dia, int $minutos, string $oQue, bool $cobravel): int
    {
        if ($minutos < 1 || $minutos > 1440 || $dia->isFuture() || trim($oQue) === '') {
            throw new DomainException('Informe o dia (até hoje), o tempo e o que foi feito.');
        }
        if ((int) DB::table('jr_horas')->where('business_id', (int) $c->business_id)->where('user_id', $userId)->whereNull('tirada_em')->where('dia', $dia->toDateString())->sum('minutos') + $minutos > 1440) {
            throw new DomainException('As horas desta pessoa no dia passam de 24.');
        }

        return (int) DB::table('jr_horas')->insertGetId(['business_id' => (int) $c->business_id, 'caso_id' => $c->id, 'user_id' => $userId, 'dia' => $dia->toDateString(), 'minutos' => $minutos, 'o_que' => mb_substr(trim($oQue), 0, 191), 'cobravel' => $cobravel, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Cobra as horas ainda não cobradas até o dia. @return array{minutos: int, valor: float} */
    public function fecharHoras(Caso $c, Carbon $ate, Carbon $vence, Authenticatable $quem): array
    {
        return DB::transaction(function () use ($c, $ate, $vence, $quem) {
            Caso::query()->whereKey($c->id)->lockForUpdate()->first(['id']);
            $k = DB::table('jr_contratos')->where('caso_id', $c->id)->where('tipo', 'hora')->orderByDesc('id')->first() ?? throw new DomainException('Este caso não tem contrato por hora.');
            $this->soltarDasCanceladas($c, 'jr_horas');
            $h = DB::table('jr_horas')->where('caso_id', $c->id)->where('cobravel', true)->whereNull('cobranca_id')->whereNull('tirada_em')->where('dia', '<=', $ate->toDateString())->lockForUpdate()->get(['id', 'minutos']);
            $min = (int) $h->sum('minutos');
            if ($min === 0) {
                throw new DomainException('Não há horas para cobrar.');
            }
            $cent = (int) round(((float) $k->valor) * 100 * $min / 60);
            $id = $this->cobrar($c, (int) $k->id, 'horas', $this->chaveLivre((int) $c->business_id, 'horas:'.$k->id.':'.$h->max('id')) ?? throw new DomainException('Estas horas já foram cobradas.'), 'Honorário por hora: '.intdiv($min, 60).'h'.str_pad((string) ($min % 60), 2, '0', STR_PAD_LEFT), $cent, $vence, $quem);
            DB::table('jr_horas')->whereIn('id', $h->pluck('id'))->update(['cobranca_id' => $id, 'updated_at' => now()]);

            return ['minutos' => $min, 'valor' => $cent / 100];
        });
    }

    public function despesa(Caso $c, string $descricao, float $valor, Carbon $dia, bool $reembolsavel, ?int $autorId, ?int $diligenciaId = null): int
    {
        if (trim($descricao) === '' || $valor <= 0 || $dia->isFuture()) {
            throw new DomainException('Informe a despesa, o valor e o dia, até hoje.');
        }

        return (int) DB::table('jr_despesas')->insertGetId(['business_id' => (int) $c->business_id, 'caso_id' => $c->id, 'descricao' => mb_substr(trim($descricao), 0, 191), 'valor' => round($valor, 2), 'dia' => $dia->toDateString(), 'reembolsavel' => $reembolsavel, 'diligencia_id' => $diligenciaId, 'created_by' => $autorId, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Junta as despesas a reembolsar numa cobrança só. */
    public function cobrarDespesas(Caso $c, Carbon $vence, Authenticatable $quem): float
    {
        return DB::transaction(function () use ($c, $vence, $quem) {
            $this->soltarDasCanceladas($c, 'jr_despesas');
            $l = DB::table('jr_despesas')->where('caso_id', $c->id)->where('reembolsavel', true)->whereNull('cobranca_id')->whereNull('tirada_em')->lockForUpdate()->get(['id', 'valor']);
            $cent = $l->sum(fn ($x) => (int) round(((float) $x->valor) * 100));
            if ($cent <= 0) {
                throw new DomainException('Não há despesa a reembolsar.');
            }
            $id = $this->cobrar($c, null, 'despesa', $this->chaveLivre((int) $c->business_id, 'despesa:'.$c->id.':'.$l->max('id')) ?? throw new DomainException('Estas despesas já foram cobradas.'), 'Reembolso de '.$l->count().' despesas do caso', $cent, $vence, $quem);
            DB::table('jr_despesas')->whereIn('id', $l->pluck('id'))->update(['cobranca_id' => $id, 'updated_at' => now()]);

            return $cent / 100;
        });
    }

    /** Hora ou despesa lançada errado sai das contas e fica na lista, com quem, quando e por quê. Já cobrada não sai. */
    public function tirar(Caso $c, string $tabela, int $id, string $motivo, Authenticatable $quem): void
    {
        abort_unless(in_array($tabela, ['jr_horas', 'jr_despesas'], true), 404);
        DB::transaction(function () use ($c, $tabela, $id, $motivo, $quem) {
            $x = DB::table($tabela)->where('caso_id', $c->id)->where('id', $id)->lockForUpdate()->first() ?? throw new DomainException('Lançamento não encontrado neste caso.');
            if ($x->tirada_em !== null) {
                throw new DomainException('Este lançamento já foi tirado.');
            }
            if ($x->cobranca_id !== null) {
                throw new DomainException('Já está em uma conta do cliente. Cancele a conta no Financeiro antes.');
            }
            DB::table($tabela)->where('id', $id)->update(['tirada_em' => now(), 'tirada_por' => (int) $quem->getAuthIdentifier(), 'tirada_motivo' => mb_substr(trim($motivo), 0, 191), 'updated_at' => now()]);
            $this->registro->doCaso($c, $quem, $tabela === 'jr_horas' ? 'hora_tirada' : 'despesa_tirada', ['id' => $id]);
        });
    }

    /** Contas do caso canceladas no Financeiro. @return list<int> */
    private function canceladas(int $businessId, int $casoId): array
    {
        return $this->titulos($businessId, [$casoId])->where('t.status', 'cancelado')->pluck('k.id')->map(fn ($i) => (int) $i)->all();
    }

    /** O que estava numa conta cancelada no Financeiro volta a poder ser cobrado. */
    private function soltarDasCanceladas(Caso $c, string $tabela): void
    {
        $fora = $this->canceladas((int) $c->business_id, (int) $c->id);
        $fora !== [] && DB::table($tabela)->where('caso_id', $c->id)->whereIn('cobranca_id', $fora)->update(['cobranca_id' => null, 'updated_at' => now()]);
    }

    /** A chave, ou a próxima quando a conta anterior foi cancelada no Financeiro. Null: já existe conta valendo. */
    private function chaveLivre(int $businessId, string $chave): ?string
    {
        $l = DB::table('jr_cobrancas')->where('business_id', $businessId)->where(fn ($q) => $q->where('chave', $chave)->orWhere('chave', 'like', $chave.':r%'))->get(['id', 'caso_id']);
        foreach ($l as $k) {
            if (! in_array((int) $k->id, $this->canceladas($businessId, (int) $k->caso_id), true)) {
                return null;
            }
        }

        return $l->isEmpty() ? $chave : $chave.':r'.$l->count();
    }

    public function saldoDoCliente(int $casoId): float
    {
        return round((float) DB::table('jr_custodia')->where('caso_id', $casoId)->selectRaw("COALESCE(SUM(IF(tipo = 'entrada', valor, -valor)), 0) as s")->value('s'), 2);
    }

    /** Dinheiro do cliente em mãos do escritório. Não é receita: não entra nas contas do escritório. */
    public function custodia(Caso $c, string $tipo, float $valor, Carbon $dia, string $descricao, Authenticatable $quem, ?int $cobrancaId = null): float
    {
        return DB::transaction(function () use ($c, $tipo, $valor, $dia, $descricao, $quem, $cobrancaId) {
            Caso::query()->whereKey($c->id)->lockForUpdate()->first(['id']);
            if (! in_array($tipo, ['entrada', 'repasse', 'honorario', 'despesa'], true) || $valor <= 0 || $dia->isFuture() || trim($descricao) === '') {
                throw new DomainException('Informe o que foi, o valor e o dia, até hoje.');
            }
            if ($tipo !== 'entrada' && round($valor, 2) > $this->saldoDoCliente((int) $c->id)) {
                throw new DomainException('O cliente só tem '.number_format($this->saldoDoCliente((int) $c->id), 2, ',', '.').' guardado neste caso.');
            }
            if ($tipo === 'honorario') {
                $k = DB::table('jr_cobrancas')->where('caso_id', $c->id)->where('id', (int) $cobrancaId)->first() ?? throw new DomainException('Escolha qual cobrança está sendo paga com este dinheiro.');
                app(RecebeTituloDaOrigem::class)->receberDaOrigem((int) $c->business_id, self::ORIGEM, (int) $k->id, round($valor, 2), 'transferencia', (int) $quem->getAuthIdentifier(), 'custodia:'.$c->id.':'.DB::table('jr_custodia')->where('caso_id', $c->id)->count(), null, null, 'Pago com o dinheiro do cliente guardado');
            }
            DB::table('jr_custodia')->insert(['business_id' => (int) $c->business_id, 'caso_id' => $c->id, 'tipo' => $tipo, 'valor' => round($valor, 2), 'dia' => $dia->toDateString(), 'descricao' => mb_substr(trim($descricao), 0, 191), 'created_by' => (int) $quem->getAuthIdentifier(), 'created_at' => now()]);
            $this->registro->doCaso($c, $quem, 'dinheiro_do_cliente', ['tipo' => $tipo]);

            return $this->saldoDoCliente((int) $c->id);
        });
    }

    /** Lançamento errado do dinheiro do cliente: entra a linha contrária, com o motivo. Nada se apaga. */
    public function estornarCustodia(Caso $c, int $id, string $motivo, Authenticatable $quem): float
    {
        return DB::transaction(function () use ($c, $id, $motivo, $quem) {
            Caso::query()->whereKey($c->id)->lockForUpdate()->first(['id']);
            $x = DB::table('jr_custodia')->where('caso_id', $c->id)->where('id', $id)->first() ?? throw new DomainException('Lançamento não encontrado neste caso.');
            if ($x->estorno_de_id !== null || DB::table('jr_custodia')->where('estorno_de_id', $id)->exists()) {
                throw new DomainException('Este lançamento já foi estornado.');
            }
            if ($x->tipo === 'entrada' && round((float) $x->valor, 2) > $this->saldoDoCliente((int) $c->id)) {
                throw new DomainException('Parte deste dinheiro já saiu. Estorne primeiro a saída.');
            }
            if ($x->tipo === 'honorario' && ! $this->honorarioDevolvido($c, (float) $x->valor)) {
                throw new DomainException('Este valor pagou uma conta. Estorne antes o recebimento no Financeiro.');
            }
            DB::table('jr_custodia')->insert(['business_id' => (int) $c->business_id, 'caso_id' => $c->id, 'tipo' => $x->tipo, 'valor' => -1 * (float) $x->valor, 'dia' => today()->toDateString(), 'descricao' => mb_substr('Estorno de '.Carbon::parse($x->dia)->format('d/m/Y').': '.trim($motivo), 0, 191), 'estorno_de_id' => $id, 'created_by' => (int) $quem->getAuthIdentifier(), 'created_at' => now()]);
            $this->registro->doCaso($c, $quem, 'dinheiro_do_cliente', ['tipo' => 'estorno', 'de' => $id]);

            return $this->saldoDoCliente((int) $c->id);
        });
    }

    /** Há, no Financeiro, um recebimento deste valor pago com o dinheiro do cliente que foi estornado e ainda não voltou para cá? */
    private function honorarioDevolvido(Caso $c, float $valor): bool
    {
        $la = DB::table('fin_titulo_baixas as b')->where('b.business_id', (int) $c->business_id)->where('b.idempotency_key', 'like', '%custodia:'.$c->id.':%')->where('b.valor_baixa', round($valor, 2))->whereNull('b.estorno_de_id')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('fin_titulo_baixas as x')->whereColumn('x.estorno_de_id', 'b.id'))->count();
        $ca = DB::table('jr_custodia as e')->join('jr_custodia as o', 'o.id', '=', 'e.estorno_de_id')->where('e.caso_id', $c->id)->where('o.tipo', 'honorario')->where('o.valor', round($valor, 2))->count();

        return $la > $ca;
    }

    /** Prestação de contas para entregar ao cliente. */
    public function prestacao(Caso $c): string
    {
        $r = fn ($v) => number_format((float) $v, 2, ',', '.');
        $rot = ['entrada' => 'Recebido para o cliente', 'repasse' => 'Repassado ao cliente', 'honorario' => 'Honorário', 'despesa' => 'Despesa do caso'];
        $l = DB::table('jr_custodia')->where('caso_id', $c->id)->orderBy('dia')->orderBy('id')->get();
        if ($l->isEmpty()) {
            throw new DomainException('Não há dinheiro do cliente neste caso.');
        }

        return "Prestação de contas\n".$l->map(fn ($x) => Carbon::parse($x->dia)->format('d/m/Y').' · '.$rot[$x->tipo].' · '.$x->descricao.' · '.$r(($x->tipo === 'entrada' ? 1 : -1) * (float) $x->valor))->implode("\n")."\nSaldo: ".$r($this->saldoDoCliente((int) $c->id));
    }

    /**
     * Honorário já recebido dividido entre a equipe do caso. O que não foi dividido fica com o escritório.
     *
     * @return array{recebido: float, partes: list<array{user_id: int, percentual: float, valor: float}>, escritorio: float}
     */
    public function divisao(Caso $c): array
    {
        $rec = $this->recebido((int) $c->business_id, [(int) $c->id])[(int) $c->id] ?? 0;
        $partes = DB::table('jr_equipes')->where('caso_id', $c->id)->where('percentual', '>', 0)->orderBy('id')->get()->map(fn ($e) => ['user_id' => (int) $e->user_id, 'percentual' => (float) $e->percentual, 'c' => (int) floor($rec * round($e->percentual * 100) / 10000)])->all();
        $soma = array_sum(array_column($partes, 'c'));
        if ($partes !== [] && abs(array_sum(array_column($partes, 'percentual')) - 100) < 0.001) {
            $partes[0]['c'] += $rec - $soma;
            $soma = $rec;
        }

        return ['recebido' => $rec / 100, 'partes' => array_map(fn ($p) => ['user_id' => $p['user_id'], 'percentual' => $p['percentual'], 'valor' => $p['c'] / 100], $partes), 'escritorio' => ($rec - $soma) / 100];
    }

    /**
     * Resultado de cada caso: honorário recebido menos a despesa que o escritório banca.
     *
     * @param  list<int>  $casos
     * @return array<int, array{recebido: float, a_receber: float, despesas: float, horas: float, resultado: float}>
     */
    public function resultados(int $businessId, array $casos): array
    {
        $rec = $this->recebido($businessId, $casos);
        $ab = $this->titulos($businessId, $casos)->whereIn('t.status', ['aberto', 'parcial'])->where('k.tipo', '!=', 'despesa')->groupBy('k.caso_id')->pluck(DB::raw('SUM(t.valor_aberto) as v'), 'k.caso_id');
        $desp = DB::table('jr_despesas')->where('business_id', $businessId)->whereIn('caso_id', $casos)->where('reembolsavel', false)->whereNull('tirada_em')->groupBy('caso_id')->pluck(DB::raw('SUM(valor) as v'), 'caso_id');
        $h = DB::table('jr_horas')->where('business_id', $businessId)->whereIn('caso_id', $casos)->whereNull('tirada_em')->groupBy('caso_id')->pluck(DB::raw('SUM(minutos) as v'), 'caso_id');
        $out = [];
        foreach ($casos as $id) {
            $r = $rec[$id] ?? 0;
            $d = (int) round(((float) ($desp[$id] ?? 0)) * 100);
            $out[$id] = ['recebido' => $r / 100, 'a_receber' => round((float) ($ab[$id] ?? 0), 2), 'despesas' => $d / 100, 'horas' => round(((int) ($h[$id] ?? 0)) / 60, 2), 'resultado' => ($r - $d) / 100];
        }

        return $out;
    }

    /** Honorário vencido, com mensagem para o advogado enviar. @return list<array{id: int, caso_id: int, nome: string, valor: float, vencimento: string, dias: int, mensagem: string}> */
    public function vencidas(int $businessId, ?array $casos = null): array
    {
        return $this->titulos($businessId, $casos)->join('contacts as p', 'p.id', '=', 'k.contact_id')->whereIn('t.status', ['aberto', 'parcial'])->where('t.vencimento', '<', today()->toDateString())->orderBy('t.vencimento')->limit(500)->get(['k.id', 'k.caso_id', 'k.descricao', 'p.name', 't.valor_aberto', 't.vencimento'])
            ->map(function ($x) {
                $v = Carbon::parse($x->vencimento);

                return ['id' => (int) $x->id, 'caso_id' => (int) $x->caso_id, 'nome' => $x->name, 'valor' => (float) $x->valor_aberto, 'vencimento' => $v->toDateString(), 'dias' => (int) $v->diffInDays(today()),
                    'mensagem' => 'Olá, '.Str::before((string) $x->name, ' ').'! O valor de '.number_format((float) $x->valor_aberto, 2, ',', '.').' ('.mb_strtolower($x->descricao).') venceu em '.$v->format('d/m/Y').'. Se já pagou, me avise. Se precisar combinar outra data, estou à disposição.'];
            })->all();
    }

    /** O recebimento de uma cobrança do caso, para quem não vê a conta no Financeiro (US-FIN-102). Devolve o que falta. */
    public function receber(Caso $c, int $cobrancaId, float $valor, string $meio, Authenticatable $quem, ?string $chave = null): float
    {
        DB::table('jr_cobrancas')->where('caso_id', $c->id)->where('id', $cobrancaId)->exists() || throw new DomainException('Esta conta não é deste caso.');

        return app(RecebeTituloDaOrigem::class)->receberDaOrigem((int) $c->business_id, self::ORIGEM, $cobrancaId, round($valor, 2), $meio, (int) $quem->getAuthIdentifier(), $chave ?? 'caso:'.Str::uuid(), null, null, 'Recebido no caso')['aberto'];
    }

    private function titulos(int $businessId, ?array $casos)
    {
        return DB::table('jr_cobrancas as k')->join('fin_titulos as t', fn ($j) => $j->on('t.business_id', '=', 'k.business_id')->whereRaw("t.origem_chave LIKE CONCAT('".self::ORIGEM.":', k.id, '%') AND SUBSTRING_INDEX(SUBSTRING_INDEX(t.origem_chave, ':', 2), ':', -1) = k.id"))
            ->where('k.business_id', $businessId)->whereNull('t.deleted_at')->when($casos !== null, fn ($q) => $q->whereIn('k.caso_id', $casos));
    }

    /** @param  list<int>  $casos  @return array<int, int> centavos de honorário recebidos por caso, sem reembolso e sem estorno */
    private function recebido(int $businessId, array $casos): array
    {
        return $this->titulos($businessId, $casos)->join('fin_titulo_baixas as b', 'b.titulo_id', '=', 't.id')->where('k.tipo', '!=', 'despesa')->whereNull('b.estorno_de_id')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('fin_titulo_baixas as x')->whereColumn('x.estorno_de_id', 'b.id'))->groupBy('k.caso_id')->pluck(DB::raw('SUM(b.valor_baixa) as v'), 'k.caso_id')->map(fn ($v) => (int) round(((float) $v) * 100))->all();
    }

    /** Null quando esta cobrança já existe. */
    private function cobrar(Caso $c, ?int $contrato, string $tipo, string $chave, string $descricao, int $centavos, CarbonInterface $vence, ?Authenticatable $quem, ?string $competencia = null): ?int
    {
        $biz = (int) $c->business_id;
        $autor = $quem !== null ? (int) $quem->getAuthIdentifier() : null;
        if (DB::table('jr_cobrancas')->insertOrIgnore(['business_id' => $biz, 'caso_id' => $c->id, 'contrato_id' => $contrato, 'contact_id' => (int) $c->contact_id, 'tipo' => $tipo, 'chave' => $chave, 'descricao' => $descricao, 'valor' => $centavos / 100, 'vence_em' => $vence->toDateString(), 'created_by' => $autor, 'created_at' => now(), 'updated_at' => now()]) !== 1) {
            return null;
        }
        $id = (int) DB::table('jr_cobrancas')->where('business_id', $biz)->where('chave', $chave)->value('id');
        app(CriaTituloAReceber::class)->criarAReceber(new NovoTituloAReceber(businessId: $biz, contatoId: (int) $c->contact_id, valor: $centavos / 100, vencimento: $vence, descricao: (string) (DB::table('contacts')->where('business_id', $biz)->where('id', (int) $c->contact_id)->value('name') ?: $descricao), origemTipo: self::ORIGEM, origemId: $id, criadoPor: $autor, competenciaMes: $competencia, metadata: ['source' => 'juridico', 'caso_id' => (int) $c->id, 'sem_protesto' => true, 'descricao' => $descricao]));

        return $id;
    }
}

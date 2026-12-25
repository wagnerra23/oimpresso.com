<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Associacoes\Entities\Associada;
use Modules\Financeiro\Contracts\CancelaTituloDaOrigem;
use Modules\Financeiro\Contracts\CriaTituloAReceber;
use Modules\Financeiro\Dto\NovoTituloAReceber;

/**
 * Acordo de atrasados: as mensalidades vencidas saem e entram as parcelas, que somam o mesmo total,
 * centavo por centavo. Desfeito, as mensalidades voltam pelo que ainda falta e as parcelas não pagas saem.
 */
final class AcordosDeAtraso
{
    public const ORIGEM = 'assoc_acordo';

    public function __construct(private readonly MensalidadesDaAssociada $mensalidades, private readonly CancelaTituloDaOrigem $cancela, private readonly CriaTituloAReceber $cria) {}

    /** @return list<float> as parcelas: as primeiras levam o centavo que sobra */
    public static function dividir(float $total, int $parcelas): array
    {
        $c = (int) round($total * 100);

        return array_map(fn (int $i) => (intdiv($c, $parcelas) + ($i < $c % $parcelas ? 1 : 0)) / 100, range(0, $parcelas - 1));
    }

    /** @return array{id: int, total: float, parcelas: list<float>} */
    public function fazer(Associada $a, int $autorId, int $parcelas, Carbon $primeira): array
    {
        if ($parcelas < 1 || $parcelas > 24 || $primeira->copy()->startOfDay()->lt(today())) {
            throw new DomainException('Faça de 1 a 24 parcelas, com a primeira de hoje em diante.');
        }
        $biz = (int) $a->business_id;

        return DB::transaction(function () use ($a, $biz, $autorId, $parcelas, $primeira) {
            Associada::query()->whereKey($a->id)->lockForUpdate()->first(['id']);
            if (DB::table('assoc_acordos')->where('business_id', $biz)->where('associada_id', $a->id)->where('situacao', 'vigente')->whereExists(fn ($q) => $q->selectRaw('1')->from('fin_titulos as t')
                ->whereColumn('t.business_id', 'assoc_acordos.business_id')->whereNull('t.deleted_at')->whereIn('t.status', ['aberto', 'parcial'])->whereRaw("t.origem_chave like concat('".self::ORIGEM.":', assoc_acordos.id, ':%')"))->exists()) {
                throw new DomainException('Já existe um acordo com parcelas em aberto. Desfaça antes de fazer outro.');
            }
            $devidos = $this->mensalidades->titulosDeMensalidade($biz, [(int) $a->contact_id])
                ->filter(fn ($t) => in_array($t->status, ['aberto', 'parcial'], true) && (float) $t->valor_aberto > 0 && substr((string) $t->vencimento, 0, 10) < today()->toDateString())->values();
            if ($devidos->isEmpty()) {
                throw new DomainException('Não há mensalidade atrasada para fazer acordo.');
            }
            // Relê com a trava: quem pagou enquanto a tela estava aberta já não deve, e o acordo não pode cobrar de novo.
            $presos = DB::table('fin_titulos')->where('business_id', $biz)->whereIn('id', $devidos->pluck('id'))->orderBy('id')->lockForUpdate()->get(['id', 'origem_chave', 'status', 'valor_aberto', 'valor_total'])->keyBy('id');
            $devidos = $devidos->map(fn ($t) => $presos->get($t->id))->filter(fn ($t) => $t !== null && in_array($t->status, ['aberto', 'parcial'], true) && (float) $t->valor_aberto > 0)->values();
            if ($devidos->isEmpty()) {
                throw new DomainException('As mensalidades atrasadas acabaram de ser pagas. Não há o que parcelar.');
            }
            $origens = [];
            $centavos = 0;
            foreach ($devidos as $t) {
                $centavos += (int) round(((float) $t->valor_aberto) * 100);
                $origens[] = ['fatura' => (int) explode(':', (string) $t->origem_chave)[1], 'aberto' => (float) $t->valor_aberto, 'total' => (float) $t->valor_total];
            }
            if ($devidos->contains(fn ($t) => (float) $t->valor_aberto !== (float) $t->valor_total)) {
                throw new DomainException('Há mensalidade paga em parte. Receba ou acerte essa antes do acordo.');
            }
            if ($centavos < $parcelas * 100) {
                throw new DomainException('Cada parcela precisa ter pelo menos 1,00.');
            }
            $id = (int) DB::table('assoc_acordos')->insertGetId(['business_id' => $biz, 'associada_id' => $a->id, 'total' => $centavos / 100, 'parcelas' => $parcelas, 'origens' => json_encode($origens),
                'created_by' => $autorId, 'created_at' => now(), 'updated_at' => now()]);
            foreach ($origens as $o) {
                // Sem o cancelamento a pessoa ficaria devendo a mensalidade e a parcela: ou sai tudo, ou nada.
                if ($this->cancela->cancelarDaOrigem($biz, 'recurring', $o['fatura'], 'entrou no acordo '.$id, $autorId) !== CancelaTituloDaOrigem::CANCELADO) {
                    throw new DomainException('Uma das mensalidades recebeu pagamento agora. Atualize a tela e faça o acordo de novo.');
                }
            }
            $valores = self::dividir($centavos / 100, $parcelas);
            foreach ($valores as $i => $v) {
                $this->cria->criarAReceber(new NovoTituloAReceber(businessId: $biz, contatoId: (int) $a->contact_id, valor: $v, vencimento: $primeira->copy()->addMonthsNoOverflow($i),
                    descricao: 'Acordo de mensalidades, parcela '.($i + 1).' de '.$parcelas, origemTipo: self::ORIGEM, origemId: $id, parcelaNumero: $i + 1, parcelaTotal: $parcelas, criadoPor: $autorId, metadata: ['source' => 'associacao_acordo']));
            }
            Trilha::registrar($biz, (int) $a->associacao_id, 'associado', (int) $a->id, 'acordo', ['mensalidades' => $origens], ['total' => $centavos / 100, 'parcelas' => $valores], $autorId);

            return ['id' => $id, 'total' => $centavos / 100, 'parcelas' => $valores];
        }, 3);
    }

    /** Quem parou de pagar: as parcelas abertas saem e a dívida que resta volta nas mensalidades, da mais antiga à mais nova. */
    public function desfazer(int $businessId, int $id, int $autorId): float
    {
        return DB::transaction(function () use ($businessId, $id, $autorId) {
            $ac = DB::table('assoc_acordos')->where('business_id', $businessId)->where('id', $id)->lockForUpdate()->first();
            if ($ac === null || $ac->situacao !== 'vigente') {
                throw new DomainException('Acordo não encontrado ou já desfeito.');
            }
            $parcelas = DB::table('fin_titulos')->where('business_id', $businessId)->whereNull('deleted_at')->where('origem_chave', 'like', self::ORIGEM.':'.$id.':%')->lockForUpdate()->get(['id', 'valor_total', 'valor_aberto', 'status']);
            if ($parcelas->contains(fn ($p) => $p->status === 'parcial')) {
                throw new DomainException('Há parcela paga em parte. Complete ou estorne antes de desfazer.');
            }
            $pago = (int) $parcelas->where('status', 'quitado')->sum(fn ($p) => (int) round(((float) $p->valor_total) * 100));
            foreach (range(1, (int) $ac->parcelas) as $n) {
                $this->cancela->cancelarDaOrigem($businessId, self::ORIGEM, $id, 'acordo desfeito', $autorId, $n);
            }
            $volta = 0;
            foreach (json_decode((string) $ac->origens, true) as $o) {
                $c = (int) round($o['aberto'] * 100);
                $usa = min($pago, $c);
                $pago -= $usa;
                if ($c - $usa > 0) {
                    $this->cancela->reabrirDaOrigem($businessId, 'recurring', (int) $o['fatura'], ($c - $usa) / 100, $autorId);
                    $volta += $c - $usa;
                }
            }
            DB::table('assoc_acordos')->where('id', $id)->update(['situacao' => 'desfeito', 'updated_at' => now()]);
            Trilha::registrar($businessId, null, 'acordo', $id, 'desfeito', null, ['volta' => $volta / 100], $autorId);

            return $volta / 100;
        });
    }
}

<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services\Jana;

use App\Contracts\Motor\RuaNaConversa;
use App\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Services\AtencaoDoDia;
use Modules\ComunicacaoVisual\Services\EquipeDeRua;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;

/**
 * O que a Jana responde sobre a rua (US-COMVIS-079). Os números são os da tela Atenção do dia e da ficha da OS, para quem tem
 * `comvis.os.view` na empresa e com a função "atencao_do_dia" ligada. Sem preço. Tier 0 (ADR 0093): tudo filtra o `$businessId`.
 */
final class RuaNaConversaDaGrafica implements RuaNaConversa
{
    private const SEM_ACESSO = ['ok' => false, 'motivo' => 'Esta pessoa não vê a agenda da comunicação visual.'];

    private const ETAPAS = ['arte' => 'na arte', 'producao' => 'em produção', 'finalizando' => 'no acabamento', 'entrega' => 'pronto', 'instalacao' => 'pronto para instalar', 'concluida' => 'entregue', 'cancelada' => 'cancelado'];

    public function __construct(private readonly RecursosDaGrafica $recursos, private readonly EquipeDeRua $rua, private readonly AtencaoDoDia $atencao) {}

    public function disponivelPara(int $businessId, int $userId): bool
    {
        if ($businessId <= 0 || ! $this->recursos->ligado($businessId, 'atencao_do_dia')) {
            return false;
        }
        $u = User::query()->where('business_id', $businessId)->find($userId);

        return $u !== null && ($u->can('comvis.os.view') || $u->can('comvis.os.update_status'));
    }

    public function doDia(int $businessId, int $userId, string $dia): array
    {
        if (! $this->disponivelPara($businessId, $userId)) {
            return self::SEM_ACESSO;
        }
        $d = preg_match('/^\d{4}-\d{2}-\d{2}$/', $dia) === 1 ? Carbon::parse($dia) : Carbon::today();
        $itens = array_map(fn ($i) => ['o_que' => $i['titulo'], 'tipo' => $i['tipo'], 'hora' => Carbon::parse($i['inicio'])->format('H:i').' às '.Carbon::parse($i['fim'])->format('H:i'), 'cliente' => $i['cliente'], 'endereco' => $i['endereco'], 'equipe' => $i['pessoas'],
            'situacao' => str_replace('_', ' ', (string) $i['situacao'])], array_slice($this->rua->dia($businessId, null, $d)['itens'], 0, 40));

        return ['ok' => true, 'dia' => $d->format('d/m/Y'), 'quantos' => count($itens), 'itens' => $itens];
    }

    public function atencao(int $businessId, int $userId): array
    {
        if (! $this->disponivelPara($businessId, $userId)) {
            return self::SEM_ACESSO;
        }
        $avisos = $this->atencao->montar($businessId)['avisos'];

        return ['ok' => true, 'quantos' => count($avisos), 'avisos' => array_map(fn ($a) => ['urgente' => $a['nivel'] === 'agora', 'aviso' => $a['titulo'], 'o_que_fazer' => $a['acao']], array_slice($avisos, 0, 30))];
    }

    public function pedido(int $businessId, int $userId, string $busca): array
    {
        if (! $this->disponivelPara($businessId, $userId)) {
            return self::SEM_ACESSO;
        }
        $busca = trim($busca);
        if (mb_strlen($busca) < 2) {
            return ['ok' => false, 'motivo' => 'Diga o número da OS, do orçamento ou o nome do cliente.'];
        }
        $como = '%'.addcslashes($busca, '%_\\').'%';
        $os = DB::table('comvis_os as o')->leftJoin('comvis_orcamentos as q', fn ($j) => $j->on('q.id', '=', 'o.orcamento_id')->on('q.business_id', '=', 'o.business_id'))->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'q.contato_id')->on('c.business_id', '=', 'q.business_id'))
            ->where('o.business_id', $businessId)->whereNull('o.deleted_at')->where(fn ($w) => $w->where('o.numero', 'like', $como)->orWhere('q.numero', 'like', $como)->orWhere('c.name', 'like', $como)->orWhere('c.supplier_business_name', 'like', $como))
            ->orderByRaw("o.status_etapa IN ('concluida', 'cancelada')")->orderByDesc('o.id')->limit(6)->get(['o.id', 'o.numero', 'o.status_etapa', 'o.data_prazo', 'o.parada_desde', 'c.name']);
        if ($os->isEmpty()) {
            return ['ok' => true, 'quantos' => 0, 'pedidos' => []];
        }
        $idas = DB::table('cv_instalacoes')->where('business_id', $businessId)->whereIn('os_id', $os->pluck('id'))->whereNull('deleted_at')->whereIn('status', ['agendada', 'em_execucao'])->orderBy('data_agendada')->get(['os_id', 'data_agendada'])->groupBy('os_id');

        return ['ok' => true, 'quantos' => $os->count(), 'pedidos' => $os->map(function ($o) use ($idas) {
            $etapa = $o->parada_desde !== null ? 'parado, esperando uma resposta sua' : (self::ETAPAS[$o->status_etapa] ?? (string) $o->status_etapa);
            $ida = $idas->get($o->id)?->first();
            $quando = $ida !== null ? ' A instalação está marcada para '.Carbon::parse($ida->data_agendada)->format('d/m \à\s H:i').'.' : ($o->data_prazo !== null && ! in_array($o->status_etapa, ['concluida', 'cancelada'], true) ? ' O prazo é '.Carbon::parse($o->data_prazo)->format('d/m').'.' : '');

            return ['os' => $o->numero, 'cliente' => $o->name, 'etapa' => $o->parada_desde !== null ? 'parada esperando o cliente' : $etapa, 'prazo' => $o->data_prazo !== null ? Carbon::parse($o->data_prazo)->format('d/m/Y') : null, 'instalacao' => $ida !== null ? Carbon::parse($ida->data_agendada)->format('d/m/Y H:i') : null,
                'texto_para_o_cliente' => 'Olá'.($o->name ? ", {$o->name}" : '').". Seu pedido {$o->numero} está {$etapa}.{$quando}"];
        })->all()];
    }
}

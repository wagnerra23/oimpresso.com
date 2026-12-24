<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services\Automacao;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Entities\Agendamento;
use Modules\OficinaAuto\Exceptions\RegraDaOficina;
use Modules\OficinaAuto\Services\AprovacoesDaOficina;
use Modules\OficinaAuto\Services\Recursos\FichaDaOs;

/**
 * Função `automacao`: o sistema acha quem precisa de mensagem hoje e deixa o texto pronto. Quem envia é a
 * pessoa: nada aqui fala com o cliente. Mensagem usada ou dispensada sai da lista até o motivo mudar.
 */
final class MensagensProntas
{
    private const ORCAMENTO_PARADO_DIAS = 2;

    private const RECUSADO_DIAS = 30;

    public function __construct(private readonly FichaDaOs $ficha, private readonly PrevisaoDeManutencao $previsao) {}

    /** @return list<array{chave:string,motivo:string,titulo:string,os:?int,vehicle_id:?int,contact_id:int,cliente:string,placa:?string,celular:?string,texto:string}> */
    public function hoje(int $businessId): array
    {
        $usadas = $this->ficha->eventos($businessId, ['tipo' => 'mensagem'])->pluck('dados.chave')->flip();
        $lista = [...$this->orcamentos($businessId), ...$this->prontos($businessId), ...$this->amanha($businessId), ...$this->recusados($businessId), ...$this->revisoes($businessId)];
        $clientes = DB::table('contacts')->where('business_id', $businessId)->whereNull('deleted_at')
            ->where(fn ($q) => $q->whereNull('whatsapp_consent')->orWhere('whatsapp_consent', true)) // quem pediu para não receber fica fora
            ->whereIn('id', array_unique(array_column($lista, 'contact_id')))->get(['id', 'name', 'mobile'])->keyBy('id');
        $oficina = (string) DB::table('business')->where('id', $businessId)->value('name');

        $saida = [];
        foreach ($lista as $m) {
            $c = $clientes[$m['contact_id']] ?? null;
            if ($c === null || isset($usadas[$m['chave']])) {
                continue;
            }
            $saida[] = ['texto' => 'Olá, '.trim((string) $c->name).'! '.$m['texto']."\n\n".$oficina] + $m + ['cliente' => (string) $c->name, 'celular' => $c->mobile ?: null];
        }

        return $saida;
    }

    /** A pessoa usou ou dispensou o texto. */
    public function resolver(int $businessId, string $chave, bool $usada): void
    {
        $m = collect($this->hoje($businessId))->firstWhere('chave', $chave);
        if ($m === null) {
            throw new RegraDaOficina('Esta mensagem não está mais na lista.');
        }
        $this->ficha->evento($businessId, 'mensagem', ['chave' => $chave, 'motivo' => $m['motivo'], 'usada' => $usada], $m['os'], $m['vehicle_id']);
    }

    /** @return list<array<string,mixed>> */
    private function orcamentos(int $businessId): array
    {
        $esperando = array_column(app(AprovacoesDaOficina::class)->listar($businessId)['esperando'], 'id');

        return $this->ordens($businessId)->whereIn('o.id', $esperando)
            ->where('o.approval_requested_at', '<=', now()->subDays(self::ORCAMENTO_PARADO_DIAS))->orderBy('o.approval_requested_at')->get(['o.id', 'o.vehicle_id', 'o.contact_id', 'o.approval_requested_at', 'v.plate'])
            ->map(fn (object $o) => $this->linha('orcamento', $o->id.'|'.substr($o->approval_requested_at, 0, 10), 'Orçamento sem resposta desde '.Carbon::parse($o->approval_requested_at)->format('d/m'), $o,
                "O orçamento do veículo {$o->plate} está pronto e esperando a sua resposta. Ficou alguma dúvida?"))->all();
    }

    /** @return list<array<string,mixed>> */
    private function prontos(int $businessId): array
    {
        return $this->ordens($businessId)->leftJoin('oficina_os_fichas as f', 'f.service_order_id', '=', 'o.id')->where('o.status', 'concluida')->whereNull('o.delivered_at')->whereNotNull('o.completed_at')
            ->where(fn ($q) => $q->whereNull('f.pronto_avisado_em')->orWhereColumn('f.pronto_avisado_em', '<', 'o.completed_at'))->orderBy('o.completed_at')->get(['o.id', 'o.vehicle_id', 'o.contact_id', 'o.completed_at', 'v.plate'])
            ->map(fn (object $o) => $this->linha('pronto', $o->id.'|'.substr($o->completed_at, 0, 10), 'Pronto desde '.Carbon::parse($o->completed_at)->format('d/m').', sem aviso', $o,
                "O veículo {$o->plate} está pronto para retirada."))->all();
    }

    /** @return list<array<string,mixed>> */
    private function amanha(int $businessId): array
    {
        return DB::table('oficina_agendamentos as o')->join('vehicles as v', 'v.id', '=', 'o.vehicle_id')->where('o.business_id', $businessId)->where('o.status', Agendamento::AGENDADO)
            ->whereNull('o.confirmado_em')->whereNotNull('o.contact_id')->whereDate('o.inicio', now()->addDay()->toDateString())->orderBy('o.inicio')->get(['o.id', 'o.vehicle_id', 'o.contact_id', 'o.inicio', 'v.plate'])
            ->map(fn (object $o) => $this->linha('agenda', $o->id.'|'.substr($o->inicio, 0, 16), 'Vem amanhã às '.Carbon::parse($o->inicio)->format('H:i').', sem confirmar', $o,
                "O veículo {$o->plate} está marcado para amanhã, ".Carbon::parse($o->inicio)->format('d/m \à\s H:i').'. Podemos confirmar?', null))->all();
    }

    /** Uma mensagem por carro, com tudo o que ficou para trás; item de segurança vem primeiro. @return list<array<string,mixed>> */
    private function recusados(int $businessId): array
    {
        return DB::table('oficina_servicos_recusados as r')->join('vehicles as v', 'v.id', '=', 'r.vehicle_id')->where('r.business_id', $businessId)->whereNull('v.deleted_at')->whereNotNull('v.contact_id')
            ->whereNull('r.relancado_na_os')->where('r.created_at', '<=', now()->subDays(self::RECUSADO_DIAS))->orderByDesc('r.seguranca')->orderBy('r.id')
            ->get(['r.id', 'r.vehicle_id', 'r.descricao', 'r.seguranca', 'v.contact_id', 'v.plate'])->groupBy('vehicle_id')
            ->map(function (Collection $g): array {
                $v = (object) ['id' => null, 'vehicle_id' => $g[0]->vehicle_id, 'contact_id' => $g[0]->contact_id, 'plate' => $g[0]->plate];
                $nomes = $g->pluck('descricao')->unique()->take(3)->implode(', ');

                return $this->linha('recusado', $v->vehicle_id.'|'.$g->max('id'), ($g[0]->seguranca ? 'Item de segurança recusado: ' : 'Serviço recusado: ').$nomes, $v,
                    "Na última visita do veículo {$v->plate} ficou para depois: {$nomes}. Quer que a gente refaça o orçamento?");
            })->values()->all();
    }

    /** @return list<array<string,mixed>> */
    private function revisoes(int $businessId): array
    {
        return collect($this->previsao->proximas($businessId, 15))->filter(fn (array $p) => $p['contact_id'] !== null)->groupBy('vehicle_id')->map(function (Collection $g): array {
            $p = $g[0];
            $nomes = $g->pluck('descricao')->unique()->take(3)->implode(', ');

            return $this->linha('revisao', $p['vehicle_id'].'|'.$g->pluck('plano')->implode(',').'|'.substr($p['data'], 0, 7), 'Manutenção chegando: '.$nomes,
                (object) ['id' => null, 'vehicle_id' => $p['vehicle_id'], 'contact_id' => $p['contact_id'], 'plate' => $p['placa']],
                "Está chegando a hora da manutenção do veículo {$p['placa']}: {$nomes}. Quer marcar um horário?");
        })->values()->all();
    }

    private function ordens(int $businessId): \Illuminate\Database\Query\Builder
    {
        return DB::table('service_orders as o')->join('vehicles as v', 'v.id', '=', 'o.vehicle_id')->where('o.business_id', $businessId)->whereNull('o.deleted_at')->whereNotNull('o.contact_id');
    }

    /** @return array<string,mixed> */
    private function linha(string $motivo, string $alvo, string $titulo, object $o, string $texto, int|false|null $os = false): array
    {
        return ['chave' => $motivo.'|'.$alvo, 'motivo' => $motivo, 'titulo' => $titulo, 'os' => $os === false ? ($o->id === null ? null : (int) $o->id) : $os,
            'vehicle_id' => (int) $o->vehicle_id, 'contact_id' => (int) $o->contact_id, 'placa' => $o->plate, 'texto' => $texto];
    }
}

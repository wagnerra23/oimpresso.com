<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Hora marcada para cada caminhão e o peso na balança contra o da nota. */
final class AgendaDaDoca extends Assunto
{
    /** Diferença de peso aceita sem aviso, em %. */
    public const TOLERANCIA = 1.0;

    public function regra(): string
    {
        return 'agenda_da_doca';
    }

    public function titulo(): string
    {
        return 'Agenda de entregas';
    }

    public function explica(): string
    {
        return 'Hora marcada para cada entrega na doca, com o peso da balança comparado ao da nota.';
    }

    public function botao(): string
    {
        return 'Marcar entrega';
    }

    public function campos(Contexto $c): array
    {
        return ['local' => ['rotulo' => 'Filial', 'tipo' => 'local'], 'doca' => ['rotulo' => 'Doca', 'tipo' => 'texto', 'inicial' => '1'], 'fornecedor' => ['rotulo' => 'Fornecedor', 'tipo' => 'fornecedor'],
            'pedido' => ['rotulo' => 'Pedido de compra', 'tipo' => 'escolha', 'livre' => true, 'opcoes' => Listas::documentos($c, 'purchase_order', ['ordered', 'partial'])],
            'dia' => ['rotulo' => 'Dia', 'tipo' => 'data', 'inicial' => now()->toDateString()], 'hora' => ['rotulo' => 'Hora', 'tipo' => 'hora', 'inicial' => '08:00'],
            'minutos' => ['rotulo' => 'Quantos minutos', 'tipo' => 'numero', 'minimo' => 5, 'inicial' => 60]];
    }

    public function colunas(): array
    {
        return ['dia' => ['Dia', 'data'], 'hora' => ['Hora', 'texto'], 'filial' => ['Filial e doca', 'texto'], 'fornecedor' => ['Fornecedor', 'texto'], 'pedido' => ['Pedido', 'texto'],
            'nota' => ['Peso da nota', 'qtd'], 'liquido' => ['Peso na balança', 'qtd'], 'situacao' => ['Situação', 'selo']];
    }

    public function acoes(Contexto $c): array
    {
        return ['chegou' => ['rotulo' => 'Chegou'], 'pesar' => ['rotulo' => 'Pesar', 'campos' => ['peso_nota' => ['rotulo' => 'Peso da nota (kg)', 'tipo' => 'numero', 'minimo' => 0.001],
            'bruto' => ['rotulo' => 'Peso cheio (kg)', 'tipo' => 'numero', 'minimo' => 0.001], 'tara' => ['rotulo' => 'Peso vazio (kg)', 'tipo' => 'numero']]],
            'cancelar' => ['rotulo' => 'Cancelar', 'confirma' => 'O horário fica livre para outra entrega.']];
    }

    public function linhas(Contexto $c): iterable
    {
        return DB::table('compras_entregas as e')->join('business_locations as l', 'l.id', '=', 'e.location_id')->join('contacts as f', 'f.id', '=', 'e.contact_id')->leftJoin('transactions as t', 't.id', '=', 'e.transaction_id')
            ->where('e.business_id', $c->empresa)->when($c->filiais !== null, fn ($q) => $q->whereIn('e.location_id', $c->filiais))->where('e.inicio', '>=', now()->subDays(60))
            ->orderByRaw('(e.status IN ("cancelada", "recebida")), e.inicio')->limit(1000)
            ->selectRaw("e.*, l.name as filial, t.ref_no, COALESCE(NULLIF(f.supplier_business_name, ''), f.name) as fornecedor")->get()->map(function ($e) {
                $liquido = (float) $e->peso_bruto - (float) $e->peso_tara;
                $difere = $e->peso_nota > 0 && $liquido > 0 ? ($liquido / $e->peso_nota - 1) * 100 : 0;

                return ['id' => $e->id, 'dia' => $e->inicio, 'hora' => substr($e->inicio, 11, 5).' às '.substr($e->fim, 11, 5), 'filial' => "{$e->filial} · {$e->doca}", 'fornecedor' => $e->fornecedor, 'pedido' => $e->ref_no ?? 'sem pedido',
                    'nota' => $e->peso_nota > 0 ? (float) $e->peso_nota : null, 'liquido' => $liquido > 0 ? $liquido : null,
                    'situacao' => match (true) {
                        $e->status === 'cancelada' => ['Cancelada', 'neutral'],
                        abs($difere) > self::TOLERANCIA => ['Peso '.($difere < 0 ? 'faltando ' : 'sobrando ').Listas::br(abs($difere), 1).'%', 'destructive'],
                        $e->status === 'recebida' => ['Peso confere', 'success'], $e->status === 'chegou' => ['Na doca', 'warning'],
                        $e->fim < now() => ['Não chegou', 'destructive'], default => ['Marcada', 'neutral'],
                    },
                    'acoes' => match ($e->status) {
                        'agendada' => ['chegou', 'cancelar'], 'chegou' => ['pesar'], default => []
                    }];
            });
    }

    public function gravar(Contexto $c, array $d): string
    {
        $inicio = Carbon::createFromFormat('Y-m-d H:i', $d['dia'].' '.$d['hora']);
        $fim = $inicio->copy()->addMinutes((int) min(1440, $d['minutos']));
        DB::table('business_locations')->where('id', $d['local'])->lockForUpdate()->value('id'); // dois marcando a mesma hora
        $ocupada = DB::table('compras_entregas as e')->join('contacts as f', 'f.id', '=', 'e.contact_id')->where('e.business_id', $c->empresa)->where('e.location_id', $d['local'])->where('e.doca', $d['doca'])
            ->where('e.status', '<>', 'cancelada')->where('e.inicio', '<', $fim)->where('e.fim', '>', $inicio)->orderBy('e.inicio')->first(['e.inicio', 'e.fim', 'f.name']);
        if ($ocupada !== null) {
            $this->recusar("A doca {$d['doca']} está ocupada das ".substr($ocupada->inicio, 11, 5).' às '.substr($ocupada->fim, 11, 5)." com {$ocupada->name}.");
        }
        DB::table('compras_entregas')->insert(['business_id' => $c->empresa, 'location_id' => $d['local'], 'contact_id' => $d['fornecedor'], 'transaction_id' => $d['pedido'], 'doca' => $d['doca'],
            'inicio' => $inicio, 'fim' => $fim, 'created_by' => $c->usuario->id, 'created_at' => now(), 'updated_at' => now()]);

        return 'Entrega marcada.';
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        $e = $this->registro('compras_entregas', $c, $id);
        $de = ['chegou' => 'agendada', 'cancelar' => 'agendada', 'pesar' => 'chegou'][$acao];
        if ($e->status !== $de || ! $c->podeFilial((int) $e->location_id)) {
            $this->recusar('Esta entrega já mudou de situação. Atualize a tela.');
        }
        if ($acao === 'pesar' && $d['bruto'] <= $d['tara']) {
            $this->recusar('O peso cheio precisa ser maior que o vazio.');
        }
        DB::table('compras_entregas')->where('id', $e->id)->update(($acao === 'pesar' ? ['status' => 'recebida', 'peso_nota' => $d['peso_nota'], 'peso_bruto' => $d['bruto'], 'peso_tara' => $d['tara']]
            : ['status' => $acao === 'chegou' ? 'chegou' : 'cancelada']) + ['updated_at' => now()]);

        return ['chegou' => 'Chegada anotada.', 'cancelar' => 'Entrega cancelada.', 'pesar' => 'Peso gravado.'][$acao];
    }
}

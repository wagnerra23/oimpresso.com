<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Estoque\ReservaDoInsumoDaOrdem;
use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use Illuminate\Support\Facades\DB;

/** O insumo que cada ordem em rascunho guardou e o que falta para ela. A conta é a do `ReservaDoInsumoDaOrdem`. */
final class ReservasDaOrdem extends Assunto
{
    public function __construct(private readonly ReservaDoInsumoDaOrdem $reserva) {}

    public function regra(): string
    {
        return ReservaDoInsumoDaOrdem::REGRA;
    }

    public function titulo(): string
    {
        return 'Insumo reservado';
    }

    public function explica(): string
    {
        return 'O insumo guardado para cada ordem aberta. Quem abriu antes é atendido antes, e a falta aparece para o comprador.';
    }

    public function permissaoDeVer(): string
    {
        return 'manufacturing.access_production';
    }

    public function permissaoDeMudar(): string
    {
        return 'manufacturing.access_production';
    }

    public function colunas(): array
    {
        return ['ordem' => ['Ordem', 'texto'], 'produto' => ['Insumo', 'texto'], 'filial' => ['Filial', 'texto'], 'precisa' => ['Precisa', 'qtd'], 'reservado' => ['Reservado', 'qtd'], 'falta' => ['Falta', 'qtd'], 'situacao' => ['Situação', 'selo']];
    }

    public function acoes(Contexto $c): array
    {
        return ['reservar' => ['rotulo' => 'Reservar', 'confirma' => 'A ordem passa a guardar todo o insumo dela, no fim da fila.']];
    }

    public function linhas(Contexto $c): iterable
    {
        $linhas = $this->reserva->situacao($c->empresa, $c->filiais);
        $nomes = Listas::nomes($c->empresa, array_column($linhas, 'variation_id'));
        $filiais = DB::table('business_locations')->where('business_id', $c->empresa)->pluck('name', 'id');

        return array_map(fn ($x) => ['id' => "{$x['ordem']}-{$x['variation_id']}", 'ordem' => $x['ref'], 'produto' => $nomes[$x['variation_id']] ?? '', 'filial' => $filiais[$x['location_id']] ?? '',
            'precisa' => $x['precisa'], 'reservado' => $x['reservado'], 'falta' => $x['falta'],
            'situacao' => $x['falta'] > 0 ? ['Falta comprar', 'destructive'] : ($x['reservado'] < $x['precisa'] ? ['Sem reserva', 'warning'] : ['Reservado', 'success']),
            'acoes' => $x['reservado'] < $x['precisa'] ? ['reservar'] : []], $linhas);
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        $o = $this->registro('transactions', $c, $id);
        if ($o->type !== 'production_purchase' || $o->status !== 'pending' || ! $c->podeFilial((int) $o->location_id)) {
            $this->recusar('Escolha uma ordem em rascunho.');
        }
        $this->reserva->acertar($c->empresa, (int) $o->id);

        return 'Insumo reservado.'.$this->reserva->aviso($c->empresa, (int) $o->id);
    }
}

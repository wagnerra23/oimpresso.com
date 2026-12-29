<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Estoque\InsumoEquivalente;
use App\Services\Estoque\ReservaDoInsumoDaOrdem;
use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use Illuminate\Support\Facades\DB;

/** Cada linha é uma saída possível para uma falta, ou uma troca já feita. Quem decide é a pessoa. */
final class TrocaDeInsumo extends Assunto
{
    public function __construct(private readonly InsumoEquivalente $equivalente) {}

    public function regra(): string
    {
        return InsumoEquivalente::REGRA;
    }

    public function ligado(int $empresa, array $ligadas): bool
    {
        return parent::ligado($empresa, $ligadas) && (bool) ($ligadas[ReservaDoInsumoDaOrdem::REGRA] ?? null);
    }

    public function titulo(): string
    {
        return 'Trocar por equivalente';
    }

    public function explica(): string
    {
        return 'Ordens em que falta material e o que há de equivalente com saldo. Nada é trocado sozinho: escolha uma linha, ou deixe como está, que a falta já aparece para o comprador.';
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
        return ['ordem' => ['Ordem', 'texto'], 'material' => ['Material da ordem', 'texto'], 'filial' => ['Filial', 'texto'], 'precisa' => ['Precisa', 'qtd'], 'falta' => ['Falta', 'qtd'], 'equivalente' => ['Equivalente', 'texto'], 'livre' => ['Livre', 'qtd'],
            'diferenca' => ['Muda no custo, por unidade', 'custo'], 'aceite' => ['Quem aceitou', 'texto'], 'situacao' => ['Situação', 'selo']];
    }

    public function acoes(Contexto $c): array
    {
        return [
            'usar' => ['rotulo' => 'Usar este', 'campos' => [
                'quanto' => ['rotulo' => 'Trocar', 'tipo' => 'escolha', 'opcoes' => ['tudo' => 'Todo o material da ordem', 'falta' => 'Só o que falta'], 'inicial' => 'tudo'],
                'quantidade' => ['rotulo' => 'Quantidade do equivalente', 'tipo' => 'numero', 'minimo' => 0.0001, 'livre' => true, 'ajuda' => 'Vazio usa a mesma quantidade. Mude se o formato rende diferente.'],
                'aceite' => ['rotulo' => 'Quem aceitou a troca', 'tipo' => 'texto', 'ajuda' => 'Trocar o papel pede o sim do cliente.'],
            ]],
            'desfazer' => ['rotulo' => 'Desfazer', 'confirma' => 'A ordem volta ao material de antes, e a reserva também.'],
        ];
    }

    public function linhas(Contexto $c): iterable
    {
        $opcoes = $this->equivalente->opcoes($c->empresa, $c->filiais);
        $feitas = DB::table('mfg_trocas_insumo as x')->join('transactions as t', 't.id', '=', 'x.transaction_id')->where('x.business_id', $c->empresa)->when($c->filiais !== null, fn ($q) => $q->whereIn('t.location_id', $c->filiais))
            ->orderByDesc('x.id')->limit(500)->get(['x.*', 't.ref_no', 't.location_id', 't.mfg_is_final']);
        $variacoes = [...array_column($opcoes, 'de'), ...array_column($opcoes, 'para'), ...$feitas->pluck('de_variation_id')->all(), ...$feitas->pluck('para_variation_id')->all()];
        $nomes = Listas::nomes($c->empresa, $variacoes);
        $filiais = DB::table('business_locations')->where('business_id', $c->empresa)->pluck('name', 'id');
        $custos = DB::table('variations')->whereIn('id', array_keys($nomes))->pluck('dpp_inc_tax', 'id');
        $base = fn (int $de, int $para, int $local, string $ref) => ['ordem' => $ref, 'material' => $nomes[$de] ?? '', 'equivalente' => $nomes[$para] ?? '', 'filial' => $filiais[$local] ?? '',
            'diferenca' => round((float) ($custos[$para] ?? 0) - (float) ($custos[$de] ?? 0), 4)];

        return [
            ...array_map(fn ($x) => ['id' => "{$x['ordem']}-{$x['de']}-{$x['para']}"] + $base($x['de'], $x['para'], $x['location_id'], $x['ref']) + ['precisa' => $x['precisa'], 'falta' => $x['falta'], 'livre' => $x['livre'], 'aceite' => '',
                'situacao' => $x['livre'] >= $x['precisa'] ? ['Cobre a ordem', 'success'] : ($x['livre'] >= $x['falta'] ? ['Cobre a falta', 'success'] : ['Não cobre a falta', 'warning']), 'acoes' => ['usar']], $opcoes),
            ...$feitas->map(fn (\stdClass $x) => ['id' => "t{$x->id}"] + $base((int) $x->de_variation_id, (int) $x->para_variation_id, (int) $x->location_id, (string) $x->ref_no) + ['precisa' => (float) $x->quantidade_para, 'falta' => 0, 'livre' => null, 'aceite' => $x->aceite,
                'situacao' => $x->desfeita_em === null ? ['Trocado', 'success'] : ['Desfeita', 'warning'], 'acoes' => $x->desfeita_em === null && (int) $x->mfg_is_final === 0 ? ['desfazer'] : []])->all(),
        ];
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        if ($acao === 'desfazer') {
            $troca = DB::table('mfg_trocas_insumo')->where('business_id', $c->empresa)->where('id', (int) ltrim($id, 't'))->first(['id', 'transaction_id']);
            if ($troca === null || ! str_starts_with($id, 't')) {
                $this->recusar('Este registro não existe mais. Atualize a tela.');
            }
            $this->ordem($c, (int) $troca->transaction_id);

            return $this->equivalente->desfazer($c->empresa, (int) $troca->id, (int) $c->usuario->id);
        }
        $partes = array_map('intval', explode('-', $id));
        if (count($partes) !== 3) {
            $this->recusar('Escolha uma linha com equivalente.');
        }
        [$ordem, $de, $para] = $partes;
        $this->ordem($c, $ordem);

        return $this->equivalente->trocar($c->empresa, $ordem, $de, $para, $d['quanto'] === 'tudo', $d['quantidade'], $d['aceite'], (int) $c->usuario->id);
    }

    private function ordem(Contexto $c, int $id): void
    {
        $local = DB::table('transactions')->where('business_id', $c->empresa)->where('type', 'production_purchase')->where('id', $id)->value('location_id');
        if ($local === null || ! $c->podeFilial((int) $local)) {
            $this->recusar('Escolha uma ordem em rascunho.');
        }
    }
}

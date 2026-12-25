<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use App\Services\Suprimentos\TrilhaDeCompras;
use Illuminate\Support\Facades\DB;

/** A trilha que ninguém apaga: só leitura, com o resultado da conferência no alto. */
final class TrilhaDaCompra extends Assunto
{
    private const FEITO = ['criou' => 'Criou', 'mudou' => 'Mudou', 'excluiu' => 'Excluiu', 'recebeu' => 'Recebeu', 'aprovada' => 'Aprovou', 'recusada' => 'Recusou', 'aprovado' => 'Aprovou', 'recusado' => 'Recusou'];

    private const CAMPO = ['status' => 'situação', 'final_total' => 'total', 'contact_id' => 'fornecedor', 'location_id' => 'filial', 'transaction_date' => 'data', 'delivery_date' => 'entrega', 'pedido_encerrado_em' => 'encerramento', 'itens' => 'itens'];

    public function __construct(private readonly TrilhaDeCompras $trilha) {}

    public function regra(): string
    {
        return 'trilha_de_compras';
    }

    public function titulo(): string
    {
        return 'Trilha';
    }

    public function explica(): string
    {
        return 'Quem pediu, aprovou, recebeu, mudou e excluiu cada compra. Ninguém muda nem apaga estas linhas.';
    }

    public function permissaoDeVer(): string
    {
        return 'business_settings.access';
    }

    public function numeros(Contexto $c): array
    {
        $quebra = $this->trilha->conferir($c->empresa);

        return [['rotulo' => 'Conferência da trilha', 'valor' => $quebra === null ? 'Inteira' : 'Alterada', 'tipo' => 'texto',
            'nota' => $quebra === null ? 'nenhuma linha mudada ou apagada' : "alguém mexeu no banco a partir da linha {$quebra}"]];
    }

    public function colunas(): array
    {
        return ['quando' => ['Quando', 'texto'], 'quem' => ['Quem', 'texto'], 'fez' => ['O que fez', 'texto'], 'documento' => ['Documento', 'texto'], 'detalhe' => ['Detalhe', 'texto']];
    }

    public function linhas(Contexto $c): iterable
    {
        return DB::table('compras_trilha as r')->leftJoin('users as u', 'u.id', '=', 'r.created_by')->where('r.business_id', $c->empresa)->orderByDesc('r.id')->limit(5000)
            ->selectRaw('r.*, '.Listas::pessoa().' as quem')->get()->map(function ($r) {
                $d = json_decode((string) $r->dados, true) ?? [];
                $mudou = array_map(fn ($k) => (self::CAMPO[$k] ?? $k).' de '.($d[$k][0] ?? 'vazio').' para '.($d[$k][1] ?? 'vazio'), array_keys(array_filter($d, 'is_array')));

                return ['id' => $r->id, 'quando' => date('d/m/Y H:i', (int) strtotime($r->created_at)), 'quem' => $r->quem ?: 'Sistema', 'fez' => self::FEITO[$r->acao] ?? $r->acao, 'documento' => $r->documento,
                    'detalhe' => $mudou !== [] ? implode('; ', $mudou) : ($d['motivo'] ?? (isset($d['cotacao']) ? "da cotação {$d['cotacao']}, " : '').(isset($d['total']) ? 'total '.Listas::br($d['total'], 2) : ''))];
            });
    }
}

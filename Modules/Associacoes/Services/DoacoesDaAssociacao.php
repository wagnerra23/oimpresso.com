<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Associacoes\Entities\Associacao;
use Modules\Financeiro\Contracts\CriaTituloAReceber;
use Modules\Financeiro\Contracts\RecebeTituloDaOrigem;
use Modules\Financeiro\Dto\NovoTituloAReceber;

/**
 * Doação avulsa ou de todo mês. Doação não é dívida: a prevista não vira conta a receber nem
 * inadimplência. Quando chega, entra no Financeiro já recebida e ganha recibo numerado.
 */
final class DoacoesDaAssociacao
{
    public const ORIGEM = 'assoc_doacao';

    /** @param  array{contact_id: int, valor: float, mensal: bool, dia?: ?int}  $d */
    public function cadastrar(Associacao $a, int $autorId, array $d): int
    {
        $biz = (int) $a->business_id;
        if ($d['valor'] <= 0 || ($d['mensal'] && (($d['dia'] ?? 0) < 1 || $d['dia'] > 28))) {
            throw new DomainException('Informe o valor e, na doação mensal, um dia de 1 a 28.');
        }
        if (! DB::table('contacts')->where('business_id', $biz)->whereNull('deleted_at')->where('id', $d['contact_id'])->exists()) {
            throw new DomainException('Escolha o doador na lista de contatos.');
        }
        $id = (int) DB::table('assoc_doadores')->insertGetId(['business_id' => $biz, 'associacao_id' => (int) $a->id, 'contact_id' => $d['contact_id'], 'valor' => round($d['valor'], 2), 'mensal' => $d['mensal'], 'dia' => $d['mensal'] ? $d['dia'] : null,
            'desde' => today()->toDateString(), 'created_by' => $autorId, 'created_at' => now(), 'updated_at' => now()]);
        $this->prever($biz, now(), $id);

        return $id;
    }

    /** Lança a doação prevista do mês de quem doa todo mês, uma por doador. @return int quantas criou */
    public function prever(int $businessId, Carbon $mes, ?int $soDoador = null): int
    {
        $comp = $mes->format('Y-m');
        $n = 0;
        foreach (DB::table('assoc_doadores')->where('business_id', $businessId)->whereNull('parou_em')->when($soDoador, fn ($q) => $q->where('id', $soDoador))->pluck('id') as $id) {
            $n += DB::transaction(function () use ($businessId, $id, $comp, $mes) {
                $d = DB::table('assoc_doadores')->where('id', $id)->lockForUpdate()->first();
                if (DB::table('assoc_doacoes')->where('doador_id', $id)->when($d->mensal, fn ($q) => $q->where('competencia', $comp))->exists() || ($d->mensal && $comp < substr((string) $d->desde, 0, 7))) {
                    return 0;
                }
                DB::table('assoc_doacoes')->insert(['business_id' => $businessId, 'doador_id' => $id, 'associacao_id' => $d->associacao_id, 'competencia' => $comp, 'valor' => $d->valor,
                    'prevista_para' => $d->mensal ? $mes->copy()->startOfMonth()->day((int) $d->dia)->toDateString() : today()->toDateString(), 'created_by' => $d->created_by, 'created_at' => now(), 'updated_at' => now()]);

                return 1;
            });
        }

        return $n;
    }

    /** Chegou: entra no caixa e sai o recibo com o próximo número. Clique repetido devolve o mesmo recibo. */
    public function receber(int $businessId, int $id, int $autorId, string $meio, ?float $valor = null): int
    {
        return DB::transaction(function () use ($businessId, $id, $autorId, $meio, $valor) {
            $x = DB::table('assoc_doacoes')->where('business_id', $businessId)->where('id', $id)->lockForUpdate()->first() ?? throw new DomainException('Doação não encontrada.');
            if ($x->recebida_em !== null) {
                return (int) $x->recibo;
            }
            $v = round($valor ?? (float) $x->valor, 2);
            if ($v <= 0) {
                throw new DomainException('Informe quanto chegou.');
            }
            // Um recibo por vez na associação: a numeração não pula nem repete.
            DB::table('assoc_associacoes')->where('id', $x->associacao_id)->lockForUpdate()->value('id');
            $recibo = 1 + (int) DB::table('assoc_doacoes')->where('associacao_id', $x->associacao_id)->max('recibo');
            $contato = (int) DB::table('assoc_doadores')->where('id', $x->doador_id)->value('contact_id');
            app(CriaTituloAReceber::class)->criarAReceber(new NovoTituloAReceber(businessId: $businessId, contatoId: $contato, valor: $v, vencimento: today(), descricao: 'Doação, recibo '.$recibo, origemTipo: self::ORIGEM, origemId: $id, criadoPor: $autorId, competenciaMes: $x->competencia, metadata: ['source' => 'associacao_doacao']));
            app(RecebeTituloDaOrigem::class)->receberDaOrigem($businessId, self::ORIGEM, $id, null, $meio, $autorId, 'doacao:'.$id, null, null, 'Doação recebida');
            DB::table('assoc_doacoes')->where('id', $id)->update(['valor' => $v, 'recebida_em' => today()->toDateString(), 'recibo' => $recibo, 'updated_at' => now()]);

            return $recibo;
        });
    }

    public function parar(int $businessId, int $doadorId): void
    {
        DB::table('assoc_doadores')->where('business_id', $businessId)->where('id', $doadorId)->whereNull('parou_em')->update(['parou_em' => today()->toDateString(), 'updated_at' => now()]);
        DB::table('assoc_doacoes')->where('business_id', $businessId)->where('doador_id', $doadorId)->whereNull('recebida_em')->where('prevista_para', '>', today()->toDateString())->delete();
    }

    /** Doação mensal que era para ter chegado há 3 dias ou mais. @return list<array{id: int, nome: string, valor: float, prevista_para: string}> */
    public function falhas(int $businessId): array
    {
        return DB::table('assoc_doacoes as x')->join('assoc_doadores as d', 'd.id', '=', 'x.doador_id')->join('contacts as c', 'c.id', '=', 'd.contact_id')->where('x.business_id', $businessId)->whereNull('x.recebida_em')->whereNull('d.parou_em')->where('d.mensal', true)
            ->where('x.prevista_para', '<=', today()->subDays(3)->toDateString())->orderBy('x.prevista_para')->get(['x.id', 'c.name', 'x.valor', 'x.prevista_para'])
            ->map(fn ($x) => ['id' => (int) $x->id, 'nome' => $x->name, 'valor' => (float) $x->valor, 'prevista_para' => $x->prevista_para])->all();
    }

    /** @return array{texto: string, total: float} recibo de uma doação, ou o anual quando vem o ano */
    public function recibo(int $businessId, int $doadorId, ?int $doacaoId = null, ?int $ano = null): array
    {
        $d = DB::table('assoc_doadores as d')->join('contacts as c', 'c.id', '=', 'd.contact_id')->join('assoc_associacoes as a', 'a.id', '=', 'd.associacao_id')->where('d.business_id', $businessId)->where('d.id', $doadorId)
            ->first(['c.name', 'a.nome', 'a.cnpj', 'a.cidade']) ?? throw new DomainException('Doador não encontrado.');
        $l = DB::table('assoc_doacoes')->where('business_id', $businessId)->where('doador_id', $doadorId)->whereNotNull('recebida_em')->when($doacaoId, fn ($q) => $q->where('id', $doacaoId))->when($ano, fn ($q) => $q->whereYear('recebida_em', $ano))->orderBy('recebida_em')->get();
        if ($l->isEmpty()) {
            throw new DomainException('Não há doação recebida para este recibo.');
        }
        $r = fn ($v) => number_format((float) $v, 2, ',', '.');
        $total = $l->sum(fn ($x) => (int) round(((float) $x->valor) * 100)) / 100;
        $quem = $d->nome.($d->cnpj ? ', CNPJ '.$d->cnpj : '');
        $texto = $ano !== null
            ? "{$quem} recebeu de {$d->name}, em {$ano}, doações no total de {$r($total)}:\n".$l->map(fn ($x) => Carbon::parse($x->recebida_em)->format('d/m/Y').' · recibo '.$x->recibo.' · '.$r($x->valor))->implode("\n")
            : "Recibo {$l[0]->recibo}\n{$quem} recebeu de {$d->name} a doação de {$r($total)} em ".Carbon::parse($l[0]->recebida_em)->format('d/m/Y').'.';

        return ['texto' => $texto, 'total' => $total];
    }
}

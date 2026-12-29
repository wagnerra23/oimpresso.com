<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use App\Contracts\Patrimonio\EmprestimoDeBens;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Bem do Patrimônio emprestado a um associado (US-ASSOC-062). O cadastro e o saldo são do Patrimônio
 * ({@see EmprestimoDeBens}); aqui fica o que é da associação: só associado ativo leva, e o atraso aparece
 * com nome e telefone. Nenhuma mensagem sai sozinha.
 */
final class EmprestimosAoAssociado
{
    public function __construct(private readonly EmprestimoDeBens $bens) {}

    public function emprestar(int $biz, int $autor, int $bem, int $contato, int $quantidade, string $prazo): int
    {
        if (! DB::table('assoc_associadas')->where('business_id', $biz)->where('contact_id', $contato)->where('situacao', 'ativa')->exists()) {
            throw new DomainException('Só associado ativo leva emprestado. Escolha outra pessoa ou cadastre-a em Associados.');
        }

        return $this->bens->emprestar($biz, $autor, $bem, $contato, $quantidade, $prazo);
    }

    /** O que não voltou, pelo prazo. @return list<array{id: int, bem: string, quantidade: float, saiu_em: string, prazo: string, nome: string, telefone: string, dias: int}> dias: negativo é atraso */
    public function abertos(int $biz): array
    {
        $l = $this->bens->abertos($biz);
        $p = DB::table('contacts')->where('business_id', $biz)->whereIn('id', array_column($l, 'contact_id'))->get(['id', 'name', 'mobile', 'alternate_number'])->keyBy('id');

        return array_map(fn (array $x) => ['id' => $x['id'], 'bem' => $x['bem'], 'quantidade' => $x['quantidade'], 'saiu_em' => $x['saiu_em'], 'prazo' => $x['prazo'],
            'nome' => (string) ($p[$x['contact_id']]->name ?? '—'), 'telefone' => (string) (($p[$x['contact_id']]->mobile ?? '') ?: ($p[$x['contact_id']]->alternate_number ?? '')),
            'dias' => (int) round(today()->diffInDays($x['prazo'], false))], $l);
    }

    /** Só contagem, para o Início. @return array{atrasados: int, vespera: int} */
    public function avisos(int $biz): array
    {
        $prazos = array_column($this->bens->abertos($biz), 'prazo');
        $hoje = today()->toDateString();
        $amanha = today()->addDay()->toDateString();

        return ['atrasados' => count(array_filter($prazos, fn ($d) => $d < $hoje)), 'vespera' => count(array_filter($prazos, fn ($d) => $d === $hoje || $d === $amanha))];
    }
}

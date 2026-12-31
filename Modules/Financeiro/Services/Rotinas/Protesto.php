<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;

/** Separa contas vencidas para protesto; outra pessoa aprova (US-FIN-101). O sistema não envia nada ao cartório. */
final class Protesto extends Rotina
{
    /** Dias entre a aprovação e a negativação, se a pessoa não disser outro. */
    private const PRAZO = 10;

    private const ACOES = ['separar' => 'Separar para protesto', 'aprovar' => 'Aprovar as separadas', 'retirar' => 'Tirar da lista'];

    private const NOMES = ['separada' => 'Separada', 'aprovada' => 'Aprovada', 'retirada' => 'Fora da lista'];

    public function chave(): string
    {
        return 'protesto';
    }

    public function paraFazer(): array
    {
        return ['financeiro.contas_receber.baixar', 'financeiro.contas_receber.create', 'financeiro.titulo.aprovar'];
    }

    public function campos(int $biz): array
    {
        return [
            ['nome' => 'acao', 'rotulo' => 'O que fazer', 'tipo' => 'escolha', 'obrigatorio' => true, 'padrao' => 'separar', 'opcoes' => array_map(fn (string $id, string $t) => ['id' => $id, 'texto' => $t], array_keys(self::ACOES), self::ACOES)],
            ['nome' => 'dias', 'rotulo' => 'Só com ao menos quantos dias de atraso', 'tipo' => 'numero', 'padrao' => 30],
            ['nome' => 'prazo', 'rotulo' => 'Ao aprovar: dias para o cliente pagar antes de negativar', 'tipo' => 'numero', 'padrao' => self::PRAZO],
            ['nome' => 'titulos', 'rotulo' => 'Contas vencidas', 'tipo' => 'varios', 'obrigatorio' => true, 'opcoes' => $this->vencidas($biz)],
        ];
    }

    /** As que já estão na lista dizem em que pé estão. @return list<array{id: int, texto: string}> */
    private function vencidas(int $biz): array
    {
        $contas = $this->opcoesDeTitulos($biz, 'receber', fn ($q) => $q->where('vencimento', '<', now()->toDateString()));
        $hoje = DB::table('fin_protestos')->where('business_id', $biz)->whereIn('titulo_id', array_column($contas, 'id'))->where('situacao', '!=', 'retirada')->pluck('situacao', 'titulo_id');

        return array_map(fn (array $o) => isset($hoje[$o['id']]) ? ['texto' => $o['texto'].' · '.(self::NOMES + Negativar::NOMES)[$hoje[$o['id']]]] + $o : $o, $contas);
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [$titulos, $hoje, $acao] = $this->conta($biz, $d, $quem);
        $nomes = self::NOMES + Negativar::NOMES;

        return $this->quadro(['Cliente', 'Conta', 'Atraso', 'Valor', 'Hoje', 'Fica'], $titulos->map(fn ($t) => [(string) $t->cliente_descricao, (string) $t->numero, (int) $t->vencimento->diffInDays(now()->startOfDay()).' dias', self::reais(self::centavos($t->valor_aberto)),
            $nomes[$hoje[$t->id]->situacao ?? 'retirada'], $nomes[self::fica($acao)]])->values()->all(), array_merge([['Total', self::reais($titulos->sum(fn ($t) => self::centavos($t->valor_aberto)))]], $acao === 'aprovar' ? [['Pode negativar a partir de', self::dia(now()->addDays(self::prazo($d)))]] : []),
            ['O envio ao cartório é seu; a negativação pelo Asaas é outra função. Confira antes se o cliente já pagou por outro caminho.']);
    }

    public function fazer(int $biz, array $d, User $quem): string
    {
        [$titulos, $hoje, $acao] = $this->conta($biz, $d, $quem);
        foreach ($titulos as $t) {
            DB::table('fin_protestos')->upsert([['business_id' => $biz, 'titulo_id' => $t->id, 'situacao' => self::fica($acao), 'separada_por' => $acao === 'separar' ? $quem->id : $hoje[$t->id]->separada_por,
                'decidida_por' => $acao === 'separar' ? null : $quem->id, 'negativar_em' => $acao === 'aprovar' ? now()->addDays(self::prazo($d))->toDateString() : null, 'created_at' => now(), 'updated_at' => now()]],
                ['business_id', 'titulo_id'], ['situacao', 'separada_por', 'decidida_por', 'negativar_em', 'updated_at']);
            DB::table('fin_titulo_comments')->insert(['business_id' => $biz, 'titulo_id' => $t->id, 'user_id' => $quem->id, 'body' => 'Protesto: '.mb_strtolower(self::ACOES[$acao]).'.', 'created_at' => now()]);
        }

        $uma = $titulos->count() === 1;

        return $titulos->count().match ($acao) {
            'separar' => $uma ? ' conta separada para protesto.' : ' contas separadas para protesto.',
            'aprovar' => $uma ? ' conta aprovada para protesto.' : ' contas aprovadas para protesto.',
            default => $uma ? ' conta fora da lista de protesto.' : ' contas fora da lista de protesto.',
        };
    }

    private static function prazo(array $d): int
    {
        $texto = trim((string) ($d['prazo'] ?? ''));
        $dias = $texto === '' ? self::PRAZO : (ctype_digit($texto) ? (int) $texto : -1);

        return $dias >= 0 && $dias <= 365 ? $dias : throw new \DomainException('O prazo vai de 0 a 365 dias.');
    }

    private static function fica(string $acao): string
    {
        return ['separar' => 'separada', 'aprovar' => 'aprovada', 'retirar' => 'retirada'][$acao];
    }

    /** @return array{0: \Illuminate\Support\Collection<int, \Modules\Financeiro\Models\Titulo>, 1: \Illuminate\Support\Collection<int, \stdClass>, 2: string} */
    private function conta(int $biz, array $d, User $quem): array
    {
        $acao = (string) ($d['acao'] ?? '');
        isset(self::ACOES[$acao]) || throw new \DomainException('Escolha o que fazer.');
        $titulos = $this->abertos($biz, $d['titulos'] ?? [], 'receber');
        self::prazo($d);
        $hoje = DB::table('fin_protestos')->where('business_id', $biz)->whereIn('titulo_id', $titulos->pluck('id'))->get()->keyBy('titulo_id');
        foreach ($titulos as $t) {
            $s = $hoje[$t->id]->situacao ?? 'retirada';
            $recusa = match (true) {
                $acao === 'separar' && $s !== 'retirada' => 'já está na lista.',
                $acao === 'separar' && $t->vencimento->diffInDays(now()->startOfDay(), false) < max(1, (int) ($d['dias'] ?? 30)) => 'ainda não tem os dias de atraso pedidos.',
                $acao === 'aprovar' && ! $quem->can('financeiro.titulo.aprovar') && ! $quem->can('superadmin') => 'só pode ser aprovada por quem aprova contas no Financeiro.',
                $acao === 'aprovar' && $s !== 'separada' => 'não está separada.',
                $acao === 'aprovar' && (int) $hoje[$t->id]->separada_por === (int) $quem->id => 'foi separada por você. Outra pessoa aprova.',
                $acao === 'retirar' && isset(Negativar::NOMES[$s]) => 'já foi ao Asaas. Peça a retirada em Negativar pelo Asaas.',
                $acao === 'retirar' && $s === 'retirada' => 'não está na lista.',
                default => null,
            };
            if ($recusa !== null) {
                throw new \DomainException("A conta {$t->numero} {$recusa}");
            }
        }

        return [$titulos, $hoje, $acao];
    }
}

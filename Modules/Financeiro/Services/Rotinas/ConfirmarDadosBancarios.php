<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;

/** A segunda pessoa confere, ou recusa, a chave de pagamento nova (US-FIN-101). */
final class ConfirmarDadosBancarios extends Rotina
{
    public function chave(): string
    {
        return 'dados_bancarios';
    }

    public function paraFazer(): array
    {
        return ['financeiro.titulo.aprovar', 'financeiro.contas_pagar.pagar'];
    }

    public function nome(): string
    {
        return 'Conferir dados bancários';
    }

    public function campos(int $biz): array
    {
        return [
            ['nome' => 'troca', 'rotulo' => 'Troca pendente', 'tipo' => 'escolha', 'obrigatorio' => true, 'opcoes' => DB::table('fin_dados_bancarios as d')->join('contacts as c', 'c.id', '=', 'd.contato_id')->where('d.business_id', $biz)->where('c.business_id', $biz)
                ->where('d.situacao', 'pendente')->orderBy('d.id')->get(['d.id', 'c.name', 'c.supplier_business_name', 'd.chave_pix'])->map(fn ($x) => ['id' => (int) $x->id, 'texto' => ($x->name ?: $x->supplier_business_name).' · '.$x->chave_pix])->all()],
            ['nome' => 'decisao', 'rotulo' => 'Decisão', 'tipo' => 'escolha', 'obrigatorio' => true, 'opcoes' => [['id' => 'confirmada', 'texto' => 'Conferi com o fornecedor: está certa'], ['id' => 'recusada', 'texto' => 'Recusar']]],
        ];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [$t, $decisao, $antes] = $this->conta($biz, $d, $quem);

        return $this->quadro(['Fornecedor', 'Chave de hoje', 'Chave nova', 'Decisão'], [[$t->nome, $antes, (string) $t->chave_pix, $decisao === 'confirmada' ? 'Passa a valer' : 'Recusada']]);
    }

    public function fazer(int $biz, array $d, User $quem): string
    {
        [$t, $decisao] = $this->conta($biz, $d, $quem);
        DB::table('fin_dados_bancarios')->where('business_id', $biz)->where('id', $t->id)->update(['situacao' => $decisao, 'conferida_por' => $quem->id, 'updated_at' => now()]);

        return "Chave de {$t->nome} ".($decisao === 'confirmada' ? 'conferida.' : 'recusada: continua valendo a de antes.');
    }

    /** @return array{0: object, 1: string, 2: string} */
    private function conta(int $biz, array $d, User $quem): array
    {
        $t = DB::table('fin_dados_bancarios as d')->join('contacts as c', 'c.id', '=', 'd.contato_id')->where('d.business_id', $biz)->where('c.business_id', $biz)->where('d.id', (int) ($d['troca'] ?? 0))->where('d.situacao', 'pendente')
            ->lockForUpdate()->selectRaw("d.id, d.contato_id, d.chave_pix, d.proposta_por, COALESCE(NULLIF(c.name, ''), c.supplier_business_name) AS nome")->first() ?? throw new \DomainException('Escolha a troca pendente.');
        $decisao = (string) ($d['decisao'] ?? '');
        match (true) {
            ! in_array($decisao, ['confirmada', 'recusada'], true) => throw new \DomainException('Escolha a decisão.'),
            $decisao === 'confirmada' && (int) $t->proposta_por === (int) $quem->id => throw new \DomainException('Quem pediu a troca não confere a própria. Peça a outra pessoa.'),
            default => null,
        };

        return [$t, $decisao, DadosBancarios::conferidas($biz, [(int) $t->contato_id])[(int) $t->contato_id] ?? 'Nenhuma'];
    }
}

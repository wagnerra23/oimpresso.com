<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;

/** Troca da chave de pagamento de um fornecedor: fica pendente até outra pessoa conferir (US-FIN-101). */
final class DadosBancarios extends Rotina
{
    public function chave(): string
    {
        return 'dados_bancarios';
    }

    public function paraFazer(): array
    {
        return ['financeiro.contas_pagar.create', 'financeiro.contas_pagar.pagar', 'financeiro.lancamentos.create'];
    }

    public function campos(int $biz): array
    {
        return [['nome' => 'pessoa', 'rotulo' => 'Fornecedor', 'tipo' => 'escolha', 'obrigatorio' => true, 'opcoes' => $this->opcoesDeContatos($biz, ['supplier', 'both'])],
            ['nome' => 'chave_pix', 'rotulo' => 'Chave Pix', 'tipo' => 'texto', 'obrigatorio' => true, 'dica' => 'Confirme pelo telefone que você já tinha, não pelo que veio no pedido de troca.']];
    }

    /** A chave conferida de cada pessoa. @param list<int> $contatos @return array<int, string> */
    public static function conferidas(int $biz, array $contatos): array
    {
        return DB::table('fin_dados_bancarios')->where('business_id', $biz)->whereIn('contato_id', $contatos)->where('situacao', 'confirmada')->orderBy('id')->pluck('chave_pix', 'contato_id')->map(fn ($v) => (string) $v)->all();
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [$p, $chave] = $this->conta($biz, $d);

        return $this->quadro(['Fornecedor', 'Chave de hoje', 'Chave nova'], [[(string) ($p->name ?: $p->supplier_business_name), self::conferidas($biz, [(int) $p->id])[(int) $p->id] ?? 'Nenhuma', $chave]], [],
            ['A chave nova só vale depois que outra pessoa conferir.']);
    }

    public function fazer(int $biz, array $d, User $quem): string
    {
        [$p, $chave] = $this->conta($biz, $d);
        DB::table('fin_dados_bancarios')->where('business_id', $biz)->where('contato_id', $p->id)->where('situacao', 'pendente')->update(['situacao' => 'recusada', 'updated_at' => now()]);
        DB::table('fin_dados_bancarios')->insert(['business_id' => $biz, 'contato_id' => $p->id, 'chave_pix' => $chave, 'situacao' => 'pendente', 'proposta_por' => $quem->id, 'created_at' => now(), 'updated_at' => now()]);

        return 'Chave nova de '.($p->name ?: $p->supplier_business_name).' esperando a conferência de outra pessoa.';
    }

    /** @return array{0: object, 1: string} */
    private function conta(int $biz, array $d): array
    {
        $chave = trim((string) ($d['chave_pix'] ?? ''));
        if (mb_strlen($chave) < 5 || mb_strlen($chave) > 140 || preg_match('/\s/', $chave)) {
            throw new \DomainException('Informe a chave Pix, sem espaços.');
        }

        return [$this->contatoDaEmpresa($biz, $d['pessoa'] ?? 0), $chave];
    }
}

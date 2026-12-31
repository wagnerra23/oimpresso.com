<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;

/** O que o cliente prometeu pagar e quando. Fica na conta, com quem anotou, e a promessa vencida aparece na próxima (US-FIN-100). */
final class Promessa extends Rotina
{
    public function chave(): string
    {
        return 'promessas';
    }

    public function paraFazer(): array
    {
        return ['financeiro.contas_receber.baixar', 'financeiro.contas_receber.create'];
    }

    public function campos(int $biz): array
    {
        return [
            ['nome' => 'titulos', 'rotulo' => 'Contas em aberto', 'tipo' => 'varios', 'obrigatorio' => true, 'opcoes' => $this->opcoesDeTitulos($biz, 'receber')],
            ['nome' => 'para', 'rotulo' => 'Prometeu pagar em', 'tipo' => 'data', 'obrigatorio' => true],
            ['nome' => 'conversa', 'rotulo' => 'O que foi combinado', 'tipo' => 'texto', 'obrigatorio' => true],
        ];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [$titulos, $para, $conversa] = $this->conta($biz, $d);
        $quebradas = DB::table('fin_promessas')->where('business_id', $biz)->whereIn('titulo_id', $titulos->pluck('id'))->where('para', '<', now()->toDateString())->count();

        return $this->quadro(['Pessoa', 'Conta', 'Vencia em', 'Prometido para', 'Valor'], $titulos->map(fn ($t) => [(string) $t->cliente_descricao, (string) $t->numero, self::dia($t->vencimento), $para->format('d/m/Y'),
            self::reais(self::centavos($t->valor_aberto))])->values()->all(), [['Total prometido', self::reais($titulos->sum(fn ($t) => self::centavos($t->valor_aberto)))]],
            $quebradas > 0 ? ["{$quebradas} promessa(s) anterior(es) destas contas já venceram sem pagamento."] : []);
    }

    public function fazer(int $biz, array $d, User $quem): string
    {
        [$titulos, $para, $conversa] = $this->conta($biz, $d);
        foreach ($titulos as $t) {
            DB::table('fin_promessas')->insert(['business_id' => $biz, 'titulo_id' => $t->id, 'cliente_id' => $t->cliente_id, 'para' => $para->toDateString(), 'valor' => $t->valor_aberto,
                'conversa' => $conversa, 'created_by' => $quem->id, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('fin_titulo_comments')->insert(['business_id' => $biz, 'titulo_id' => $t->id, 'user_id' => $quem->id, 'body' => 'Prometeu pagar em '.$para->format('d/m/Y').": {$conversa}", 'created_at' => now()]);
        }

        return $titulos->count().' conta(s) com promessa para '.$para->format('d/m/Y').'.';
    }

    /** @return array{0: \Illuminate\Support\Collection<int, \Modules\Financeiro\Models\Titulo>, 1: \Carbon\CarbonImmutable, 2: string} */
    private function conta(int $biz, array $d): array
    {
        $para = self::data($d, 'para');
        $conversa = mb_substr(trim((string) ($d['conversa'] ?? '')), 0, 500);
        if ($para->lt(now()->startOfDay()) || $conversa === '') {
            throw new \DomainException('Informe uma data de hoje em diante e o que foi combinado.');
        }

        return [$this->abertos($biz, $d['titulos'] ?? [], 'receber'), $para, $conversa];
    }
}

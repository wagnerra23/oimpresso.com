<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Jobs\CobrarNoCartaoJob;
use Modules\Financeiro\Services\CartaoParceladoDoTitulo;
use Modules\Financeiro\Services\CobrancaAbertaDoTitulo;

/** Uma conta a receber no cartão, em até 12 vezes, pela página do Asaas (US-FIN-107). Nada vai ao cliente por aqui. */
final class CobrarNoCartao extends Rotina
{
    public function __construct(private readonly CartaoParceladoDoTitulo $cartao)
    {
    }

    public function chave(): string
    {
        return 'cartao_parcelado';
    }

    public function campos(int $biz): array
    {
        $noAsaas = DB::table('fin_contas_bancarias as c')->join('payment_gateway_credentials as g', fn ($j) => $j->on('g.business_id', '=', 'c.business_id')
            ->where(fn ($w) => $w->whereColumn('g.conta_bancaria_id', 'c.account_id')->orWhereColumn('g.id', 'c.payment_gateway_credential_id')))
            ->where('c.business_id', $biz)->where('g.gateway_key', 'asaas')->where('g.ativo', true)->pluck('c.id')->flip();

        return [['nome' => 'titulo', 'rotulo' => 'Conta a receber', 'tipo' => 'escolha', 'obrigatorio' => true, 'opcoes' => $this->opcoesDeTitulos($biz, 'receber', fn ($q) => app(CobrancaAbertaDoTitulo::class)->semCobranca($q, $biz)),
            'dica' => 'Só as que ainda não têm boleto, Pix ou cartão para pagar.'],
            ['nome' => 'parcelas', 'rotulo' => 'Em quantas vezes', 'tipo' => 'escolha', 'obrigatorio' => true, 'padrao' => 1,
                'opcoes' => array_map(fn (int $n) => ['id' => $n, 'texto' => $n === 1 ? 'À vista' : "{$n} vezes"], range(1, CartaoParceladoDoTitulo::MAXIMO))],
            ['nome' => 'conta', 'rotulo' => 'Receber na conta', 'tipo' => 'escolha', 'obrigatorio' => true, 'opcoes' => array_values(array_filter($this->opcoesDeContas($biz), fn (array $c) => $noAsaas->has($c['id']))),
                'dica' => 'Só as contas ligadas ao Asaas.']];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [$t, $n, , $c] = $this->conta($biz, $d);

        return $this->quadro(['Parcela', 'Valor'], array_map(fn (int $v, int $i) => [($i + 1).' de '.$n, self::reais($v)], $c['parcelas'], array_keys($c['parcelas'])),
            array_merge([['Cliente', (string) $t->cliente_descricao], ['Conta', (string) $t->numero]], $c['acrescimo'] > 0 ? [['Multa e juros do atraso', self::reais($c['acrescimo'])]] : [], [['Total no cartão', self::reais($c['valor'])]]),
            ['O cliente digita o cartão na página do Asaas; aqui não fica número de cartão.', 'Nada é enviado daqui: a página aparece nesta tela, para você mandar. O Asaas pode avisar o cliente por conta dele, conforme a sua configuração lá.',
                'Paga a página, a conta fica recebida inteira. O Asaas desconta a taxa dele e repassa cada parcela no prazo dela.']);
    }

    public function fazer(int $biz, array $d, User $quem): string
    {
        [$t, $n, $conta, $c] = $this->conta($biz, $d);
        CobrarNoCartaoJob::dispatch($biz, (int) $t->id, (int) $quem->id, $conta, $n)->afterCommit();

        return 'Cartão em '.$n.'x de '.self::reais($c['valor']).' pedido para a conta '.$t->numero.'. A página aparece aqui e na conta.';
    }

    public function arquivos(int $biz): array
    {
        $minhas = $this->daPessoa($biz)->select('fin_titulos.id');

        return DB::table('cobrancas')->where('business_id', $biz)->where('tipo', 'card')->where('origem_type', 'fin_titulo')->whereIn('origem_id', $minhas)->whereIn('status', ['pending', 'emitida', 'vencida', 'erro'])
            ->orderByDesc('id')->limit(20)->get(['payer_name', 'descricao', 'status', 'valor_centavos', 'boleto_pdf_url'])
            ->map(fn ($c) => ['nome' => ($c->payer_name ?: 'Sem nome').' · '.$c->descricao.' · '.self::reais((int) $c->valor_centavos), 'situacao' => $c->status === 'erro' ? 'falhou' : 'pagina',
                'url' => $c->status !== 'erro' && str_starts_with((string) $c->boleto_pdf_url, 'https://') ? (string) $c->boleto_pdf_url : null])->all();
    }

    /** @return array{0: \Modules\Financeiro\Models\Titulo, 1: int, 2: int, 3: array{valor: int, acrescimo: int, parcelas: list<int>}} */
    private function conta(int $biz, array $d): array
    {
        $t = $this->abertos($biz, [$d['titulo'] ?? 0], 'receber')->first();
        $n = (int) ($d['parcelas'] ?? 1);
        $conta = $this->contaDaEmpresa($biz, $d['conta'] ?? 0);
        if (! in_array($conta, array_column($this->campos($biz)[2]['opcoes'], 'id'), true)) {
            throw new \DomainException('Esta conta não está ligada ao Asaas.');
        }

        return [$t, $n, $conta, $this->cartao->conta($t, $n)];
    }
}

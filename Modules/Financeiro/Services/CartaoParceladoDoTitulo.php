<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use App\Account;
use Modules\Financeiro\Models\Concerns\BusinessScopeImpl;
use Modules\Financeiro\Models\ContaBancaria;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Services\Recursos\AcrescimoDoAtraso;
use Modules\Financeiro\Services\Recursos\DivisaoDoRecebimento;
use Modules\PaymentGateway\Dto\EmitirCobrancaInput;
use Modules\PaymentGateway\Exceptions\GatewayUnavailableException;
use Modules\PaymentGateway\Exceptions\PaymentGatewayException;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Services\PaymentGatewayService;

/**
 * Cobra uma conta a receber no cartão, em até 12 vezes, pela página do Asaas (US-FIN-107). O cliente digita o cartão lá: aqui não
 * passa nem fica número de cartão. Uma dívida tem uma cobrança só, como no boleto. Quem manda a página ao cliente é a pessoa.
 */
final class CartaoParceladoDoTitulo
{
    public const MAXIMO = 12;

    /** Menor parcela que o Asaas aceita, em centavos. */
    public const MENOR_PARCELA = 500;

    public function __construct(private readonly CobrancaAbertaDoTitulo $cobrancas, private readonly AcrescimoDoAtraso $atraso)
    {
    }

    /**
     * Quanto vai ao cartão: o que falta, com a multa e os juros do atraso onde a função está ligada.
     *
     * @return array{valor: int, acrescimo: int, parcelas: list<int>}
     */
    public function conta(Titulo $t, int $parcelas): array
    {
        $biz = (int) $t->business_id;
        if ($t->getAttribute('tipo') !== 'receber' || ! in_array($t->status, ['aberto', 'parcial'], true)) {
            throw new \DomainException('Só conta a receber em aberto pode ser cobrada no cartão.');
        }
        if ($parcelas < 1 || $parcelas > self::MAXIMO) {
            throw new \DomainException('Escolha de 1 a '.self::MAXIMO.' vezes.');
        }
        if ($this->cobrancas->abertas($biz, (int) $t->id)->isNotEmpty()) {
            throw new \DomainException('Esta conta já tem cobrança que o cliente pode pagar. Para trocar, cancele em Cobrança antes.');
        }
        if ($this->cobrancas->abertasDoGrupo($biz, (int) $t->id)->isNotEmpty()) {
            throw new \DomainException('Uma das contas juntadas nesta ainda tem boleto, Pix ou cartão que o cliente pode pagar. Cancele em Cobrança antes.');
        }
        $aberto = (int) round((float) $t->valor_aberto * 100);
        $acrescimo = $this->atraso->seLigado($biz, $aberto, $t->vencimento->toDateString())['total'];
        $cada = intdiv($aberto + $acrescimo, $parcelas);
        if ($cada < self::MENOR_PARCELA) {
            throw new \DomainException('Cada parcela precisa ter ao menos R$ '.number_format(self::MENOR_PARCELA / 100, 2, ',', '.').'. Escolha menos vezes.');
        }

        // Os centavos que sobram vão na última, como o Asaas faz.
        return ['valor' => $aberto + $acrescimo, 'acrescimo' => $acrescimo, 'parcelas' => [...array_fill(0, $parcelas - 1, $cada), $aberto + $acrescimo - $cada * ($parcelas - 1)]];
    }

    /** @return array{ok: bool, mensagem: string, pagina: ?string} */
    public function cobrar(Titulo $t, int $contaId, int $parcelas, PaymentGatewayService $gateway): array
    {
        $biz = (int) $t->business_id;
        // SUPERADMIN: roda em fila, sem sessão; a empresa filtra as duas buscas.
        $conta = ContaBancaria::withoutGlobalScope(BusinessScopeImpl::class)->where('business_id', $biz)->find($contaId);
        $credencial = $conta?->credencialGateway('asaas');
        $core = $conta === null ? null : Account::query()->where('business_id', $biz)->find($conta->account_id);
        if ($credencial === null || $core === null) {
            return self::nao('Esta conta não está ligada ao Asaas. Configure em Gateways de pagamento.');
        }
        $c = null;
        try {
            // Um pedido de antes, desta conta ou da parte de onde ela saiu, pode ter chegado ao Asaas sem a resposta voltar.
            foreach ($this->cobrancas->cartoesSemResposta($biz, (int) $t->id) as $antes) {
                if ((int) $antes->origem_id !== (int) $t->id && $gateway->conferirCartaoSemResposta($antes)) {
                    return self::nao('Já existe uma cobrança desta dívida no Asaas, de um pedido que tinha ficado sem resposta. Para trocar, cancele em Cobrança antes.');
                }
            }
            $c = $this->conta($t, $parcelas);
            $numero = (string) $t->getAttribute('numero');
            $r = $gateway->comCredencial($credencial)->cobrarCartaoNaPagina(new EmitirCobrancaInput(
                businessId: $biz,
                contactId: (int) ($t->getAttribute('cliente_id') ?? 0),
                valorCentavos: $c['valor'],
                vencimento: new \DateTimeImmutable($t->vencimento->greaterThan(now()) ? $t->vencimento->toDateString() : now()->toDateString()),
                descricao: ($numero !== '' ? "Título {$numero}" : 'Cobrança').", cartão em {$parcelas}x",
                // Uma chave por dívida, sem o valor nem as vezes: dois pedidos diferentes nunca viram duas cobranças.
                idempotencyKey: $chave = "fintitulo-{$t->id}-cartao".$this->cobrancas->sufixoDaChave($biz, (int) $t->id),
                origemType: 'fin_titulo',
                origemId: (int) $t->id,
                meta: ['payer_name' => $t->cliente_descricao, 'payer_cpf_cnpj' => ((array) $t->metadata)['cliente_documento'] ?? null, 'payer_email' => ((array) $t->metadata)['cliente_email'] ?? null] + DivisaoDoRecebimento::meta($biz),
            ), $parcelas);
        } catch (\DomainException $e) {
            return self::nao($e->getMessage());
        } catch (GatewayUnavailableException $e) {
            return self::nao($e->recusado() ? 'O Asaas recusou'.($e->motivo !== null ? ': '.rtrim($e->motivo, '. ') : '').'.' : 'O Asaas não respondeu. Peça de novo: se a cobrança já existir lá, é ela que volta.');
        } catch (PaymentGatewayException $e) {
            return self::nao($e->getMessage());
        } finally {
            // Pago o cartão, o acréscimo entra como juros, e não como sobra do cliente. Vale também para o que ficou sem resposta.
            if ($c !== null && isset($chave)) {
                Cobranca::query()->where('business_id', $biz)->where('idempotency_key', $chave)->where('valor_centavos', $c['valor'])->update(['acrescimo_centavos' => $c['acrescimo']]);
            }
        }
        // O que existe lá, e não o que se pediu: a que já estava aprovada não se troca.
        $vezes = (int) ($r->payloadGateway['parcelas'] ?? $parcelas);
        $valor = (int) ($r->payloadGateway['total_centavos'] ?? $c['valor']);

        return ['ok' => true, 'pagina' => $r->boletoPdfUrl, 'mensagem' => ($vezes === $parcelas && $valor === $c['valor'] ? 'Cobrança no cartão em ' : 'O Asaas já tinha uma cobrança desta conta, e é ela que vale: cartão em ').$vezes.'x de R$ '.number_format($valor / 100, 2, ',', '.').' pronta.'
            .($r->boletoPdfUrl !== null ? ' Página para o cliente pagar: '.$r->boletoPdfUrl : ' O Asaas não mandou o endereço da página: abra a cobrança no site dele.')];
    }

    /** @return array{ok: bool, mensagem: string, pagina: ?string} */
    private static function nao(string $porque): array
    {
        return ['ok' => false, 'mensagem' => $porque, 'pagina' => null];
    }
}

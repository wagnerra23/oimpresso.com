<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Acoes;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Tarefa;

/**
 * Vendas · `reativar_cliente`: contato com cliente que parou de comprar.
 *
 * Confere no banco, na própria empresa, que o cliente não voltou a comprar depois da última
 * compra que gerou a tarefa (voltou = nada a mandar). Sem oferta nem desconto no texto: o motor
 * não promete nada em nome da empresa; a data da última compra sai de `transactions`.
 *
 * Etapa 5 da tela única da Jana (a recompra): sai para o cliente só com a chave da empresa
 * `janaSimReativarCliente` ligada ({@see ChaveDeEnvio::LISTA_POR_EMPRESA}, desligada por padrão) e o
 * sim do dono naquele cartão. O "faz e me avisa" nunca manda esta mensagem.
 */
final class ReativarClienteAcao extends AcaoAoCliente
{
    public const ACAO = 'reativar_cliente';

    public function acaoTipo(): string
    {
        return self::ACAO;
    }

    public function preparar(int $businessId, Tarefa $t): array
    {
        $exp = (array) $t->explicacao;
        $clienteId = isset($exp['cliente_id']) ? (int) $exp['cliente_id'] : null;
        $ultima = $this->ultimaCompra($businessId, $clienteId);
        if ($ultima === null) {
            return $this->dispensada('dispensada', 'Não há compra deste cliente na empresa para citar.');
        }
        $naTarefa = (string) ($exp['ultima_compra'] ?? '');
        if ($naTarefa !== '' && $ultima > $naTarefa) {
            return $this->dispensada('dispensada', 'O cliente voltou a comprar depois da proposta.');
        }

        $contato = $this->contato($businessId, $clienteId);
        $empresa = self::empresa($businessId);
        $tom = $this->tom($businessId, $clienteId);
        $mensagem = self::saudacao((string) ($contato['nome'] ?? ''), $tom)
            .($empresa !== '' ? ' Aqui é da '.$empresa.'.' : '')
            ."\n\n".match ($tom) {
                'formal'   => 'Sua última compra conosco foi em ',
                'amigavel' => 'Faz um tempo que a gente não se fala: sua última compra foi em ',
                default    => 'Faz um tempo que não nos falamos: sua última compra conosco foi em ',
            }.self::data($ultima).'.'
            ."\n".match ($tom) {
                'formal'   => 'Caso precise de algo, permanecemos à disposição. Basta responder a esta mensagem.',
                'amigavel' => 'Se precisar de algo, conte com a gente. É só responder por aqui!',
                default    => 'Se precisar de algo, estamos à disposição. É só responder esta mensagem.',
            };

        return $this->pronto($contato, $mensagem, ['ultima_compra' => $ultima, 'tom' => $tom], $t);
    }

    private function ultimaCompra(int $businessId, ?int $clienteId): ?string
    {
        if ($businessId <= 0 || $clienteId === null || $clienteId <= 0 || ! Schema::hasTable('transactions')) {
            return null;
        }
        $ultima = DB::table('transactions')
            ->where('business_id', $businessId)
            ->where('contact_id', $clienteId)
            ->where('type', 'sell')
            ->where('status', 'final')
            ->max('transaction_date');

        return $ultima !== null ? substr((string) $ultima, 0, 10) : null;
    }
}

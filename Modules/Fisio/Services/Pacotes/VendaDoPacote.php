<?php

declare(strict_types=1);

namespace Modules\Fisio\Services\Pacotes;

use App\Transaction;
use Illuminate\Support\Facades\Schema;
use Modules\Fisio\Entities\Pacote;
use Modules\Fisio\Entities\Patient;

/**
 * Vender e renovar o pacote pela venda do núcleo (US-FISIO-022).
 *
 * Ida: "Renovar pacote" abre `/sells/create` com o paciente, o serviço do pacote e
 * `origem=fisio_pacote:<id>` (porta da US-SELL-080). O preço é o da venda; o Fisio não
 * manda valor.
 *
 * Volta: quando a venda é finalizada (`SellCreatedOrModified`), `aoFinalizar()` acha o pacote
 * pela origem gravada na venda e chama `SaldoDoPacote::receberVenda()`. A cobrança é a da
 * venda: o título a receber nasce no Financeiro pela própria venda (TituloAutoService), nunca
 * aqui, então não há título manual nem um segundo título para a mesma venda.
 *
 * Tier 0 (ADR 0093): o pacote é procurado só na empresa da venda; venda de outra empresa com
 * a origem de um pacote daqui não acha nada. Venda de outro cliente que não o paciente também
 * não liga (o operador trocou o cliente na tela de venda).
 */
final class VendaDoPacote
{
    /** Prefixo da origem gravada em `transactions.origem` (formato da US-SELL-080). */
    public const ORIGEM = 'fisio_pacote:';

    public function __construct(private readonly SaldoDoPacote $saldo) {}

    public static function origem(Pacote $pacote): string
    {
        return self::ORIGEM.$pacote->id;
    }

    /** Id do pacote na origem da venda, ou null. */
    public static function pacoteDaOrigem(?string $origem): ?int
    {
        if ($origem === null || preg_match('/^fisio_pacote:([1-9][0-9]{0,11})$/', $origem, $m) !== 1) {
            return null;
        }

        return (int) $m[1];
    }

    /**
     * Link da venda do núcleo já com o paciente, o serviço do pacote (se houver) e a origem.
     * Quantidade 1: uma unidade do serviço = um pacote de `sessions_total` sessões.
     */
    public function link(Pacote $pacote, ?int $contatoId): string
    {
        $query = array_filter([
            'contact_id' => $contatoId,
            'product_id' => $pacote->product_id,
            'qty' => $pacote->product_id !== null ? 1 : null,
            'origem' => self::origem($pacote),
        ], fn ($v) => $v !== null);

        return '/sells/create?'.http_build_query($query);
    }

    /**
     * Venda finalizada no núcleo. Devolve o resultado de `receberVenda()` ou null quando a venda
     * não é de pacote do Fisio (ou não vale: outra empresa, outro cliente, não finalizada).
     */
    public function aoFinalizar(Transaction $evento): ?string
    {
        if (! Schema::hasColumn('transactions', 'origem') || ! Schema::hasTable('fisio_packages')) {
            return null;
        }

        // Relê do banco: a origem é gravada depois do create (VendaPreenchida::gravarOrigem),
        // então o model do evento pode estar sem ela.
        $tx = Transaction::query()->where('business_id', (int) $evento->business_id)->whereKey((int) $evento->id)->first();
        if ($tx === null || $tx->type !== 'sell' || (string) $tx->getAttribute('status') !== 'final') {
            return null;
        }
        $pacoteId = self::pacoteDaOrigem($tx->getAttribute('origem'));
        if ($pacoteId === null) {
            return null;
        }

        // SUPERADMIN: o evento pode vir sem sessão (job/API); a empresa é a da própria venda.
        $biz = (int) $tx->business_id;
        $pacote = Pacote::withoutGlobalScopes()->where('business_id', $biz)->find($pacoteId);
        if ($pacote === null) {
            return null;
        }
        // SUPERADMIN: idem — paciente procurado na empresa da venda.
        $contato = Patient::withoutGlobalScopes()->where('business_id', $biz)->whereKey($pacote->patient_id)->value('contact_id');
        if ($contato === null || (int) $contato !== (int) $tx->contact_id) {
            return null;
        }

        $sessoes = $this->unidades($tx, $pacote->product_id) * (int) $pacote->sessions_total;

        return $this->saldo->receberVenda($pacote, (int) $tx->id, $sessoes, (int) $tx->created_by);
    }

    /**
     * Quantos pacotes a venda comprou: a quantidade inteira do serviço do pacote nas linhas da
     * venda. Pacote sem serviço escolhido: 1 (a venda veio do botão do próprio pacote).
     */
    public function unidades(Transaction $tx, ?int $produtoId): int
    {
        if ($produtoId === null) {
            return 1;
        }

        return (int) floor((float) $tx->sell_lines()->where('product_id', $produtoId)->sum('quantity'));
    }
}
<?php

declare(strict_types=1);

namespace Modules\Crm\Services\Vendas;

use App\Contracts\Ia\LimiteDeIa;
use App\Exceptions\LimiteDeIaAtingido;
use App\Support\Privacy\PiiRedactor;
use Illuminate\Support\Facades\DB;
use Modules\Crm\Ai\Agents\VendaAgent;

/**
 * IA na venda (US-CRM-113), sempre dentro do limite de IA da empresa e sempre rascunho. Nada é gravado como
 * proposta nem enviado: o texto volta para a tela e o vendedor decide.
 */
final class AjudaDaIa
{
    private const PEDIDOS = [
        'resumo' => 'Resuma este negócio em até 4 frases para quem vai ligar agora: quem é, o que quer, o que já aconteceu e o que falta.',
        'proposta' => 'Escreva o texto de abertura da proposta, em até 6 frases: o problema do cliente, o que está incluído e o próximo passo. Não escreva preço.',
        'mensagem' => 'Escreva uma mensagem de retorno de até 3 frases, educada e direta, para o vendedor mandar por WhatsApp.',
    ];

    public function __construct(private readonly LimiteDeIa $limite, private readonly RecursosDeVendas $recursos, private readonly PiiRedactor $semDados) {}

    public function pedir(int $businessId, object $deal, string $oQue, int $userId): string
    {
        $this->recursos->exigir($businessId, 'ajuda_da_ia');
        $pedido = self::PEDIDOS[$oQue] ?? throw new \DomainException('Pedido desconhecido.');
        $prompt = $pedido."\n<dados>\n".str_replace(['<dados>', '</dados>'], '', $this->dados($businessId, $deal))."\n</dados>";
        try {
            $texto = $this->limite->usar($businessId, 'crm.venda.'.$oQue, fn () => trim((string) (new VendaAgent)->prompt($prompt, timeout: 30)), $userId);
        } catch (LimiteDeIaAtingido $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);
            throw new \DomainException('A IA não respondeu agora. Tente de novo daqui a pouco.');
        }
        if ($texto === '') {
            throw new \DomainException('A IA não respondeu agora. Tente de novo daqui a pouco.');
        }

        return $texto;
    }

    /** O que a IA lê: nunca telefone, e-mail, documento nem dado de outro cliente. */
    public function dados(int $businessId, object $deal): string
    {
        $c = DB::table('contacts')->where('business_id', $businessId)->where('id', $deal->contact_id)->first(['name', 'supplier_business_name', 'city']);
        $q = (array) json_decode((string) ($deal->qualificacao ?? ''), true);
        $historia = array_slice(HistoriaDoNegocio::do($businessId, $deal), 0, 15);
        $linhas = ['Negócio: '.$deal->titulo, 'Cliente: '.explode(' ', trim((string) ($c->supplier_business_name ?? '') ?: ($c->name ?? '')))[0], 'Cidade: '.($c->city ?? 'não informada'), 'Etapa: '.$deal->stage];
        foreach ($q as $k => $v) {
            $linhas[] = $k.': '.(is_scalar($v) ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE));
        }
        foreach (array_reverse($historia) as $h) {
            $linhas[] = substr($h['quando'], 0, 10).': '.$h['texto'];
        }
        $mensagem = json_decode((string) ($deal->metadata ?? ''), true)['mensagem'] ?? null;
        if ($mensagem) {
            $linhas[] = 'O que o cliente escreveu: '.$mensagem;
        }

        return $this->semDados->redact(implode("\n", $linhas));
    }
}

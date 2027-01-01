<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Operacoes;

use App\Contact;
use App\Support\BR\Cnpj;
use App\Transaction;
use Modules\NfeBrasil\Exceptions\ReenvioRecusadoException;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\NfeService;
use Modules\NfeBrasil\Services\SefazConsultaCadastroService;
use Modules\NfeBrasil\Support\ClienteDaNfe;
use Modules\NfeBrasil\Support\RecusaDaNota;
use RuntimeException;
use Throwable;

/**
 * Nota recusada pela inscrição estadual do cliente: busca o cadastro certo na SEFAZ do estado dele, mostra
 * o que muda e, com o sim de quem emite, corrige o cliente e envia de novo. Nada muda sem esse sim, e só o
 * que a SEFAZ respondeu entra no cadastro. Função `corrigir_recusa`, desligada por empresa.
 */
final class CorrecaoDaRecusa
{
    /** Recusas da IE do destinatário (MOC): inválida, não informada, não cadastrada, de outro CNPJ, isento não aceito. */
    public const CODIGOS = ['210', '232', '233', '234', '805'];

    public function __construct(
        private readonly SefazConsultaCadastroService $cadastro,
        private readonly NfeService $nfe,
    ) {}

    /** @return array{cliente:string,ie:string,mudancas:list<array{campo:string,de:string,para:string}>,fonte:string} */
    public function previa(int $businessId, int $emissaoId): array
    {
        [, $cliente] = $this->notaECliente($businessId, $emissaoId);
        $doc = Cnpj::documentoFiscal((string) ($cliente->tax_number ?: $cliente->cpf_cnpj));
        $uf = (string) ClienteDaNfe::uf($cliente->state);
        if (strlen($doc) !== 14 || preg_match('/^[A-Z]{2}$/', $uf) !== 1) {
            throw new RuntimeException('Confira o CNPJ e o estado no cadastro do cliente: sem eles a SEFAZ não localiza a inscrição.');
        }
        $r = $this->cadastro->consultar($doc, $uf, $businessId, $motivo);
        $ie = preg_replace('/\D/', '', (string) ($r['ie'] ?? ''));
        if ($r === null || $ie === '') {
            throw new RuntimeException("A SEFAZ de {$uf} não devolveu a inscrição deste CNPJ. Peça a inscrição ao cliente e corrija no cadastro.");
        }
        if ((string) $r['situacao'] !== '0') {
            throw new RuntimeException("A inscrição do cliente em {$uf} não está habilitada. Corrigir o cadastro não resolve: fale com o cliente.");
        }

        $de = $this->nfe->destinatarioDoContato($cliente, $uf);
        $nome = ['1' => 'Contribuinte do ICMS', '2' => 'Isento de inscrição', '9' => 'Não contribuinte'];
        $mudancas = array_values(array_filter([
            ['campo' => 'Inscrição estadual', 'de' => (string) ($cliente->inscricao_estadual ?: $cliente->ie), 'para' => $ie],
            ['campo' => 'Situação no ICMS', 'de' => $nome[$de['ind_ie_dest'] ?? '9'], 'para' => $nome['1']],
        ], fn (array $m) => preg_replace('/\W/u', '', $m['de']) !== preg_replace('/\W/u', '', $m['para'])));
        if ($mudancas === []) {
            throw new RuntimeException('O cadastro do cliente já está igual ao da SEFAZ. Fale com o suporte antes de enviar de novo.');
        }

        return ['cliente' => (string) ($cliente->supplier_business_name ?: $cliente->name), 'ie' => $ie, 'mudancas' => $mudancas, 'fonte' => "Cadastro de contribuintes da SEFAZ de {$uf}"];
    }

    /** Corrige e reenvia. `$ieVista` é a que a pessoa aprovou na prévia; se a SEFAZ mudou de resposta, recusa. */
    public function aplicar(int $businessId, int $emissaoId, string $ieVista): NfeEmissao
    {
        $previa = $this->previa($businessId, $emissaoId);
        if (! hash_equals($previa['ie'], preg_replace('/\D/', '', $ieVista))) {
            throw new RuntimeException('O cadastro da SEFAZ mudou desde a prévia. Confira de novo.');
        }
        [$nota, $cliente] = $this->notaECliente($businessId, $emissaoId);
        $cliente->forceFill(['inscricao_estadual' => $previa['ie'], 'ie' => $previa['ie'], 'ind_ie_dest' => '1'])->save();

        try {
            return $this->nfe->retransmitir($businessId, (int) $nota->id);
        } catch (Throwable $e) {
            throw new ReenvioRecusadoException(RecusaDaNota::de($e, Transaction::where('business_id', $businessId)->findOrFail($nota->transaction_id)), $e);
        }
    }

    /** @return array{0:NfeEmissao,1:Contact} */
    private function notaECliente(int $businessId, int $emissaoId): array
    {
        $nota = NfeEmissao::where('business_id', $businessId)->where('id', $emissaoId)->first();
        if ($nota === null || $nota->status !== 'rejeitada' || ! in_array((string) $nota->cstat, self::CODIGOS, true)) {
            throw new RuntimeException('Esta nota não foi recusada pela inscrição do cliente.');
        }
        $venda = Transaction::where('business_id', $businessId)->where('id', (int) $nota->transaction_id)->first(['id', 'contact_id']);
        $cliente = $venda === null ? null : Contact::where('business_id', $businessId)->where('id', $venda->contact_id)->first();

        return [$nota, $cliente ?? throw new RuntimeException('A nota não está ligada a uma venda com cliente.')];
    }
}

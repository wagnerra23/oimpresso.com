<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Support;

use App\Transaction;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Exceptions\NaturezaDoLancamentoInvalidaException;
use Modules\NfeBrasil\Exceptions\NcmObrigatorioException;
use Modules\NfeBrasil\Exceptions\NcmPadraoAusenteException;
use Modules\NfeBrasil\Exceptions\TributacaoNaoConfiguradaException;
use Modules\NfeBrasil\Exceptions\VendaNaoFechadaException;
use Modules\NfeBrasil\Models\NfeEmissao;
use Throwable;

/**
 * O que a pessoa lê quando a nota não sai, e o botão que resolve (UC-VSHOW-45, UC-FNFE-148). Duas origens: o que o próprio
 * sistema recusa antes de enviar (texto técnico, com número de empresa e de venda) e o código que a SEFAZ devolve.
 * Só traduz: não decide se a nota sai e não muda cadastro. Sem tradução, a pessoa avisa a equipe com um toque.
 */
final class RecusaDaNota
{
    /**
     * Qualquer recusa de antes do envio, a mesma para o Emitir, a prévia e a lista "Pronto para faturar".
     *
     * @return array{error:string,message:string,acao?:array<string,mixed>}
     */
    public static function de(Throwable $e, Transaction $venda): array
    {
        return match (true) {
            // Onda 5: natureza que não serve para esta emissão — recusa explicada, não falha do servidor.
            $e instanceof NaturezaDoLancamentoInvalidaException => ['error' => 'natureza_invalida', 'message' => $e->getMessage()],
            $e instanceof VendaNaoFechadaException => ['error' => VendaNaoFechadaException::ERRO, 'message' => $e->getMessage(), 'acao' => OndeResolver::venda((int) $venda->id)],
            // R-NFE-022: bloqueio de configuração, não falha do servidor. Devolve a saída de 1 clique.
            $e instanceof NcmPadraoAusenteException => ['error' => NcmPadraoAusenteException::ERRO, 'message' => $e->getMessage(), 'acao' => $e->acao()],
            default => self::doSistema($e, $venda),
        };
    }

    /** @return array{error:string,message:string,acao:array<string,mixed>} */
    public static function doSistema(Throwable $e, Transaction $venda): array
    {
        $m = $e->getMessage();
        $biz = (int) $venda->business_id;
        $cliente = (int) $venda->contact_id;
        $r = fn (string $erro, string $texto, array $acao): array => ['error' => $erro, 'message' => $texto, 'acao' => $acao];
        $tem = fn (string $padrao): bool => preg_match("~{$padrao}~iu", $m) === 1;

        if ($e instanceof NcmObrigatorioException) {
            $sem = self::produtosSemNcm($biz, (int) $venda->id);

            return $r('produto_sem_ncm', $sem === [] ? 'Há produto sem NCM nesta venda. Preencha o NCM no cadastro do produto e emita de novo.'
                : 'Falta o NCM de ' . implode(', ', $sem) . '. Preencha no cadastro do produto e emita de novo.', $sem === [] ? OndeResolver::venda((int) $venda->id) : OndeResolver::produto((int) array_key_first($sem)));
        }
        if ($e instanceof TributacaoNaoConfiguradaException) {
            return $r('tributacao_ausente', match (true) {
                $tem('sem default tribut') => 'Falta a regra de imposto da empresa. Abra a Tributação, confira a configuração padrão e emita de novo.',
                $tem('al[ií]quota interna de ([A-Z]{2})') => preg_replace('/ Peça ao contador.*$/u', '', $m) . ' Preencha em Tributação e emita de novo.',
                $tem('Opera[cç][aã]o fiscal \d+ n[aã]o existe') => 'A operação escolhida não existe mais. Escolha outra e emita de novo.',
                default => $m,
            }, OndeResolver::tributacao());
        }

        $numero = (string) ($venda->invoice_no ?: $venda->id);

        return match (true) {
            $tem('sem valor positivo|sem item de valor positivo') => $r('venda_sem_valor', 'Esta venda está com o total zerado: não há o que pôr na nota. Confira os itens e os preços.', OndeResolver::venda((int) $venda->id)),
            $tem('é bonificação') => $r('venda_bonificacao', 'Esta venda é bonificação: emita a NF-e, e não a NFC-e.', OndeResolver::venda((int) $venda->id)),
            $tem('natureza fiscal a decidir') => $r('natureza_pendente', 'Falta dizer se um produto desta venda é mercadoria ou serviço. Escolha e emita de novo.', OndeResolver::naturezaDosProdutos()),
            $tem('não tem parte mercadoria') => $r('sem_mercadoria', 'Esta venda só tem serviço: emita a NFS-e.', OndeResolver::venda((int) $venda->id)),
            $tem('como serviço \(ISS\)') => $r('tem_servico', 'Esta venda tem serviço, e serviço não entra na NF-e nem na NFC-e. Abra a venda e use Emitir NF-e + NFS-e, ou só a NFS-e se tudo for serviço.', OndeResolver::venda((int) $venda->id)),
            $tem('sem cliente identificado para a NF-e') => $r('venda_sem_cliente', 'A NF-e pede o CPF ou CNPJ do cliente, e esta venda não diz quem é. Escolha o cliente na venda ou use a NFC-e.', OndeResolver::venda((int) $venda->id)),
            $cliente > 0 && str_starts_with($m, ClienteDaNfe::SEM_ENDERECO) => $r('cliente_incompleto', 'Falta ' . ($falta = rtrim(substr($m, strlen(ClienteDaNfe::SEM_ENDERECO)), '.')) . ' no cadastro do cliente. Preencha na aba Endereço e emita de novo.' . self::bairroNoComplemento($biz, $cliente, $falta), OndeResolver::cliente($cliente, ClienteDaNfe::campo($falta))),
            $cliente > 0 && $tem('com CEP incompleto') => $r('cliente_incompleto', 'O CEP do cliente está incompleto no cadastro. Corrija e emita de novo.', OndeResolver::cliente($cliente, 'cep')),
            $cliente > 0 && $tem('sem CPF/CNPJ v[aá]lido') => $r('cliente_sem_documento', 'O cliente está sem CPF ou CNPJ válido no cadastro. Preencha e emita de novo.', OndeResolver::cliente($cliente)),
            $tem('certificado de outro CNPJ|o da empresa é de outro CNPJ') => $r('loja_sem_certificado', $m, OndeResolver::lojas()),
            $tem('certificado|\.pfx|cert institucional|cert ativo|certificate') => $r('certificado_indisponivel', $tem('expirad|vencid')
                ? 'O certificado digital da empresa venceu. Envie o certificado novo e emita de novo.' : 'A empresa está sem certificado digital válido no sistema. Envie o certificado A1 e emita de novo.', OndeResolver::certificado()),
            $tem('^Local \d+|estabelecimento precisa de série') => $r('loja_incompleta', self::daLoja($biz, $m), OndeResolver::lojas()),
            $tem('Faltam os dados da empresa') => $r('empresa_incompleta', 'Faltam dados da empresa para emitir a nota: CNPJ, inscrição ou endereço. Preencha e emita de novo.', OndeResolver::empresa()),
            $tem('MVA|CST/CSOSN|CFOP inválido') => $r('regra_invalida', $m, OndeResolver::tributacao()),
            $tem('já está em andamento') => $r('em_andamento', 'A nota desta venda já está sendo emitida. Espere o resultado na lista de notas antes de tentar de novo.', OndeResolver::notas()),
            $tem('Numero NFe não atualizado') => $r('numero_nao_reservado', 'O número da nota não foi reservado, e nada foi enviado. Emita de novo.', OndeResolver::notas()),
            // Três situações, três saídas: nota cancelada, número a inutilizar e SEFAZ sem resposta agora.
            $tem('foi cancelada via SEFAZ') => $r('nota_cancelada', self::numeroDaNota($m) . ' desta venda foi cancelada na SEFAZ, e o número dela continua usado. Abra a venda e emita outra nota por lá.', OndeResolver::venda((int) $venda->id)),
            $tem('Não dá para confirmar') => $r('inutilizar_numero', $m, OndeResolver::notas()),
            $tem('confirmar na SEFAZ') => $r('confirmar_de_novo', 'A SEFAZ não disse ainda se ' . lcfirst(self::numeroDaNota($m)) . ' foi autorizada, e nada novo foi enviado. Emita de novo em instantes: se ela já saiu, o sistema mostra a mesma nota.', OndeResolver::notas()),
            $cliente > 0 && ($falta = self::faltaNoCliente($m)) !== [] => $r('cliente_incompleto', 'Falta ' . Arr::join($falta, ', ', ' e ') . ' no cadastro do cliente. Preencha e emita de novo.', OndeResolver::cliente($cliente, ClienteDaNfe::campo($falta[0]))),
            $cliente > 0 && $tem('cidade.*cliente|cliente.*cidade') => $r('cidade_do_cliente', $m, OndeResolver::cliente($cliente, 'cidade')),
            $tem('cidade.*empresa|empresa.*cidade') => $r('cidade_da_empresa', $m, OndeResolver::empresa()),
            $tem('cURL|timed? ?out|SOAP|Could not (resolve|connect)|Falha ao consultar SEFAZ') => $r('sefaz_sem_resposta', 'A SEFAZ não respondeu. Confira na lista se a nota saiu antes de emitir de novo.', OndeResolver::notas()),
            default => $r('emissao_falhou', 'O sistema não conseguiu montar a nota desta venda. O erro é nosso: toque em Avisar a equipe, que a resposta chega em Meus chamados.', OndeResolver::equipe("A nota da venda {$numero} não saiu. O sistema disse: {$m}")),
        };
    }

    /** @return array{titulo:string,passo:string,acao:array<string,mixed>}|null nulo = a nota não foi recusada ou o código não está na lista */
    public static function daSefaz(NfeEmissao $nota): ?array
    {
        if (! in_array($nota->status, ['rejeitada', 'denegada', 'erro_envio'], true)) {
            return null;
        }
        $c = self::codigo((int) $nota->cstat, (string) $nota->motivo, (int) $nota->modelo);
        $equipe = OndeResolver::equipe("A nota {$nota->numero} (série {$nota->serie}) foi recusada pela SEFAZ: {$nota->cstat} {$nota->motivo}");
        $acao = match ($c['acoes'][0] ?? '') {
            'abrir-certificado' => OndeResolver::certificado(),
            'abrir-empresa' => OndeResolver::empresa(),
            'abrir-tributacao' => OndeResolver::tributacao(),
            'avisar-equipe' => $equipe,
            'abrir-cliente' => ($id = (int) DB::table('transactions')->where('business_id', $nota->business_id)->where('id', $nota->transaction_id)->value('contact_id')) > 0 ? OndeResolver::cliente($id) : OndeResolver::nota((int) $nota->id),
            default => OndeResolver::nota((int) $nota->id),
        };

        return $c === null ? ['titulo' => (string) ($nota->motivo ?: 'A SEFAZ recusou a nota.'), 'passo' => 'Se não souber o que corrigir, toque em Avisar a equipe.', 'acao' => $equipe]
            : ['titulo' => $c['titulo'], 'passo' => $c['passos'][0], 'acao' => $acao];
    }

    /** @return array{titulo:string,passos:list<string>,passosComVenda?:list<string>,acoes:list<string>}|null */
    public static function codigo(int $cstat, string $motivo, int $modelo): ?array
    {
        $s = OndeResolver::dados()['sefaz'];
        if (in_array($cstat, [110, 205, 301, 302, 303], true)) {
            $motivo = mb_strtolower($motivo);
            $quem = $cstat === 301 || ($cstat < 300 && str_contains($motivo, 'emitente')) ? 'denegada-empresa' : 'denegada-cliente';
            $quem = $cstat < 300 && ! str_contains($motivo, 'emitente') && ! str_contains($motivo, 'destinat') ? 'denegada' : $quem;

            return $s[$cstat === 303 ? '303' : $quem];
        }

        return $s["{$cstat}-{$modelo}"] ?? $s[(string) $cstat] ?? null;
    }

    /** O que a biblioteca da NF-e acusa como vazio no destinatário, no nome que o cadastro do cliente usa. */
    private const CAMPOS_DO_CLIENTE = ['xNome' => 'o nome', 'xLgr' => 'a rua', 'nro' => 'o número do endereço', 'xBairro' => 'o bairro', 'cMun' => 'a cidade', 'xMun' => 'a cidade', 'UF' => 'o estado', 'CEP' => 'o CEP', 'IE' => 'a inscrição estadual'];

    /** @return list<string> "Preenchimento Obrigatório! [xLgr] E05 enderDest -…" → "a rua" */
    private static function faltaNoCliente(string $m): array
    {
        preg_match_all('/Preenchimento Obrigat[óo]rio! \[(\w+)\] (\w+)/u', $m, $x, PREG_SET_ORDER);

        return array_values(array_unique(array_filter(array_map(fn (array $c): ?string => in_array($c[2], ['E01', 'E05'], true) ? self::CAMPOS_DO_CLIENTE[$c[1]] ?? null : null, $x))));
    }

    /** O complemento pode ser "Sala 2": não se adivinha o bairro dele, só se diz onde escrever. */
    private static function bairroNoComplemento(int $biz, int $cliente, string $falta): string
    {
        $escrito = str_contains($falta, 'o bairro') ? trim((string) DB::table('contacts')->where('business_id', $biz)->where('id', $cliente)->value('address_line_2')) : '';

        return $escrito === '' ? '' : " O complemento diz \"{$escrito}\": se for o bairro, escreva no campo Bairro.";
    }

    private static function numeroDaNota(string $m): string
    {
        return preg_match('/\b(?:NFe|nota) (\d+)/u', $m, $x) === 1 ? "A nota {$x[1]}" : 'A nota';
    }

    /** A recusa do cadastro da loja, com o nome dela e sem termo técnico. */
    public static function daLoja(int $biz, string $m): string
    {
        $m = (string) preg_replace_callback('/\bLocal (\d+)\b/u', fn (array $x): string => 'A loja ' . (DB::table('business_locations')->where('business_id', $biz)->where('id', (int) $x[1])->value('name') ?: $x[1]), $m);

        return strtr($m, ['não está cadastrado como emissor. Cadastre antes de emitir por ele.' => 'ainda não foi cadastrada para emitir. Cadastre e emita de novo.', 'está cadastrado como emissor mas falta' => 'está cadastrada para emitir, mas falta',
            'cada estabelecimento precisa de série própria' => 'cada loja precisa de uma série só dela']);
    }

    /** @return array<int,string> id => nome dos produtos da venda sem NCM */
    private static function produtosSemNcm(int $biz, int $venda): array
    {
        return DB::table('transaction_sell_lines as l')->join('products as p', 'p.id', '=', 'l.product_id')->where('l.transaction_id', $venda)->where('p.business_id', $biz)
            ->whereRaw("CHAR_LENGTH(REPLACE(COALESCE(p.ncm, ''), '.', '')) < 8")->orderBy('l.id')->limit(5)->pluck('p.name', 'p.id')->all();
    }
}

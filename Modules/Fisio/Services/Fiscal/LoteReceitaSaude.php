<?php

declare(strict_types=1);

namespace Modules\Fisio\Services\Fiscal;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Lote do Receita Saúde no leiaute oficial (US-FISIO-024).
 *
 * Fonte: Receita Federal, "Receita Saúde — Orientações para emissão do Recibo", versão 2.1
 * (outubro de 2025), perguntas 24 e 25 (págs. 22 a 25):
 * https://www.gov.br/receitafederal/pt-br/centrais-de-conteudo/publicacoes/manuais/orientacao-tributaria/receita-saude-2.1.pdf
 * e a notícia da RFB "Disponibilizada nova funcionalidade para emissão em lote de recibos do Receita
 * Saúde" (novembro de 2025).
 *
 * Regras do manual: arquivo CSV com campos separados por ponto e vírgula, até 1000 linhas, todos os
 * pagamentos do mesmo ano; importado no e-CAC › Carnê-Leão › Escrituração › Importar Escrituração.
 * 16 campos, nesta ordem:
 *   1 data do pagamento (DD/MM/AAAA) · 2 código do rendimento (fixo R01.001.001) · 3 código da ocupação
 *   (231 fisioterapeuta, 232 terapeuta ocupacional) · 4 valor (máximo 99999999999,99, sem separador de
 *   milhar) · 5 valor da dedução (vazio) · 6 descrição (até 255) · 7 recebido de (fixo PF) · 8 CPF do
 *   pagador · 9 CPF do beneficiário (11 números, sem pontos ou traços) · 10 indicador de CPF não
 *   informado (vazio) · 11 CNPJ (vazio) · 12 indicador de IRRF (vazio) · 13 valor do IRRF (vazio) ·
 *   14 indicador de recibo (fixo S) · 15 CPF do profissional (o mesmo do Carnê-Leão) · 16 registro
 *   profissional (até 15; vazio quando há um só registro ativo).
 *
 * O manual não fixa codificação nem cabeçalho. O arquivo sai sem cabeçalho e só com ASCII (descrição e
 * registro sem acento), para ler igual em UTF-8 e em Latin-1.
 *
 * Só LÊ dinheiro do núcleo (`transaction_payments`); nada é gravado aqui e nenhum valor é calculado, o
 * valor do pagamento só muda de formato. Entra o pagamento do dia de paciente, com CPF e ainda sem marca;
 * enviado e "retificar" ficam fora (retificação é feita no próprio Receita Saúde).
 */
final class LoteReceitaSaude
{
    public const CODIGO_RENDIMENTO = 'R01.001.001';

    /** Códigos de ocupação da tabela do manual v2.1 que o Fisio atende. */
    public const OCUPACOES = ['231' => 'Fisioterapeuta', '232' => 'Terapeuta ocupacional'];

    private const DESCRICOES = ['231' => 'Sessao de fisioterapia', '232' => 'Sessao de terapia ocupacional'];

    public const MAX_LINHAS = 1000;

    /**
     * Pagamentos do dia que entram no lote: de venda a paciente da empresa, com CPF do pagador e sem marca.
     *
     * @return list<array{payment_id:int, paid_on:string, valor:string, cpf:string}>
     */
    public function pagamentos(int $businessId, string $dia): array
    {
        $linhas = DB::table('transaction_payments as tp')
            ->join('transactions as t', 't.id', '=', 'tp.transaction_id')
            ->join('fisio_patients as p', fn ($j) => $j->on('p.contact_id', '=', 't.contact_id')->where('p.business_id', $businessId))
            ->join('contacts as c', 'c.id', '=', 't.contact_id')
            ->where('tp.business_id', $businessId)->where('t.business_id', $businessId)
            ->where('t.type', 'sell')->where('tp.is_return', 0)->where('tp.amount', '>', 0)
            ->whereDate('tp.paid_on', $dia)->whereRaw(\App\Services\Pessoas\LojasDaPessoa::sql('t'))
            ->whereNotExists(fn ($q) => $q->from('fisio_health_receipts as r')
                ->whereColumn('r.payment_id', 'tp.id')->where('r.business_id', $businessId))
            ->orderBy('tp.paid_on')->orderBy('tp.id')
            ->get(['tp.id', 'tp.amount', 'tp.paid_on', 'c.cpf_cnpj']);
        // O recebido na tela do Financeiro também gera recibo; o já marcado não volta ao lote.
        $financeiro = app(RecebidosPeloFinanceiro::class);
        $baixas = $financeiro->doDia($businessId, $dia);
        $marcadas = $financeiro->marcas($businessId, array_map(fn ($b) => (int) $b->id, $baixas));
        $linhas = $linhas->concat(array_filter($baixas, fn ($b) => ! $marcadas->has((int) $b->id)));

        $saida = [];
        foreach ($linhas as $l) {
            $cpf = preg_replace('/\D/', '', (string) $l->cpf_cnpj) ?? '';
            if (strlen($cpf) !== 11) {
                continue; // "falta CPF do pagador" (UC-FFI-02): não vai ao lote.
            }
            $saida[] = ['payment_id' => isset($l->patient_id) ? null : (int) $l->id, 'paid_on' => (string) $l->paid_on, 'valor' => (string) $l->amount, 'cpf' => $cpf];
        }

        return $saida;
    }

    /**
     * Conteúdo do arquivo: uma linha por recibo, sem cabeçalho, linhas terminadas em CRLF.
     *
     * O paciente é o contato da venda, então pagador e beneficiário levam o mesmo CPF.
     *
     * @param  list<array{paid_on:string, valor:string, cpf:string}>  $pagamentos
     */
    public static function csv(array $pagamentos, string $cpfProfissional, string $ocupacao, ?string $registro): string
    {
        if (! preg_match('/^\d{11}$/', $cpfProfissional)) {
            throw new InvalidArgumentException('O CPF do profissional tem 11 dígitos.');
        }
        if (! isset(self::OCUPACOES[$ocupacao])) {
            throw new InvalidArgumentException('Ocupação fora da tabela do Receita Saúde (231 ou 232).');
        }
        if (count($pagamentos) > self::MAX_LINHAS) {
            throw new InvalidArgumentException('O lote do Receita Saúde aceita até 1000 recibos por arquivo.');
        }
        $anos = array_unique(array_map(fn (array $p) => Carbon::parse($p['paid_on'])->format('Y'), $pagamentos));
        if (count($anos) > 1) {
            throw new InvalidArgumentException('Todos os pagamentos do lote precisam ser do mesmo ano.');
        }

        $linhas = array_map(
            fn (array $p) => self::linha($p['paid_on'], $p['valor'], $p['cpf'], $p['cpf'], $cpfProfissional, $ocupacao, $registro),
            $pagamentos,
        );

        return $linhas === [] ? '' : implode("\r\n", $linhas)."\r\n";
    }

    /** Uma linha com os 16 campos do manual v2.1, na ordem. */
    public static function linha(
        string $paidOn,
        string $valor,
        string $cpfPagador,
        string $cpfBeneficiario,
        string $cpfProfissional,
        string $ocupacao,
        ?string $registro,
    ): string {
        foreach ([$cpfPagador, $cpfBeneficiario, $cpfProfissional] as $cpf) {
            if (! preg_match('/^\d{11}$/', $cpf)) {
                throw new InvalidArgumentException('CPF do lote precisa de 11 números, sem pontos ou traços.');
            }
        }
        $data = Carbon::parse($paidOn)->format('d/m/Y');

        return implode(';', [
            $data,
            self::CODIGO_RENDIMENTO,
            $ocupacao,
            self::valor($valor),
            '',
            self::texto((self::DESCRICOES[$ocupacao] ?? 'Atendimento').' em '.$data, 255),
            'PF',
            $cpfPagador,
            $cpfBeneficiario,
            '',
            '',
            '',
            '',
            'S',
            $cpfProfissional,
            self::texto((string) $registro, 15),
        ]);
    }

    /**
     * Valor do pagamento no formato do manual: vírgula decimal, duas casas, sem separador de milhar.
     * Só troca o formato ("150.0000" vira "150,00"); valor com centavo fracionado é recusado, nunca
     * arredondado (regra mestre de valor, `memory/proibicoes.md`).
     */
    public static function valor(string $valor): string
    {
        if (! preg_match('/^(\d+)(?:\.(\d*))?$/', trim($valor), $m)) {
            throw new InvalidArgumentException('Valor de pagamento inválido para o Receita Saúde.');
        }
        $decimais = str_pad($m[2] ?? '', 2, '0');
        if (trim(substr($decimais, 2), '0') !== '') {
            throw new InvalidArgumentException('Pagamento com fração de centavo: confira o valor no núcleo antes do lote.');
        }
        $inteiro = ltrim($m[1], '0');
        $inteiro = $inteiro === '' ? '0' : $inteiro;
        $centavos = substr($decimais, 0, 2);
        if ($inteiro === '0' && $centavos === '00') {
            throw new InvalidArgumentException('O valor do recibo precisa ser maior que zero.');
        }
        if (strlen($inteiro) > 11) {
            throw new InvalidArgumentException('Valor acima do máximo do Receita Saúde.');
        }

        return $inteiro.','.$centavos;
    }

    /** Texto livre só em ASCII, sem o separador, aspas ou quebra de linha, cortado no limite do campo. */
    private static function texto(string $texto, int $limite): string
    {
        $limpo = preg_replace('/[;"\r\n\t]+/', ' ', Str::ascii($texto)) ?? '';
        $limpo = trim(preg_replace('/\s+/', ' ', $limpo) ?? '');

        return substr($limpo, 0, $limite);
    }
}

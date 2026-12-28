<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Services\Cnab\Inter;

use Eduardokum\LaravelBoleto\Boleto\Banco\Inter as InterBoleto;
use Eduardokum\LaravelBoleto\Contracts\Cnab\Retorno\Detalhe as DetalheContract;
use Eduardokum\LaravelBoleto\Pessoa;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;

/**
 * O que o retorno do Inter traz a mais que o dos outros bancos por arquivo: o nosso número (é o banco que dá) e
 * o número da operação, os dois que faltam para a linha digitável. Manual do Inter 2.2, itens 5.2 e 7.
 *
 * `acao()` é a regra que a prévia e o processador usam; `registrar()` e `recusar()` gravam.
 */
final class InterRetorno
{
    public const REGISTRAR = 'registrada';

    public const RECUSAR = 'recusada';

    public const NADA = 'sem_mudanca';

    /** Entrada confirmada ou recusada: o que fazer com esta cobrança. Liquidação e baixa seguem a regra comum. */
    public static function acao(Cobranca $cobranca, int $ocorrencia): string
    {
        $viva = ! in_array((string) $cobranca->getAttribute('status'), ['paga', 'cancelada'], true) && $cobranca->getAttribute('paga_em') === null;
        $semLinha = trim((string) $cobranca->getAttribute('linha_digitavel')) === '';

        return match ($ocorrencia) {
            // O retorno repete o boleto em aberto: só a primeira vez registra. Cancelado aqui não volta a valer.
            DetalheContract::OCORRENCIA_ENTRADA => $viva && $semLinha ? self::REGISTRAR : self::NADA,
            DetalheContract::OCORRENCIA_ERRO => ($viva && $semLinha)
                || BoletoInterPorArquivo::situacao($cobranca) === BoletoInterPorArquivo::BAIXA_NO_ARQUIVO ? self::RECUSAR : self::NADA,
            default => self::NADA,
        };
    }

    /**
     * Número da operação de cada boleto do arquivo (posições 381-394), que a lib não lê.
     *
     * @return array<string, string> nosso número => operação
     */
    public static function operacoes(string $conteudo): array
    {
        $r = [];
        foreach (preg_split('/\r\n|\r|\n/', $conteudo) ?: [] as $linha) {
            if (strlen($linha) >= 394 && $linha[0] === '1') {
                $r[trim(substr($linha, 70, 11))] = trim(substr($linha, 380, 14));
            }
        }

        return $r;
    }

    /**
     * Grava nosso número, linha digitável, código de barras e PDF. Lança quando falta dado ou o arquivo traz outro
     * valor ou vencimento: linha digitável errada manda o cliente pagar outra coisa.
     *
     * @param  array<string, string>  $operacoes
     */
    public function registrar(Cobranca $cobranca, DetalheContract $detalhe, PaymentGatewayCredential $cred, array $operacoes): void
    {
        $nosso = (string) preg_replace('/\D/', '', (string) $detalhe->getNossoNumero());
        if (strlen($nosso) !== 11 || (int) $nosso === 0) {
            throw new \RuntimeException('o banco não informou o nosso número');
        }
        $operacao = $this->operacao($operacoes[$nosso] ?? '', (array) ($cred->config_json ?? []));

        $vencimento = substr((string) $cobranca->getRawOriginal('vencimento'), 0, 10);
        $valorDoArquivo = (int) round(((float) $detalhe->getValor()) * 100);
        if ($valorDoArquivo !== (int) $cobranca->valor_centavos || (string) $detalhe->getDataVencimento('Y-m-d') !== $vencimento) {
            throw new \RuntimeException("cobrança {$cobranca->getKey()}: o arquivo traz outro valor ou vencimento");
        }

        $boleto = $this->boleto($cobranca, $cred, $nosso, $operacao);
        $payload = array_merge((array) $cobranca->payload_gateway, [
            'arquivo_situacao' => BoletoInterPorArquivo::REGISTRADO, 'operacao' => $operacao,
        ]);
        $campos = ['status' => 'emitida', 'nosso_numero' => $nosso,
            'linha_digitavel' => $boleto->getLinhaDigitavel(), 'codigo_barras' => $boleto->getCodigoBarras()];

        try {
            $path = sprintf('cnab-boletos/biz-%d/cred-%d/%d.pdf', (int) $cred->business_id, (int) $cred->id, (int) $cobranca->getKey());
            Storage::disk('local')->put($path, $boleto->renderPDF());
            $payload['boleto_pdf_path'] = $path;
        } catch (\Throwable $e) {
            // Sem PDF o boleto vale do mesmo jeito: a linha digitável já paga.
            $payload['boleto_pdf_erro'] = mb_substr($e->getMessage(), 0, 200);
        }

        $cobranca->update($campos + ['payload_gateway' => $payload]);
    }

    /** O nosso número de quem foi pago ou baixado antes de alguém ler a entrada. */
    public function guardarNossoNumero(Cobranca $cobranca, DetalheContract $detalhe): void
    {
        $nosso = (string) preg_replace('/\D/', '', (string) $detalhe->getNossoNumero());
        if (trim((string) $cobranca->nosso_numero) === '' && strlen($nosso) === 11 && (int) $nosso > 0) {
            $cobranca->update(['nosso_numero' => $nosso, 'payload_gateway' => array_merge((array) $cobranca->payload_gateway, [
                'arquivo_situacao' => BoletoInterPorArquivo::REGISTRADO,
            ])]);
        }
    }

    /** O banco disse não. Boleto novo vira `erro` (a rotina tenta outro); pedido de baixa volta para gente ver. */
    public function recusar(Cobranca $cobranca, DetalheContract $detalhe): string
    {
        $motivo = trim((string) preg_replace('/\s+/', ' ', (string) $detalhe->getError())) ?: 'sem motivo no arquivo';
        $recusa = ['motivo' => mb_substr($motivo, 0, 200), 'em' => now()->toIso8601String()];
        if (BoletoInterPorArquivo::situacao($cobranca) === BoletoInterPorArquivo::BAIXA_NO_ARQUIVO) {
            $cobranca->update(['payload_gateway' => array_merge((array) $cobranca->payload_gateway, [
                'arquivo_situacao' => BoletoInterPorArquivo::BAIXA_RECUSADA, 'baixa_recusa' => $recusa,
            ])]);

            return "cobrança {$cobranca->getKey()}: o banco não aceitou cancelar o boleto ({$recusa['motivo']})";
        }
        $cobranca->update(['status' => 'erro', 'payload_gateway' => array_merge((array) $cobranca->payload_gateway, [
            'arquivo_situacao' => BoletoInterPorArquivo::NAO_ENVIAR, 'recusa' => $recusa,
        ])]);

        return "cobrança {$cobranca->getKey()}: o banco recusou o boleto ({$recusa['motivo']})";
    }

    /** @param  array<string, mixed>  $config */
    private function operacao(string $doArquivo, array $config): string
    {
        $limpa = fn (string $v): string => ltrim((string) preg_replace('/\D/', '', $v), '0');
        $arquivo = $limpa($doArquivo);
        $cadastro = $limpa((string) ($config['operacao'] ?? ''));
        if ($arquivo !== '' && $cadastro !== '' && $arquivo !== $cadastro) {
            throw new \RuntimeException('o número da operação do arquivo não é o do cadastro da conta');
        }
        $operacao = $arquivo !== '' ? $arquivo : $cadastro;
        if ($operacao === '' || strlen($operacao) > 7) {
            throw new \RuntimeException('falta o número da operação: preencha no cadastro da conta (Inter › Emissão via CNAB › Retorno)');
        }

        return str_pad($operacao, 7, '0', STR_PAD_LEFT);
    }

    private function boleto(Cobranca $c, PaymentGatewayCredential $cred, string $nosso, string $operacao): InterBoleto
    {
        $config = (array) ($cred->config_json ?? []);
        $dados = (array) (((array) $c->payload_gateway)['arquivo_dados'] ?? []);

        return new InterBoleto([
            'conta' => (string) $config['conta'],
            'carteira' => '112',
            'operacao' => $operacao,
            'nossoNumero' => $nosso,
            'numero' => (int) $c->getKey(),
            'numeroDocumento' => 'OI'.$c->getKey(),
            'dataVencimento' => Carbon::parse((string) $c->getRawOriginal('vencimento')),
            'valor' => ((int) $c->valor_centavos) / 100,
            'multa' => (float) ($dados['multa'] ?? 0),
            'juros' => (float) ($dados['juros'] ?? 0),
            'pagador' => new Pessoa([
                'nome' => (string) $c->payer_name, 'documento' => (string) $c->payer_cpf_cnpj,
                'endereco' => (string) ($dados['endereco'] ?? ''), 'cep' => (string) ($dados['cep'] ?? ''),
                'uf' => (string) ($dados['uf'] ?? ''), 'cidade' => (string) ($dados['cidade'] ?? ''),
            ]),
            'beneficiario' => new Pessoa([
                'nome' => (string) $config['cedente_nome'], 'documento' => (string) $config['cedente_documento'],
                'endereco' => (string) ($config['cedente_endereco'] ?? ''), 'cep' => (string) ($config['cedente_cep'] ?? ''),
                'uf' => (string) ($config['cedente_uf'] ?? ''), 'cidade' => (string) ($config['cedente_cidade'] ?? ''),
            ]),
            'descricaoDemonstrativo' => [mb_substr((string) $c->descricao, 0, 80)],
            'instrucoes' => array_filter([(string) ($dados['mensagem'] ?? '')]),
        ]);
    }
}

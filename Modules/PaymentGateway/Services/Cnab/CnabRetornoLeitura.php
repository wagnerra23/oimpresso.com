<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Services\Cnab;

use Eduardokum\LaravelBoleto\Cnab\Retorno\Factory as RetornoFactory;
use Eduardokum\LaravelBoleto\Contracts\Cnab\Retorno\Detalhe as DetalheContract;
use Illuminate\Support\Facades\Storage;
use Modules\PaymentGateway\Jobs\CnabRetornoProcessor;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\Cnab\Inter\BoletoInterPorArquivo;
use Modules\PaymentGateway\Services\Cnab\Inter\InterRetorno;

/**
 * Regras de leitura do retorno CNAB usadas pelo processador e pela prévia.
 *
 * `cobrancaDoDetalhe`, `jaPaga` e `valorRecebidoCentavos` são as mesmas que o
 * {@see CnabRetornoProcessor} aplica: se a prévia tivesse cópia própria, ela podia
 * mostrar uma baixa e o Job fazer outra.
 *
 * `previa()` só lê: não grava cobrança, não dispara evento, não toca no upload.
 */
final class CnabRetornoLeitura
{
    /** Linhas devolvidas para a tela. Os totais são sempre do arquivo inteiro. */
    public const LIMITE_LINHAS = 200;

    /**
     * A cobrança de uma linha do arquivo. No Inter por arquivo é o banco que dá o nosso número: na primeira volta
     * (e no boleto recusado) quem acha a cobrança é o número de controle que nós mandamos.
     *
     * @throws \RuntimeException quando o nosso número está em mais de uma cobrança (caso 165)
     */
    public function cobrancaDaLinha(DetalheContract $detalhe, PaymentGatewayCredential $cred): ?Cobranca
    {
        if ($this->interPorArquivo($cred) && method_exists($detalhe, 'getNumeroControle')) {
            $controle = trim((string) $detalhe->getNumeroControle());
            // SUPERADMIN: roda no worker sem session(); empresa e credencial do arquivo explícitas (ADR 0093).
            $cobranca = $controle === '' ? null : Cobranca::query()->withoutGlobalScopes()
                ->where('business_id', $cred->business_id)
                ->where('payment_gateway_credential_id', $cred->id)
                ->where('gateway_external_id', $controle)
                ->first();
            if ($cobranca !== null) {
                return $cobranca;
            }
        }
        $nossoNumero = trim((string) $detalhe->getNossoNumero());

        return $nossoNumero === '' ? null : $this->cobrancaDoDetalhe($nossoNumero, $cred);
    }

    public function interPorArquivo(PaymentGatewayCredential $cred): bool
    {
        return $cred->gateway_key === BoletoInterPorArquivo::GATEWAY;
    }

    /**
     * Cobrança do nosso número, dentro da empresa da credencial do arquivo.
     *
     * @throws \RuntimeException quando o número está em mais de uma cobrança (caso 165) ou só na de outra conta
     */
    public function cobrancaDoDetalhe(string $nossoNumero, PaymentGatewayCredential $cred): ?Cobranca
    {
        // SUPERADMIN: roda no worker sem session(); filtra pelo business_id da credencial do arquivo de retorno (ADR 0093).
        $cobrancas = Cobranca::query()
            ->withoutGlobalScopes()
            ->where('business_id', $cred->business_id)
            ->where(function ($q) use ($nossoNumero) {
                $q->where('gateway_external_id', $nossoNumero)
                    ->orWhere('nosso_numero', $nossoNumero);
            })
            ->limit(10)
            ->get();

        // Caso 165: com o mesmo nosso número em mais de uma cobrança, a primeira podia quitar o título errado. Vale a da
        // conta deste arquivo (cobrança antiga, sem conta gravada, também serve quando é a única). O número repete entre
        // bancos: a de outra conta nunca é baixada, e a linha vai para os erros do upload para alguém conferir (US-FIN-103).
        $daConta = $cobrancas->where('payment_gateway_credential_id', $cred->id)->values();
        if ($daConta->isEmpty()) {
            $daConta = $cobrancas->whereNull('payment_gateway_credential_id')->values();
        }
        if ($daConta->count() > 1) {
            throw new \RuntimeException('nosso número em ' . $daConta->count() . ' cobranças (ids ' . $daConta->pluck('id')->implode(', ') . '); nada aplicado');
        }
        if ($daConta->isEmpty() && $cobrancas->isNotEmpty()) {
            throw new \RuntimeException('nosso número de uma cobrança de outra conta (id ' . $cobrancas->pluck('id')->implode(', ') . '); nada aplicado');
        }
        $cobrancas = $daConta;

        return $cobrancas->first();
    }

    public function jaPaga(Cobranca $cobranca): bool
    {
        return $cobranca->getAttribute('status') === 'paga'
            || $cobranca->getAttribute('paga_em') !== null;
    }

    public function valorRecebidoCentavos(DetalheContract $detalhe): int
    {
        $valor = (float) $detalhe->getValorRecebido() ?: (float) $detalhe->getValor();

        return (int) round($valor * 100);
    }

    /**
     * O que o processador faria com este arquivo agora, linha a linha.
     *
     * A situação de cada cobrança é simulada em memória: se o arquivo traz dois
     * detalhes do mesmo boleto, o segundo vê o efeito do primeiro, como no Job.
     *
     * @return array{
     *   erro_leitura: string|null,
     *   totais: array<string, int>,
     *   linhas: list<array<string, mixed>>,
     *   linhas_total: int
     * }
     */
    public function previa(PaymentGatewayCredential $cred, string $arquivoPath, string $disk = 'local'): array
    {
        $totais = [
            'paga' => 0, 'cancelada' => 0, 'registrada' => 0, 'vencida' => 0, 'recusada' => 0, 'sem_mudanca' => 0,
            'sem_match' => 0, 'erro' => 0, 'valor_divergente' => 0,
            'valor_cobranca_centavos' => 0, 'valor_arquivo_centavos' => 0,
        ];
        $linhas = [];
        $erroLeitura = null;

        if (! Storage::disk($disk)->exists($arquivoPath)) {
            return ['erro_leitura' => 'Arquivo não encontrado no servidor.', 'totais' => $totais, 'linhas' => [], 'linhas_total' => 0];
        }

        $simuladas = [];
        try {
            foreach (RetornoFactory::make(Storage::disk($disk)->path($arquivoPath))->getDetalhes() as $detalhe) {
                /** @var DetalheContract $detalhe */
                $linhas[] = $this->linhaDaPrevia($detalhe, $cred, $simuladas, $totais);
            }
        } catch (\Throwable $e) {
            $erroLeitura = mb_substr($e->getMessage(), 0, 200);
        }

        return [
            'erro_leitura' => $erroLeitura,
            'totais'       => $totais,
            'linhas'       => array_slice($linhas, 0, self::LIMITE_LINHAS),
            'linhas_total' => count($linhas),
        ];
    }

    /**
     * @param  array<int, Cobranca>  $simuladas  cobranças já tocadas neste arquivo
     * @param  array<string, int>  $totais
     * @return array<string, mixed>
     */
    private function linhaDaPrevia(DetalheContract $detalhe, PaymentGatewayCredential $cred, array &$simuladas, array &$totais): array
    {
        $nossoNumero = trim((string) $detalhe->getNossoNumero());
        $linha = [
            'nosso_numero' => $nossoNumero, 'cobranca_id' => null, 'pagador' => null,
            'acao' => 'sem_mudanca', 'status_antes' => null, 'status_depois' => null,
            'valor_cobranca_centavos' => null, 'valor_arquivo_centavos' => null,
            'valor_divergente' => false, 'vencida' => false, 'erro' => null,
        ];
        if ($nossoNumero === '' && ! $this->interPorArquivo($cred)) {
            $totais['sem_mudanca']++;

            return $linha;
        }

        try {
            $cobranca = $this->cobrancaDaLinha($detalhe, $cred);
        } catch (\RuntimeException $e) {
            $totais['erro']++;

            return array_merge($linha, ['acao' => 'erro', 'erro' => $e->getMessage()]);
        }
        if ($cobranca === null) {
            $totais['sem_match']++;

            return array_merge($linha, ['acao' => 'sem_match']);
        }

        $id = (int) $cobranca->getKey();
        $cobranca = $simuladas[$id] ??= $cobranca;
        $antes = (string) $cobranca->getAttribute('status');
        $tipo = (int) $detalhe->getOcorrenciaTipo();
        $acao = 'sem_mudanca';

        if ($tipo === DetalheContract::OCORRENCIA_LIQUIDADA) {
            $linha['valor_cobranca_centavos'] = (int) $cobranca->getAttribute('valor_centavos');
            $linha['valor_arquivo_centavos'] = $this->valorRecebidoCentavos($detalhe);
            if (! $this->jaPaga($cobranca)) {
                $acao = 'paga';
                $linha['valor_divergente'] = $linha['valor_cobranca_centavos'] !== $linha['valor_arquivo_centavos'];
                $totais['valor_divergente'] += (int) $linha['valor_divergente'];
                $totais['valor_cobranca_centavos'] += $linha['valor_cobranca_centavos'];
                $totais['valor_arquivo_centavos'] += $linha['valor_arquivo_centavos'];
                $cobranca->setAttribute('status', 'paga');
            }
        } elseif ($tipo === DetalheContract::OCORRENCIA_BAIXADA) {
            if (! in_array($antes, ['paga', 'cancelada'], true)) {
                $acao = 'cancelada';
                $cobranca->setAttribute('status', 'cancelada');
            }
        } elseif ($this->interPorArquivo($cred)) {
            $acao = InterRetorno::acao($cobranca, $tipo);
            if ($acao === InterRetorno::REGISTRAR) {
                $cobranca->setAttribute('status', 'emitida');
                $cobranca->setAttribute('linha_digitavel', 'no arquivo'); // a 2ª linha do mesmo boleto não registra de novo
                $linha['vencida'] = (bool) $cobranca->vencimento?->isPast();
                $totais['vencida'] += (int) $linha['vencida'];
            } elseif ($acao === InterRetorno::RECUSAR) {
                $linha['erro'] = trim((string) preg_replace('/\s+/', ' ', (string) $detalhe->getError())) ?: null;
                if (BoletoInterPorArquivo::situacao($cobranca) !== BoletoInterPorArquivo::BAIXA_NO_ARQUIVO) {
                    $cobranca->setAttribute('status', 'erro');
                }
            }
        } elseif ($tipo === DetalheContract::OCORRENCIA_ENTRADA && ! $this->jaPaga($cobranca) && $antes !== 'cancelada') {
            $acao = 'registrada';
            $cobranca->setAttribute('status', 'emitida');
            // Mesma condição do Job: vencimento no passado dispara CobrancaVencida.
            $linha['vencida'] = (bool) $cobranca->vencimento?->isPast();
            $totais['vencida'] += (int) $linha['vencida'];
        }
        $totais[$acao]++;

        return array_merge($linha, [
            'cobranca_id'   => $id,
            'pagador'       => $cobranca->getAttribute('payer_name'),
            'acao'          => $acao,
            'status_antes'  => $antes,
            'status_depois' => (string) $cobranca->getAttribute('status'),
        ]);
    }
}

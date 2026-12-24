<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Services\Cnab\Inter;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;

/**
 * Um arquivo de envio do Inter com tudo o que espera ir ao banco: os boletos novos e os pedidos de baixa.
 *
 * Só gera quando alguém pede. Não envia: a pessoa baixa o arquivo e sobe no Internet Banking. Cada boleto
 * entra em um arquivo só; para mandar de novo, baixa-se o mesmo arquivo. O número do arquivo é o contador da
 * credencial (`cnab_ultimo_numero`), que nos outros bancos conta o nosso número e aqui é do banco.
 *
 * Tier 0 (ADR 0093): tudo pela empresa da credencial, inclusive a pasta.
 */
final class InterLoteRemessa
{
    private const DISCO = 'local';

    /** @return array{boletos: int, baixas: int, total_centavos: int, vencidos: int} */
    public function aguardando(PaymentGatewayCredential $cred): array
    {
        $novos = $this->consulta($cred, BoletoInterPorArquivo::A_ENVIAR)->get(['id', 'valor_centavos', 'vencimento']);
        [$noPrazo, $vencidos] = $novos->partition(fn (Cobranca $c) => ! $this->venceu($c));

        return [
            'boletos' => $noPrazo->count(),
            'baixas' => $this->consulta($cred, BoletoInterPorArquivo::BAIXA_A_ENVIAR)->count(),
            'total_centavos' => (int) $noPrazo->sum('valor_centavos'),
            'vencidos' => $vencidos->count(),
        ];
    }

    /**
     * @return array{nome: string, path: string, boletos: int, baixas: int, total_centavos: int, vencidos: int}|null null = nada a enviar
     */
    public function gerar(PaymentGatewayCredential $cred): ?array
    {
        $path = null;
        try {
            return DB::transaction(function () use ($cred, &$path): ?array {
                // A linha da credencial é a trava: dois cliques ao mesmo tempo não põem o boleto em dois arquivos.
                $ultimo = (int) DB::table('payment_gateway_credentials')->where('id', $cred->id)
                    ->where('business_id', $cred->business_id)->lockForUpdate()->value('cnab_ultimo_numero');
                $novos = $this->consulta($cred, BoletoInterPorArquivo::A_ENVIAR)->lockForUpdate()->get();
                $baixas = $this->consulta($cred, BoletoInterPorArquivo::BAIXA_A_ENVIAR)->lockForUpdate()->get();

                // O banco recusa vencimento passado. Vira `erro`: a rotina das mensalidades emite outro.
                [$novos, $vencidos] = $novos->partition(fn (Cobranca $c) => ! $this->venceu($c));
                foreach ($vencidos as $c) {
                    $c->update(['status' => 'erro', 'payload_gateway' => array_merge((array) $c->payload_gateway, [
                        'arquivo_situacao' => BoletoInterPorArquivo::NAO_ENVIAR,
                        'recusa' => ['motivo' => 'O vencimento passou antes de o arquivo ser enviado ao banco', 'em' => now()->toIso8601String()],
                    ])]);
                }
                if ($novos->isEmpty() && $baixas->isEmpty()) {
                    return null;
                }

                $config = (array) ($cred->config_json ?? []);
                $numero = max($ultimo + 1, (int) ($config['proximo_arquivo'] ?? 1));
                $conteudo = InterRemessa400::gerar(
                    ['conta' => (string) $config['conta'], 'conta_dv' => (string) $config['conta_dv'], 'empresa' => (string) $config['cedente_nome']],
                    $numero,
                    now(),
                    [
                        ...$novos->map(fn (Cobranca $c) => $this->registro($c, false))->values()->all(),
                        ...$baixas->map(fn (Cobranca $c) => $this->registro($c, true))->values()->all(),
                    ],
                );

                $nome = InterRemessa400::nome($numero);
                $destino = $this->pasta($cred).'/'.$nome;
                if (Storage::disk(self::DISCO)->exists($destino) || ! Storage::disk(self::DISCO)->put($destino, $conteudo)) {
                    throw new \RuntimeException("Não foi possível gravar o arquivo de envio {$nome}.");
                }
                $path = $destino;

                DB::table('payment_gateway_credentials')->where('id', $cred->id)->update(['cnab_ultimo_numero' => $numero]);
                $this->marcar($novos, BoletoInterPorArquivo::NO_ARQUIVO, $path, $numero);
                $this->marcar($baixas, BoletoInterPorArquivo::BAIXA_NO_ARQUIVO, null, $numero);

                return [
                    'nome' => $nome, 'path' => $path, 'boletos' => $novos->count(), 'baixas' => $baixas->count(),
                    'total_centavos' => (int) $novos->sum('valor_centavos'), 'vencidos' => $vencidos->count(),
                ];
            });
        } catch (\Throwable $e) {
            // Banco de dados desfeito: o arquivo não pode ficar para alguém enviar.
            if ($path !== null) {
                Storage::disk(self::DISCO)->delete($path);
            }
            throw $e;
        }
    }

    /** @return list<array{nome: string, gerado_em: string}> do mais novo para o mais antigo */
    public function arquivos(PaymentGatewayCredential $cred, int $limite = 24): array
    {
        $disco = Storage::disk(self::DISCO);
        $nomes = array_values(array_filter(
            array_map('basename', $disco->files($this->pasta($cred))),
            fn (string $n) => preg_match('/^CI400_001_\d{7}\.REM$/', $n) === 1
        ));
        rsort($nomes);

        return array_map(fn (string $n) => [
            'nome' => $n,
            'gerado_em' => Carbon::createFromTimestamp($disco->lastModified($this->pasta($cred).'/'.$n))->toIso8601String(),
        ], array_slice($nomes, 0, $limite));
    }

    /** Caminho do arquivo desta credencial, ou null se o nome não é de um arquivo dela. */
    public function caminho(PaymentGatewayCredential $cred, string $nome): ?string
    {
        if (preg_match('/^CI400_001_\d{7}\.REM$/', $nome) !== 1) {
            return null;
        }
        $path = $this->pasta($cred).'/'.$nome;

        return Storage::disk(self::DISCO)->exists($path) ? $path : null;
    }

    private function pasta(PaymentGatewayCredential $cred): string
    {
        return sprintf('cnab-remessas/biz-%d/cred-%d', (int) $cred->business_id, (int) $cred->id);
    }

    /** @return Builder<Cobranca> */
    private function consulta(PaymentGatewayCredential $cred, string $situacao): Builder
    {
        // SUPERADMIN: também roda em rotina sem sessão; empresa e credencial explícitas.
        return Cobranca::withoutGlobalScopes()
            ->where('business_id', $cred->business_id)
            ->where('payment_gateway_credential_id', $cred->id)
            ->where('tipo', 'boleto')
            ->where('payload_gateway->arquivo_situacao', $situacao)
            ->orderBy('id');
    }

    private function venceu(Cobranca $c): bool
    {
        return Carbon::parse((string) $c->getRawOriginal('vencimento'))->lt(Carbon::today());
    }

    /** @return array{baixa: bool, controle: string, nosso_numero: string, seu_numero: string, vencimento: string, valor_centavos: int, dias_limite: int, multa: float, juros: float, desconto_centavos: int, desconto_ate: ?string, documento: string, nome: string, endereco: string, uf: string, cep: string, mensagem: string} */
    private function registro(Cobranca $c, bool $baixa): array
    {
        $dados = (array) (((array) $c->payload_gateway)['arquivo_dados'] ?? []);

        return [
            'baixa' => $baixa,
            'controle' => (string) $c->gateway_external_id,
            'nosso_numero' => (string) $c->nosso_numero,
            'seu_numero' => 'OI'.$c->getKey(),
            'vencimento' => substr((string) $c->getRawOriginal('vencimento'), 0, 10),
            'valor_centavos' => (int) $c->valor_centavos,
            'dias_limite' => (int) ($dados['dias_limite'] ?? InterRemessa400::DIAS_LIMITE_MAXIMO),
            'multa' => (float) ($dados['multa'] ?? 0),
            'juros' => (float) ($dados['juros'] ?? 0),
            'desconto_centavos' => (int) ($dados['desconto_centavos'] ?? 0),
            'desconto_ate' => isset($dados['desconto_ate']) ? (string) $dados['desconto_ate'] : null,
            'documento' => (string) $c->payer_cpf_cnpj,
            'nome' => (string) $c->payer_name,
            'endereco' => (string) ($dados['endereco'] ?? ''),
            'uf' => (string) ($dados['uf'] ?? ''),
            'cep' => (string) ($dados['cep'] ?? ''),
            'mensagem' => (string) ($dados['mensagem'] ?? ''),
        ];
    }

    /** @param  \Illuminate\Support\Collection<int, Cobranca>  $cobrancas */
    private function marcar(\Illuminate\Support\Collection $cobrancas, string $situacao, ?string $path, int $numero): void
    {
        foreach ($cobrancas as $c) {
            $c->update(['payload_gateway' => array_merge((array) $c->payload_gateway, array_filter([
                'arquivo_situacao' => $situacao, 'arquivo_numero' => $numero, 'cnab_remessa_path' => $path,
            ]))]);
        }
    }
}

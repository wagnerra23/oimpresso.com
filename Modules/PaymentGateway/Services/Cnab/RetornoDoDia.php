<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Services\Cnab;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Storage;
use Modules\PaymentGateway\Models\CnabRetornoUpload;

/**
 * O arquivo de retorno do dia já foi lido? No banco por arquivo, o pagamento só aparece quando alguém aplica o
 * retorno: antes disso, quem pagou ontem ainda está em aberto aqui.
 *
 * O arquivo em que um pagamento não pôde ser aplicado também não conta: o cliente pagou e aqui ainda deve. Lido de
 * novo sem erro, passa a contar (US-FIN-103).
 *
 * Vale a data de gravação que o banco pôs no próprio arquivo (header). Reenviar um arquivo velho não conta.
 */
final class RetornoDoDia
{
    /** Começo do erro do envio quando o pagamento de um boleto não entrou. */
    public const PAGAMENTO_NAO_APLICADO = 'pagamento não aplicado, boleto';

    public function lido(int $businessId, int $credentialId, CarbonInterface $dia): bool
    {
        // SUPERADMIN: a régua roda em fila, sem sessão; empresa e credencial explícitas.
        $uploads = CnabRetornoUpload::query()->withoutGlobalScopes()
            ->where('business_id', $businessId)
            ->where('payment_gateway_credential_id', $credentialId)
            ->whereDate('processado_em', '>=', $dia->toDateString())
            ->orderByDesc('id')->limit(10)
            ->get(['id', 'arquivo_path', 'erros_json']);

        return $uploads->contains(fn (CnabRetornoUpload $u) => ! $this->naoLeu($u)
            && self::dataDoArquivo($this->header((string) $u->getAttribute('arquivo_path'))) === $dia->toDateString());
    }

    /** Data de gravação do header: CNAB 400 em 95-100 (DDMMAA), CNAB 240 em 144-151 (DDMMAAAA). */
    public static function dataDoArquivo(string $header): ?string
    {
        $linha = rtrim($header, "\r\n");
        [$texto, $formato] = strlen($linha) > 240 ? [substr($linha, 94, 6), '!dmy'] : [substr($linha, 143, 8), '!dmY'];
        if (! ctype_digit($texto)) {
            return null;
        }
        $data = \DateTimeImmutable::createFromFormat($formato, $texto);

        return $data === false ? null : $data->format('Y-m-d');
    }

    private function naoLeu(CnabRetornoUpload $u): bool
    {
        foreach ($u->errosArray() as $erro) {
            if (str_starts_with($erro, 'parse_error:') || str_starts_with($erro, 'arquivo_inexistente:') || str_starts_with($erro, self::PAGAMENTO_NAO_APLICADO)) {
                return true;
            }
        }

        return false;
    }

    private function header(string $path): string
    {
        $disco = Storage::disk('local');

        return $path !== '' && $disco->exists($path) ? (string) strtok((string) $disco->get($path), "\n") : '';
    }
}

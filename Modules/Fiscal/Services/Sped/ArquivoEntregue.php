<?php

declare(strict_types=1);

namespace Modules\Fiscal\Services\Sped;

use App\Support\BR\Cnpj;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Fiscal\Models\SpedEntregue;
use Modules\NfeBrasil\Support\CnpjDoEmitente;

/**
 * Guarda do EFD-ICMS/IPI entregue só o que o K280 precisa: os saldos e as correções que a Receita recebeu. Aceita o arquivo
 * de outro sistema. Guardar de novo o mesmo mês substitui (é o retificador). O texto do arquivo não fica guardado.
 */
class ArquivoEntregue
{
    public function guardar(int $businessId, string $conteudo, int $userId): SpedEntregue
    {
        $lido = self::ler($conteudo);
        $cnpj = Cnpj::documentoFiscal(CnpjDoEmitente::obrigatorio($businessId)); // o mesmo que vai no 0000
        if ($cnpj === '' || $lido['cnpj'] !== $cnpj) {
            throw new InvalidArgumentException('Este arquivo é de outro CNPJ. Escolha o arquivo entregue por esta empresa.');
        }

        return DB::transaction(function () use ($businessId, $lido, $conteudo, $userId): SpedEntregue {
            DB::table('business')->where('id', $businessId)->lockForUpdate()->value('id'); // dois envios ao mesmo tempo gravam um só

            return SpedEntregue::updateOrCreate(['business_id' => $businessId, 'competencia' => $lido['competencia']->toDateString()],
                ['sha256' => hash('sha256', $conteudo), 'saldos' => $lido['saldos'], 'correcoes' => $lido['correcoes'], 'guardado_por' => $userId]);
        });
    }

    /** @return array{cnpj:string,competencia:CarbonImmutable,saldos:?array<string,float>,correcoes:list<array{dia:string,chave:string,diferenca:float}>} */
    public static function ler(string $conteudo): array
    {
        if (! mb_check_encoding($conteudo, 'UTF-8')) {
            $conteudo = mb_convert_encoding($conteudo, 'UTF-8', 'ISO-8859-1'); // o arquivo do programa da Receita
        }
        $linhas = preg_split('/\r\n|\n/', $conteudo) ?: [];
        $abertura = explode('|', $linhas[0] ?? '');
        if (($abertura[1] ?? '') !== '0000' || preg_match('/^01\d{6}$/', $abertura[4] ?? '') !== 1 || preg_match('/^\d{8}$/', $abertura[5] ?? '') !== 1) {
            throw new InvalidArgumentException('Este não é um arquivo do SPED Fiscal (EFD ICMS/IPI) de um mês.');
        }
        $ini = self::dia($abertura[4]);
        if (self::dia($abertura[5])->toDateString() !== $ini->endOfMonth()->toDateString()) {
            throw new InvalidArgumentException('O arquivo não cobre o mês inteiro.');
        }
        $saldos = [];
        $correcoes = [];
        $fechado = $comSaldos = false;
        $numero = fn (?string $v): float => (float) str_replace(',', '.', (string) $v);
        foreach ($linhas as $l) {
            $c = explode('|', $l);
            $reg = $c[1] ?? '';
            if ($reg === 'K001') {
                $comSaldos = ($c[2] ?? '') === '0';
            } elseif ($reg === 'K200') {
                $k = "{$c[3]}|{$c[5]}|" . ($c[6] ?? '');
                $saldos[$k] = round(($saldos[$k] ?? 0.0) + $numero($c[4]), 3);
            } elseif ($reg === 'K280') {
                $correcoes[] = ['dia' => self::dia($c[2])->toDateString(), 'chave' => "{$c[3]}|{$c[6]}|" . ($c[7] ?? ''), 'diferenca' => round($numero($c[4]) - $numero($c[5]), 3)];
            } elseif ($reg === '9999') {
                $fechado = true;
                break; // depois dele vem a assinatura
            }
        }
        if (! $fechado) {
            throw new InvalidArgumentException('O arquivo está incompleto: falta o encerramento.');
        }

        return ['cnpj' => Cnpj::documentoFiscal($abertura[7] ?? ''), 'competencia' => $ini, 'saldos' => $comSaldos ? $saldos : null, 'correcoes' => $correcoes];
    }

    private static function dia(string $dma): CarbonImmutable
    {
        if (preg_match('/^(\d{2})(\d{2})(\d{4})$/', $dma, $p) !== 1 || ! checkdate((int) $p[2], (int) $p[1], (int) $p[3])) {
            throw new InvalidArgumentException('O arquivo tem uma data que não existe.');
        }

        return CarbonImmutable::create((int) $p[3], (int) $p[2], (int) $p[1])->startOfDay();
    }
}

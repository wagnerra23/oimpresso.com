<?php

declare(strict_types=1);

namespace Modules\Fiscal\Services\Sped;

use App\Support\BR\Cnpj;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Fiscal\Models\SpedEntregue;
use Modules\NfeBrasil\Support\CnpjDoEmitente;

/**
 * Guarda do EFD-ICMS/IPI entregue só o que o K280 precisa: os saldos e as correções que a Receita recebeu. Aceita o arquivo
 * de outro sistema. Guardar de novo o mesmo mês substitui (é o retificador), com confirmação. O texto do arquivo não fica guardado.
 */
class ArquivoEntregue
{
    /**
     * Recusa com InvalidArgumentException o arquivo que não serve ou que não é do mês aberto na tela. Com DomainException,
     * pede confirmação: o mês já tem outro arquivo guardado.
     */
    public function guardar(int $businessId, string $conteudo, int $userId, CarbonImmutable $mes, bool $substituir = false): SpedEntregue
    {
        $lido = self::ler($conteudo);
        $cnpj = Cnpj::documentoFiscal(CnpjDoEmitente::obrigatorio($businessId)); // o mesmo que vai no 0000
        if ($cnpj === '' || $lido['cnpj'] !== $cnpj) {
            throw new InvalidArgumentException('Este arquivo é de outro CNPJ. Escolha o arquivo entregue por esta empresa.');
        }
        $doArquivo = $lido['competencia']->format('m/Y');
        if ($doArquivo !== $mes->format('m/Y')) {
            throw new InvalidArgumentException("Este arquivo é de {$doArquivo}, e o mês aberto é {$mes->format('m/Y')}. Nada foi guardado.");
        }

        return DB::transaction(function () use ($businessId, $lido, $conteudo, $userId, $substituir, $doArquivo): SpedEntregue {
            DB::table('business')->where('id', $businessId)->lockForUpdate()->value('id'); // dois envios ao mesmo tempo gravam um só
            $sha = hash('sha256', $conteudo);
            $guardado = SpedEntregue::where('business_id', $businessId)->where('competencia', $lido['competencia']->toDateString())->first();
            if ($guardado !== null && $guardado->sha256 !== $sha && ! $substituir) {
                throw new DomainException("Já há outro arquivo de {$doArquivo} guardado. Troque só se este for o último que a Receita recebeu.");
            }

            return SpedEntregue::updateOrCreate(['business_id' => $businessId, 'competencia' => $lido['competencia']->toDateString()],
                ['sha256' => $sha, 'saldos' => $lido['saldos'], 'correcoes' => $lido['correcoes'], 'guardado_por' => $userId]);
        });
    }

    /** A pessoa de cada saldo vai como `P-documento`, lida do 0150; a que está sem documento vai como `?código`. @return array{cnpj:string,competencia:CarbonImmutable,saldos:?array<string,float>,correcoes:list<array{dia:string,chave:string,diferenca:float}>} */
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
        $correcoes = $documentos = [];
        $fechado = $comSaldos = false;
        $numero = fn (?string $v): float => (float) str_replace(',', '.', (string) $v);
        foreach ($linhas as $l) {
            $c = explode('|', $l);
            $reg = $c[1] ?? '';
            if ($reg === '0150') {
                $documentos[$c[2] ?? ''] = Cnpj::documentoFiscal(($c[5] ?? '') ?: ($c[6] ?? ''));
            } elseif ($reg === 'K001') {
                $comSaldos = ($c[2] ?? '') === '0';
            } elseif ($reg === 'K200') {
                $k = "{$c[3]}|{$c[5]}|" . self::pessoa($c[6] ?? '', $documentos);
                $saldos[$k] = round(($saldos[$k] ?? 0.0) + $numero($c[4]), 3);
            } elseif ($reg === 'K280') {
                $correcoes[] = ['dia' => self::dia($c[2])->toDateString(), 'chave' => "{$c[3]}|{$c[6]}|" . self::pessoa($c[7] ?? '', $documentos), 'diferenca' => round($numero($c[4]) - $numero($c[5]), 3)];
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

    /** Cada sistema dá o seu código ao participante; o que não muda é o CPF ou CNPJ. @param array<int|string,string> $documentos */
    private static function pessoa(string $codigo, array $documentos): string
    {
        $documento = $documentos[$codigo] ?? '';

        return $codigo === '' ? '' : (in_array(strlen($documento), [11, 14], true) ? "P-{$documento}" : "?{$codigo}");
    }

    private static function dia(string $dma): CarbonImmutable
    {
        if (preg_match('/^(\d{2})(\d{2})(\d{4})$/', $dma, $p) !== 1 || ! checkdate((int) $p[2], (int) $p[1], (int) $p[3])) {
            throw new InvalidArgumentException('O arquivo tem uma data que não existe.');
        }

        return CarbonImmutable::create((int) $p[3], (int) $p[2], (int) $p[1])->startOfDay();
    }
}

<?php

declare(strict_types=1);

namespace Modules\NFSe\Services;

use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Services\CertificadoService;
use Modules\NfeBrasil\Support\OndeResolver;
use Modules\NFSe\Models\NfseEmissao;

/**
 * A NFS-e que não saiu diz o motivo e traz o botão que resolve, como a NF-e ({@see \Modules\NfeBrasil\Support\RecusaDaNota}):
 * o certificado antes de mandar para a fila (UC-NFSEM-21) e, na lista do Fiscal, a nota já recusada (UC-FNFSE-22). Só lê.
 */
final class SaidaDaNfseRecusada
{
    public function __construct(private readonly CertificadoService $certificados) {}

    /**
     * Sem certificado que assine, a nota entrava na fila, a tela dizia "enviada" e a recusa só aparecia no Fiscal.
     *
     * @return array{error:string,message:string,acao:array{label:string,url:string}}|null nulo = o certificado serve
     */
    public function doCertificado(int $businessId): ?array
    {
        $recusa = fn (string $texto): array => ['error' => 'certificado_indisponivel', 'message' => $texto, 'acao' => OndeResolver::certificado()];
        $certificado = $this->certificados->certificadoAtivo($businessId);
        if ($certificado === null) {
            return $recusa('A empresa está sem certificado digital válido no sistema. Envie o certificado A1 e emita de novo.');
        }
        if ($certificado->valido_ate->format('Y-m-d') < now()->toDateString()) {
            return $recusa('O certificado digital da empresa venceu. Envie o certificado novo e emita de novo.');
        }

        return null;
    }

    /**
     * O que fazer com a nota recusada da lista: o texto, o botão que resolve e, se ela veio de uma venda, onde emitir de novo.
     *
     * @return array{texto:string,acao:array<string,mixed>|null,deNovo:array{label:string,url:string}|null}|null nulo = a nota não foi recusada
     */
    public function daNota(NfseEmissao $nota): ?array
    {
        if (! $nota->isErro()) {
            return null;
        }
        $m = trim((string) $nota->erro_mensagem);
        $tem = fn (string $padrao): bool => preg_match("~{$padrao}~iu", $m) === 1;
        $venda = (int) $nota->transaction_id;
        $cliente = $venda > 0 ? (int) DB::table('transactions')->where('business_id', $nota->business_id)->where('id', $venda)->value('contact_id') : 0;

        [$texto, $acao] = match (true) {
            $tem('loja com outro CNPJ') => [$m, OndeResolver::lojas()],
            $tem('certificado A1|sem certificado') => ['A empresa estava sem certificado digital válido quando a nota foi enviada. Envie o certificado A1 e emita de novo.', OndeResolver::certificado()],
            $tem('c[oó]digo de servi[cç]o') => ['A prefeitura não aceita este código de serviço para a sua empresa. Confira o código e emita de novo.', OndeResolver::nfse()],
            $tem('valor do ISS inv') => ['O ISS não confere com o da prefeitura. Confira a alíquota do serviço e emita de novo.', OndeResolver::nfse()],
            $tem('al[ií]quota do Simples|n[aã]o (foi )?configurad') => [$m, OndeResolver::nfse()],
            $tem('tomador inv') => ['O CPF ou CNPJ do cliente está errado. Confira no cadastro e emita de novo.', $cliente > 0 ? OndeResolver::cliente($cliente) : null],
            $tem('n[aã]o autorizado para emiss') => ['A prefeitura ainda não liberou a sua empresa para emitir nota de serviço. Peça a liberação na prefeitura e emita de novo.', null],
            default => [$m !== '' ? $m : 'A prefeitura recusou a nota e não disse o motivo.', OndeResolver::equipe("A NFS-e {$nota->rps_numero} não saiu. O sistema disse: {$m}")],
        };

        return ['texto' => $texto, 'acao' => $acao, 'deNovo' => $venda > 0 ? ['label' => 'Emitir de novo pela venda', 'url' => OndeResolver::venda($venda)['url']] : null];
    }
}

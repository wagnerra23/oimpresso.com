<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Acoes;

use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Fontes\CertificadoVencendoFonte;
use Modules\Forja\Services\Motor\Recados\ContadorDaEmpresa;

/**
 * Fiscal · `renovar_certificado`: recado ao CONTADOR com o certificado digital A1 que vence (ou já
 * venceu) e a data, pedindo ajuda com a renovação.
 *
 * O certificado é relido na hora de preparar ({@see CertificadoVencendoFonte::situacao}, a mesma regra
 * da fonte): desativado, apagado ou já renovado (outro ativo com validade maior) = nada a mandar. O
 * contador é inferido do cadastro da empresa ({@see ContadorDaEmpresa}); sem contador com celular, o
 * cartão diz como cadastrar e nada sai. Renovar o certificado e subir o arquivo novo continuam com o
 * dono e o contador: o motor não toca no certificado nem em nada da SEFAZ.
 */
final class AvisarContadorCertificadoAcao extends RecadoDoGerente
{
    public const ACAO = 'renovar_certificado';

    public const SEM_CONTADOR = 'Não achei o contador no cadastro: cadastre-o como parceiro com "contador" ou "contabilidade" no nome e com celular.';

    public function __construct(
        private readonly CertificadoVencendoFonte $certificados,
        private readonly ContadorDaEmpresa $contador,
    ) {}

    public function acaoTipo(): string
    {
        return self::ACAO;
    }

    public function preparar(int $businessId, Tarefa $t): array
    {
        $exp = (array) $t->explicacao;
        $cert = $this->certificados->situacao($businessId, (int) ($exp['certificado_id'] ?? 0));
        if ($cert === null || $cert['renovado']) {
            return $this->dispensada('dispensada', 'O certificado já foi renovado ou não está mais ativo.');
        }
        $contador = $this->contador->achar($businessId);
        if ($contador === null) {
            return $this->dispensada('sem_destinatario', self::SEM_CONTADOR);
        }

        $hoje = CarbonImmutable::now('America/Sao_Paulo')->startOfDay();
        $vencido = $cert['valido_ate'] < $hoje->toDateString();
        $doCnpj = $cert['cnpj_titular'] !== null ? ' (CNPJ '.$cert['cnpj_titular'].')' : '';
        $corpo = 'O certificado digital A1 da empresa'.$doCnpj.($vencido ? ' venceu em ' : ' vence em ').self::data($cert['valido_ate']).'.'
            ."\n".($vencido
                ? 'Você pode nos ajudar com a renovação? Sem ele não conseguimos emitir as notas.'
                : 'Você pode nos ajudar com a renovação antes dessa data? Sem ele não conseguimos emitir as notas.');

        return $this->pronto($businessId, $t, $contador, $corpo, [
            'certificado_id'   => $cert['certificado_id'],
            'valido_ate'       => $cert['valido_ate'],
            'cnpj_titular'     => $cert['cnpj_titular'],
            'contador_id'      => $contador['id'],
            'outros_contadores' => $contador['outros'],
        ], 'contador');
    }
}

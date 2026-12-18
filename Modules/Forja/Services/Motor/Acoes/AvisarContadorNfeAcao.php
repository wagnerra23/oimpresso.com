<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Acoes;

use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Fontes\NfeRejeitadaFonte;
use Modules\Forja\Services\Motor\Recados\ContadorDaEmpresa;

/**
 * Fiscal · `corrigir_nfe_rejeitada`: recado ao CONTADOR com a rejeição da nota explicada em palavras
 * simples e o caminho que costuma resolver, pedindo orientação.
 *
 * A nota é relida na hora de preparar ({@see NfeRejeitadaFonte::situacao}, a mesma regra do `medir`):
 * autorizada ou substituída por uma autorizada da mesma venda = nada a mandar. O contador é inferido do
 * cadastro ({@see ContadorDaEmpresa}). O caminho da correção sai de uma tabela pequena de códigos da
 * SEFAZ ({@see self::CAMINHOS}); código fora dela recebe o caminho geral.
 *
 * Esta classe NUNCA retransmite nem fala com a SEFAZ. Etapa 5 da tela única da Jana: com a chave da
 * empresa `janaSimCorrigirNfe` ligada e a causa da recusa já resolvível (erro no envio, ou o cadastro
 * mudou depois da rejeição), o cartão vira "retransmitir" ({@see RetransmitirNfeAcao}); senão segue
 * este recado, com o porquê em `campos.sem_retransmissao`. O motor não corrige cadastro.
 */
final class AvisarContadorNfeAcao extends RecadoDoGerente
{
    public const ACAO = 'corrigir_nfe_rejeitada';

    /** Código da SEFAZ (cStat) => o que costuma resolver, em palavras simples. */
    public const CAMINHOS = [
        204 => 'já existe uma nota com este número na SEFAZ: consultar a situação dela antes de emitir de novo, para não duplicar',
        539 => 'já existe uma nota com este número na SEFAZ: consultar a situação dela antes de emitir de novo, para não duplicar',
        215 => 'algum campo está fora do padrão da SEFAZ, quase sempre no cadastro do cliente ou do produto',
        225 => 'algum campo está fora do padrão da SEFAZ, quase sempre no cadastro do cliente ou do produto',
        209 => 'a inscrição estadual da empresa está errada no cadastro',
        210 => 'a inscrição estadual do cliente está errada no cadastro',
        233 => 'a inscrição estadual do cliente não existe na SEFAZ: conferir com o cliente',
        301 => 'uso denegado por pendência fiscal da empresa na SEFAZ: a nota não se corrige, a pendência precisa ser regularizada',
        302 => 'uso denegado por pendência fiscal do cliente na SEFAZ: a nota não se corrige, o cliente precisa regularizar',
        778 => 'o NCM de algum produto não existe na tabela da Receita: corrigir o NCM no cadastro do produto',
    ];

    public const CAMINHO_GERAL = 'conferir o motivo acima e corrigir o cadastro (cliente, produto ou tributação) antes de emitir de novo';

    public const CAMINHO_ENVIO = 'a nota não chegou à SEFAZ: conferir a internet e o certificado digital e emitir de novo';

    private const ROTULOS = ['nfe' => 'NF-e', 'nfce' => 'NFC-e', 'nfse' => 'NFS-e'];

    public function __construct(
        private readonly NfeRejeitadaFonte $notas,
        private readonly ContadorDaEmpresa $contador,
    ) {}

    public function acaoTipo(): string
    {
        return self::ACAO;
    }

    public function preparar(int $businessId, Tarefa $t): array
    {
        $exp = (array) $t->explicacao;
        $tabela = (string) ($exp['tabela'] ?? '');
        $id = (int) ($exp['emissao_id'] ?? 0);
        $s = $this->notas->situacao($businessId, $tabela, $id, isset($exp['transaction_id']) ? (int) $exp['transaction_id'] : 0);
        if ($s === null || $s['corrigida']) {
            return $this->dispensada('dispensada', 'A nota já foi autorizada (ou não está mais nesta empresa).');
        }
        $semRetransmissao = null;
        if (RetransmitirNfeAcao::ligadaNaEmpresa($businessId)) {
            $re = app(RetransmitirNfeAcao::class)->preparar($businessId, $t);
            if (($re['status'] ?? null) === 'pronto') {
                return $re;
            }
            $semRetransmissao = (string) ($re['motivo'] ?? '');
        }
        $contador = $this->contador->achar($businessId);
        if ($contador === null) {
            return $this->dispensada('sem_destinatario', AvisarContadorCertificadoAcao::SEM_CONTADOR);
        }

        $rotulo = self::ROTULOS[(string) ($exp['tipo'] ?? 'nfe')] ?? 'nota';
        $numero = trim((string) ($exp['numero'] ?? ''));
        $valor = round((float) ($exp['valor'] ?? 0), 2);
        $cstat = isset($exp['cstat']) && (string) $exp['cstat'] !== '' ? (string) $exp['cstat'] : null;
        $motivo = self::motivo(isset($exp['motivo']) ? (string) $exp['motivo'] : null);
        $caminho = self::caminho((string) ($s['status'] ?? $exp['status'] ?? ''), $cstat);

        $nota = 'A '.$rotulo.($numero !== '' ? ' nº '.$numero : '').($valor > 0 ? ', de '.self::rs($valor).',' : '');
        $corpo = (($s['status'] ?? null) === 'erro_envio'
                ? $nota.' não foi autorizada: deu erro no envio à SEFAZ.'
                : $nota.' foi rejeitada pela SEFAZ'.($cstat !== null ? ' (código '.$cstat.')' : '').($motivo !== '' ? ': '.$motivo : '').'.')
            ."\n".'O que costuma resolver: '.$caminho.'.'
            ."\n".'Você pode conferir e nos orientar? Depois corrigimos e emitimos de novo por aqui.';

        return $this->pronto($businessId, $t, $contador, $corpo, [
            'tabela'            => $tabela,
            'emissao_id'        => $id,
            'numero'            => $numero,
            'valor'             => $valor,
            'cstat'             => $cstat,
            'status'            => $s['status'],
            'caminho'           => $caminho,
            'contador_id'       => $contador['id'],
            'outros_contadores' => $contador['outros'],
        ] + ($semRetransmissao !== null ? ['sem_retransmissao' => $semRetransmissao] : []), 'contador');
    }

    /** O caminho da correção pelo status da emissão e o código da SEFAZ. */
    public static function caminho(string $status, ?string $cstat): string
    {
        if ($status === 'erro_envio') {
            return self::CAMINHO_ENVIO;
        }

        return $cstat !== null && ctype_digit($cstat) ? (self::CAMINHOS[(int) $cstat] ?? self::CAMINHO_GERAL) : self::CAMINHO_GERAL;
    }

    /** O motivo da SEFAZ numa linha, sem o "Rejeição:" do começo e sem ponto final, até 160 caracteres. */
    private static function motivo(?string $motivo): string
    {
        $m = trim((string) preg_replace('/\s+/u', ' ', (string) $motivo));
        $m = trim((string) preg_replace('/^rejei[cç][aã]o\s*:\s*/iu', '', $m));

        return rtrim(mb_substr($m, 0, 160), ' .');
    }
}

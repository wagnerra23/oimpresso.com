<?php

namespace Modules\NFSe\DTO;

use Carbon\Carbon;

final class NfseEmissaoPayload
{
    public function __construct(
        public readonly int     $businessId,
        public readonly string  $rpsNumero,
        public readonly Carbon  $competencia,
        public readonly string  $tomadorNome,
        public readonly ?string $tomadorCnpj,
        public readonly ?string $tomadorCpf,
        public readonly ?string $tomadorEmail,
        public readonly string  $descricao,
        public readonly string  $lc116Codigo,
        public readonly float   $valorServicos,
        public readonly float   $aliquotaIss,
        public readonly bool    $issRetido = false,
        public readonly ?string $certPfxBase64 = null,
        public readonly ?string $certSenha = null,
        public readonly string  $ambiente = 'homologacao',
        public readonly string  $municipioIbge = '4218707',
        public readonly ?string $prestadorCnpj = null,
        public readonly ?string $prestadorIm = null,
        public readonly ?int    $transactionId = null,
        // R-NFSE-003 — retenções federais (Lei 10.833/2003 arts. 30–32), em centavos,
        // calculadas pelo RetencoesNfseService do NfeBrasil na montagem do payload.
        public readonly bool    $retencaoFederalSujeito = false,
        public readonly int     $retPisCentavos = 0,
        public readonly int     $retCofinsCentavos = 0,
        public readonly int     $retCsllCentavos = 0,
        // R-NFSE-005 — DPS em XML: série numérica (TSSerieDPS, até 5 dígitos) e regime do
        // prestador (`nfe_business_configs.regime`), que vira `regTrib/opSimpNac`.
        public readonly string  $serieDps = '1',
        public readonly ?string $regimePrestador = null,
        // R-NFSE-006 — código de tributação nacional (item + subitem + desdobro, 6 dígitos).
        // Null = o subitem tem um desdobro só e a tabela resolve.
        public readonly ?string $cTribNac = null,
        // Leiaute RTC: NBS do serviço (cServ/cNBS) e classificação do IBS/CBS (grupo IBSCBS).
        public readonly ?string $cNbs = null,
        public readonly ?string $ibsCbsCst = null,
        public readonly ?string $ibsCbsClassTrib = null,
        public readonly ?string $ibsCbsIndOp = null,
        // Alíquota efetiva do Simples (%, ex.: '6.00') → `totTrib/pTotTribSN` do optante ME/EPP.
        public readonly ?string $aliquotaSimplesNacional = null,
        // Cidade onde o serviço foi feito (IBGE), quando não é a da empresa. Decide onde o ISS é devido
        // nos serviços da LC 116/2003, art. 3º; a conta é da Sefin. Null = a cidade da empresa.
        public readonly ?string $municipioPrestacao = null,
        // Troca de uma nota errada por esta (grupo `subst`): a linha, a chave e o motivo da que sai.
        public readonly ?int    $substituiId = null,
        public readonly ?string $substituiChave = null,
        public readonly ?string $substituiCodigo = null,
        public readonly ?string $substituiMotivo = null,
        // Retenção de INSS (Lei 8.212/1991, art. 31) e de imposto de renda (RIR/2018, arts. 714 e 716), em centavos.
        public readonly int     $retInssCentavos = 0,
        public readonly int     $retIrrfCentavos = 0,
        // Material que sai da base do ISS nos subitens 7.02 e 7.05 (LC 116/2003, art. 7º, § 2º, I), em centavos.
        public readonly int     $deducaoCentavos = 0,
        /** @var array{cno?:string,cep?:string,endereco?:string,numero?:string,bairro?:string}|null dados da obra (grupo `obra`) */
        public readonly ?array  $obra = null,
        /** @var array<string,mixed>|null o que quem emitiu marcou, para a nota que substituir esta */
        public readonly ?array  $declarado = null,
        // Simples acima do sublimite (CRT 2): o ISS sai do DAS e é pago por fora (LC 123/2006, art. 20, § 1º).
        public readonly bool    $issForaDoSimples = false,
        // A venda sai em mais de uma NFS-e, uma por código: só então o código entra na chave.
        public readonly bool    $umaPorCodigo = false,
    ) {}

    /**
     * O job que estava na fila antes de o campo existir volta sem ele, e ler um campo sem valor derruba o envio.
     *
     * @param array<string,mixed> $data
     */
    public function __unserialize(array $data): void
    {
        foreach ($data + ['issForaDoSimples' => false, 'umaPorCodigo' => false] as $campo => $valor) {
            $this->{$campo} = $valor;
        }
    }

    public function substituindo(int $id, string $chave, string $codigo, string $motivo): self
    {
        return new self(...array_merge(get_object_vars($this), [
            'substituiId' => $id, 'substituiChave' => $chave, 'substituiCodigo' => $codigo, 'substituiMotivo' => $motivo,
        ]));
    }

    /**
     * Mesma nota com o número da DPS definitivo. O número sai do id da `nfse_emissoes`
     * (único, sequencial, sem zero à esquerda — TSNumDPS `[1-9][0-9]{0,14}`), que só
     * existe depois de gravar a emissão.
     */
    public function comNumeroDps(string $numero): self
    {
        return new self(...array_merge(get_object_vars($this), ['rpsNumero' => $numero]));
    }

    /**
     * Mesma nota sem o certificado. É o que vai para a fila: o EmitirNfseJob é serializado
     * em `jobs`/`failed_jobs` quando a fila é banco, e o PFX e a senha decifrados não podem
     * ficar ali (lote 2, PR 2.3). O NfseEmissaoService resolve o certificado pelo
     * business_id na hora de enviar.
     */
    public function semCertificado(): self
    {
        return new self(...array_merge(get_object_vars($this), ['certPfxBase64' => null, 'certSenha' => null]));
    }

    /** Mesma nota com o certificado resolvido na hora do envio. */
    public function comCertificado(string $pfxBase64, string $senha): self
    {
        return new self(...array_merge(get_object_vars($this), ['certPfxBase64' => $pfxBase64, 'certSenha' => $senha]));
    }

    public function retencaoFederalCentavos(): int
    {
        return $this->retPisCentavos + $this->retCofinsCentavos + $this->retCsllCentavos;
    }

    public function valorIss(): float
    {
        if ($this->issRetido) {
            return 0.0;
        }
        return round($this->baseDoIss() * $this->aliquotaIss, 2);
    }

    /** Valor do serviço menos o material que a lei tira da base do ISS. */
    public function baseDoIss(): float
    {
        return $this->deducaoCentavos === 0 ? $this->valorServicos : round($this->valorServicos - $this->deducaoCentavos / 100, 2);
    }

    /** ISS que o tomador retém (US-FIN-072). 0 quando o ISS não é retido. */
    public function valorIssRetido(): float
    {
        return $this->issRetido ? round($this->baseDoIss() * $this->aliquotaIss, 2) : 0.0;
    }

    /**
     * Com venda, a chave leva a venda: duas vendas iguais do mesmo cliente no mês são duas notas.
     */
    public function idempotencyKey(): string
    {
        return $this->chave($this->transactionId !== null ? ["venda-{$this->transactionId}"] : []);
    }

    /**
     * A chave como era até 2026-12, sem a venda. Só para achar a linha gravada antes da mudança: a
     * nota que estava na fila (ou em `erro`) na hora da troca não pode virar uma segunda.
     */
    public function idempotencyKeyAnterior(): string
    {
        return $this->chave([]);
    }

    /** @param list<string> $extra */
    private function chave(array $extra): string
    {
        return hash('sha256', implode('|', [
            $this->businessId,
            $this->tomadorCnpj ?? $this->tomadorCpf,
            $this->valorServicos,
            $this->descricao,
            $this->competencia->format('Y-m'),
            // Só entra quando marcado: nota sem a marcação mantém a chave de antes.
            ...($this->retencaoFederalSujeito ? ['ret-fed'] : []),
            // Idem: INSS, imposto de renda, material e obra só mudam a chave quando declarados.
            ...($this->declarado !== null ? ['decl-' . json_encode($this->declarado)] : []),
            // A que substitui é outro documento, mesmo com os dados iguais aos da antiga.
            ...($this->substituiChave !== null ? ["subst-{$this->substituiChave}"] : []),
            // Dois serviços iguais no nome, na quantidade e no valor são duas notas quando o código é outro.
            ...($this->umaPorCodigo ? ["lc116-{$this->lc116Codigo}"] : []),
            ...$extra,
        ]));
    }
}

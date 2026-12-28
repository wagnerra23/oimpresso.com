<?php

declare(strict_types=1);

namespace Modules\Fisio\Services\Pacotes;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Fisio\Entities\Pacote;
use Modules\Fisio\Entities\PacoteLancamento;
use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Exceptions\PacoteIndisponivelException;

/**
 * Sessões do pacote (US-FISIO-020, etapa F3 §3.4.2). Único caminho de escrita no ledger:
 * o saldo é sempre a soma dos lançamentos e a correção é lançamento inverso.
 *
 * Não toca em dinheiro. O preço do pacote é da venda do núcleo; quem liga a venda ao pacote
 * é a US-FISIO-022. A Agenda (lote 3) chama `consumir()` com `ref = agendamento:<id>`.
 */
final class SaldoDoPacote
{
    /** Crédito de renovação: `ref = venda:<transaction_id>` (US-FISIO-022). */
    public const REF_VENDA = 'venda:';

    public const REF_VENDA_CANCELADA = 'venda_cancelada:';

    /** Resultado de `receberVenda()`. */
    public const VENDA_LIGADA = 'ligada';

    public const VENDA_RENOVOU = 'renovou';

    public const VENDA_JA_RECEBIDA = 'ja_recebida';

    public const VENDA_SEM_SESSOES = 'sem_sessoes';

    public function abrir(Patient $paciente, string $titulo, int $sessoes, ?string $validade, ?int $porSemana, int $userId, ?int $produtoId = null): Pacote
    {
        if ($sessoes < 1) {
            throw new \InvalidArgumentException('Pacote precisa de ao menos 1 sessão.');
        }

        return DB::transaction(function () use ($paciente, $titulo, $sessoes, $validade, $porSemana, $userId, $produtoId) {
            $pacote = Pacote::create([
                'business_id' => $paciente->business_id,
                'patient_id' => $paciente->id,
                'title' => $titulo,
                'sessions_total' => $sessoes,
                'sessions_per_week' => $porSemana,
                'valid_until' => $validade,
                'product_id' => $produtoId,
                'status' => Pacote::STATUS_ATIVO,
                'created_by' => $userId,
            ]);
            $this->lancar($pacote, PacoteLancamento::CREDITO, $sessoes, $userId, 'abertura');

            return $pacote;
        });
    }

    public function saldo(Pacote $pacote): int
    {
        return (int) $this->doPacote($pacote)->sum('sessions');
    }

    /** Sessões contratadas: abertura + renovações, menos as tiradas por venda cancelada. */
    public function contratadas(Pacote $pacote): int
    {
        $creditos = (int) $this->doPacote($pacote)->where('kind', PacoteLancamento::CREDITO)->sum('sessions');
        $tiradas = (int) $this->doPacote($pacote)->where('kind', PacoteLancamento::ESTORNO)
            ->where('ref', 'like', self::REF_VENDA_CANCELADA.'%')->sum('sessions');

        return $creditos + $tiradas;
    }

    /** Sessões usadas: débitos menos os devolvidos. `contratadas - usadas = saldo`. */
    public function usadas(Pacote $pacote): int
    {
        $debitos = (int) $this->doPacote($pacote)->where('kind', PacoteLancamento::DEBITO)->sum('sessions');
        $devolvidas = (int) $this->doPacote($pacote)->where('kind', PacoteLancamento::ESTORNO)
            ->where('ref', 'like', 'estorno:%')->sum('sessions');

        return -$debitos - $devolvidas;
    }

    /**
     * Vendas do núcleo que pagam o pacote: a que o vendeu e as de renovação (ledger).
     *
     * @return list<int>
     */
    public function vendas(Pacote $pacote): array
    {
        $renovacoes = $this->doPacote($pacote)->where('kind', PacoteLancamento::CREDITO)
            ->where('ref', 'like', self::REF_VENDA.'%')->orderBy('id')->pluck('ref')
            ->map(fn ($r) => (int) substr((string) $r, strlen(self::REF_VENDA)))->all();

        return array_values(array_unique(array_filter(
            array_merge($pacote->transaction_id !== null ? [(int) $pacote->transaction_id] : [], $renovacoes),
            fn (int $id) => $id > 0,
        )));
    }

    /** Validade efetiva: a última extensão registrada, senão a inicial. */
    public function validade(Pacote $pacote): ?Carbon
    {
        $extensao = $this->doPacote($pacote)
            ->where('kind', PacoteLancamento::EXTENSAO)->orderByDesc('id')->value('valid_until');

        return $extensao !== null ? Carbon::parse($extensao) : $pacote->valid_until;
    }

    /** Debita 1 sessão. Mesmo `ref` não debita duas vezes enquanto o débito não foi estornado. */
    public function consumir(Pacote $pacote, int $userId, ?string $ref = null, ?string $nota = null): PacoteLancamento
    {
        return DB::transaction(function () use ($pacote, $userId, $ref, $nota) {
            $pacote = Pacote::whereKey($pacote->id)->where('business_id', $pacote->business_id)->lockForUpdate()->firstOrFail();

            if ($ref !== null && ($existente = $this->debitoVigente($pacote, $ref)) !== null) {
                return $existente;
            }
            if ($pacote->status !== Pacote::STATUS_ATIVO) {
                throw PacoteIndisponivelException::encerrado();
            }
            $validade = $this->validade($pacote);
            if ($validade !== null && $validade->copy()->endOfDay()->isPast()) {
                throw PacoteIndisponivelException::vencido($validade->format('d/m/Y'));
            }
            if ($this->saldo($pacote) < 1) {
                throw PacoteIndisponivelException::semSaldo();
            }

            return $this->lancar($pacote, PacoteLancamento::DEBITO, -1, $userId, $ref, $nota);
        });
    }

    public function estornar(PacoteLancamento $debito, int $userId, string $motivo): PacoteLancamento
    {
        return DB::transaction(function () use ($debito, $userId, $motivo) {
            $pacote = Pacote::whereKey($debito->package_id)->where('business_id', $debito->business_id)->lockForUpdate()->firstOrFail();
            $jaEstornado = $this->doPacote($pacote)
                ->where('ref', 'estorno:'.$debito->id)->exists();
            if ($debito->kind !== PacoteLancamento::DEBITO || $jaEstornado) {
                throw PacoteIndisponivelException::estornoInvalido();
            }

            return $this->lancar($pacote, PacoteLancamento::ESTORNO, 1, $userId, 'estorno:'.$debito->id, $motivo);
        });
    }

    public function estender(Pacote $pacote, string $novaValidade, int $userId, string $motivo): PacoteLancamento
    {
        return $this->lancar($pacote, PacoteLancamento::EXTENSAO, 0, $userId, 'manual', $motivo, $novaValidade);
    }

    /**
     * Liga a venda do núcleo ao pacote (US-FISIO-022). Grava só o id: o valor, o título e a
     * nota continuam na venda, no Financeiro e no NFSe. Uma venda paga um pacote só, e um
     * pacote já ligado não troca de venda.
     */
    public function ligarVenda(Pacote $pacote, int $transactionId): void
    {
        DB::transaction(function () use ($pacote, $transactionId): void {
            $p = Pacote::whereKey($pacote->id)->where('business_id', $pacote->business_id)->lockForUpdate()->firstOrFail();
            $outro = Pacote::query()->where('business_id', $p->business_id)
                ->where('transaction_id', $transactionId)->whereKeyNot($p->id)->exists();
            if ($p->transaction_id !== null || $outro) {
                throw PacoteIndisponivelException::vendaJaLigada();
            }
            $p->update(['transaction_id' => $transactionId]);
        });
    }

    /**
     * Venda finalizada que veio do botão do pacote (`origem = fisio_pacote:<id>`, US-FISIO-022).
     *
     * - Pacote ainda sem venda: a venda passa a ser a dele (vender). As sessões já entraram na
     *   abertura, então nada é creditado.
     * - Pacote com venda: é renovação, e `$sessoes` entram no saldo como crédito com
     *   `ref = venda:<id>`.
     *
     * Idempotente: a mesma venda de novo devolve VENDA_JA_RECEBIDA sem lançar nada. Grava só
     * ids e sessões; valor, título e nota são da venda, do Financeiro e do NFSe.
     *
     * @throws PacoteIndisponivelException pacote encerrado, ou venda que já paga outro pacote
     */
    public function receberVenda(Pacote $pacote, int $transactionId, int $sessoes, int $userId): string
    {
        return DB::transaction(function () use ($pacote, $transactionId, $sessoes, $userId): string {
            $p = Pacote::whereKey($pacote->id)->where('business_id', $pacote->business_id)->lockForUpdate()->firstOrFail();
            if ($p->transaction_id === $transactionId || $this->doPacote($p)->where('ref', self::REF_VENDA.$transactionId)->exists()) {
                return self::VENDA_JA_RECEBIDA;
            }
            $outro = Pacote::query()->where('business_id', $p->business_id)
                ->where('transaction_id', $transactionId)->whereKeyNot($p->id)->exists();
            if ($outro) {
                throw PacoteIndisponivelException::vendaJaLigada();
            }
            if ($p->status !== Pacote::STATUS_ATIVO) {
                throw PacoteIndisponivelException::encerrado();
            }
            if ($p->transaction_id === null) {
                $p->update(['transaction_id' => $transactionId]);

                return self::VENDA_LIGADA;
            }
            if ($sessoes < 1) {
                return self::VENDA_SEM_SESSOES;
            }
            $this->lancar($p, PacoteLancamento::CREDITO, $sessoes, $userId, self::REF_VENDA.$transactionId, 'renovação pela venda');

            return self::VENDA_RENOVOU;
        });
    }

    /**
     * Venda de RENOVAÇÃO cancelada: sai do saldo o que ela creditou, até o que sobrou (sessão
     * já feita não volta). O pacote continua ativo, porque a venda original segue valendo.
     * Idempotente pela `ref`.
     */
    public function estornarRenovacao(Pacote $pacote, int $transactionId, int $userId): void
    {
        DB::transaction(function () use ($pacote, $transactionId, $userId): void {
            $p = Pacote::whereKey($pacote->id)->where('business_id', $pacote->business_id)->lockForUpdate()->firstOrFail();
            $ref = self::REF_VENDA_CANCELADA.$transactionId;
            if ($this->doPacote($p)->where('ref', $ref)->exists()) {
                return;
            }
            $creditado = (int) $this->doPacote($p)->where('kind', PacoteLancamento::CREDITO)
                ->where('ref', self::REF_VENDA.$transactionId)->sum('sessions');
            if ($creditado < 1) {
                return;
            }
            $tirar = min($creditado, max(0, $this->saldo($p)));
            $this->lancar($p, PacoteLancamento::ESTORNO, -$tirar, $userId, $ref, 'venda da renovação cancelada');
        });
    }

    /**
     * Venda cancelada ou excluída: as sessões que sobraram saem do saldo por lançamento inverso
     * e o pacote é encerrado. As já usadas ficam, porque aconteceram. Devolver dinheiro é do
     * Financeiro, nunca daqui. Idempotente pela `ref`.
     */
    public function encerrarPorVendaCancelada(Pacote $pacote, int $transactionId, int $userId): void
    {
        DB::transaction(function () use ($pacote, $transactionId, $userId): void {
            $p = Pacote::whereKey($pacote->id)->where('business_id', $pacote->business_id)->lockForUpdate()->firstOrFail();
            $ref = self::REF_VENDA_CANCELADA.$transactionId;
            if ($this->doPacote($p)->where('ref', $ref)->exists()) {
                return;
            }
            $sobra = $this->saldo($p);
            if ($sobra > 0) {
                $this->lancar($p, PacoteLancamento::ESTORNO, -$sobra, $userId, $ref, 'venda do pacote cancelada');
            }
            $p->update(['status' => Pacote::STATUS_ENCERRADO]);
        });
    }

    /**
     * A clínica encerra o pacote (paciente desistiu, mudou). As sessões que sobram saem por lançamento
     * inverso e as usadas ficam. O dinheiro é acertado na venda. Devolve quantas sessões sobravam.
     */
    public function encerrarPelaClinica(Pacote $pacote, int $userId, string $motivo): int
    {
        return DB::transaction(function () use ($pacote, $userId, $motivo): int {
            $p = Pacote::whereKey($pacote->id)->where('business_id', $pacote->business_id)->lockForUpdate()->firstOrFail();
            if ($p->status !== Pacote::STATUS_ATIVO) {
                return 0;
            }
            $sobra = max(0, $this->saldo($p));
            if ($sobra > 0) {
                $this->lancar($p, PacoteLancamento::ESTORNO, -$sobra, $userId, 'encerrado', $motivo);
            }
            $p->update(['status' => Pacote::STATUS_ENCERRADO]);

            return $sobra;
        });
    }

    /**
     * Lançamentos do pacote, com a empresa explícita além do escopo global (ADR 0093).
     *
     * @return \Illuminate\Database\Eloquent\Builder<PacoteLancamento>
     */
    private function doPacote(Pacote $pacote): \Illuminate\Database\Eloquent\Builder
    {
        return PacoteLancamento::where('business_id', $pacote->business_id)->where('package_id', $pacote->id);
    }

    private function debitoVigente(Pacote $pacote, string $ref): ?PacoteLancamento
    {
        $debito = $this->doPacote($pacote)
            ->where('kind', PacoteLancamento::DEBITO)->where('ref', $ref)->orderByDesc('id')->first();
        if ($debito === null) {
            return null;
        }
        $estornado = $this->doPacote($pacote)->where('ref', 'estorno:'.$debito->id)->exists();

        return $estornado ? null : $debito;
    }

    private function lancar(Pacote $pacote, string $kind, int $sessoes, int $userId, ?string $ref, ?string $nota = null, ?string $validade = null): PacoteLancamento
    {
        return PacoteLancamento::create([
            'business_id' => $pacote->business_id,
            'package_id' => $pacote->id,
            'kind' => $kind,
            'sessions' => $sessoes,
            'valid_until' => $validade,
            'ref' => $ref,
            'note' => $nota,
            'created_by' => $userId,
        ]);
    }
}

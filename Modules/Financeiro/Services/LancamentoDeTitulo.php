<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Financeiro\Contracts\CriaTituloAReceber;
use Modules\Financeiro\Dto\NovoTituloAReceber;
use Modules\Financeiro\Events\TituloCriado;
use Modules\Financeiro\Models\Concerns\BusinessScopeImpl;
use Modules\Financeiro\Models\Titulo;

/**
 * Lançamento de título — fonte única da criação de `fin_titulos` (US-FIN-085).
 *
 * Antes, cada criador repetia a mesma receita: número sequencial R-/P- com lock, status
 * aberto, valor_aberto = valor_total, BRL, emissão hoje, competência do mês. Ela mora aqui:
 *
 *  - `criar()` é o caminho interno do Financeiro (Visão Unificada, Impostos, DDA, cobrança
 *    paga, fechamento de caixa). Não dispara evento: cada chamador segue disparando (ou não)
 *    como sempre fez, então o comportamento observável não muda.
 *  - `criarAReceber()` é a porta pública para outro módulo (contrato CriaTituloAReceber):
 *    valida o pedido, garante idempotência pela origem e dispara `TituloCriado` depois do commit.
 *
 * Tier 0: toda leitura usa `business_id` explícito e sem o escopo de sessão — o chamador pode
 * ser job, listener ou comando, e a empresa é a do pedido, nunca a da sessão.
 */
final class LancamentoDeTitulo implements CriaTituloAReceber
{
    /** Origens do enum `fin_titulos.origem` que um módulo externo pode ocupar. */
    private const ORIGENS_DO_ENUM = ['recurring', 'folha'];

    /**
     * Cria o título com os padrões do Financeiro. Sem `numero`, gera o próximo R-/P- da empresa.
     * O que o chamador mandar prevalece sobre o padrão (inclusive null explícito).
     *
     * @internal Caminho dos criadores do próprio Financeiro; outro módulo usa criarAReceber().
     *
     * @param  array<string, mixed>  $atributos  colunas de fin_titulos; business_id, tipo e valor_total obrigatórios
     */
    public function criar(array $atributos): Titulo
    {
        $businessId = (int) ($atributos['business_id'] ?? 0);
        $tipo = (string) ($atributos['tipo'] ?? '');
        if ($businessId <= 0) {
            throw new InvalidArgumentException('business_id é obrigatório para lançar título.');
        }
        if (! in_array($tipo, ['receber', 'pagar'], true)) {
            throw new InvalidArgumentException("tipo de título inválido: '{$tipo}'.");
        }
        if (! array_key_exists('valor_total', $atributos)) {
            throw new InvalidArgumentException('valor_total é obrigatório para lançar título.');
        }

        return DB::transaction(function () use ($atributos, $businessId, $tipo): Titulo {
            // Número explícito (PG-, CX-…) é do chamador; sem ele, a sequência R-/P- da empresa.
            $numeroDoChamador = array_key_exists('numero', $atributos) ? $atributos['numero'] : null;
            $atributos['numero'] = $numeroDoChamador ?? $this->proximoNumero($businessId, $tipo);

            $atributos += [
                'status' => 'aberto',
                'valor_aberto' => $atributos['valor_total'],
                'moeda' => 'BRL',
                'emissao' => now()->toDateString(),
                'competencia_mes' => now()->format('Y-m'),
                'origem' => 'manual',
            ];

            return Titulo::create($atributos);
        });
    }

    /**
     * Próximo número sequencial da empresa: `R-00001` (receber) / `P-00001` (pagar).
     * Precisa rodar dentro de transação: o lock segura a numeração até o commit.
     */
    public function proximoNumero(int $businessId, string $tipo): string
    {
        $prefixo = $tipo === 'receber' ? 'R' : 'P';

        // SUPERADMIN: chamado também sem sessão (job/listener); o filtro é o where business_id explícito
        $ultimo = (int) Titulo::withoutGlobalScope(BusinessScopeImpl::class)
            ->where('business_id', $businessId)
            ->where('numero', 'like', $prefixo.'-%')
            ->lockForUpdate()
            ->selectRaw('MAX(CAST(SUBSTRING(numero, 3) AS UNSIGNED)) as max_n')
            ->value('max_n');

        return sprintf('%s-%05d', $prefixo, max(1, $ultimo + 1));
    }

    public function criarAReceber(NovoTituloAReceber $pedido): Titulo
    {
        $existente = $this->tituloDaOrigem($pedido->businessId, $pedido->origemTipo, $pedido->origemId, $pedido->parcelaNumero);
        if ($existente !== null) {
            return $existente;
        }

        $this->exigirContatoDaEmpresa($pedido);
        $autor = $pedido->criadoPor ?? $this->primeiroUsuario($pedido->businessId);

        $doEnum = in_array($pedido->origemTipo, self::ORIGENS_DO_ENUM, true);

        try {
            $titulo = $this->criar([
                'business_id' => $pedido->businessId,
                'tipo' => 'receber',
                'cliente_id' => $pedido->contatoId,
                'cliente_descricao' => $pedido->descricao,
                'valor_total' => $pedido->valor,
                'vencimento' => $pedido->vencimento,
                'competencia_mes' => $pedido->competenciaMes ?? now()->format('Y-m'),
                'origem' => $doEnum ? $pedido->origemTipo : 'manual',
                'origem_id' => $doEnum ? $pedido->origemId : null,
                'origem_chave' => $pedido->chaveDeOrigem(),
                'parcela_numero' => $pedido->parcelaNumero,
                'parcela_total' => $pedido->parcelaTotal,
                'observacoes' => $pedido->observacoes,
                'metadata' => $pedido->metadata + [
                    'origem_tipo' => $pedido->origemTipo,
                    'origem_id' => $pedido->origemId,
                ],
                'created_by' => $autor,
                'updated_by' => $autor,
            ]);
        } catch (UniqueConstraintViolationException $e) {
            // Dois pedidos da mesma origem ao mesmo tempo: o UNIQUE (business_id, origem_chave)
            // segura o segundo, que devolve o título do primeiro.
            $ganhou = $this->tituloDaOrigem($pedido->businessId, $pedido->origemTipo, $pedido->origemId, $pedido->parcelaNumero);
            if ($ganhou === null) {
                throw $e;
            }

            return $ganhou;
        }

        DB::afterCommit(static fn () => TituloCriado::dispatch($titulo));

        return $titulo;
    }

    public function tituloDaOrigem(int $businessId, string $origemTipo, int $origemId, ?int $parcelaNumero = null): ?Titulo
    {
        // SUPERADMIN: porta chamada por job/listener de outro módulo; o filtro é o where business_id explícito
        return Titulo::withoutGlobalScope(BusinessScopeImpl::class)
            ->where('business_id', $businessId)
            ->where('origem_chave', NovoTituloAReceber::chave($origemTipo, $origemId, $parcelaNumero))
            ->first();
    }

    private function exigirContatoDaEmpresa(NovoTituloAReceber $pedido): void
    {
        if ($pedido->contatoId === null) {
            return;
        }

        $daEmpresa = DB::table('contacts')
            ->where('business_id', $pedido->businessId)
            ->where('id', $pedido->contatoId)
            ->exists();

        if (! $daEmpresa) {
            throw new \DomainException('O contato informado não pertence a esta empresa.');
        }
    }

    /** `created_by` é NOT NULL: sem autor no pedido (job, webhook), assina o 1º usuário da empresa. */
    private function primeiroUsuario(int $businessId): int
    {
        $id = (int) (DB::table('users')->where('business_id', $businessId)->orderBy('id')->value('id') ?? 0);
        if ($id <= 0) {
            throw new \DomainException('A empresa não tem usuário para assinar o título.');
        }

        return $id;
    }
}

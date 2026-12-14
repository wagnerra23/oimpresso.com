<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\ParceiroExame;

/**
 * Exames com desconto dos parceiros da associação (US-ASSOC-044 · UC-AADES do CASOS-APP-ASSOCIADO).
 *
 * Cartão de desconto não é plano de saúde (cartilha ANS 2025): o associado paga o parceiro direto, com
 * desconto, mostrando a Carteira. Decisão do casos.md (Membro, US-ASSOC-044): a expressão "plano de
 * saúde" não aparece em lugar nenhum da tela, nem para negar; também não se fala em "cobertura".
 * Exame que o SUS faz mostra também o caminho pelo SUS.
 */
final class DescontosDaAssociacao
{
    /** O aviso fixo da tela do associado: como funciona, sem "plano de saúde" e sem "cobertura". */
    public const AVISO = 'Desconto com parceiros da associação: você paga o parceiro direto, com desconto, mostrando a sua Carteira ou o voucher.';

    /** Caminho padrão pelo SUS quando a associação não escreveu um próprio. */
    /** Teto da lista (app e gestão). A tabela de um parceiro como a Provida passa de 300 linhas; com 300 o fim da lista e os outros parceiros sumiam. */
    public const MAX_LISTA = 2000;

    public const CAMINHO_SUS = 'Peça o exame na sua Unidade Básica de Saúde (UBS): leve o pedido do médico e o cartão do SUS.';

    /** @return array<string, mixed> */
    public static function regras(): array
    {
        return [
            'parceiro' => ['required', 'string', 'max:191'],
            'tipo' => ['sometimes', 'in:exame,consulta'],
            'exame' => ['required', 'string', 'max:191'],
            'preco_particular' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'exige_aprovacao' => ['sometimes', 'boolean'],
            'preco_desconto' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'como_usar' => ['nullable', 'string', 'max:255'],
            'sus_cobre' => ['sometimes', 'boolean'],
            'caminho_sus' => ['nullable', 'string', 'max:1000'],
            'coleta_em' => ['nullable', 'date'],
            'coleta_local' => ['nullable', 'string', 'max:191', 'required_with:coleta_em'],
            'ativo' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public static function mensagens(): array
    {
        return [
            'parceiro.required' => 'Informe o parceiro (laboratório, clínica).',
            'exame.required' => 'Informe o exame ou a especialidade.',
            'tipo.in' => 'Escolha exame ou consulta.',
            'preco_particular.min' => 'O preço não pode ser negativo.',
            'preco_desconto.min' => 'O preço não pode ser negativo.',
            'coleta_local.required_with' => 'Informe o local da coleta em grupo.',
        ];
    }

    /** @param array<string, mixed> $dados */
    public function salvar(Associacao $associacao, array $dados, int $userId, ?ParceiroExame $atual = null): ParceiroExame
    {
        $campos = [
            'parceiro' => trim((string) $dados['parceiro']),
            'tipo' => (string) ($dados['tipo'] ?? 'exame'),
            'exame' => trim((string) $dados['exame']),
            'preco_particular' => $dados['preco_particular'] ?? null,
            'preco_desconto' => $dados['preco_desconto'] ?? null,
            'exige_aprovacao' => (bool) ($dados['exige_aprovacao'] ?? false),
            'como_usar' => $dados['como_usar'] ?? null,
            'sus_cobre' => (bool) ($dados['sus_cobre'] ?? false),
            'caminho_sus' => $dados['caminho_sus'] ?? null,
            'coleta_em' => $dados['coleta_em'] ?? null,
            'coleta_local' => $dados['coleta_local'] ?? null,
            'ativo' => (bool) ($dados['ativo'] ?? true),
        ];
        if ($atual !== null) {
            $atual->fill($campos)->save();

            return $atual;
        }

        return ParceiroExame::withoutGlobalScopes() // SUPERADMIN: grava na empresa da associação já alcançada pelo controller.
            ->create($campos + ['business_id' => (int) $associacao->business_id, 'associacao_id' => (int) $associacao->id, 'created_by' => $userId]);
    }

    /**
     * O que o associado vê. Lista vazia = o cartão não aparece no app (UC-AADES-05).
     *
     * @return list<array<string, mixed>>
     */
    public function doAssociado(Associada $a): array
    {
        return ParceiroExame::withoutGlobalScopes() // SUPERADMIN: rota pública; empresa vem do token assinado.
            ->where('business_id', (int) $a->business_id)
            ->where('associacao_id', (int) $a->associacao_id)
            ->where('ativo', true)
            // Por parceiro primeiro: o app mostra a lista agrupada por parceiro (US-ASSOC-051).
            ->orderBy('parceiro')->orderBy('tipo')->orderBy('exame')->limit(self::MAX_LISTA)->get()
            ->map(fn (ParceiroExame $p) => [
                'id' => (int) $p->id,
                'parceiro' => (string) $p->parceiro,
                'tipo' => (string) ($p->tipo ?: 'exame'),
                'exame' => (string) $p->exame,
                'preco_particular' => $p->preco_particular !== null ? (float) $p->preco_particular : null,
                'preco_desconto' => $p->preco_desconto !== null ? (float) $p->preco_desconto : null,
                'exige_aprovacao' => (bool) $p->exige_aprovacao,
                'como_usar' => $p->como_usar ?: 'Peça o voucher aqui ou mostre a sua Carteira da associação no atendimento.',
                'pelo_sus' => $p->sus_cobre ? ($p->caminho_sus ?: self::CAMINHO_SUS) : null,
                'coleta' => $p->coleta_em !== null && $p->coleta_em->isFuture()
                    ? ['quando' => $p->coleta_em->format('Y-m-d H:i'), 'local' => (string) $p->coleta_local]
                    : null,
            ])->values()->all();
    }

    /** @return list<array<string, mixed>> a lista da gestão (inclui os inativos) */
    public function daAssociacao(int $businessId, array $associacoes): array
    {
        return ParceiroExame::query()->where('business_id', $businessId)
            ->whereIn('associacao_id', $associacoes ?: [0])
            // Por parceiro, e dentro dele os ativos antes (US-ASSOC-051).
            ->orderBy('parceiro')->orderByDesc('ativo')->orderBy('tipo')->orderBy('exame')->limit(self::MAX_LISTA)->get()
            ->map(fn (ParceiroExame $p) => [
                'id' => (int) $p->id,
                'parceiro' => (string) $p->parceiro,
                'tipo' => (string) ($p->tipo ?: 'exame'),
                'exame' => (string) $p->exame,
                'preco_particular' => $p->preco_particular !== null ? (float) $p->preco_particular : null,
                'preco_desconto' => $p->preco_desconto !== null ? (float) $p->preco_desconto : null,
                'exige_aprovacao' => (bool) $p->exige_aprovacao,
                'como_usar' => $p->como_usar,
                'sus_cobre' => (bool) $p->sus_cobre,
                'caminho_sus' => $p->caminho_sus,
                'coleta_em' => $p->coleta_em?->format('Y-m-d\TH:i'),
                'coleta_local' => $p->coleta_local,
                'ativo' => (bool) $p->ativo,
            ])->values()->all();
    }
}

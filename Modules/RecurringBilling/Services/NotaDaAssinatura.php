<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Services;

use Illuminate\Validation\Rule;
use Modules\RecurringBilling\Models\Subscription;

/**
 * Nota fiscal configurada na própria assinatura (pedido [E] 2026-12-18: cobrar a mensalidade
 * com NFS-e assinatura por assinatura, como no Asaas).
 *
 * CONTRATO (fixado pelo coordenador do lote, não mudar sem combinar com quem emite):
 *   rb_subscriptions.metadata.nota = {"tipo": "nfse"|"nfe"|"none", "servico": "<LC 116>", "descricao": "<texto>"}
 *   chave ausente ou tipo null = herda do plano; sem plano e sem nota = sem nota.
 *
 * Esta classe só GRAVA e MOSTRA. Quem emite a NFS-e lê a chave em outro lugar.
 * A descrição aceita os marcadores {mes} {ano} {cliente}, trocados na emissão.
 */
final class NotaDaAssinatura
{
    public const TIPOS = ['nfse', 'nfe', 'none'];

    /** Regras do campo `nota` (store e update usam as mesmas). */
    public static function regras(): array
    {
        return [
            'nota'           => ['sometimes', 'nullable', 'array'],
            'nota.tipo'      => ['nullable', 'string', Rule::in(self::TIPOS)],
            'nota.servico'   => ['nullable', 'required_if:nota.tipo,nfse', 'string', 'max:16', 'regex:/^\s*\d{1,2}\.\d{2}(\.\d{1,4})?\s*$/'],
            'nota.descricao' => ['nullable', 'string', 'max:500'],
        ];
    }

    public static function mensagens(): array
    {
        return [
            'nota.tipo.in'             => 'Nota fiscal deve ser NFS-e, NF-e, sem nota ou herdar do plano.',
            'nota.servico.required_if' => 'Informe o código do serviço para emitir NFS-e.',
            'nota.servico.regex'       => 'Código do serviço no formato da LC 116, ex.: 17.14.',
            'nota.descricao.max'       => 'A descrição da nota tem no máximo 500 caracteres.',
        ];
    }

    /**
     * Valor a gravar em metadata.nota a partir do pedido validado.
     * null = herdar do plano (a chave sai do metadata).
     *
     * @param  array<string, mixed>|null  $nota
     * @return array{tipo: string, servico: string|null, descricao: string|null}|null
     */
    public static function normalizar(?array $nota): ?array
    {
        $tipo = $nota['tipo'] ?? null;
        if (! is_string($tipo) || ! in_array($tipo, self::TIPOS, true)) {
            return null;
        }

        $descricao = trim((string) ($nota['descricao'] ?? ''));

        return [
            'tipo'      => $tipo,
            // O código do serviço só tem sentido na NFS-e; nos outros tipos não fica lixo gravado.
            'servico'   => $tipo === 'nfse' ? trim((string) $nota['servico']) : null,
            'descricao' => $tipo === 'none' || $descricao === '' ? null : $descricao,
        ];
    }

    /**
     * Aplica no metadata: grava a nota ou remove a chave (herdar).
     *
     * @param  array<string, mixed>  $metadata
     * @param  array<string, mixed>|null  $nota
     * @return array<string, mixed>
     */
    public static function aplicar(array $metadata, ?array $nota): array
    {
        $normalizada = self::normalizar($nota);
        if ($normalizada === null) {
            unset($metadata['nota']);
        } else {
            $metadata['nota'] = $normalizada;
        }

        return $metadata;
    }

    /**
     * Tipo que vale para a assinatura e de onde veio.
     *
     * @return array{type: string, origem: string, servico: string|null, descricao: string|null}
     */
    public static function efetiva(Subscription $sub): array
    {
        $propria = (($sub->metadata ?? [])['nota'] ?? null);
        if (is_array($propria) && in_array($propria['tipo'] ?? null, self::TIPOS, true)) {
            return [
                'type'      => (string) $propria['tipo'],
                'origem'    => 'assinatura',
                'servico'   => $propria['servico'] ?? null,
                'descricao' => $propria['descricao'] ?? null,
            ];
        }

        // getAttribute: a relação é tipada como Model genérico (PHPStan não vê as colunas do plano).
        $plano   = $sub->plan;
        $doPlano = $plano?->getAttribute('fiscal_type');
        if (is_string($doPlano) && in_array($doPlano, self::TIPOS, true)) {
            return [
                'type'      => $doPlano,
                'origem'    => 'plano',
                'servico'   => $doPlano === 'nfse' ? ($plano?->getAttribute('fiscal_servico') ?: null) : null,
                'descricao' => null,
            ];
        }

        return ['type' => 'none', 'origem' => 'nenhum', 'servico' => null, 'descricao' => null];
    }
}

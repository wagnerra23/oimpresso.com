<?php

declare(strict_types=1);

namespace Modules\Jana\Services;

use App\Services\FeatureFlagService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * O registro do que foi aprovado, para o dono ver em Ajustes da tela única (UC-JUNICA-58).
 *
 * Lê o livro de aprovações (`jana_acao_aprovacoes`, só-inserção): cada sim dado na tela, no celular,
 * no WhatsApp ou no app, e cada um feito por uma regra "faz e me avisa" do dono. Mostra o que foi,
 * quem aprovou, por onde, quando e se foi desfeito. Só lê: nada aqui muda o livro.
 *
 * Tier 0 (ADR 0093): `business_id` explícito na consulta, além do escopo da sessão.
 */
final class RegistroDoDono
{
    /** Chave por empresa no GrowthBook. Desligada, Ajustes não mostra o Registro. */
    public const CHAVE = 'useJanaRegistro';

    /** Quantos dias para trás e quantas linhas no máximo. */
    public const DIAS = 30;

    public const LIMITE = 50;

    /** O tipo do trabalho, pela ação do motor (`forja_motor.<acao>`). */
    private const TIPOS = [
        'cobrar_cliente'           => 'Cobrança',
        'lembrar_antes_vencimento' => 'Lembrete antes do vencimento',
        'lembrar_titulo_grande'    => 'Lembrete de título grande',
        'lembrar_orcamento'        => 'Lembrete de orçamento',
        'reativar_cliente'         => 'Cliente parado',
        'avisar_atraso_os'         => 'Aviso de atraso',
        'mensagem_a_pessoa'        => 'Recado',
        'orcamento_pela_conversa'  => 'Orçamento pela conversa',
        'corrigir_nfe_rejeitada'   => 'Nota recusada',
        'renovar_certificado'      => 'Certificado digital',
        'revisar_furo_caixa'       => 'Furo no caixa',
        'repor_estoque'            => 'Repor estoque',
        'aprovar_pagamento'        => 'Pagamento',
        'revisar_margem_orcamento' => 'Margem do orçamento',
        'revisar_preco_produto'    => 'Preço do produto',
        'revisar_vendas_mes'       => 'Vendas do mês',
    ];

    private const POR_ONDE = [
        'celular'  => 'pelo celular',
        'whatsapp' => 'pelo WhatsApp',
        'app'      => 'pelo app',
    ];

    public static function ligada(int $businessId): bool
    {
        return $businessId > 0 && app(FeatureFlagService::class)->isOn(self::CHAVE, ['business_id' => $businessId]);
    }

    /**
     * As aprovações dos últimos {@see self::DIAS} dias, a mais nova primeiro.
     *
     * @return list<array{id: int, quando: string, tipo: string, oque: string, quem: string, onde: string, desfeita: bool}>
     */
    public function lista(int $businessId, int $userId, CarbonImmutable $agora): array
    {
        if ($businessId <= 0 || ! Schema::hasTable('jana_acao_aprovacoes')) {
            return [];
        }
        $linhas = DB::table('jana_acao_aprovacoes')
            ->where('business_id', $businessId)
            ->where('created_at', '>=', $agora->subDays(self::DIAS))
            // A mais nova primeiro pela hora da aprovação; o id só desempata (não supõe ordem de gravação).
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::LIMITE)
            ->get(['id', 'user_id', 'acao_key', 'status', 'previa', 'contexto', 'aprovada_em', 'created_at']);
        $ids = $linhas->pluck('user_id')->map(static fn ($id): int => (int) $id)->unique()->values()->all();
        $nomes = DB::table('users')->where('business_id', $businessId)->whereIn('id', $ids)
            ->get(['id', 'first_name'])->mapWithKeys(static fn ($u): array => [(int) $u->id => (string) $u->first_name])->all();

        return $linhas->map(function ($l) use ($userId, $nomes): array {
            $contexto = is_string($l->contexto) ? (array) json_decode($l->contexto, true) : (array) $l->contexto;
            $acao = (string) $l->acao_key;

            return [
                'id'       => (int) $l->id,
                'quando'   => CarbonImmutable::parse((string) ($l->aprovada_em ?? $l->created_at))->toIso8601String(),
                'tipo'     => $this->tipo($acao),
                'oque'     => Str::limit(trim((string) strtok((string) $l->previa, "\n")), 140),
                'quem'     => $this->quem($contexto, (int) $l->user_id, $userId, $nomes),
                'onde'     => self::POR_ONDE[(string) ($contexto['origem'] ?? '')] ?? 'na tela',
                'desfeita' => (string) $l->status === 'desfeita',
            ];
        })->values()->all();
    }

    private function tipo(string $acaoKey): string
    {
        if (str_starts_with($acaoKey, 'forja_motor.')) {
            return self::TIPOS[substr($acaoKey, 12)] ?? 'Ação da Jana';
        }

        return AcaoHitlService::TITULOS[$acaoKey] ?? 'Ação da Jana';
    }

    /**
     * Quem deu o sim: a pessoa (Você, para quem olha) ou uma regra "faz e me avisa" do dono.
     *
     * @param  array<string, mixed>  $contexto
     * @param  array<int, string>  $nomes
     */
    private function quem(array $contexto, int $quemAprovou, int $quemOlha, array $nomes): string
    {
        if (str_starts_with((string) ($contexto['aprovador'] ?? ''), 'degrau:')) {
            return 'Sua regra "faz e me avisa"';
        }
        if ($quemAprovou === $quemOlha) {
            return 'Você';
        }

        return $nomes[$quemAprovou] ?? 'Outra pessoa';
    }
}

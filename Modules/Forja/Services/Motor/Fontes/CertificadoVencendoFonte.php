<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Fontes;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\ContextoDoCiclo;

/**
 * Fiscal · renovar o certificado digital A1 que vence em até 30 dias (ou já venceu).
 *
 * Fonte: `nfe_certificados` (model `Modules\NfeBrasil\Models\NfeCertificado`) — a mesma tabela que
 * o `fiscal:cert-health-check` lê: certificado ativo, não apagado, com `valido_ate`. Só um
 * certificado ativo por empresa é a regra do `CertificadoService`; se já existe outro ativo do
 * mesmo titular válido além dos 30 dias, a renovação já foi feita e nada é proposto.
 * O legado `business.certificado` (fallback da ADR 0090) não guarda a validade e fica de fora.
 *
 * R$ em jogo = faturamento de 30 dias ÷ 30 × `dias_risco_renovar_certificado` (padrão 3):
 * a estimativa simples de três dias de venda sem emitir nota até um certificado novo entrar.
 * Risco fiscal sempre; prazo curto quando faltam 7 dias ou menos.
 *
 * Rendeu (janela 30 dias) = existe certificado ativo com validade maior que a do proposto.
 */
final class CertificadoVencendoFonte implements FonteDeTarefas
{
    public const ACAO = 'renovar_certificado';

    public function objetivo(): string
    {
        return 'fiscal';
    }

    public function acaoTipo(): string
    {
        return self::ACAO;
    }

    public function janelaDias(): int
    {
        return (int) config('projectmgmt.motor.janela_renovar_certificado', 30);
    }

    public function candidatas(ContextoDoCiclo $ctx): array
    {
        if (! Schema::hasTable('nfe_certificados') || ! Schema::hasColumn('nfe_certificados', 'valido_ate')) {
            return [];
        }
        $limite = $ctx->hoje->addDays((int) $ctx->cfg('dias_aviso_renovar_certificado', 30))->toDateString();
        $colCnpj = $this->colunaCnpj();
        $ativos = $this->ativos($ctx->businessId, $colCnpj);

        $saida = [];
        foreach ($ativos as $cert) {
            $validade = substr((string) $cert->valido_ate, 0, 10);
            if ($validade > $limite) {
                continue;
            }
            $cnpj = $colCnpj !== null ? (string) ($cert->{$colCnpj} ?? '') : '';
            if ($this->jaRenovado($ativos, (int) $cert->id, $cnpj, $colCnpj, $validade, $limite)) {
                continue;
            }
            $dias = (int) $ctx->hoje->startOfDay()->diffInDays(CarbonImmutable::parse($validade)->startOfDay(), false);
            $diasRisco = (int) $ctx->cfg('dias_risco_renovar_certificado', 3);
            $rs = round(max(0.0, $ctx->faturamento30d) / 30 * $diasRisco, 2);
            $quando = match (true) {
                $dias < 0   => sprintf('venceu há %d %s', -$dias, -$dias === 1 ? 'dia' : 'dias'),
                $dias === 0 => 'vence hoje',
                default     => sprintf('vence em %d %s', $dias, $dias === 1 ? 'dia' : 'dias'),
            };

            $saida[] = new Candidata(
                objetivo: 'fiscal',
                acaoTipo: self::ACAO,
                acaoChave: self::ACAO,
                chave: 'certificado:'.(int) $cert->id,
                titulo: sprintf('Renovar certificado digital A1%s: %s, R$ %s de faturamento em risco', $cnpj !== '' ? ' (CNPJ '.$cnpj.')' : '', $quando, number_format($rs, 2, ',', '.')),
                rsEmJogo: $rs,
                urgencia: self::urgencia($dias),
                minutosDono: (int) $ctx->cfg('minutos_renovar_certificado', 15),
                risco: (float) $ctx->cfg('risco_renovar_certificado', 0.05),
                prazoCurto: $dias <= 7,
                riscoFiscal: true,
                explicacao: [
                    'certificado_id'   => (int) $cert->id,
                    'cnpj_titular'     => $cnpj !== '' ? $cnpj : null,
                    'valido_ate'       => $validade,
                    'dias_para_vencer' => $dias,
                    'faturamento_30d'  => round($ctx->faturamento30d, 2),
                    'dias_risco'       => $diasRisco,
                    'regra'            => 'R$ = faturamento de 30 dias ÷ 30 × dias sem emitir (estimativa)',
                ],
            );
        }

        return $saida;
    }

    public function medir(int $businessId, Tarefa $tarefa, CarbonImmutable $hoje): ?array
    {
        $validadeAntes = (string) ($tarefa->explicacao['valido_ate'] ?? '');
        if ($businessId <= 0 || $validadeAntes === '' || ! Schema::hasTable('nfe_certificados')) {
            return null;
        }
        $novas = array_map(
            static fn ($c): string => substr((string) $c->valido_ate, 0, 10),
            array_values(array_filter($this->ativos($businessId, null), static fn ($c): bool => substr((string) $c->valido_ate, 0, 10) > $validadeAntes)),
        );
        $renovado = $novas !== [];

        return [
            'sucesso'       => $renovado,
            'rs_recuperado' => $renovado ? round((float) $tarefa->rs_em_jogo, 2) : 0.0,
            'dados'         => ['valido_ate_antes' => $validadeAntes, 'valido_ate_hoje' => $renovado ? max($novas) : null],
        ];
    }

    /**
     * O certificado como está agora, para a ação do cartão (aviso ao contador) reler antes de
     * preparar. Null = não está mais ativo nesta empresa (apagado, desativado ou de outra empresa).
     * `renovado` = já existe outro certificado ativo com validade maior (a mesma regra do `medir`).
     *
     * @return array{certificado_id: int, valido_ate: string, cnpj_titular: ?string, renovado: bool}|null
     */
    public function situacao(int $businessId, int $certificadoId): ?array
    {
        if ($businessId <= 0 || $certificadoId <= 0 || ! Schema::hasTable('nfe_certificados') || ! Schema::hasColumn('nfe_certificados', 'valido_ate')) {
            return null;
        }
        $colCnpj = $this->colunaCnpj();
        $ativos = $this->ativos($businessId, $colCnpj);
        $cert = null;
        foreach ($ativos as $c) {
            if ((int) $c->id === $certificadoId) {
                $cert = $c;
                break;
            }
        }
        if ($cert === null) {
            return null;
        }
        $validade = substr((string) $cert->valido_ate, 0, 10);
        $cnpj = $colCnpj !== null ? trim((string) ($cert->{$colCnpj} ?? '')) : '';
        $renovado = false;
        foreach ($ativos as $outro) {
            if ((int) $outro->id !== $certificadoId && substr((string) $outro->valido_ate, 0, 10) > $validade) {
                $renovado = true;
                break;
            }
        }

        return ['certificado_id' => $certificadoId, 'valido_ate' => $validade, 'cnpj_titular' => $cnpj !== '' ? $cnpj : null, 'renovado' => $renovado];
    }

    /** @return list<object> certificados ativos da empresa, por validade e id */
    private function ativos(int $businessId, ?string $colCnpj): array
    {
        if ($businessId <= 0) {
            return [];
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito (CLI, sem sessão)
        $q = DB::table('nfe_certificados')
            ->where('business_id', $businessId)
            ->where('ativo', true)
            ->whereNotNull('valido_ate');
        if (Schema::hasColumn('nfe_certificados', 'deleted_at')) {
            $q->whereNull('deleted_at');
        }

        return $q->orderBy('valido_ate')->orderBy('id')
            ->get(array_merge(['id', 'valido_ate'], $colCnpj !== null ? [$colCnpj] : []))
            ->all();
    }

    /** Outro ativo do mesmo titular (ou qualquer, sem coluna de CNPJ) válido além do limite. */
    private function jaRenovado(array $ativos, int $id, string $cnpj, ?string $colCnpj, string $validade, string $limite): bool
    {
        foreach ($ativos as $outro) {
            $v = substr((string) $outro->valido_ate, 0, 10);
            $mesmoTitular = $colCnpj === null || (string) ($outro->{$colCnpj} ?? '') === $cnpj;
            if ((int) $outro->id !== $id && $mesmoTitular && $v > $validade && $v > $limite) {
                return true;
            }
        }

        return false;
    }

    /** As duas migrations da tabela divergem no nome da coluna do CNPJ. */
    private function colunaCnpj(): ?string
    {
        foreach (['cnpj_titular', 'titular_cnpj'] as $col) {
            if (Schema::hasColumn('nfe_certificados', $col)) {
                return $col;
            }
        }

        return null;
    }

    /** Vencido ou vence hoje = 3,0; até 7 dias = 2,5; até 15 = 1,8; até 30 = 1,2. */
    public static function urgencia(int $dias): float
    {
        return match (true) {
            $dias <= 0  => 3.0,
            $dias <= 7  => 2.5,
            $dias <= 15 => 1.8,
            default     => 1.2,
        };
    }
}

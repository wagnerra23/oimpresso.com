<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use App\Services\VivaFibro\NovaEmpresa;
use Illuminate\Support\Facades\DB;
use Modules\Associacoes\Entities\Associacao;
use Modules\Superadmin\Entities\Package;
use RuntimeException;

/**
 * Cada associação é uma empresa própria ([W] 2026-12-02 · ADR 0463 D1).
 *
 * O administrador do sistema cria, a partir da ficha da associação na rede, a empresa dela no
 * oimpresso: dono, local, assinatura do pacote Associações (sem cobrança do ERP) e a ficha da
 * própria associação dentro da empresa nova. A rede guarda só o vínculo (`empresa_id`); os dados
 * das associadas nascem e ficam na empresa da associação (D5).
 *
 * Único caminho para CRIAR a empresa de uma associação (ADR 0464). O vínculo — `empresa_id`,
 * `vinculada_em` e a ficha própria na empresa nova — é gravado por {@see VinculoDaAssociacao},
 * o mesmo serviço da adesão por código e do vínculo direto do superadmin. A criação da empresa em si
 * (dono, local, pacote) é {@see NovaEmpresa}, a mesma da clínica do profissional (ADR 0474 D1).
 */
class EmpresaDaAssociacao
{
    public function __construct(
        private readonly NovaEmpresa $novaEmpresa,
        private readonly VinculoDaAssociacao $vinculo,
    ) {}

    /**
     * @param  array{nome: string, email: string, usuario: string, senha: string}  $dono
     */
    public function criar(int $empresaDaRede, int $associacaoId, array $dono, int $criadoPor): int
    {
        $a = DB::table('assoc_associacoes')->where('business_id', $empresaDaRede)->where('id', $associacaoId)->first();
        if ($a === null) {
            throw new RuntimeException('Associação não encontrada.');
        }
        if (! empty($a->empresa_id)) {
            throw new RuntimeException('Esta associação já tem empresa própria.');
        }
        $pacote = self::pacoteAssociacoes();
        if ($pacote === null) {
            throw new RuntimeException('Nenhum pacote ativo com o módulo Associações. Crie um no Superadmin antes.');
        }

        $business = DB::transaction(function () use ($a, $dono, $criadoPor, $pacote) {
            $nova = $this->novaEmpresa->criar(
                ['nome' => (string) $a->nome, 'documento' => $a->cnpj, 'uf' => $a->uf, 'cidade' => $a->cidade],
                $dono,
                $criadoPor,
                $pacote,
            );
            $business = $nova['business'];

            // Vínculo + ficha própria na empresa nova: o mesmo caminho da adesão (ADR 0464).
            /** @var Associacao $ficha */
            $ficha = Associacao::withoutGlobalScopes() // SUPERADMIN: ficha da rede, empresa conferida acima.
                ->where('business_id', (int) $a->business_id)->findOrFail((int) $a->id);
            try {
                $this->vinculo->vincular($ficha, (int) $business->id);
            } catch (\DomainException $e) {
                throw new RuntimeException($e->getMessage(), 0, $e);
            }

            return $business;
        });

        $this->novaEmpresa->depoisDeCriar($business);

        return (int) $business->id;
    }

    /** O plano decidido pelo administrador vale também na empresa da associação. */
    public function sincronizarPlano(int $empresaDaRede, int $associacaoId, ?string $plano): void
    {
        $a = DB::table('assoc_associacoes')->where('business_id', $empresaDaRede)->where('id', $associacaoId)->first(['empresa_id', 'cnpj']);
        if ($a === null || empty($a->empresa_id)) {
            return;
        }
        $cnpj = preg_replace('/\D/', '', (string) $a->cnpj);
        $alvo = DB::table('assoc_associacoes')->where('business_id', (int) $a->empresa_id)->get(['id', 'cnpj']);
        $ids = $alvo->count() === 1
            ? $alvo->pluck('id')
            : $alvo->filter(fn ($l) => $cnpj !== '' && preg_replace('/\D/', '', (string) $l->cnpj) === $cnpj)->pluck('id');
        if ($ids->isNotEmpty()) {
            DB::table('assoc_associacoes')->whereIn('id', $ids)->update(['plano' => $plano, 'updated_at' => now()]);
            // PR C1: plano mudado na empresa da associação (outra empresa) fica no painel de acessos.
            if (($quem = auth()->user()) instanceof \App\User) {
                app(\App\Services\Support\SupportAuditService::class)->recordAlteracaoAlheia(
                    $quem, (int) $a->empresa_id, \App\Services\Support\SupportAuditService::ACTION_ALTEROU_ASSINATURA,
                );
            }
        }
    }

    public static function pacoteAssociacoes(): ?Package
    {
        return NovaEmpresa::pacoteCom(AssociacoesAcesso::PACOTE);
    }
}
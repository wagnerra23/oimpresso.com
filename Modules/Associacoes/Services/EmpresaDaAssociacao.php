<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use App\Business;
use App\User;
use App\Utils\BusinessUtil;
use App\Utils\ModuleUtil;
use Illuminate\Support\Facades\DB;
use Modules\Associacoes\Entities\Associacao;
use Modules\Superadmin\Entities\Package;
use Modules\Superadmin\Http\Controllers\BaseController;
use RuntimeException;
use Spatie\Permission\Models\Permission;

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
 * o mesmo serviço da adesão por código e do vínculo direto do superadmin.
 */
class EmpresaDaAssociacao
{
    public function __construct(
        private readonly BusinessUtil $businessUtil,
        private readonly ModuleUtil $moduleUtil,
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
            $user = User::create_user([
                'surname' => '',
                'first_name' => $dono['nome'],
                'last_name' => '',
                'username' => $dono['usuario'],
                'email' => $dono['email'],
                'password' => $dono['senha'],
                'language' => 'pt',
            ]);

            // Sem o observer de assinatura automática do ERP: a associação assina só o pacote Associações.
            /** @var Business $business */
            $business = Business::withoutEvents(fn () => $this->businessUtil->createNewBusiness([
                'name' => $a->nome,
                'currency_id' => (int) (DB::table('currencies')->where('code', 'BRL')->value('id') ?? 1),
                'time_zone' => 'America/Sao_Paulo',
                'accounting_method' => 'fifo',
                'fy_start_month' => 1,
                'start_date' => now()->toDateString(),
                'owner_id' => $user->id,
                'created_by' => $criadoPor,
                'tax_label_1' => 'CNPJ',
                'tax_number_1' => $a->cnpj,
                'enabled_modules' => [],
            ]));

            $user->business_id = $business->id;
            $user->save();

            $this->businessUtil->newBusinessDefaultResources($business->id, $user->id);
            /** @var \App\BusinessLocation $local */
            $local = $this->businessUtil->addLocation($business->id, [
                'name' => $a->nome,
                'country' => 'Brasil',
                'state' => $a->uf ?: 'SC',
                'city' => $a->cidade,
                'zip_code' => '',
                'landmark' => '',
            ]);
            Permission::create(['name' => 'location.'.$local->id]);

            app(BaseController::class)->_add_subscription($business->id, $pacote, 'offline', null, $criadoPor, true);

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

        if (config('app.env') !== 'demo') {
            $this->moduleUtil->getModuleData('after_business_created', ['business' => $business]);
        }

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
        }
    }

    public static function pacoteAssociacoes(): ?Package
    {
        return Package::active()->get()->first(
            fn (Package $p) => ! empty(($p->custom_permissions ?? [])[AssociacoesAcesso::PACOTE])
        );
    }
}

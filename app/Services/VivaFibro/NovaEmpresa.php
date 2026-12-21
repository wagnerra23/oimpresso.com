<?php

declare(strict_types=1);

namespace App\Services\VivaFibro;

use App\Business;
use App\User;
use App\Utils\BusinessUtil;
use App\Utils\ModuleUtil;
use Illuminate\Support\Facades\DB;
use Modules\Superadmin\Entities\Package;
use Modules\Superadmin\Http\Controllers\BaseController;
use Spatie\Permission\Models\Permission;

/**
 * Nasce uma empresa da plataforma VivaFibro: dono, empresa, local e a assinatura de UM pacote, sem
 * a assinatura automática do ERP. Extraído de {@see \Modules\Associacoes\Services\EmpresaDaAssociacao}
 * (ADR 0464) para a clínica do profissional usar o MESMO caminho (ADR 0474 D1): a associação e a
 * clínica são empresas próprias, criadas do mesmo jeito; só muda o pacote e o que vem depois.
 *
 * Não abre transação: quem chama abre, para que o que vem depois (vínculo da associação, ficha da
 * clínica) caia junto se algo falhar. O gancho `after_business_created` é {@see self::depoisDeCriar()},
 * chamado por quem chama DEPOIS do commit.
 */
class NovaEmpresa
{
    public function __construct(
        private readonly BusinessUtil $businessUtil,
        private readonly ModuleUtil $moduleUtil,
    ) {}

    /**
     * @param  array{nome: string, documento?: string|null, uf?: string|null, cidade?: string|null}  $empresa
     * @param  array{nome: string, email: string|null, usuario: string, senha: string}  $dono
     * @param  int|null  $criadoPor  quem criou (superadmin, empresa vendedora); null = o próprio dono (cadastro pelo site)
     * @return array{business: Business, user: User}
     */
    public function criar(array $empresa, array $dono, ?int $criadoPor, Package $pacote): array
    {
        $user = User::create_user([
            'surname' => '',
            'first_name' => $dono['nome'],
            'last_name' => '',
            'username' => $dono['usuario'],
            'email' => $dono['email'],
            'password' => $dono['senha'],
            'language' => 'pt',
        ]);
        $criador = $criadoPor ?? (int) $user->id;

        // Sem o observer de assinatura automática do ERP: a empresa assina só o pacote dado.
        /** @var Business $business */
        $business = Business::withoutEvents(fn () => $this->businessUtil->createNewBusiness([
            'name' => $empresa['nome'],
            'currency_id' => (int) (DB::table('currencies')->where('code', 'BRL')->value('id') ?? 1),
            'time_zone' => 'America/Sao_Paulo',
            'accounting_method' => 'fifo',
            'fy_start_month' => 1,
            'start_date' => now()->toDateString(),
            'owner_id' => $user->id,
            'created_by' => $criador,
            'tax_label_1' => 'CNPJ',
            'tax_number_1' => $empresa['documento'] ?? null,
            'enabled_modules' => [],
        ]));

        $user->business_id = $business->id;
        $user->save();

        $this->businessUtil->newBusinessDefaultResources($business->id, $user->id);
        /** @var \App\BusinessLocation $local */
        $local = $this->businessUtil->addLocation($business->id, [
            'name' => $empresa['nome'],
            'country' => 'Brasil',
            'state' => ($empresa['uf'] ?? null) ?: 'SC',
            'city' => (string) ($empresa['cidade'] ?? ''),
            'zip_code' => '',
            'landmark' => '',
        ]);
        Permission::create(['name' => 'location.'.$local->id]);

        app(BaseController::class)->_add_subscription($business->id, $pacote, 'offline', null, $criador, true);

        return ['business' => $business, 'user' => $user];
    }

    /** Gancho dos módulos para empresa nova; fora da transação, como no cadastro do ERP. */
    public function depoisDeCriar(Business $business): void
    {
        if (config('app.env') !== 'demo') {
            $this->moduleUtil->getModuleData('after_business_created', ['business' => $business]);
        }
    }

    /** Primeiro pacote ativo que liga a permissão de pacote dada (ex.: `associacoes_module`). */
    public static function pacoteCom(string $permissaoDePacote, ?callable $filtro = null): ?Package
    {
        return Package::active()->get()->first(
            fn (Package $p) => ! empty(($p->custom_permissions ?? [])[$permissaoDePacote]) && ($filtro === null || $filtro($p))
        );
    }
}
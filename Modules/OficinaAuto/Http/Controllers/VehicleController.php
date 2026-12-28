<?php

namespace Modules\OficinaAuto\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use App\Support\Privacy\PiiRedactor;
use Illuminate\Http\JsonResponse;
use Modules\OficinaAuto\Entities\Vehicle;
use Modules\OficinaAuto\Http\Requests\StoreVehicleRequest;
use Modules\OficinaAuto\Http\Requests\UpdateVehicleRequest;
use Modules\OficinaAuto\Services\FormularioDaOs;
use Modules\OficinaAuto\Services\ListaDeVeiculos;
use Modules\OficinaAuto\Services\PlacaLookup\PlacaLookupException;
use Modules\OficinaAuto\Services\VehicleLookupService;

/**
 * VehicleController — CRUD de veículos (Modules/OficinaAuto V0).
 *
 * Convenção UltimatePOS:
 * - Permissões Spatie: oficinaauto.vehicle.{view,create,update,delete}
 * - Multi-tenant: global scope em Vehicle filtra business_id automaticamente (ADR 0093)
 * - Inertia pages em resources/js/Pages/OficinaAuto/Vehicles/
 *
 * Rotas (Routes/web.php):
 *   GET    /oficina-auto/veiculos              → index
 *   GET    /oficina-auto/veiculos/create       → create
 *   POST   /oficina-auto/veiculos              → store
 *   GET    /oficina-auto/veiculos/{vehicle}    → show
 *   GET    /oficina-auto/veiculos/{vehicle}/edit → edit
 *   PUT    /oficina-auto/veiculos/{vehicle}    → update
 *   DELETE /oficina-auto/veiculos/{vehicle}    → destroy
 *
 * @see memory/requisitos/OficinaAuto/SPEC.md US-OFICINA-001
 */
class VehicleController extends Controller
{
    use Concerns\LeTexto;

    public function index(Request $request): Response
    {
        abort_unless(
            auth()->user()->can('superadmin')
            || auth()->user()->can('oficinaauto.vehicle.view'),
            403
        );

        $businessId = (int) (session('user.business_id') ?? session('business.id') ?? 0);
        $q = $this->texto($request, 'q');
        $mostrar = $this->texto($request, 'mostrar');
        if (! in_array($mostrar, ListaDeVeiculos::FILTROS, true)) {
            $mostrar = 'todos';
        }
        $lista = app(ListaDeVeiculos::class);

        return Inertia::render('OficinaAuto/Vehicles/Index', [
            'filters'   => ['mostrar' => $mostrar, 'q' => $q],
            'pode'      => ['cadastrar' => Gate::any(['superadmin', 'oficinaauto.vehicle.create'])],
            'veiculos'  => Inertia::defer(fn () => $lista->listar($businessId, $mostrar, $q)),
            'contagens' => Inertia::defer(fn () => $lista->contagens($businessId)),
        ]);
    }

    public function create(): Response
    {
        abort_unless(
            auth()->user()->can('superadmin')
            || auth()->user()->can('oficinaauto.vehicle.create'),
            403
        );

        return Inertia::render('OficinaAuto/Vehicles/Create', [
            'vehicleTypes' => self::vehicleTypes(),
            'clientes'     => app(FormularioDaOs::class)->clientes((int) auth()->user()->business_id),
        ]);
    }

    public function store(StoreVehicleRequest $request): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        // D8 Security Wave 15: authorize() rodou no FormRequest (Spatie permission check).
        // abort_unless mantido como defense-in-depth caso FormRequest::authorize seja burlado.
        abort_unless(
            auth()->user()->can('superadmin')
            || auth()->user()->can('oficinaauto.vehicle.create'),
            403
        );

        // business_id é setado automaticamente pelo Model::creating hook (ADR 0093)
        $vehicle = Vehicle::create($request->validated());
        $this->gravarProximaRevisao($vehicle, $request->validated());

        // ADR 0251 — quick-add da venda (QuickAddVehicleSheet) faz fetch direto (não
        // Inertia router) pra NÃO perder o draft da venda; espera JSON com o veículo
        // criado. Gate `wantsJson() && !X-Inertia` distingue do form Inertia normal
        // (que manda X-Requested-With mas Accept:text/html + header X-Inertia) — sem
        // isso o redirect do fluxo padrão quebraria.
        if ($request->wantsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'success' => true,
                'data' => [
                    'id'              => (int) $vehicle->id,
                    'plate'           => $vehicle->plate,
                    'secondary_plate' => $vehicle->secondary_plate,
                    'vehicle_type'    => $vehicle->vehicle_type,
                ],
            ]);
        }

        return redirect('/oficina-auto/veiculos/' . $vehicle->id)
            ->with('status', ['success' => 1, 'msg' => 'Veículo cadastrado.']);
    }

    /**
     * Consulta de placa (AJAX) — digita a placa e busca os dados do veículo.
     *
     * Endpoint JSON consumido pelo botão "Buscar" no form de cadastro
     * (resources/js/Pages/OficinaAuto/Vehicles/Create.tsx). Retorna SÓ dados
     * técnicos do veículo (charter Create v2) — NENHUM dado de proprietário é
     * devolvido nem armazenado (sem PII de terceiro). PII da placa nunca é logada.
     *
     * Multi-tenant Tier 0 (ADR 0093): cache do resultado é namespeada por
     * business_id da sessão dentro do VehicleLookupService.
     *
     * @see Modules\OficinaAuto\Services\VehicleLookupService
     */
    public function consultaPlaca(Request $request, VehicleLookupService $lookup): JsonResponse
    {
        abort_unless(
            auth()->user()->can('superadmin')
            || auth()->user()->can('oficinaauto.vehicle.create'),
            403
        );

        $validated = $request->validate([
            'plate' => ['required', 'string', 'max:10'],
        ]);

        $plate = VehicleLookupService::normalizePlate($validated['plate']);

        if (! VehicleLookupService::isValidPlate($plate)) {
            return response()->json([
                'found'   => false,
                'message' => 'Placa inválida — use o formato ABC1234 (antiga) ou ABC1D23 (Mercosul).',
            ], 422);
        }

        $businessId = (int) (session('user.business_id') ?? session('business.id') ?? 0);

        try {
            $result = $lookup->lookup($plate, $businessId);
        } catch (PlacaLookupException $e) {
            // D7 LGPD: a exceção já é PII-safe (não carrega placa), mas redaciona por garantia.
            \Log::warning('[oficinaauto] consulta-placa falhou: ' . app(PiiRedactor::class)->redact($e->getMessage()));

            return response()->json([
                'found'   => false,
                'message' => 'Consulta de placa indisponível no momento. Preencha os dados manualmente.',
            ], 502);
        }

        if ($result === null) {
            return response()->json([
                'found'   => false,
                'message' => 'Nenhum dado encontrado para esta placa.',
            ]);
        }

        return response()->json([
            'found' => true,
            'data'  => $result->toArray(),
        ]);
    }

    public function show(Vehicle $vehicle): Response
    {
        // D8 Security Wave 15: Policy multi-tenant sameTenant() guard.
        $this->authorize('view', $vehicle);

        // Global scope garante isolamento — se vehicle.business_id != session, model binding falha (404)
        $veOrdens = Gate::any(['superadmin', 'oficinaauto.service_order.view']);
        // Função `equipe`: quem não tem oficinaauto.valores.view não recebe valor do servidor.
        $veValor = $veOrdens && app(\Modules\OficinaAuto\Services\Recursos\ValoresDaOs::class)->podeVer();

        return Inertia::render('OficinaAuto/Vehicles/Show', [
            'veiculo' => app(ListaDeVeiculos::class)->ficha($vehicle, (int) $vehicle->business_id, $veValor),
            'pode'    => [
                'editar'   => Gate::allows('update', $vehicle),
                'ver_os'   => $veOrdens,
                'abrir_os' => Gate::any(['superadmin', 'oficinaauto.service_order.create']),
            ],
        ]);
    }

    public function edit(Vehicle $vehicle): Response
    {
        // D8 Security Wave 15: Policy sameTenant guard.
        $this->authorize('update', $vehicle);

        return Inertia::render('OficinaAuto/Vehicles/Edit', [
            'vehicle'      => $vehicle,
            'vehicleTypes' => self::vehicleTypes(),
            'clientes'     => app(FormularioDaOs::class)->clientes((int) $vehicle->business_id, $vehicle->contact_id),
        ]);
    }

    public function update(UpdateVehicleRequest $request, Vehicle $vehicle): RedirectResponse
    {
        // D8 Security Wave 15: Policy multi-tenant + FormRequest validation.
        $this->authorize('update', $vehicle);

        $vehicle->update($request->validated());
        $this->gravarProximaRevisao($vehicle, $request->validated());

        return redirect('/oficina-auto/veiculos/' . $vehicle->id)
            ->with('status', ['success' => 1, 'msg' => 'Veículo atualizado.']);
    }

    public function destroy(Vehicle $vehicle): RedirectResponse
    {
        // D8 Security Wave 15: Policy multi-tenant sameTenant guard.
        $this->authorize('delete', $vehicle);

        try {
            $vehicle->delete();
        } catch (\Throwable $e) {
            // D7 LGPD: redaciona PII (placa/chassi/RENAVAM podem aparecer em FK errors) antes de logar.
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.app(PiiRedactor::class)->redact($e->getMessage()));

            return redirect('/oficina-auto/veiculos')
                ->with('status', ['success' => 0, 'msg' => 'Falha ao remover veículo.']);
        }

        return redirect('/oficina-auto/veiculos')
            ->with('status', ['success' => 1, 'msg' => 'Veículo removido (soft delete).']);
    }

    /**
     * Tipos de veículo suportados (alinhado ENUM da migration vehicles).
     */
    /**
     * Lembrete de revisão por km (decisão [W] 2026-10-06): `next_service_km` fica fora do $fillable de
     * propósito — alterar o Vehicle acordaria a dívida grandfathered de escopo multi-tenant
     * (MultiTenantScopeArchitectureTest). Gravado explicitamente, só quando o form manda o campo.
     *
     * @param  array<string, mixed>  $validados
     */
    private function gravarProximaRevisao(Vehicle $vehicle, array $validados): void
    {
        $metas = array_intersect_key($validados, array_flip(['next_service_km', 'next_service_date']));
        if ($metas !== []) {
            // US-AUTO-014 (decisão [W] 2026-10-26): a data da próxima revisão segue o mesmo caminho do km.
            $vehicle->forceFill($metas)->save();
        }
    }

    public static function vehicleTypes(): array
    {
        // Fonte única no núcleo (o app das lojas lê de lá sem importar deste módulo).
        return \App\Domain\Oficina\TiposVeiculo::ROTULOS;
    }
}

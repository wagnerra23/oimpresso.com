<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Http\Controllers;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\OficinaAuto\Services\AgendaDaOficina;

/** Aba Agenda da oficina (US-OFICINA-049). Contrato em Pages/OficinaAuto/Agenda.charter.md. */
class AgendaController extends Controller
{
    public function __construct(private AgendaDaOficina $agenda)
    {
    }

    public function index(): Response
    {
        abort_unless($this->pode('service_order.view'), 403);
        $businessId = $this->empresa();
        $podeAgir = $this->pode('service_order.create');
        $recursos = app(\Modules\OficinaAuto\Services\Recursos\RecursosDaOficina::class);
        $equipe = $recursos->ligado($businessId, 'equipe');

        return Inertia::render('OficinaAuto/Agenda', [
            // O dia é o do servidor: o relógio do computador do balcão pode estar errado.
            'hoje'             => now()->format('Y-m-d'),
            'pode_agir'        => $podeAgir,
            'pode_ver_veiculo' => $this->pode('vehicle.view'),
            // Função `equipe`: box, mecânico, remarcar e falta. null = desligada, a tela é a de sempre.
            'boxes'            => $equipe ? array_values((array) $recursos->ajuste($businessId, 'boxes')) : null,
            'entradas'         => Inertia::defer(fn () => $this->agenda->listar($businessId, $equipe ? app(\Modules\OficinaAuto\Services\Recursos\OpcoesDaOficina::class)->nomes($businessId, 'users') : null)),
            'veiculos'         => Inertia::defer(fn () => $podeAgir ? $this->agenda->veiculos($businessId) : [], 'veiculos'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->conferirEscrita();
        $dados = $request->validate([
            'vehicle_id' => ['required', 'integer'],
            'inicio'     => ['required', 'date_format:Y-m-d\TH:i'],
            'motivo'     => ['nullable', 'string', 'max:500'],
        ], [
            'vehicle_id.required' => 'Escolha o veículo.',
            'inicio.required'     => 'Informe o dia e a hora.',
            'inicio.date_format'  => 'Informe o dia e a hora.',
            'motivo.max'          => 'O motivo tem no máximo 500 caracteres.',
        ]);
        $inicio = Carbon::createFromFormat('Y-m-d\TH:i', $dados['inicio'])->startOfMinute();
        $this->agenda->marcar($this->empresa(), (int) auth()->id(), (int) $dados['vehicle_id'], $inicio, $dados['motivo'] ?? null);

        return $this->aviso(null, 'Entrada marcada para ' . $inicio->format('d/m') . ' às ' . $inicio->format('H:i') . '.');
    }

    public function confirmar(int $agendamento): RedirectResponse
    {
        $this->conferirEscrita();

        return $this->aviso($this->agenda->confirmar($this->empresa(), $agendamento), 'Entrada confirmada.');
    }

    public function cancelar(int $agendamento): RedirectResponse
    {
        $this->conferirEscrita();

        return $this->aviso($this->agenda->cancelar($this->empresa(), $agendamento), 'Entrada cancelada.');
    }

    private function aviso(?string $erro, string $feito): RedirectResponse
    {
        return back()->with('status', ['success' => $erro === null ? 1 : 0, 'msg' => $erro ?? $feito]);
    }

    /** Mesma regra do app: marcar, confirmar e cancelar pedem ver OS e criar OS. */
    private function conferirEscrita(): void
    {
        abort_unless($this->pode('service_order.view') && $this->pode('service_order.create'), 403);
    }

    private function pode(string $permissao): bool
    {
        $usuario = auth()->user();

        return $usuario->can('superadmin') || $usuario->can('oficinaauto.' . $permissao);
    }

    private function empresa(): int
    {
        return (int) (session('user.business_id') ?? session('business.id') ?? 0);
    }
}

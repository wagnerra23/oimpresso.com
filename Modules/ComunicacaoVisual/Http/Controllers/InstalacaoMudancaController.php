<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Modules\ComunicacaoVisual\Entities\MudancaDaOs;
use Modules\ComunicacaoVisual\Http\Controllers\Concerns\ExigeRecurso;
use Modules\ComunicacaoVisual\Services\MudancaDaInstalacao;

/**
 * Remarcar, cancelar e "não deu para instalar" (US-COMVIS-025), com a função "mudar_instalacao" ligada:
 *   POST /comunicacao-visual/api/instalacoes/{id}/remarcar  { inicio, fim, motivo, responsavel, avisar_cliente? }
 *   POST /comunicacao-visual/api/instalacoes/{id}/cancelar  { motivo, responsavel }
 *   POST /comunicacao-visual/api/instalacoes/{id}/nao-deu   { instalou_parte, motivo, responsavel, valor_cobrar }
 * Permissão `comvis.os.update_status`, a mesma da agenda. Outra empresa = 404.
 */
class InstalacaoMudancaController extends Controller
{
    use ExigeRecurso;

    public function __construct(private readonly MudancaDaInstalacao $mudanca) {}

    public function remarcar(Request $request, int $id): JsonResponse
    {
        $biz = $this->entrar('mudar_instalacao', ['comvis.os.update_status']);
        $d = $request->validate($this->regras() + ['inicio' => ['required', 'date'], 'fim' => ['required', 'date'], 'endereco' => ['nullable', 'string', 'max:255'], 'avisar_cliente' => ['sometimes', 'boolean']], $this->mensagens());

        return $this->tentar(fn () => $this->formato($this->mudanca->remarcar($biz, $id, Carbon::parse($d['inicio']), Carbon::parse($d['fim']), $d['motivo'], $d['responsavel'], (int) auth()->id(), $d['endereco'] ?? null, (bool) ($d['avisar_cliente'] ?? false))));
    }

    public function cancelar(Request $request, int $id): JsonResponse
    {
        $biz = $this->entrar('mudar_instalacao', ['comvis.os.update_status']);
        $d = $request->validate($this->regras(), $this->mensagens());

        return $this->tentar(fn () => $this->formato($this->mudanca->cancelar($biz, $id, $d['motivo'], $d['responsavel'], (int) auth()->id())));
    }

    public function naoDeu(Request $request, int $id): JsonResponse
    {
        $biz = $this->entrar('mudar_instalacao', ['comvis.os.update_status']);
        $d = $request->validate($this->regras() + ['instalou_parte' => ['required', 'boolean'], 'valor_cobrar' => ['nullable', 'numeric', 'min:0', 'max:9999999'], 'minutos' => ['nullable', 'integer', 'min:0', 'max:960']], $this->mensagens());

        return $this->tentar(fn () => $this->formato($this->mudanca->naoDeu($biz, $id, (bool) $d['instalou_parte'], $d['motivo'], $d['responsavel'], $d['valor_cobrar'] ?? 0, (int) auth()->id(), (int) ($d['minutos'] ?? 0))));
    }

    /** @return array<string, mixed> */
    private function regras(): array
    {
        return ['motivo' => ['required', 'string', 'max:500'], 'responsavel' => ['required', Rule::in(MudancaDaOs::RESPONSAVEIS)]];
    }

    /** @return array<string, string> */
    private function mensagens(): array
    {
        return ['motivo.required' => 'Conte o motivo.', 'responsavel.required' => 'Diga de quem foi a causa: cliente, gráfica ou clima.',
            'inicio.required' => 'Escolha o novo dia e a hora.', 'fim.required' => 'Escolha a hora de terminar.'];
    }

    /** @return array<string, mixed> */
    private function formato(\Modules\ComunicacaoVisual\Entities\Instalacao $i): array
    {
        return ['id' => (int) $i->id, 'os_id' => (int) $i->os_id, 'status' => (string) $i->status,
            'inicio' => $i->data_agendada?->toIso8601String(), 'fim' => $i->data_fim?->toIso8601String()];
    }
}

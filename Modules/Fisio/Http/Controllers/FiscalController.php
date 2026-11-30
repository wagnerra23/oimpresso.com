<?php

declare(strict_types=1);

namespace Modules\Fisio\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Fisio\Entities\ReciboSaude;
use Modules\Fisio\Services\Fiscal\FilaFiscalDoDia;
use Modules\NFSe\Services\PresetsServico;

/**
 * Documentos fiscais do dia (US-FISIO-023): NFS-e (clínica CNPJ) e fila do Receita Saúde
 * (autônomo CPF). Leitura do núcleo; a única escrita é a marca do recibo (enviado ou retificar).
 */
class FiscalController extends Controller
{
    public function __construct(private readonly FilaFiscalDoDia $fila) {}

    public function index(Request $request): Response
    {
        $biz = (int) $request->session()->get('user.business_id');
        $dia = $request->date('dia')?->toDateString() ?? now()->toDateString();

        return Inertia::render('Fisio/Fiscal/Index', [
            'dia' => $dia,
            'pode_editar' => (bool) $request->user()?->can('fisio.editar'),
            'notas' => Inertia::defer(fn () => $this->fila->notas($biz, $dia)),
            'recibos' => Inertia::defer(fn () => $this->fila->recibos($biz, $dia)),
            // NFS-e de fisioterapia classificada para o leiaute RTC (cTribNac, NBS, IBS/CBS).
            'nfse_fisioterapia' => ['estado' => $this->estadoNfse($biz)],
        ]);
    }

    public function marcarEnviado(Request $request, int $payment): RedirectResponse
    {
        abort_unless((bool) $request->user()?->can('fisio.editar'), 403);
        $biz = (int) $request->session()->get('user.business_id');
        abort_unless($this->fila->pagamentoDePaciente($biz, $payment), 404);
        $dados = $request->validate([
            'receipt_number' => ['nullable', 'string', 'max:40'],
            'marca' => ['nullable', 'in:enviado,retificar'],
        ]);

        // A mesma rota grava as duas marcas do Receita Saúde (US-FISIO-023): "enviado" (padrão) e
        // "retificar", que só vale para recibo já enviado.
        if (($dados['marca'] ?? null) === ReciboSaude::RETIFICAR) {
            if ($this->fila->marcarRetificar($biz, $payment, (int) $request->user()->id) === null) {
                return back()->withErrors(['marca' => 'Só recibo já enviado pode ser marcado para retificar.']);
            }

            return back()->with('success', 'Recibo marcado para retificar.');
        }

        $this->fila->marcarEnviado($biz, $payment, $dados['receipt_number'] ?? null, (int) $request->user()->id);

        return back()->with('success', 'Recibo marcado como enviado.');
    }

    /**
     * Grava na NFS-e da clínica o serviço de fisioterapia já classificado (PresetsServico):
     * LC 116 4.08 · cTribNac 040802 · NBS 1.2301.92.00 · CST 200 / cClassTrib 200029 (redução de
     * 60%, LC 214 art. 130) · cIndOp 030101.
     */
    public function aplicarNfseFisioterapia(Request $request, PresetsServico $presets): RedirectResponse
    {
        abort_unless((bool) $request->user()?->can('fisio.editar'), 403);
        $biz = (int) $request->session()->get('user.business_id');

        if (! $presets->aplicar($biz, PresetsServico::FISIOTERAPIA)) {
            return back()->withErrors(['nfse' => 'Configure a NFS-e da clínica (certificado e município) antes.']);
        }

        return back()->with('success', 'NFS-e pronta para fisioterapia: código do serviço, NBS e IBS/CBS gravados.');
    }

    /** sem_nfse · pendente · pronta */
    private function estadoNfse(int $biz): string
    {
        if (! class_exists(PresetsServico::class)) {
            return 'sem_nfse';
        }

        return match (app(PresetsServico::class)->aplicado($biz, PresetsServico::FISIOTERAPIA)) {
            null => 'sem_nfse',
            true => 'pronta',
            false => 'pendente',
        };
    }
}
<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Http\Controllers;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\ComunicacaoVisual\Http\Controllers\Concerns\ExigeRecurso;
use Modules\ComunicacaoVisual\Services\CampoDaInstalacao;
use Modules\ComunicacaoVisual\Services\ComprovanteInstalacao;
use Modules\ComunicacaoVisual\Services\ProtocoloInstalacao;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * InstalacaoCampoController — TELA do instalador no celular (US-COMVIS-007 · UC-PCV-25).
 *
 *   GET /comunicacao-visual/instalacoes/{id}           → ComunicacaoVisual/Instalacao
 *   GET /comunicacao-visual/instalacoes/{id}/protocolo → PDF do protocolo (só instalação concluída; senão 422)
 *
 * A tela só LÊ por aqui. Foto, assinatura e concluir vão pela API do comprovante
 * (InstalacaoComprovanteController), que é quem decide o que pode — a tela mostra a recusa.
 *
 * Props (todas eager: é uma instalação só, e a tela no celular precisa de tudo no primeiro paint):
 *   - instalacao    OS, cliente, endereço do cliente, início/fim, equipe, veículo e estado
 *   - comprovante   ComprovanteInstalacao::estado (o que já foi colhido e se pode concluir)
 *   - servico       peças, medidas, material e arte, sem preço
 *   - podeVerOs     quem pode abrir a ficha da OS (o atalho some para os outros)
 *   - podeRegistrar comvis.os.update_status, comvis.campo (só da equipe dele) ou superadmin — a API confere de novo
 *
 * Tier 0 (ADR 0093): business_id vem da sessão; instalação de outra empresa = 404.
 */
class InstalacaoCampoController extends Controller
{
    use ExigeRecurso;

    public function __construct(
        private readonly ComprovanteInstalacao $comprovante,
        private readonly ProtocoloInstalacao $protocolo,
    ) {}

    public function show(int $id): Response
    {
        $user = auth()->user();
        $this->exigirCampo($id, 'comvis.os.view');
        $registra = (bool) ($user?->can('superadmin') || $user?->can('comvis.os.update_status') || $user?->can('comvis.campo'));

        $businessId = $this->biz();
        try {
            $instalacao = $this->comprovante->cabecalho($businessId, $id);
            $comprovante = $this->comprovante->estado($businessId, $id);
        } catch (ModelNotFoundException) {
            abort(404, 'Instalação não encontrada.');
        }

        return Inertia::render('ComunicacaoVisual/Instalacao', [
            'instalacao' => $instalacao,
            'comprovante' => $comprovante,
            'podeRegistrar' => $registra,
            // UC-CVCEL-13: quem só tem `comvis.campo` não abre a ficha da OS; o que ele precisa vem aqui, sem preço.
            'servico' => app(CampoDaInstalacao::class)->servico($businessId, $id),
            'podeVerOs' => (bool) ($user?->can('superadmin') || $user?->can('comvis.os.view')),
            'ia' => ($user?->can('superadmin') || $user?->can('comvis.os.update_status')) && app(\Modules\ComunicacaoVisual\Services\RecursosDaGrafica::class)->ligado($businessId, 'ia_da_rua'), // US-COMVIS-078
            // US-COMVIS-064: chegada, saída, ocorrência, material e serviço a mais. Nulo com as funções desligadas.
            'campo' => app(CampoDaInstalacao::class)->montar($businessId, $id, (bool) ($user?->can('superadmin') || $user?->can('comvis.orcamento.view')), (bool) ($user?->can('superadmin') || $user?->can('comvis.os.update_status'))),
        ]);
    }

    public function protocolo(int $id): HttpResponse
    {
        $this->exigirCampo($id, 'comvis.os.view');
        $businessId = $this->biz();
        try {
            $pdf = $this->protocolo->pdf($businessId, $id);
            $os = $this->comprovante->cabecalho($businessId, $id)['os_numero'] ?? (string) $id;
        } catch (ModelNotFoundException) {
            abort(404, 'Instalação não encontrada.');
        } catch (\DomainException $e) {
            abort(422, $e->getMessage());
        }

        return $pdf->stream('protocolo-instalacao-'.preg_replace('/[^A-Za-z0-9_-]/', '-', $os).'.pdf');
    }
}

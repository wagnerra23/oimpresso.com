<?php

namespace Modules\ProductCatalogue\Http\Controllers;

use App\Services\Loja\LinkDaVendedora;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Modules\ProductCatalogue\Services\CatalogueQrService;
use Modules\ProductCatalogue\Services\CatalogueService;

/**
 * Wave 16 D4 Architecture — Controller refatorado pra ser MAGRO (single responsibility).
 *
 * Responsabilidades exclusivas do Controller (≤30 linhas/método):
 *   - Receber HTTP Request (lê os parâmetros direto do request; não há FormRequest)
 *   - Delegar lógica de negócio aos Services injetados via constructor
 *   - Devolver Response/View
 *
 * Lógica de negócio (queries Eloquent, formatação, autorização) vive em:
 *   - {@see CatalogueService} — telas públicas index/show
 *   - {@see CatalogueQrService} — tela admin QR generator
 *   - {@see \Modules\ProductCatalogue\Repositories\ProductCatalogueRepository} — DB
 *
 * Pattern canônico: ADR 0011 (padrão de módulo do projeto). Não depende de outro módulo.
 */
class ProductCatalogueController extends Controller
{
    public function __construct(
        private CatalogueService $catalogueService,
        private CatalogueQrService $qrService,
    ) {
    }

    /**
     * GET /catalogue/{business_id}/{location_id} — listagem pública agrupada por categoria.
     *
     * @return Response
     */
    public function index($business_id, $location_id)
    {
        $payload = $this->catalogueService->buildIndexPayload((int) $business_id, (int) $location_id);

        // Link da vendedora (UC-VLOJ-560): só o código conferido vai para a página, nunca o nome dela.
        $payload['atendimento'] = app(LinkDaVendedora::class)->valido((int) $business_id, request()->query('v'));

        return view('productcatalogue::catalogue.index')->with($payload);
    }

    /**
     * GET /show-catalogue/{business_id}/{product_id} — detalhe público do produto.
     *
     * @param  int  $business_id
     * @param  int  $id
     * @return Response
     */
    public function show($business_id, $id)
    {
        $locationId = request()->input('location_id');
        $payload = $this->catalogueService->buildShowPayload(
            (int) $business_id,
            (int) $id,
            $locationId !== null ? (int) $locationId : null,
        );

        return view('productcatalogue::catalogue.show')->with($payload);
    }

    /**
     * GET /product-catalogue/catalogue-qr — tela admin pra gerar QR codes do catálogo.
     *
     * @return \Inertia\Response
     */
    public function generateQr()
    {
        $businessId = (int) request()->session()->get('user.business_id');

        if (! $this->qrService->authorizeAccess($businessId, auth()->user())) {
            abort(403, 'Unauthorized action.');
        }

        // Cutover F5 em 2026-10-27: a Blade catalogue/generate_qr e a chave
        // mwart.product_catalogue_qr saíram (a tela React servia todas as empresas desde o
        // cutover [W] de 2026-10-13). A vitrine pública (index/show acima) segue Blade.
        return Inertia::render('ProductCatalogue/CatalogueQr', $this->qrService->buildPagePayload($businessId));
    }
}

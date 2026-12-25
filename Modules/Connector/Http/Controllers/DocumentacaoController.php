<?php

declare(strict_types=1);

namespace Modules\Connector\Http\Controllers;

use App\Services\Acesso\ProtecaoDeConta;
use App\Services\Acesso\RegrasDaPlataforma;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Connector\Services\DocumentacaoDaApi;
use Modules\Connector\Services\WebhookSaida\PainelWebhooks;

/** Documentação da API (UC-CONN-51 e 52): só descreve as chamadas; não mostra credencial nem dado da empresa. */
class DocumentacaoController extends Controller
{
    public function __construct(private readonly DocumentacaoDaApi $documentacao, private readonly ProtecaoDeConta $contas) {}

    public function index(PainelWebhooks $avisos, RegrasDaPlataforma $regras): Response
    {
        $this->exigirAdministrador();

        return Inertia::render('Api/Documentacao', [
            'endereco' => rtrim((string) config('app.url'), '/'),
            'por_minuto_empresa' => (int) $regras->valor('conector_por_minuto_empresa'),
            'avisos' => $avisos->eventos(),
            'chamadas' => Inertia::defer(fn () => $this->documentacao->chamadas()),
        ]);
    }

    public function openApi(): JsonResponse
    {
        $this->exigirAdministrador();

        return response()->json($this->documentacao->openApi(rtrim((string) config('app.url'), '/')), 200,
            ['Content-Disposition' => 'attachment; filename="oimpresso-api.json"'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function exigirAdministrador(): void
    {
        $this->contas->exigirAdministrador(auth()->user(), (int) request()->session()->get('user.business_id'));
    }
}

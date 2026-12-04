<?php

declare(strict_types=1);

namespace Modules\Associacoes\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\PortalAssociada;
use Modules\Associacoes\Services\MinhaAposentadoria;
use Modules\Associacoes\Services\PortalAssociadaService;

/**
 * "Minha aposentadoria" na área do associado — `/associacoes/m/{token}/aposentadoria` (US-ASSOC-038 · ADR 0486 D3).
 *
 * Mesmo link + PIN da área (`PortalAssociadaService`): sem PIN, nada sai — volta para a tela do PIN. A empresa
 * e o associado vêm SEMPRE da linha do token. Conta só tempo, pela LC 142, sobre o extrato do CNIS que o
 * associado envia; o resultado é estimativa. A associação não vê esta conta.
 */
class PortalAposentadoriaController extends Controller
{
    public const PAGINA = 'Associacoes/Public/MinhaAposentadoria';

    public function __construct(
        private readonly PortalAssociadaService $tokens,
        private readonly MinhaAposentadoria $aposentadoria,
    ) {}

    public function show(Request $request, string $token): Response|RedirectResponse
    {
        $linha = $this->linhaComPin($request, $token);
        if ($linha === null) {
            return redirect('/associacoes/m/'.$token);
        }
        $a = $this->associada($linha);

        return Inertia::render(self::PAGINA, [
            'token' => $token,
            'associacao' => $this->nomeDaAssociacao($a),
        ] + $this->aposentadoria->estado($a));
    }

    public function extrato(Request $request, string $token): JsonResponse
    {
        $linha = $this->linhaComPin($request, $token);
        if ($linha === null) {
            return response()->json(['erro' => 'pin_pendente'], 403);
        }
        $request->validate(
            ['pdf' => ['required', 'file', 'mimes:pdf', 'max:'.MinhaAposentadoria::MAX_KB]],
            [
                'pdf.required' => 'Escolha o PDF do extrato do INSS.',
                'pdf.mimes' => 'Envie o extrato em PDF, como o Meu INSS baixa.',
                'pdf.max' => 'Este PDF é grande demais. O extrato do CNIS costuma ter menos de 5 MB.',
            ],
        );
        $a = $this->associada($linha);
        try {
            $this->aposentadoria->lerExtrato($a, (string) $request->file('pdf')?->getRealPath());
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['pdf' => [$e->getMessage()]]], 422);
        }

        return response()->json($this->aposentadoria->estado($a));
    }

    public function dados(Request $request, string $token): JsonResponse
    {
        $linha = $this->linhaComPin($request, $token);
        if ($linha === null) {
            return response()->json(['erro' => 'pin_pendente'], 403);
        }
        $d = $request->validate([
            'sexo' => ['nullable', 'in:F,M'],
            'nascimento' => ['nullable', 'date_format:Y-m-d'],
            'deficiencia_desde' => ['nullable', 'regex:/^\d{4}-\d{2}(-\d{2})?$/'],
        ], [
            'sexo.in' => 'Escolha mulher ou homem.',
            'nascimento.date_format' => 'Confira a data de nascimento.',
            'deficiencia_desde.regex' => 'Informe o mês e o ano.',
        ]);
        if (isset($d['deficiencia_desde']) && strlen((string) $d['deficiencia_desde']) === 7) {
            $d['deficiencia_desde'] .= '-01';
        }
        $a = $this->associada($linha);
        try {
            $this->aposentadoria->salvarDados($a, $d);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['dados' => [$e->getMessage()]]], 422);
        }

        return response()->json($this->aposentadoria->estado($a));
    }

    public function apagar(Request $request, string $token): JsonResponse
    {
        $linha = $this->linhaComPin($request, $token);
        if ($linha === null) {
            return response()->json(['erro' => 'pin_pendente'], 403);
        }
        $a = $this->associada($linha);
        $this->aposentadoria->apagar($a);

        return response()->json($this->aposentadoria->estado($a));
    }

    private function linhaComPin(Request $request, string $token): ?PortalAssociada
    {
        $linha = $this->tokens->resolver($token);

        return $linha !== null && $request->session()->get(PortalAssociadaService::chaveSessao($linha)) === true ? $linha : null;
    }

    private function associada(PortalAssociada $linha): Associada
    {
        /** @var Associada $a */
        $a = $linha->getRelation('associada');

        return $a;
    }

    private function nomeDaAssociacao(Associada $a): ?string
    {
        $nome = DB::table('assoc_associacoes')->where('business_id', (int) $a->business_id)->where('id', (int) $a->associacao_id)->value('nome');

        return is_string($nome) ? $nome : null;
    }
}

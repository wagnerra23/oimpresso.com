<?php

namespace Modules\Medicina\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Medicina\Entities\Documento;
use Modules\Medicina\Entities\Registro;
use Modules\Medicina\Services\LaudoMedico;
use Modules\Medicina\Services\MedicinaAcesso;
use Modules\Medicina\Services\RegistroDeAcessoMedico;

/**
 * Documentos médicos emitidos no prontuário (US-MED-004/006/007 · ADR 0461 · ADR 0472). Emite só
 * o médico da equipe com CRM ativo; o documento não se altera (emitir de novo) e se assina pelo
 * serviço único da linha de cuidado (`/assinaturas/medicina-documento/{id}`).
 */
class DocumentosController extends Controller
{
    public function __construct(
        private readonly MedicinaAcesso $acesso,
        private readonly LaudoMedico $laudos,
        private readonly RegistroDeAcessoMedico $log,
    ) {}

    public function laudo(Request $request, int $id): RedirectResponse
    {
        $dados = $request->validate([
            'cid_principal' => ['required', 'string', 'regex:'.Registro::CID_REGEX],
            'cids_secundarios' => ['array', 'max:5'],
            'cids_secundarios.*' => ['string', 'regex:'.Registro::CID_REGEX],
            'criterios' => ['required', 'string', 'max:3000'],
            'limitacoes' => ['required', 'string', 'max:3000'],
        ], ['cid_principal.regex' => 'CID-10 inválido. Use o formato M79.7.', 'cids_secundarios.*.regex' => 'CID-10 secundário inválido.']);

        return $this->emitir($request, $id, 'laudo', fn (int $biz, int $pac) => [
            'cid_principal' => $dados['cid_principal'],
            'cids_secundarios' => array_values($dados['cids_secundarios'] ?? []),
            'criterios' => $dados['criterios'],
            'escores' => $this->laudos->fotoDosEscores($biz, $pac),
            'limitacoes' => $dados['limitacoes'],
        ], 'Laudo emitido. Assine com ICP-Brasil para valer.');
    }

    /** @param callable(int, int): array<string, mixed> $conteudo */
    private function emitir(Request $request, int $id, string $tipo, callable $conteudo, string $mensagem): RedirectResponse
    {
        $user = $request->user();
        $plano = $this->acesso->planoParaLer($id, $user);
        $medico = $this->acesso->medicoQueEscreveOuFalha($plano, $user);
        $biz = (int) $plano->business_id;
        $pac = (int) $plano->paciente_id;

        $d = Documento::query()->create([
            'business_id' => $biz, 'plano_id' => $plano->id, 'paciente_id' => $pac, 'tipo' => $tipo,
            'conteudo' => $conteudo($biz, $pac), 'medico_id' => $medico->id, 'user_id' => (int) $user->getAuthIdentifier(),
        ]);
        $this->log->registrar($biz, $plano->id, $pac, $user, 'documento_emitido', ['documento_id' => $d->id, 'tipo' => $tipo]);

        return back()->with('success', $mensagem);
    }
}

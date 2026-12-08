<?php

namespace Modules\Medicina\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\LinhaCuidado\Entities\Membro;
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

    /** Pedido do kit de exames (US-MED-006): só itens do kit do config; o sistema não interpreta resultado. */
    public function exames(Request $request, int $id): RedirectResponse
    {
        $kit = (array) config('medicina.kit_exames');
        $dados = $request->validate([
            'exames' => ['required', 'array', 'min:1'],
            'exames.*' => ['string', 'distinct', Rule::in(array_keys($kit))],
            'indicacao' => ['nullable', 'string', 'max:1000'],
        ], ['exames.required' => 'Escolha ao menos um exame.', 'exames.*.in' => 'Exame fora do kit.']);

        return $this->emitir($request, $id, 'exames', fn () => [
            'exames' => array_map(fn (string $c) => ['codigo' => $c, 'nome' => $kit[$c]], array_values($dados['exames'])),
            'indicacao' => $dados['indicacao'] ?? null,
        ], 'Pedido de exames emitido. Assine com ICP-Brasil para valer.');
    }

    /** Encaminhamento interno (US-MED-006): para um profissional da equipe deste plano. */
    public function encaminhamento(Request $request, int $id): RedirectResponse
    {
        $plano = $this->acesso->planoParaLer($id, $request->user());
        $dados = $request->validate([
            'membro_id' => ['required', 'integer'],
            'motivo' => ['required', 'string', 'max:2000'],
        ]);
        // business_id explícito além do HasBusinessScope (Tier 0 · ADR 0093).
        $destino = Membro::query()->ativos()->where('business_id', (int) $plano->business_id)->where('plano_id', $plano->id)
            ->where('tipo', 'profissional')->whereKey((int) $dados['membro_id'])->first();
        if ($destino === null) {
            throw ValidationException::withMessages(['membro_id' => 'Encaminhe para um profissional da equipe deste plano.']);
        }

        return $this->emitir($request, $id, 'encaminhamento', fn () => [
            'para' => ['membro_id' => (int) $destino->id, 'papel' => $destino->papel, 'conselho' => $destino->conselho],
            'motivo' => $dados['motivo'],
        ], 'Encaminhamento emitido. Assine com ICP-Brasil para valer.');
    }

    /**
     * Atestado (US-MED-007). O CID só entra com a autorização expressa do paciente (CFM Res. 1.658/2002,
     * art. 5º); sem ela, o atestado sai sem diagnóstico.
     */
    public function atestado(Request $request, int $id): RedirectResponse
    {
        $request->merge(['cid_principal' => strtoupper(str_replace(' ', '', (string) $request->input('cid_principal'))) ?: null]);
        $dados = $request->validate([
            'finalidade' => ['required', Rule::in(['afastamento', 'comparecimento'])],
            'inicio' => ['required', 'date'],
            'dias' => ['required_if:finalidade,afastamento', 'nullable', 'integer', 'min:1', 'max:365'],
            'cid_principal' => ['nullable', 'regex:'.Registro::CID_REGEX],
            'cid_autorizado' => ['nullable', 'boolean'],
        ], ['cid_principal.regex' => 'Use um código CID-10 (ex.: M79.7).']);
        if ($dados['cid_principal'] !== null && ! $request->boolean('cid_autorizado')) {
            throw ValidationException::withMessages(['cid_autorizado' => 'O CID só entra no atestado com a autorização do paciente.']);
        }

        return $this->emitir($request, $id, 'atestado', fn () => [
            'finalidade' => $dados['finalidade'],
            'inicio' => (string) $dados['inicio'],
            'dias' => $dados['finalidade'] === 'afastamento' ? (int) $dados['dias'] : null,
            'cid_principal' => $dados['cid_principal'],
        ], 'Atestado emitido. Assine com ICP-Brasil para valer.');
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

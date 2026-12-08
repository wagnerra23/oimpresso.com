<?php

declare(strict_types=1);

namespace Modules\Medicina\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Medicina\Contracts\PrescricaoEletronica;
use Modules\Medicina\Entities\Medicamento;
use Modules\Medicina\Services\MedicinaAcesso;
use Modules\Medicina\Services\RegistroDeAcessoMedico;

/**
 * Receita pela Memed embutida (US-MED-002 · ADR 0461 D6). O oimpresso não prescreve nem calcula
 * dose: abre o prescritor do parceiro e, concluída a receita, traz os itens como medicamentos em
 * uso com `origem = memed` e o id externo. Só funciona com `medicina.memed.habilitado` e um
 * adaptador ligado a `PrescricaoEletronica`; sem os dois, as rotas respondem 404.
 */
class ReceitaController extends Controller
{
    public function __construct(private readonly MedicinaAcesso $acesso, private readonly RegistroDeAcessoMedico $log) {}

    public function iniciar(Request $request, int $id): JsonResponse
    {
        $prescricao = $this->prescricaoOuFalha();
        $plano = $this->acesso->planoParaLer($id, $request->user());
        $medico = $this->acesso->medicoQueEscreveOuFalha($plano, $request->user());

        return response()->json($prescricao->iniciar((int) $plano->business_id, (int) $medico->id, (int) $plano->paciente_id));
    }

    public function concluir(Request $request, int $id): RedirectResponse
    {
        $prescricao = $this->prescricaoOuFalha();
        $user = $request->user();
        $plano = $this->acesso->planoParaLer($id, $user);
        $medico = $this->acesso->medicoQueEscreveOuFalha($plano, $user);
        $externo = (string) $request->validate(['prescricao_externa_id' => ['required', 'string', 'max:64']])['prescricao_externa_id'];
        $biz = (int) $plano->business_id;
        $pac = (int) $plano->paciente_id;

        $novos = 0;
        foreach ($prescricao->itensDaPrescricao($biz, $externo) as $item) {
            $nome = trim((string) ($item['nome'] ?? ''));
            if ($nome === '') {
                continue;
            }
            // business_id explícito além do HasBusinessScope (Tier 0 · ADR 0093). A mesma receita
            // concluída duas vezes não duplica o item.
            $jaTem = Medicamento::query()->where('business_id', $biz)->where('paciente_id', $pac)
                ->where('origem', 'memed')->where('prescricao_externa_id', $externo)->where('nome', $nome)->exists();
            if ($jaTem) {
                continue;
            }
            // Só nome e posologia como a Memed devolveu: nenhum campo de dose é lido ou calculado aqui.
            Medicamento::query()->create([
                'business_id' => $biz, 'paciente_id' => $pac, 'nome' => $nome, 'posologia' => isset($item['posologia']) ? (string) $item['posologia'] : null,
                'inicio' => now()->toDateString(), 'situacao' => 'em_uso', 'origem' => 'memed', 'prescricao_externa_id' => $externo, 'medico_id' => $medico->id,
            ]);
            $novos++;
        }
        $this->log->registrar($biz, $plano->id, $pac, $user, 'receita_memed_registrada', ['prescricao_externa_id' => $externo, 'itens' => $novos]);

        return back()->with('success', $novos > 0 ? 'Receita registrada nos medicamentos em uso.' : 'Nada novo nesta receita.');
    }

    private function prescricaoOuFalha(): PrescricaoEletronica
    {
        abort_unless((bool) config('medicina.memed.habilitado') && app()->bound(PrescricaoEletronica::class), 404);

        return app(PrescricaoEletronica::class);
    }
}

<?php

namespace Modules\Juridico\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\Cnis;
use Modules\Juridico\Services\Cnis\LeitorCnis;
use Modules\Juridico\Services\Cnis\LeitorRemuneracoesCnis;
use Modules\Juridico\Services\ExportacaoParaCalculo;
use Modules\Juridico\Services\JuridicoAcesso;
use Modules\Juridico\Services\RegistroDeAcesso;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * CNIS do caso (US-JURIDICO-004): ler o texto do extrato, guardar o PDF que o advogado anexou e exportar o
 * pacote para a ferramenta de cálculo dele. Só com a parte `cnis` liberada pelo associado.
 */
class CnisController extends Controller
{
    public function __construct(
        private readonly JuridicoAcesso $acesso,
        private readonly LeitorCnis $leitor,
        private readonly ExportacaoParaCalculo $exportacao,
        private readonly RegistroDeAcesso $registro,
    ) {}

    public function importar(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        $caso = $this->acesso->casoDeTrabalhoOuFalha($id, $user);
        abort_unless($caso->origem === Caso::ORIGEM_ESCRITORIO || $caso->autorizacao->libera('cnis'), 403, 'O associado não liberou o CNIS para este caso.');
        $dados = $request->validate([
            'texto' => ['required', 'string', 'max:200000'],
            'pdf' => ['nullable', 'file', 'mimes:pdf', 'max:'.(int) config('juridico.cnis_max_kb', 5120)],
        ]);

        try {
            $lido = $this->leitor->ler((string) $dados['texto']);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['texto' => $e->getMessage()]);
        }

        // US-JURIDICO-009: as remunerações mês a mês do extrato ficam na leitura para o cálculo próprio do caso.
        $lido['resumo']['remuneracoes'] = (new LeitorRemuneracoesCnis())->ler((string) $dados['texto'])['competencias'];

        $arquivo = null;
        if ($request->hasFile('pdf')) {
            $stored = $request->file('pdf')->store((string) config('juridico.pasta_cnis').'/'.$caso->business_id.'/'.$caso->id, (string) config('juridico.disco'));
            $arquivo = $stored !== false ? $stored : null;
        }

        $leitura = Cnis::query()->create([
            'business_id' => $caso->business_id,
            'caso_id' => $caso->id,
            'texto_hash' => hash('sha256', (string) $dados['texto']),
            'vinculos' => $lido['vinculos'],
            'resumo' => $lido['resumo'],
            'arquivo' => $arquivo,
            'importado_por' => (int) $user->getAuthIdentifier(),
        ]);
        $this->registro->doCaso($caso, $user, 'cnis_importado', ['cnis_id' => $leitura->id, 'vinculos' => count($lido['vinculos']), 'pdf' => $arquivo !== null]);

        $naoLidas = count($lido['nao_lidas']);

        return back()->with('status', ['success' => true, 'msg' => $naoLidas > 0
            ? "CNIS lido: {$lido['resumo']['vinculos']} vínculos. {$naoLidas} linha(s) não lida(s): confira no PDF."
            : "CNIS lido: {$lido['resumo']['vinculos']} vínculos."]);
    }

    public function exportar(Request $request, int $id, string $destino): BinaryFileResponse
    {
        $user = $request->user();
        $caso = $this->acesso->casoDeTrabalhoOuFalha($id, $user);
        abort_unless($caso->origem === Caso::ORIGEM_ESCRITORIO || $caso->autorizacao->libera('cnis'), 403, 'O associado não liberou o CNIS para este caso.');
        $leitura = Cnis::query()->where('business_id', $caso->business_id)->where('caso_id', $caso->id)->orderByDesc('id')->first();
        abort_if($leitura === null, 404, 'Leia o CNIS antes de exportar.');

        $zip = $this->exportacao->pacote($caso, $destino, $leitura);
        $this->registro->doCaso($caso, $user, 'exportado', ['destino' => $destino, 'cnis_id' => $leitura->id]);

        return response()->download($zip, "caso-{$caso->id}-{$destino}.zip", ['Content-Type' => 'application/zip'])->deleteFileAfterSend(true);
    }
}

<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Modules\NfeBrasil\Http\Requests\UploadCertificadoRequest;
use Modules\NfeBrasil\Models\NfeLocalEmissor;
use Modules\NfeBrasil\Services\CadastroDaLojaEmissora;
use Modules\NfeBrasil\Services\CertificadoService;
use Modules\NfeBrasil\Support\RecusaDaNota;
use RuntimeException;

/**
 * Fiscal › Configuração › Lojas que emitem (UC-FCFG-39): a empresa cadastra a loja de CNPJ próprio sem ninguém rodar
 * comando no servidor. Mesmo gate de trocar o certificado e o ambiente, porque muda em nome de quem a nota sai.
 */
class LojaEmissoraController extends Controller
{
    public function gravar(Request $request, int $loja, CadastroDaLojaEmissora $cadastro): RedirectResponse
    {
        $biz = $this->empresa($request);
        $dados = $request->validate([
            'serie_nfe' => ['required', 'integer', 'between:1,889'], 'serie_nfce' => ['nullable', 'integer', 'between:1,889'],
            'crt' => ['nullable', 'integer', 'in:1,2,3,4'], 'ambiente' => ['required', 'integer', 'in:1,2'],
            'logradouro' => ['required', 'string', 'max:60'], 'numero' => ['required', 'string', 'max:10'], 'bairro' => ['required', 'string', 'max:60'],
            'cep' => ['required', 'string', 'regex:/^\d{5}-?\d{3}$/'],
        ], [
            'serie_nfe.required' => 'Diga a série da NF-e desta loja.', 'serie_nfe.between' => 'A série vai de 1 a 889.', 'serie_nfce.between' => 'A série vai de 1 a 889.',
            'logradouro.required' => 'Falta a rua.', 'numero.required' => 'Falta o número. Sem número, escreva S/N.', 'bairro.required' => 'Falta o bairro.',
            'cep.required' => 'Falta o CEP.', 'cep.regex' => 'O CEP tem 8 números.',
        ]);
        $ambiente = (int) $dados['ambiente'];
        $atual = NfeLocalEmissor::withoutGlobalScopes()->where('business_id', $biz)->where('location_id', $loja)->first(); // SUPERADMIN: empresa explícita
        $doMomento = $atual === null ? 2 : (int) ($atual->ambiente ?? \DB::table('business')->where('id', $biz)->value('ambiente') ?? 2);
        $motivo = $ambiente !== $doMomento ? $this->cerimonia($request, $ambiente) : null;

        try {
            $e = $cadastro->gravar($biz, $loja, array_map(fn ($v): ?string => $v === null ? null : (string) $v, collect($dados)->except('ambiente')->all()),
                $ambiente !== $doMomento || $atual === null ? $ambiente : null, refazCidade: true,
                limpar: array_values(array_filter(['crt', 'serie_nfce'], fn (string $c): bool => ($dados[$c] ?? null) === null)));
        } catch (RuntimeException $erro) {
            throw ValidationException::withMessages(['loja' => RecusaDaNota::daLoja($biz, $erro->getMessage()) . ' Nada foi gravado.']);
        }
        activity('nfe.certificado')->causedBy($request->user())->withProperties(['business_id' => $biz, 'location_id' => $loja, 'serie' => $e['serie'], 'ambiente' => $e['ambiente'], 'motivo' => $motivo])->log('loja_emissora.gravada');

        return back()->with('success', "Loja {$e['nome']} salva. As notas dela saem na série {$e['serie']}, em " . ($e['ambiente'] === 1 ? 'produção.' : 'teste, sem valor fiscal.'));
    }

    public function certificado(UploadCertificadoRequest $request, int $loja, CertificadoService $certificados): RedirectResponse
    {
        $biz = $this->empresa($request);
        try {
            $cert = $certificados->salvarDoUpload($biz, base64_encode((string) file_get_contents($request->file('certificado')->getRealPath())), (string) $request->input('senha'), [], $loja);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['certificado' => $e->getMessage()]);
        }
        activity('nfe.certificado')->causedBy($request->user())->withProperties(['business_id' => $biz, 'location_id' => $loja, 'valido_ate' => $cert->valido_ate->format('Y-m-d')])->log('certificado.uploaded');

        return back()->with('success', "Certificado da loja guardado. Vale até {$cert->valido_ate->format('d/m/Y')}.");
    }

    /** Trocar o ambiente pede o nome do destino escrito à mão e o motivo, como no da empresa. */
    private function cerimonia(Request $request, int $ambiente): string
    {
        $destino = $ambiente === 1 ? 'PRODUÇÃO' : 'HOMOLOGAÇÃO';
        $c = $request->validate(['motivo' => ['required', 'string', 'min:15', 'max:255'], 'confirmacao' => ['required', 'string', 'max:40']], [
            'motivo.required' => 'Escreva o motivo da troca.', 'motivo.min' => 'O motivo precisa de pelo menos 15 letras.', 'confirmacao.required' => "Digite {$destino} para confirmar.",
        ]);
        if (CertificadoController::normalizarConfirmacao($c['confirmacao']) !== CertificadoController::normalizarConfirmacao($destino)) {
            throw ValidationException::withMessages(['confirmacao' => "Digite {$destino} para trocar. Nada foi gravado."]);
        }

        return $c['motivo'];
    }

    private function empresa(Request $request): int
    {
        abort_unless((bool) ($request->user()?->can('superadmin') || $request->user()?->can('fiscal.config.ambiente')), 403, 'Exige fiscal.config.ambiente');

        return (int) $request->session()->get('business.id');
    }
}

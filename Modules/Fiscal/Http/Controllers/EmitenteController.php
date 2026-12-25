<?php

declare(strict_types=1);

namespace Modules\Fiscal\Http\Controllers;

use App\Contracts\Enderecos\BuscaCep;
use App\Services\BR\BrasilApiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\NfeBrasil\Services\Emitente\CadastroDoEmitente;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;

/** Dados da empresa que saem na nota. A empresa vem sempre da sessão. */
class EmitenteController extends Controller
{
    /** GET /fiscal/config/emitente/consulta?cnpj= ou ?cep= — preenche o formulário; não grava nada. */
    public function consultar(Request $request, BrasilApiService $receita, BuscaCep $ceps): JsonResponse
    {
        $this->empresa($request);
        $q = $request->validate(['cnpj' => ['required_without:cep', 'string', 'max:20'], 'cep' => ['nullable', 'string', 'max:10']]);
        $daReceita = isset($q['cnpj']) ? $receita->lookupCnpj($q['cnpj']) : null;
        if (isset($q['cnpj']) && $daReceita === null) {
            return response()->json(['mensagem' => 'Não achei este CNPJ agora. Preencha à mão.'], 404);
        }
        $cep = (string) ($daReceita['cep'] ?? $q['cep'] ?? '');
        $lugar = $cep !== '' ? $ceps->buscar($cep) : null;
        if ($daReceita === null && $lugar === null) {
            return response()->json(['mensagem' => 'Não achei este CEP. Confira o número.'], 404);
        }

        return response()->json(array_filter([
            'razao_social' => mb_substr((string) ($daReceita['razao_social'] ?? ''), 0, 60),
            'rua' => mb_substr((string) ($daReceita['logradouro'] ?? $lugar['logradouro'] ?? ''), 0, 60),
            'numero' => mb_substr((string) ($daReceita['numero'] ?? ''), 0, 10),
            'bairro' => mb_substr((string) ($daReceita['bairro'] ?? $lugar['bairro'] ?? ''), 0, 30),
            'cep' => $cep,
            'cidade' => (string) ($lugar['cidade'] ?? $daReceita['municipio'] ?? ''),
            'uf' => (string) ($lugar['uf'] ?? $daReceita['uf'] ?? ''),
        ], fn (string $v) => $v !== ''));
    }

    /** POST /fiscal/config/emitente */
    public function salvar(Request $request, CadastroDoEmitente $cadastro): RedirectResponse
    {
        $businessId = $this->empresa($request);
        $dados = $request->validate([
            'cnpj' => ['required', 'string', 'max:20'],
            'razao_social' => ['required', 'string', 'min:2', 'max:60'],
            'ie' => ['required', 'string', 'max:20'],
            'rua' => ['required', 'string', 'min:2', 'max:60'],
            'numero' => ['required', 'string', 'max:10'],
            'bairro' => ['required', 'string', 'min:2', 'max:30'],
            'cep' => ['required', 'string', 'max:10'],
        ], ['required' => 'Preencha este campo.', 'min' => 'Texto curto demais.', 'max' => 'Texto comprido demais para a nota.']);

        $mudou = $cadastro->salvar($businessId, $dados);
        // Só o nome dos campos: o documento e o endereço não vão para o histórico.
        activity('fiscal.config')->causedBy($request->user())->withProperties(['business_id' => $businessId, 'campos' => $mudou])->log('emitente.salvo');

        return back()->with('status', ['success' => 1, 'msg' => 'Dados da empresa salvos.']);
    }

    private function empresa(Request $request): int
    {
        abort_unless($request->user()->can('superadmin') || $request->user()->can('fiscal.config.edit'), 403, 'Sem permissão fiscal.config.edit');
        $businessId = (int) $request->session()->get('business.id');
        abort_unless(FuncoesDoFiscal::ligada($businessId, CadastroDoEmitente::FUNCAO), 404);

        return $businessId;
    }
}

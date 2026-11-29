<?php

namespace Modules\DiagnosticoFibro\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\DiagnosticoFibro\Entities\CrmDeclaracao;

/**
 * Declaração do CRM do médico pela clínica (US-DFIB-005 · driver manual de `VerificaCrm`): número,
 * UF, situação, data da conferência no conselho e o responsável (o usuário logado). Inativar é
 * declarar de novo com `inativo`. Fica atrás do DfibLiberado; exige `dfib.credenciar`.
 */
class MedicoController extends Controller
{
    public const PERMISSAO = 'dfib.credenciar';

    private const UFS = ['AC', 'AL', 'AM', 'AP', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MG', 'MS', 'MT', 'PA', 'PB', 'PE', 'PI', 'PR', 'RJ', 'RN', 'RO', 'RR', 'RS', 'SC', 'SE', 'SP', 'TO'];

    public function store(Request $request): JsonResponse
    {
        abort_unless((bool) $request->user()?->can(self::PERMISSAO), 403, __('diagnosticofibro::diagnosticofibro.sem_permissao'));
        $biz = (int) $request->session()->get('user.business_id');
        $dados = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('business_id', $biz)],
            'crm_numero' => ['required', 'string', 'regex:/^\d{1,10}$/'],
            'crm_uf' => ['required', Rule::in(self::UFS)],
            'situacao' => ['required', Rule::in(['ativo', 'inativo'])],
            'conferido_em' => ['required', 'date', 'before_or_equal:today'],
        ]);
        $d = CrmDeclaracao::create($dados + ['business_id' => $biz, 'fonte' => 'manual', 'declarado_por' => (int) $request->user()?->id]);

        return response()->json(['id' => $d->id, 'situacao' => $d->situacao], 201);
    }
}

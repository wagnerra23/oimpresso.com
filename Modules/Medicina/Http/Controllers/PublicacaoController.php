<?php

namespace Modules\Medicina\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Modules\LinhaCuidado\Services\Evolucao\PublicacaoNaLinha;
use Modules\LinhaCuidado\Services\Evolucao\PublicacaoRecusada;
use Modules\Medicina\Entities\Escore;
use Modules\Medicina\Services\MedicinaAcesso;
use Modules\Medicina\Services\RegistroDeAcessoMedico;

/**
 * Publicar no plano da equipe o que o médico liberar (US-MED-014 · ADR 0461 D4/D5). O médico
 * escreve o resumo e escolhe quais escores vão junto; nada sai do prontuário sozinho. Nota de
 * psiquiatria nunca é publicável: aqui só passa o texto escrito para a equipe e números de escore.
 * A publicação usa a porta do LinhaCuidado (PublicacaoNaLinha), que exige o consentimento do paciente.
 */
class PublicacaoController extends Controller
{
    public function __construct(
        private readonly MedicinaAcesso $acesso,
        private readonly PublicacaoNaLinha $publicacao,
        private readonly RegistroDeAcessoMedico $log,
    ) {}

    public function store(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        $plano = $this->acesso->planoParaLer($id, $user);
        $this->acesso->medicoQueEscreveOuFalha($plano, $user);
        $dados = $request->validate([
            'titulo' => ['required', 'string', 'max:160'],
            'resumo' => ['required', 'string', 'max:4000'],
            'escores' => ['sometimes', 'array', 'max:10'],
            'escores.*' => ['integer'],
        ]);
        $biz = (int) $plano->business_id;
        // business_id explícito além do HasBusinessScope (Tier 0 · ADR 0093); só escores deste paciente.
        $escolhidos = Escore::query()->where('business_id', $biz)->where('paciente_id', (int) $plano->paciente_id)
            ->whereIn('id', $dados['escores'] ?? [])->orderBy('aplicado_em')->get();
        if ($escolhidos->count() !== count(array_unique($dados['escores'] ?? []))) {
            throw ValidationException::withMessages(['escores' => 'Escore fora do prontuário deste paciente.']);
        }
        $numeros = [];
        foreach ($escolhidos as $e) {
            $numeros[mb_strtoupper($e->instrumento).' '.$e->aplicado_em->format('d/m/Y')] = $e->escore;
        }

        try {
            $evolucao = $this->publicacao->publicar($plano, $user, 'medicina', $dados['titulo'], $dados['resumo'], $numeros);
        } catch (PublicacaoRecusada $e) {
            throw ValidationException::withMessages(['resumo' => $e->getMessage()]);
        }
        $this->log->registrar($biz, $plano->id, (int) $plano->paciente_id, $user, 'publicado_na_linha', ['evolucao_id' => $evolucao->id, 'escores' => $escolhidos->pluck('id')->all()]);

        return back()->with('success', 'Publicado no plano da equipe.');
    }
}

<?php

declare(strict_types=1);

namespace Modules\Associacoes\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\ImportarAssociados;
use Modules\Associacoes\Services\InicioDaAssociacao;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Importar associados (PR U1 · U1-04): modelo pronto, prévia com duplicados apontados e gravação.
 *
 * Mesmo portão das telas (pacote + `associacoes.access`); ver a tela pede o acesso, prévia e
 * gravação pedem `associacoes.editar`. Nada de arquivo fica guardado: a prévia volta para a tela e
 * a gravação refaz a conferência no servidor ({@see ImportarAssociados::gravar}).
 * Nome e celular não vão para log.
 */
class ImportarAssociadosController extends Controller
{
    public function __construct(
        private readonly ImportarAssociados $importar,
        private readonly InicioDaAssociacao $inicio,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Associacoes/Importar', [
            'pode_editar' => $this->podeEditar($request),
            'modelo' => ['colunas' => ImportarAssociados::cabecalhoModelo(), 'exemplo' => ImportarAssociados::exemploModelo()],
        ]);
    }

    /** Prévia em JSON: a tela guarda as linhas e só manda gravar depois que a diretoria confere. */
    public function previa(Request $request): JsonResponse
    {
        $this->exigirEdicao($request);
        $dados = $request->validate([
            'origem' => ['required', 'in:planilha,whatsapp'],
            'arquivo' => ['required_if:origem,planilha', 'nullable', 'file', 'max:5120', 'mimes:xlsx,xls,csv,txt,ods'],
            'texto' => ['required_if:origem,whatsapp', 'nullable', 'string', 'max:200000'],
        ], [
            'arquivo.required_if' => 'Escolha a planilha.',
            'arquivo.mimes' => 'Use uma planilha .xlsx ou .csv.',
            'arquivo.max' => 'A planilha passa de 5 MB. Divida em partes menores.',
            'texto.required_if' => 'Cole a lista de contatos.',
        ]);

        try {
            $linhas = $dados['origem'] === 'planilha'
                ? $this->importar->lerArquivo($request->file('arquivo'))
                : $this->importar->lerTexto((string) $dados['texto']);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['arquivo' => $e->getMessage()]);
        }
        if ($linhas === []) {
            throw ValidationException::withMessages([
                $dados['origem'] === 'planilha' ? 'arquivo' : 'texto' => 'Não encontramos nenhuma pessoa. Confira se há nome e celular em cada linha.',
            ]);
        }

        return response()->json(['previa' => $this->importar->previa($this->businessId($request), $linhas)]);
    }

    public function gravar(Request $request): RedirectResponse
    {
        $this->exigirEdicao($request);
        $dados = $request->validate([
            'linhas' => ['required', 'array', 'min:1', 'max:'.ImportarAssociados::LIMITE_LINHAS],
            'linhas.*.nome' => ['nullable', 'string', 'max:191'],
            'linhas.*.celular' => ['nullable', 'string', 'max:30'],
            'linhas.*.cidade' => ['nullable', 'string', 'max:120'],
            'linhas.*.entrou_em' => ['nullable', 'string', 'max:20'],
        ], ['linhas.required' => 'Nada para importar.']);

        $biz = $this->businessId($request);
        $associacao = $this->inicio->associacao($request->user(), $biz);
        if ($associacao === null) {
            throw ValidationException::withMessages(['linhas' => 'Cadastre a associação antes de trazer os associados.']);
        }
        // ADR 0464: associação que tem empresa própria cadastra os seus lá, não aqui.
        if ($associacao->empresa_id !== null) {
            throw ValidationException::withMessages(['linhas' => 'Esta associação tem empresa própria: os associados são cadastrados lá, pela equipe dela.']);
        }

        $r = $this->importar->gravar($biz, $associacao, (int) $request->user()->id, array_values((array) $dados['linhas']));
        $msg = $r['gravados'] === 1 ? '1 associado importado.' : "{$r['gravados']} associados importados.";
        if ($r['gravados'] > 0) {
            $msg .= ' O aceite de cada um fica pendente até a pessoa confirmar pelo link do portal.';
        }

        return redirect('/associacoes/associadas?aceite=pendente')->with('success', $msg);
    }

    public function modelo(string $formato): StreamedResponse
    {
        abort_unless(in_array($formato, ['xlsx', 'csv'], true), 404);
        $nome = 'modelo-associados.'.$formato;
        if ($formato === 'csv') {
            return response()->streamDownload(function () {
                $saida = fopen('php://output', 'w');
                fwrite($saida, "\xEF\xBB\xBF");
                fputcsv($saida, ImportarAssociados::cabecalhoModelo(), ';', '"', '\\');
                fputcsv($saida, ImportarAssociados::exemploModelo(), ';', '"', '\\');
                fclose($saida);
            }, $nome, ['Content-Type' => 'text/csv; charset=UTF-8']);
        }
        $planilha = $this->importar->modelo();

        return response()->streamDownload(function () use ($planilha) {
            IOFactory::createWriter($planilha, 'Xlsx')->save('php://output');
        }, $nome, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    private function businessId(Request $request): int
    {
        return (int) $request->session()->get('user.business_id');
    }

    private function podeEditar(Request $request): bool
    {
        $u = $request->user();

        return $u !== null && ($u->can(AssociacoesAcesso::PERMISSAO_EDITAR) || $u->can('superadmin'));
    }

    private function exigirEdicao(Request $request): void
    {
        abort_unless($this->podeEditar($request), 403);
    }
}

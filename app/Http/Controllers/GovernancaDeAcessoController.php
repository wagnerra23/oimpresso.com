<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Business;
use App\Services\Acesso\Excluidos;
use App\Services\Acesso\FuncoesEmArquivo;
use App\Services\Acesso\Planilha;
use App\Services\Acesso\ProtecaoDeConta;
use App\Services\Acesso\LancamentosApagados;
use App\Services\Acesso\RegistroDeAcesso;
use App\Services\Acesso\RevisaoDeAcessos;
use App\Services\Acesso\Substituicao;
use App\Services\Acesso\TrocaDeDono;
use App\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Segurança da empresa: substituto, revisão de acessos, dono, funções em arquivo e excluídos. Só administrador. */
final class GovernancaDeAcessoController extends Controller
{
    public function substituir(Request $request, int $user): JsonResponse
    {
        $biz = $this->empresa($request);
        $dados = $request->validate(['titular_id' => 'nullable|integer', 'ate' => 'required_with:titular_id|nullable|date_format:Y-m-d']);
        $substituto = $this->pessoa($biz, $user);
        if (empty($dados['titular_id'])) {
            app(Substituicao::class)->encerrar($substituto, $biz);

            return $this->resposta(null, 'Substituição encerrada.');
        }

        return $this->resposta(app(Substituicao::class)->definir($substituto, $this->pessoa($biz, (int) $dados['titular_id']), $dados['ate'], $biz), 'Substituto definido.');
    }

    /** De quem a pessoa também vê as vendas, e de que centros de custo ela vê as contas (UC-SEGU-39). */
    public function alcance(Request $request, int $user): JsonResponse
    {
        $biz = $this->empresa($request);
        $alvo = User::query()->where('business_id', $biz)->findOrFail($user);
        $alcance = app(\App\Services\Acesso\Alcance::class);
        $d = $request->validate([
            'equipe' => 'present|array|max:500', 'equipe.*' => ['integer', Rule::exists('users', 'id')->where('business_id', $biz)->where('user_type', 'user')],
            'centros' => 'present|array|max:500', 'centros.*' => ['integer', Rule::in(array_column($alcance->daEmpresa($biz)['centros'], 'id'))],
        ]);
        $alcance->salvar($alvo, $d['equipe'], $d['centros']);

        return response()->json(['success' => true, 'msg' => 'Salvo.']);
    }

    public function abrirRevisao(Request $request, RevisaoDeAcessos $revisao): JsonResponse
    {
        $biz = $this->empresa($request);
        $revisao->abrir($biz, $request->user());

        return $this->resposta(null, 'Revisão aberta.');
    }

    public function decidir(Request $request, RevisaoDeAcessos $revisao, int $id): JsonResponse
    {
        $biz = $this->empresa($request);
        $dados = $request->validate(['pessoa' => 'required|integer', 'decisao' => ['required', Rule::in(RevisaoDeAcessos::DECISOES)], 'nota' => 'nullable|string|max:300']);

        return $this->resposta($revisao->decidir($biz, $id, (int) $dados['pessoa'], $dados['decisao'], $dados['nota'] ?? null) ? null : 'Esta revisão já foi fechada.', 'Anotado.');
    }

    public function fecharRevisao(Request $request, RevisaoDeAcessos $revisao, int $id): JsonResponse
    {
        $biz = $this->empresa($request);
        abort_if($request->session()->has('acesso_plataforma_por'), 403, 'A revisão é fechada pelo administrador da empresa.');
        $motivo = $revisao->fechar($biz, $id, $request->user());
        if ($motivo === null) {
            app(RegistroDeAcesso::class)->aconteceu(Business::findOrFail($biz), 'revisao_de_acessos_fechada', $biz, ['revisao' => $id]);
        }

        return $this->resposta($motivo, 'Revisão fechada e assinada.');
    }

    public function planilhaDaRevisao(Request $request, RevisaoDeAcessos $revisao, int $id): StreamedResponse
    {
        $biz = $this->empresa($request);
        $linhas = $revisao->linhas($biz, $id) ?? abort(404);
        app(RegistroDeAcesso::class)->aconteceu(Business::findOrFail($biz), 'dados_exportados', $biz, ['o_que' => 'revisao de acessos']);

        return Planilha::baixar('revisao-de-acessos-'.$id, ['Pessoa', 'Usuário', 'Funções', 'Última entrada', 'Decisão', 'Observação'], $linhas);
    }

    public function trocarDono(Request $request): JsonResponse
    {
        $biz = $this->empresa($request);
        abort_if($request->session()->has('acesso_plataforma_por'), 403, 'Só o dono da conta passa a empresa para outra pessoa.');
        $dados = $request->validate(['pessoa' => 'required|integer', 'senha' => 'required|string'], ['senha.required' => 'Digite a sua senha.']);
        if (! Hash::check($dados['senha'], (string) $request->user()->password)) {
            return $this->resposta('A senha não confere.', '');
        }

        return $this->resposta(app(TrocaDeDono::class)->trocar($biz, $request->user(), $this->pessoa($biz, (int) $dados['pessoa'])), 'A empresa tem um novo dono.');
    }

    public function baixarFuncoes(Request $request, FuncoesEmArquivo $arquivo): StreamedResponse
    {
        $biz = $this->empresa($request);
        app(RegistroDeAcesso::class)->aconteceu(Business::findOrFail($biz), 'dados_exportados', $biz, ['o_que' => 'funcoes e regras']);
        $conteudo = json_encode($arquivo->exportar($biz), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return response()->streamDownload(fn () => print($conteudo), 'funcoes-'.now()->format('Y-m-d').'.json', ['Content-Type' => 'application/json']);
    }

    /** Sem `confirmar`, só mostra o que aconteceria. */
    public function importarFuncoes(Request $request, FuncoesEmArquivo $arquivo): JsonResponse
    {
        $biz = $this->empresa($request);
        $dados = $request->validate(['conteudo' => 'required|string|max:2000000', 'confirmar' => 'sometimes|boolean', 'com_regras' => 'sometimes|boolean']);
        $lido = json_decode($dados['conteudo'], true);
        $previa = is_array($lido) ? $arquivo->previa($biz, $lido) : null;
        if ($previa === null) {
            return $this->resposta('Este arquivo não é de funções do sistema.', '');
        }
        if (! ($dados['confirmar'] ?? false)) {
            return response()->json(['success' => true, 'msg' => '', 'previa' => [
                'funcoes' => array_map(fn ($f) => ['nome' => $f['nome'], 'situacao' => $f['situacao'], 'permissoes' => count($f['permissoes']), 'fora' => $f['fora'], 'junta' => $f['junta']], $previa['funcoes']),
                'regras' => count($previa['regras'])]]);
        }
        $n = $arquivo->importar($biz, $previa, (bool) ($dados['com_regras'] ?? false));

        return $this->resposta(null, $n === 1 ? '1 função criada.' : "{$n} funções criadas.");
    }

    public function trazerDeVolta(Request $request, Excluidos $excluidos): JsonResponse
    {
        $biz = $this->empresa($request);
        $dados = $request->validate(['tipo' => ['required', Rule::in([...array_keys(Excluidos::TIPOS), ...array_column(LancamentosApagados::TIPOS, 0)])], 'id' => 'required|integer']);
        if (! isset(Excluidos::TIPOS[$dados['tipo']])) {
            return $this->resposta(app(LancamentosApagados::class)->trazerDeVolta($biz, (int) $dados['id'], (int) $request->user()->id), match ($dados['tipo']) {
                'venda' => 'De volta como rascunho, em Vendas. Confira e finalize: estoque e recebimento só mudam aí.',
                'compra' => 'De volta como pendente, em Compras. O estoque entra quando você marcar como recebida.',
                default => 'De volta. Confira e lance o pagamento de novo, se houver.',
            });
        }

        return $this->resposta($excluidos->trazerDeVolta($biz, $dados['tipo'], (int) $dados['id']),
            $dados['tipo'] === 'usuario' ? 'De volta, sem entrar no sistema. Confira a função e libere em Usuários.' : 'De volta.');
    }

    private function empresa(Request $request): int
    {
        $biz = (int) $request->session()->get('user.business_id');
        app(ProtecaoDeConta::class)->exigirAdministrador($request->user(), $biz);

        return $biz;
    }

    private function pessoa(int $biz, int $id): User
    {
        /** @var User */
        return User::query()->where('business_id', $biz)->where('user_type', 'user')->findOrFail($id);
    }

    private function resposta(?string $motivo, string $certo): JsonResponse
    {
        return response()->json(['success' => $motivo === null, 'msg' => $motivo ?? $certo], $motivo === null ? 200 : 422);
    }
}

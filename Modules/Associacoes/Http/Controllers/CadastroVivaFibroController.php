<?php

declare(strict_types=1);

namespace Modules\Associacoes\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Rules\SenhaNova;
use App\Services\VivaFibro\Documentos;
use App\Services\VivaFibro\Planos;
use App\Support\BR\Cnpj;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Associacoes\Services\CadastroVivaFibro;
use RuntimeException;

/**
 * Tela "Criar conta" do VivaFibro (PR C1 · C1-01/02/08/12). Pele da entrada VivaFibro.
 */
class CadastroVivaFibroController extends Controller
{
    public function create(Request $request): Response
    {
        $request->session()->put('marca', 'vivafibro');

        return Inertia::render('Site/CadastroVivaFibro', [
            'planos' => Planos::paraTela(),
            'trialDias' => (int) config('vivafibro.trial_dias'),
            'mesesAnual' => Planos::meses('anual'),
            'documentos' => Documentos::paraTela(),
        ]);
    }

    public function store(Request $request, CadastroVivaFibro $cadastro): RedirectResponse
    {
        $dados = $request->validate([
            'associacao' => ['required', 'string', 'min:3', 'max:191'],
            'cnpj' => ['required', 'string', 'max:18', fn (string $a, mixed $v, \Closure $fail) => Cnpj::valido((string) $v) ? null : $fail('Informe um CNPJ válido.')],
            'cidade' => ['required', 'string', 'max:120'],
            'uf' => ['required', 'string', 'size:2', 'alpha'],
            'nome' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:191'],
            'usuario' => ['required', 'string', 'min:4', 'max:60', 'regex:/^[A-Za-z0-9._-]+$/'],
            'senha' => ['bail', 'required', 'string', 'min:8', 'max:120', ...(app(\App\Services\Acesso\RegrasDaPlataforma::class)->vale('senha_em_todo_cadastro') ? [new SenhaNova($request->input('usuario'), $request->input('email'))] : [])],
            'plano' => ['required', 'string', 'in:'.implode(',', array_keys((array) config('vivafibro.planos')))],
            'ciclo' => ['required', 'string', 'in:'.implode(',', array_keys((array) config('vivafibro.ciclos')))],
            'aceites' => ['array'],
        ], [
            'usuario.regex' => 'Use só letras, números, ponto, hífen ou sublinhado.',
        ]);
        $dados['aceites'] = (array) ($dados['aceites'] ?? []);

        try {
            $cadastro->cadastrar($dados, $request->ip(), $request->userAgent());
        } catch (RuntimeException $e) {
            Log::warning('vivafibro.cadastro.indisponivel', ['erro' => $e->getMessage()]);

            return back()->withInput($request->except('senha'))
                ->with('status', ['success' => 0, 'msg' => 'Não foi possível criar a conta agora. Tente de novo em instantes ou fale com a gente.']);
        }

        return redirect()->route('login.vivafibro')->with('status', [
            'success' => 1,
            'msg' => 'Conta criada. Seu teste grátis começou: entre com o usuário e a senha que você cadastrou.',
        ]);
    }
}

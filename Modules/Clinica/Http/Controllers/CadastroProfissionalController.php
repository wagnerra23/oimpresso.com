<?php

declare(strict_types=1);

namespace Modules\Clinica\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Clinica\Services\CriarClinica;
use Modules\NucleoPaciente\Entities\Compartilhamento;
use Modules\NucleoPaciente\Support\ConvitesProfissionais;
use RuntimeException;

/**
 * "Sou profissional" — o profissional cria a clínica grátis, pelo site ou pelo convite do paciente
 * (PR C4 · ADR 0474 · C4-01/02/12). Pele da entrada VivaFibro; mesmo serviço nos dois caminhos.
 * Os planos pagos aparecem "em breve", sem preço e sem cobrança.
 */
class CadastroProfissionalController extends Controller
{
    public const PAGINA = 'Clinica/Public/SouProfissional';

    public function create(Request $request): Response
    {
        $request->session()->put('marca', 'vivafibro');

        return Inertia::render(self::PAGINA, $this->props(null, null));
    }

    /** Link do convite: inválido, usado, vencido ou revogado → o MESMO aviso, sem dizer qual. */
    public function convite(Request $request, string $token, ConvitesProfissionais $convites): Response
    {
        $request->session()->put('marca', 'vivafibro');
        $c = $convites->resolver($token);
        if ($c === null) {
            return Inertia::render(self::PAGINA, $this->props(null, 'convite_invalido'));
        }
        $permissoes = [];
        foreach (Compartilhamento::normalizar((array) $c->permissoes) as $p => $sim) {
            if ($sim) {
                $permissoes[] = Compartilhamento::PERMISSOES[$p];
            }
        }

        return Inertia::render(self::PAGINA, $this->props([
            'token' => $token,
            'paciente' => explode(' ', trim((string) $c->nome_paciente))[0],
            'profissional' => (string) $c->nome_profissional,
            'expira_em' => $c->expira_em->toDateString(),
            'permissoes' => $permissoes,
        ], null));
    }

    public function store(Request $request, CriarClinica $criar, ConvitesProfissionais $convites): RedirectResponse
    {
        $d = \App\Support\Validacao\ValidacaoHumana::validar($request, [
            'clinica' => ['required', 'string', 'min:3', 'max:191'],
            'cidade' => ['nullable', 'string', 'max:120'],
            'uf' => ['required', 'string', 'size:2', 'alpha'],
            'nome' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:191', 'unique:users,email'],
            'usuario' => ['required', 'string', 'min:4', 'max:60', 'regex:/^[A-Za-z0-9._-]+$/', 'unique:users,username'],
            'senha' => ['bail', 'required', 'string', 'max:120', new \App\Rules\SenhaNova($request->input('usuario'), $request->input('email'))],
            'profissao' => ['required', 'string', 'in:'.implode(',', array_keys((array) config('clinica.profissoes')))],
            'numero' => ['required', 'string', 'max:30'],
            'uf_conselho' => ['required', 'string', 'size:2', 'alpha'],
            'aceite' => ['accepted'],
            'token' => ['nullable', 'string', 'max:64'],
        ], [
            'clinica' => 'o nome da clínica ou consultório', 'cidade' => 'a cidade', 'uf' => 'a UF da clínica', 'nome' => 'o seu nome',
            'email' => 'o e-mail', 'usuario' => 'o usuário para entrar', 'senha' => 'a senha', 'profissao' => 'a sua profissão',
            'numero' => 'o número no conselho', 'uf_conselho' => 'a UF do conselho', 'aceite' => 'o aceite dos termos', 'token' => 'o convite',
        ], [
            'email.unique' => 'Use "Esqueci a senha" na tela de entrada: este e-mail já tem cadastro.',
            'usuario.unique' => 'Escolha outro usuário: este já existe.',
            'usuario.regex' => 'Use só letras, números, ponto, hífen ou sublinhado.',
            'aceite.accepted' => 'Aceite os termos de uso e a política de privacidade para criar a clínica.',
            'numero.required' => 'Informe o número do seu registro no conselho.',
        ]);

        $convite = null;
        if (! empty($d['token'])) {
            $convite = $convites->resolver((string) $d['token']);
            if ($convite === null) {
                return back()->withInput($request->except('senha'))
                    ->withErrors(['convite' => 'Peça ao paciente um convite novo: este já foi usado ou venceu.']);
            }
        }

        try {
            $criar->cadastrar($d, $convite);
        } catch (RuntimeException $e) {
            Log::warning('clinica.cadastro.indisponivel', ['erro' => $e->getMessage()]);

            return back()->withInput($request->except('senha'))
                ->with('status', ['success' => 0, 'msg' => 'Tente de novo em instantes ou fale com a gente: não foi possível criar a clínica agora.']);
        }

        return redirect()->route('login.vivafibro')->with('status', [
            'success' => 1,
            'msg' => 'Clínica criada no plano Grátis. Entre com o usuário e a senha que você cadastrou.',
        ]);
    }

    /** @return array<string, mixed> */
    private function props(?array $convite, ?string $erro): array
    {
        $profissoes = [];
        foreach ((array) config('clinica.profissoes') as $chave => $p) {
            $profissoes[] = ['chave' => $chave, 'rotulo' => $p['rotulo'], 'conselho' => $p['conselho']];
        }

        return [
            'erro' => $erro,
            'convite' => $convite,
            'profissoes' => $profissoes,
            'planos' => PlanosController::vitrine(),
        ];
    }
}
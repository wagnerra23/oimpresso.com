<?php

declare(strict_types=1);

namespace Modules\Associacoes\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\CadastroPeloLink;
use Modules\Associacoes\Services\Consentimentos;

/**
 * Cadastro em 30 segundos (E1-01 · ADR 0478).
 *
 *  - `show`/`store`: página PÚBLICA `/associacoes/entrar/{codigo}`, no celular, sem login. Código
 *    ruim, associação parada ou pacote desligado = o mesmo estado vazio ("Este link não abre").
 *    O POST só valida e enfileira ({@see CadastroPeloLink::cadastrar()}): a resposta é SEMPRE a mesma
 *    ("Recebemos"), sem PIN nem link, com o mesmo custo. Nada distingue celular novo de ficha que já
 *    existe — nem a tela, nem as props, nem o status, nem o tempo.
 *  - `confirmarShow`/`confirmarStore`: `/associacoes/confirmar/{token}`, PÚBLICA. O link chega no
 *    WhatsApp da ficha que já existia; a pessoa marca os aceites e digita o PIN, e só então vira
 *    associada (prova de posse do número). Link ruim, vencido ou usado = o mesmo estado vazio.
 *  - `cartaz`/`trocar`: a associação vê o link e o QR para imprimir e troca o código. Exige
 *    `associacoes.editar` e o alcance sobre a associação; fora dele, 404.
 */
class CadastroPeloLinkController extends Controller
{
    public function __construct(
        private readonly CadastroPeloLink $cadastro,
        private readonly Consentimentos $consentimentos,
        private readonly AssociacoesAcesso $acesso,
    ) {}

    public function show(Request $request, string $codigo): Response
    {
        $a = $this->cadastro->associacaoDoCodigo($codigo);
        $resultado = $request->session()->get('cadastro_resultado');

        return Inertia::render('Associacoes/Public/Cadastro', [
            'associacao' => $a === null ? null : ['nome' => (string) $a->nome, 'sigla' => $a->sigla, 'cidade' => (string) $a->cidade],
            'aceites' => $a === null ? [] : $this->consentimentos->textos(),
            'enviar' => $a === null ? null : '/associacoes/entrar/'.$codigo,
            'modo' => 'cadastro',
            'resultado' => is_array($resultado) ? $resultado : null,
        ]);
    }

    public function store(Request $request, string $codigo): RedirectResponse
    {
        $a = $this->cadastro->associacaoDoCodigo($codigo);
        abort_if($a === null, 404);
        $d = $request->validate([
            'nome' => ['required', 'string', 'max:120'],
            'celular' => ['required', 'string', 'max:30'],
            'cidade' => ['nullable', 'string', 'max:120'],
            'aceites' => ['required', 'array'],
            'aceites.*' => ['boolean'],
        ], [
            'nome.required' => 'Escreva o seu nome e sobrenome.',
            'celular.required' => 'Escreva o seu celular com DDD.',
            'aceites.required' => 'Para fazer parte da associação, marque o primeiro aceite.',
        ]);

        $r = $this->cadastro->cadastrar($a, [
            'nome' => (string) $d['nome'], 'celular' => (string) $d['celular'], 'cidade' => $d['cidade'] ?? null,
            'aceites' => array_map(static fn ($v) => (bool) $v, (array) $d['aceites']),
        ], $request->ip());

        return redirect()->to('/associacoes/entrar/'.$codigo)->with('cadastro_resultado', [
            'situacao' => $r['situacao'], 'primeiro_nome' => $r['primeiro_nome'],
        ]);
    }

    /**
     * Confirmação da ficha que já existia (E1-02): o link chega no WhatsApp DA FICHA; a pessoa marca
     * os aceites e digita o PIN. Link vencido, já usado ou ruim = o mesmo estado vazio.
     */
    public function confirmarShow(Request $request, string $token): Response
    {
        $achado = $this->cadastro->pendenteDoToken($token);
        $resultado = $request->session()->get('cadastro_resultado');
        $a = $achado['associacao'] ?? null;
        if ($a === null && is_array($resultado)) {
            // Acabou de confirmar: o link não vale mais, mas a tela mostra o "Pronto" uma vez.
            return Inertia::render('Associacoes/Public/Cadastro', ['associacao' => $resultado['associacao'] ?? null, 'aceites' => [], 'enviar' => null,
                'modo' => 'confirmar', 'resultado' => ['situacao' => (string) $resultado['situacao'], 'primeiro_nome' => '']]);
        }

        return Inertia::render('Associacoes/Public/Cadastro', [
            'associacao' => $a === null ? null : ['nome' => (string) $a->nome, 'sigla' => $a->sigla, 'cidade' => (string) $a->cidade],
            'aceites' => $a === null ? [] : $this->consentimentos->textos(),
            'enviar' => $a === null ? null : '/associacoes/confirmar/'.$token,
            'modo' => 'confirmar',
            'resultado' => null,
        ]);
    }

    public function confirmarStore(Request $request, string $token): RedirectResponse
    {
        $achado = $this->cadastro->pendenteDoToken($token);
        abort_if($achado === null, 404);
        $d = $request->validate([
            'pin' => ['required', 'string', 'regex:/^\d{4}$/'],
            'aceites' => ['required', 'array'],
            'aceites.*' => ['boolean'],
        ], [
            'pin.required' => 'Digite o PIN que chegou no WhatsApp.',
            'pin.regex' => 'O PIN tem 4 números.',
            'aceites.required' => 'Para fazer parte da associação, marque o primeiro aceite.',
        ]);
        $situacao = $this->cadastro->confirmar($token, (string) $d['pin'], array_map(static fn ($v) => (bool) $v, (array) $d['aceites']));
        $a = $achado['associacao'];

        return redirect()->to('/associacoes/confirmar/'.$token)->with('cadastro_resultado', [
            'situacao' => $situacao, 'associacao' => ['nome' => (string) $a->nome, 'sigla' => $a->sigla, 'cidade' => (string) $a->cidade],
        ]);
    }

    public function cartaz(Request $request, int $id): Response
    {
        $a = $this->alcancavel($request, $id);
        $codigo = $this->cadastro->codigo($a);

        return Inertia::render('Associacoes/CadastroPeloLink', [
            'associacao' => ['id' => (int) $a->id, 'nome' => (string) $a->nome, 'sigla' => $a->sigla, 'cidade' => (string) $a->cidade],
            'url' => $this->cadastro->url($codigo),
            'pode_receber' => $this->cadastro->associacaoDoCodigo($codigo) !== null,
            'aguardando' => $this->cadastro->aguardando($a),
        ]);
    }

    public function trocar(Request $request, int $id): RedirectResponse
    {
        $a = $this->alcancavel($request, $id);
        $this->cadastro->novoCodigo($a);

        return back()->with('success', 'Link trocado. O cartaz antigo não abre mais: imprima o novo.');
    }

    private function alcancavel(Request $request, int $id): Associacao
    {
        $user = $request->user();
        abort_unless($user->can(AssociacoesAcesso::PERMISSAO_EDITAR) || $user->can('superadmin'), 403);
        $biz = (int) $request->session()->get('user.business_id');
        abort_if($biz <= 0, 403);
        $query = Associacao::query()->where('assoc_associacoes.business_id', $biz)->whereKey($id);

        /** @var Associacao $a */
        $a = $this->acesso->restringir($query, $user, 'id')->firstOrFail();

        return $a;
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Acesso\AcessoDoAplicativo;
use App\Services\Acesso\Alcance;
use App\Services\Acesso\Aparelhos;
use App\Services\Acesso\CamposSensiveis;
use App\Services\Acesso\ConferenciaDeSeguranca;
use App\Services\Acesso\ConflitosDeFuncao;
use App\Services\Acesso\CopiaDosDados;
use App\Services\Acesso\EnderecoDeRede;
use App\Services\Acesso\Excluidos;
use App\Services\Acesso\HistoricoDeEntradas;
use App\Services\Acesso\LeituraSensivel;
use App\Services\Acesso\LiberacaoDoSuporte;
use App\Services\Acesso\Planilha;
use App\Services\Acesso\ProtecaoDeConta;
use App\Services\Acesso\QuemMudaria;
use App\Services\Acesso\QuemPode;
use App\Services\Acesso\RegistroDeAcesso;
use App\Services\Acesso\RegrasDaEmpresa;
use App\Services\Acesso\RevisaoDeAcessos;
use App\Services\Acesso\SegundoFator;
use App\Services\Acesso\Substituicao;
use App\Services\Acesso\TrocaDeDono;
use App\Services\Acesso\TrocaDeSenha;
use App\Services\Acesso\UsoPorArea;
use App\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Segurança da empresa: regras de acesso, quem está conectado, histórico de entradas e nota. Só administrador. */
final class SegurancaController extends Controller
{
    /** Regras de sim ou não que a própria empresa liga; as da plataforma não entram aqui. */
    private const CONFERENCIAS = ['conferir_leituras', 'conferir_loja', 'conferir_jana', 'relatorios_so_as_proprias', 'conferir_funcao_de_terceiros', 'separar_tarefas', 'encerrar_outros_ao_trocar_senha', 'avisar_lugar_novo', 'copia_dos_dados', 'pedir_senha_de_novo', 'auditar_leitura', 'contar_uso', 'proprio_limite', 'senha_em_todo_cadastro', 'menu_segue_permissao', 'varias_empresas'];

    public function __construct(
        private readonly RegrasDaEmpresa $regras,
        private readonly Aparelhos $aparelhos,
        private readonly HistoricoDeEntradas $historico,
        private readonly LiberacaoDoSuporte $suporte,
    ) {}

    public function index(Request $request): Response
    {
        $biz = $this->empresa($request);

        return Inertia::render('Seguranca/Index', [
            'regras' => $this->regras->de($biz),
            'funcoes' => Role::query()->where('business_id', $biz)->orderBy('name')->get(['id', 'name'])
                ->map(fn ($r) => ['id' => (int) $r->id, 'nome' => (string) preg_replace('/#\d+$/', '', $r->name)])->values(),
            'campos_sensiveis' => CamposSensiveis::GRUPOS,
            'pessoas' => $this->pessoas($biz),
            'meu_ip' => EnderecoDeRede::de($request),
            'filtros' => $this->filtros($request),
            'resultados' => HistoricoDeEntradas::RESULTADOS,
            'aparelhos' => Inertia::defer(fn () => $this->aparelhos->de($biz, null, $request->session()->getId()), 'uso'),
            'entradas' => Inertia::defer(fn () => $this->historico->consulta($biz, $this->filtros($request))->paginate(30)->withQueryString(), 'uso'),
            'alertas' => Inertia::defer(fn () => $this->historico->alertas($biz), 'uso'),
            'suporte' => Inertia::defer(fn () => ['fechado' => $this->suporte->fechada($biz), 'entradas' => $this->suporte->entradas($biz)], 'uso'),
            'avisos_proprios' => $this->regras->vale('avisos_proprios', $biz),
            'documentacao_da_api' => \Illuminate\Support\Facades\Route::has('connector.documentacao'),
            'copia_ligada' => CopiaDosDados::ligada($biz),
            'copias' => Inertia::defer(fn () => app(CopiaDosDados::class)->de($biz), 'uso'),
            // Quem pode o quê: só vem no partial reload que pergunta por uma pessoa ou por uma permissão.
            'permissoes' => Inertia::optional(fn () => collect(app(QuemPode::class)->catalogo())->map(fn ($p, $nome) => ['nome' => $nome] + $p)->values()),
            'pode' => Inertia::optional(fn () => app(QuemPode::class)->pessoa($biz, (int) $request->query('pessoa'))),
            'quem' => Inertia::optional(fn () => app(QuemPode::class)->permissao($biz, (string) $request->query('permissao'))),
            'governanca' => Inertia::defer(fn () => [
                'revisao' => app(RevisaoDeAcessos::class)->daEmpresa($biz),
                'conflitos' => app(ConflitosDeFuncao::class)->daEmpresa($biz),
                'uso' => app(UsoPorArea::class)->sugestoes($biz),
            ], 'uso'),
            'substitutos' => Inertia::defer(fn () => app(Substituicao::class)->daEmpresa($biz), 'uso'),
            'alcances' => Inertia::defer(fn () => app(Alcance::class)->daEmpresa($biz), 'uso'),
            'dono' => app(TrocaDeDono::class)->atual($biz),
            'sou_dono' => (int) ($request->user()->id) === (int) (app(TrocaDeDono::class)->atual($biz)['id'] ?? 0),
            'excluidos' => Inertia::defer(fn () => collect([...app(Excluidos::class)->daEmpresa($biz), ...app(\App\Services\Acesso\LancamentosApagados::class)->daEmpresa($biz)])->sortByDesc('quando')->values()->all(), 'uso'),
            'leituras' => Inertia::defer(fn () => LeituraSensivel::de($biz), 'uso'),
            'conferencia' => Inertia::defer(fn () => app(ConferenciaDeSeguranca::class)->da($biz), 'uso'),
        ]);
    }

    public function salvar(Request $request): JsonResponse
    {
        $biz = $this->empresa($request);
        $dados = $request->validate([
            'segundo_fator' => ['sometimes', Rule::in(['livre', 'todos', 'funcoes'])],
            'segundo_fator_funcoes' => 'sometimes|array',
            'segundo_fator_funcoes.*' => ['integer', Rule::exists('roles', 'id')->where('business_id', $biz)],
            ...$this->formatoDeHorarioERedes(),
            'senha_minimo' => 'sometimes|integer|between:'.TrocaDeSenha::MINIMO.',64',
            'senha_validade_dias' => 'sometimes|integer|between:0,730',
            'senha_sem_repetir' => 'sometimes|integer|between:0,12',
            'sem_uso_dias' => ['sometimes', 'integer', Rule::when(fn ($d) => (int) $d->sem_uso_dias !== 0, 'between:15,180')],
            'suporte_pede_sim' => 'sometimes|boolean',
            'campos_escondidos' => 'sometimes|array:'.implode(',', array_keys(CamposSensiveis::GRUPOS)),
            'campos_escondidos.*' => 'array',
            'campos_escondidos.*.*' => ['integer', Rule::exists('roles', 'id')->where('business_id', $biz)],
            ...array_fill_keys(self::CONFERENCIAS, 'sometimes|boolean'),
        ]);

        $antes = $this->regras->de($biz);
        foreach (['suporte_pede_sim', 'copia_dos_dados'] as $soDaEmpresa) {
            abort_if(array_key_exists($soDaEmpresa, $dados) && (bool) $dados[$soDaEmpresa] !== (bool) $antes[$soDaEmpresa]
                && $request->session()->has('acesso_plataforma_por'), 403, 'Só o administrador da empresa muda esta regra.');
        }
        $depois = $this->regras->salvar($biz, $dados);
        app(RegistroDeAcesso::class)->mudou(\App\Business::findOrFail($biz), 'regra_de_acesso_alterada', $antes, $depois, $biz);
        $mudouOCodigo = [$antes['segundo_fator'], $antes['segundo_fator_funcoes']] != [$depois['segundo_fator'], $depois['segundo_fator_funcoes']];
        $n = $mudouOCodigo && $depois['segundo_fator'] !== 'livre' ? AcessoDoAplicativo::encerrarSemCodigo($biz) : 0;

        return response()->json(['success' => true, 'regras' => $depois,
            'msg' => 'Regras salvas.'.($n > 0 ? ' '.($n === 1 ? '1 acesso do aplicativo foi encerrado' : "{$n} acessos do aplicativo foram encerrados").': a pessoa entra de novo com o código.' : '')]);
    }

    /** O sim do cliente para o suporte entrar, com hora para acabar. Zero encerra já. */
    public function liberarSuporte(Request $request): JsonResponse
    {
        $biz = $this->empresa($request);
        // Quem entrou pelo suporte não autoriza a si mesmo.
        abort_if($request->session()->has('acesso_plataforma_por'), 403, 'Só o administrador da empresa libera o suporte.');
        $horas = (int) $request->validate(['horas' => ['required', Rule::in([0, ...LiberacaoDoSuporte::PRAZOS_HORAS])]])['horas'];
        $ate = $this->suporte->liberar($biz, $horas);
        app(RegistroDeAcesso::class)->aconteceu(\App\Business::findOrFail($biz), 'suporte_liberado', $biz, ['ate' => $ate]);

        return response()->json(['success' => true, 'msg' => $ate === null ? 'Autorização encerrada.' : 'Suporte liberado.']);
    }

    /** @return array<string, mixed> */
    private function formatoDeHorarioERedes(): array
    {
        return [
            'horario' => 'sometimes|nullable|array',
            'horario.dias' => 'required_with:horario|array|min:1',
            'horario.dias.*' => 'integer|between:1,7',
            'horario.de' => 'required_with:horario|date_format:H:i',
            'horario.ate' => 'required_with:horario|date_format:H:i|different:horario.de',
            'redes' => 'sometimes|nullable|array|max:50',
            'redes.*' => ['bail', 'string', function ($campo, $valor, $recusar) {
                if (! is_string($valor)) {
                    return; // a regra anterior já recusou
                }
                [$ip, $faixa] = explode('/', $valor, 2) + [1 => null];
                $max = str_contains($ip, ':') ? 128 : 32;
                if (! filter_var($ip, FILTER_VALIDATE_IP) || ($faixa !== null && (! ctype_digit($faixa) || (int) $faixa < 8 || (int) $faixa > $max))) {
                    $recusar("“{$valor}” não é um endereço de rede válido.");
                }
            }],
        ];
    }

    /** Antes de ligar horário ou rede: quem entrou nos últimos 30 dias fora do que a regra permite. */
    public function previa(Request $request): JsonResponse
    {
        $biz = $this->empresa($request);
        $dados = $request->validate($this->formatoDeHorarioERedes());

        return response()->json(['pessoas' => $this->regras->quemFicariaDeFora($biz, $dados['horario'] ?? null, $dados['redes'] ?? [])]);
    }

    /** Antes de ligar as conferências: quem mudaria e o que deixaria de ver ou fazer. */
    public function quemMudaria(Request $request): JsonResponse
    {
        return response()->json(['regras' => app(QuemMudaria::class)->daEmpresa($this->empresa($request))]);
    }

    public function encerrar(Request $request, string $id): JsonResponse
    {
        $ok = $this->aparelhos->encerrar($this->empresa($request), $id, (int) $request->user()->id);

        return response()->json(['success' => $ok, 'msg' => $ok ? 'Conexão encerrada.' : 'Esta conexão já tinha sido encerrada.'], $ok ? 200 : 404);
    }

    public function encerrarPessoa(Request $request, int $user): JsonResponse
    {
        $biz = $this->empresa($request);
        $alvo = User::query()->where('business_id', $biz)->findOrFail($user);
        $n = $this->aparelhos->encerrarTudo($biz, (int) $alvo->id, (int) $request->user()->id, $request->session()->getId());
        app(RegistroDeAcesso::class)->aconteceu($alvo, 'conexoes_encerradas', $biz, ['quantas' => $n]);

        return response()->json(['success' => true, 'msg' => $n === 0 ? 'Nenhuma conexão aberta.' : "{$n} conexões encerradas."]);
    }

    /** Prazo do acesso, e desligar o segundo fator de quem perdeu o celular e os códigos. */
    public function pessoa(Request $request, int $user): JsonResponse
    {
        $biz = $this->empresa($request);
        $alvo = User::query()->where('business_id', $biz)->findOrFail($user);
        $dados = $request->validate(['valido_ate' => 'sometimes|nullable|date_format:Y-m-d', 'desligar_fator' => 'sometimes|boolean', 'liberar' => 'sometimes|boolean']);
        if ($dados['liberar'] ?? false) {
            $this->historico->anotar($alvo, 'liberado', $request);
            app(RegistroDeAcesso::class)->aconteceu($alvo, 'conta_liberada', $biz);
        }

        if (array_key_exists('valido_ate', $dados)) {
            $motivo = DB::transaction(function () use ($alvo, $biz, $dados): ?string {
                if ($dados['valido_ate'] !== null && ($motivo = app(ProtecaoDeConta::class)->unicoSemPrazo($alvo, $biz))) {
                    return $motivo;
                }
                $antes = DB::table('acesso_contas')->where('user_id', $alvo->id)->value('valido_ate');
                DB::table('acesso_contas')->updateOrInsert(['user_id' => $alvo->id], ['business_id' => $biz, 'valido_ate' => $dados['valido_ate'], 'updated_at' => now()]);
                app(RegistroDeAcesso::class)->mudou($alvo, 'acesso_alterado', ['valido_ate' => $antes], ['valido_ate' => $dados['valido_ate']], $biz);

                return null;
            });
            if ($motivo !== null) {
                return response()->json(['success' => false, 'msg' => $motivo], 422);
            }
        }
        if ($dados['desligar_fator'] ?? false) {
            app(SegundoFator::class)->desligar($alvo);
            app(RegistroDeAcesso::class)->mudou($alvo, 'acesso_alterado', ['segundo_fator' => 'ligado'], ['segundo_fator' => 'desligado'], $biz);
        }

        return response()->json(['success' => true, 'msg' => 'Salvo.']);
    }

    public function exportar(Request $request): StreamedResponse
    {
        $biz = $this->empresa($request);
        $consulta = $this->historico->consulta($biz, $this->filtros($request))->reorder('e.id');
        app(RegistroDeAcesso::class)->aconteceu(\App\Business::findOrFail($biz), 'dados_exportados', $biz, ['o_que' => 'historico de entradas']);
        $linhas = (function () use ($consulta): iterable {
            foreach ($consulta->cursor() as $l) {
                yield [$l->created_at, trim($l->first_name.' '.$l->last_name), $l->usuario,
                    HistoricoDeEntradas::RESULTADOS[$l->resultado] ?? $l->resultado, $l->canal, $l->aparelho, $l->ip];
            }
        })();

        return Planilha::baixar('entradas', ['Quando', 'Pessoa', 'Usuário', 'Resultado', 'Canal', 'Aparelho', 'IP'], $linhas);
    }

    /** Cópia de todos os dados da empresa. Pede a senha de novo e não vale para quem entrou pelo suporte. */
    public function pedirCopia(Request $request): JsonResponse
    {
        $biz = $this->empresa($request);
        abort_unless(CopiaDosDados::ligada($biz), 404);
        abort_if($request->session()->has('acesso_plataforma_por'), 403, 'A cópia dos dados é pedida pelo administrador da empresa.');
        $senha = (string) $request->validate(['senha' => 'required|string'], ['senha.required' => 'Digite a sua senha.'])['senha'];
        /** @var User $eu */
        $eu = $request->user();
        if (! Hash::check($senha, (string) $eu->password)) {
            return response()->json(['success' => false, 'msg' => 'A senha não confere.'], 422);
        }
        if ($motivo = app(CopiaDosDados::class)->pedir($biz, $eu)) {
            return response()->json(['success' => false, 'msg' => $motivo], 422);
        }
        app(RegistroDeAcesso::class)->aconteceu(\App\Business::findOrFail($biz), 'dados_exportados', $biz, ['o_que' => 'todos os dados da empresa']);

        return response()->json(['success' => true, 'msg' => 'A cópia começou. Ela aparece aqui quando ficar pronta.']);
    }

    public function baixarCopia(Request $request, string $id): StreamedResponse
    {
        $biz = $this->empresa($request);
        abort_unless(CopiaDosDados::ligada($biz), 404);
        abort_if($request->session()->has('acesso_plataforma_por'), 403, 'A cópia dos dados é baixada pelo administrador da empresa.');
        $caminho = app(CopiaDosDados::class)->arquivo($biz, $id) ?? abort(404, 'Esta cópia venceu. Peça outra.');
        app(RegistroDeAcesso::class)->aconteceu(\App\Business::findOrFail($biz), 'copia_baixada', $biz);

        return CopiaDosDados::disco()->download($caminho, 'meus-dados-'.now()->format('Y-m-d').'.zip');
    }

    /** Conferência de acessos: uma linha por pessoa e permissão. */
    public function exportarPermissoes(Request $request): StreamedResponse
    {
        $biz = $this->empresa($request);
        app(RegistroDeAcesso::class)->aconteceu(\App\Business::findOrFail($biz), 'dados_exportados', $biz, ['o_que' => 'quem pode o que']);

        return Planilha::baixar('quem-pode-o-que', ['Pessoa', 'Usuário', 'Funções', 'Área', 'Permissão'], app(QuemPode::class)->linhas($biz));
    }

    private function empresa(Request $request): int
    {
        $biz = (int) $request->session()->get('user.business_id');
        app(ProtecaoDeConta::class)->exigirAdministrador($request->user(), $biz);

        return $biz;
    }

    /** @return array<string, string|null> */
    private function filtros(Request $request): array
    {
        return $request->validate([
            'user_id' => 'nullable|integer', 'resultado' => ['nullable', Rule::in(array_keys(HistoricoDeEntradas::RESULTADOS))],
            'de' => 'nullable|date_format:Y-m-d', 'ate' => 'nullable|date_format:Y-m-d',
        ]) + ['user_id' => null, 'resultado' => null, 'de' => null, 'ate' => null];
    }

    /** @return array<int, array<string, mixed>> */
    private function pessoas(int $biz): array
    {
        $dias = (int) $this->regras->de($biz)['sem_uso_dias'];
        $paradas = $dias < 1 ? [] : User::query()->where('business_id', $biz)->where('user_type', 'user')->where('allow_login', 1)->get()
            ->mapWithKeys(fn (User $u) => [(int) $u->id => $this->regras->contaParada($u) !== null])->all();

        return DB::table('users as u')->leftJoin('acesso_contas as c', 'c.user_id', '=', 'u.id')
            ->where('u.business_id', $biz)->where('u.user_type', 'user')->where('u.allow_login', 1)->whereNull('u.deleted_at')
            ->orderBy('u.first_name')->get(['u.id', 'u.first_name', 'u.last_name', 'u.username', 'u.status', 'c.valido_ate', 'c.fator_ligado_em'])
            ->map(fn ($p) => ['parada' => $paradas[(int) $p->id] ?? false, 'id' => (int) $p->id, 'nome' => trim($p->first_name.' '.$p->last_name), 'usuario' => $p->username,
                'ativo' => $p->status === 'active', 'valido_ate' => $p->valido_ate, 'segundo_fator' => $p->fator_ligado_em !== null])->all();
    }
}

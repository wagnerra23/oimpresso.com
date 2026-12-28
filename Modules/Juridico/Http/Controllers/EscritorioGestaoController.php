<?php

namespace Modules\Juridico\Http\Controllers;

use App\Contact;
use App\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Juridico\Entities\Acesso;
use Modules\Juridico\Entities\Advogado;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Services\JuridicoAcesso;
use Modules\Superadmin\Entities\Package;
use Modules\Superadmin\Entities\Subscription;
use Modules\Superadmin\Http\Controllers\SubscriptionController;
use Modules\Superadmin\Support\RotuloAssinatura;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Gestão do escritório no AdvPerícia (US-JURIDICO-020/021 · ADR 0468 · protótipos Plano, Equipe e Auditoria).
 *
 *  - plano:     MOSTRA e ENCAMINHA. Lê o pacote e a assinatura do Superadmin (os planos são pacotes com
 *               `juridico_escritorio`); trocar de plano e pagar acontecem na tela de assinatura do Superadmin, a
 *               mesma dos outros módulos pagos. Nenhuma cobrança nova; nenhum valor calculado aqui (o texto do preço
 *               sai do mesmo formatador da tela de assinatura); nenhum valor ligado a caso. Exige a permissão da
 *               tela de assinatura (`superadmin.access_package_subscriptions`);
 *  - equipe:    usuários e papéis da empresa (Spatie, papéis `Nome#biz`), sem tabela nova: quem tem o Jurídico,
 *               o registro na OAB e o último acesso. Convidar e editar levam à tela de usuários. Exige `user.view`;
 *  - auditoria: o registro de acesso (jr_acessos) do escritório, só leitura, com filtro e exportação em CSV
 *               (a exportação também é registrada). Exige `user.view`.
 *
 * Tudo filtrado pela empresa da sessão (escopo global de business_id nas Entities do Juridico; filtro explícito nas
 * tabelas do núcleo e do Superadmin).
 */
class EscritorioGestaoController extends Controller
{
    public const PERMISSAO_PLANO = 'superadmin.access_package_subscriptions';

    public const PERMISSAO_EQUIPE = 'user.view';

    /** Rótulo de cada ação do registro de acesso. */
    public const ACOES = [
        'autorizacao_concedida' => 'Registrou o consentimento',
        'autorizacao_revogada' => 'Revogou o consentimento',
        'caso_visto' => 'Abriu o caso',
        'caso_alterado' => 'Alterou o caso',
        'caso_aberto' => 'Abriu um caso novo',
        'dossie_visto' => 'Abriu a prévia do dossiê',
        'cnis_importado' => 'Importou o CNIS',
        'exportado' => 'Exportou',
        'documento_gerado' => 'Gerou documento',
        'documento_baixado' => 'Baixou documento',
        'documento_assinado' => 'Conferiu assinatura',
        'prazo_criado' => 'Incluiu prazo',
        'prazo_cumprido' => 'Cumpriu prazo',
        'matriz_ligada' => 'Ligou prova ao quesito',
        'prova_enviada' => 'Enviou prova',
        'prova_baixada' => 'Abriu a prova',
        'provas_vistas' => 'Viu as provas',
        'caso_encerrado' => 'Encerrou o caso', 'caso_transferido' => 'Passou o caso para outra pessoa', 'equipe_mudou' => 'Mudou a equipe do caso', 'etapa_mudou' => 'Mudou a etapa',
        'sigilo_ligado' => 'Marcou como sigiloso', 'sigilo_desligado' => 'Tirou o sigilo', 'prazo_conferido' => 'Conferiu prazo', 'prazo_cancelado' => 'Cancelou prazo', 'andamento_explicado' => 'Explicou o andamento ao cliente',
        'contrato_criado' => 'Gravou contrato de honorário', 'exito_cobrado' => 'Cobrou êxito', 'hora_tirada' => 'Tirou hora das contas', 'despesa_tirada' => 'Tirou despesa das contas', 'dinheiro_do_cliente' => 'Lançou dinheiro do cliente', 'peca_versao' => 'Gravou versão da peça', 'peca_para_aprovar' => 'Pediu aprovação da peça',
        'peca_aprovada' => 'Aprovou a peça', 'peca_devolvida' => 'Devolveu a peça', 'peca_protocolada' => 'Protocolou a peça', 'diligencia_pedida' => 'Pediu diligência',
    ];

    /** Filtros da auditoria (protótipo): ações de cada grupo. "Tudo" não filtra. */
    public const FILTROS = [
        'saude' => ['rotulo' => 'Dado de saúde', 'acoes' => ['provas_vistas', 'prova_baixada', 'prova_enviada', 'dossie_visto', 'cnis_importado', 'matriz_ligada']],
        'exportacoes' => ['rotulo' => 'Exportações', 'acoes' => ['exportado', 'documento_baixado']],
        'consentimento' => ['rotulo' => 'Consentimento', 'acoes' => ['autorizacao_concedida', 'autorizacao_revogada']],
    ];

    private const LIMITE_TELA = 500;

    private const LIMITE_CSV = 5000;

    public function __construct(private readonly JuridicoAcesso $acesso) {}

    // ── Plano e cobrança ────────────────────────────────────────────────────────────────────────────────────────

    public function plano(Request $request): Response
    {
        abort_unless($request->user()->can(self::PERMISSAO_PLANO), 403);
        $biz = (int) $request->session()->get('user.business_id');

        return Inertia::render('Juridico/EscritorioPlano', [
            'plano' => Inertia::defer(fn () => $this->montarPlano($biz, $request->user()->can('superadmin'))),
            'urls' => ['assinatura' => '/subscription'],
        ]);
    }

    /** @return array<string, mixed> */
    private function montarPlano(int $biz, bool $veOculto): array
    {
        /** @var Subscription|null $ativa */
        $ativa = \Modules\Superadmin\Services\LicencaDaEmpresa::vigente($biz);
        $detalhes = (array) ($ativa?->package_details ?? []);

        $pacotes = Package::active()->orderBy('sort_order')->get()
            ->reject(fn (Package $p) => (int) $p->is_private === 1 && ! $veOculto)
            ->filter(fn (Package $p) => ! empty(((array) $p->custom_permissions)[JuridicoAcesso::PACOTE_ESCRITORIO] ?? null))
            ->map(fn (Package $p) => [
                'id' => (int) $p->id,
                'nome' => (string) $p->name,
                'descricao' => (string) $p->description,
                'preco' => $this->preco($p->price),
                'intervalo' => (string) $p->interval,
                'intervalo_count' => (int) $p->interval_count,
                'usuarios' => (int) $p->user_count,
                'trial_dias' => (int) $p->trial_days,
                'atual' => $ativa !== null && (int) $ativa->package_id === (int) $p->id,
                'pagar' => '/subscription/'.$p->id.'/pay',
            ])->values();

        $historico = Subscription::query()->where('business_id', $biz)->orderByDesc('start_date')->orderByDesc('id')->limit(24)->get()
            ->map(fn (Subscription $s) => [
                'id' => (int) $s->id,
                'pacote' => (string) (((array) $s->package_details)['name'] ?? ''),
                'inicio' => $s->start_date?->toDateString(),
                'fim' => $s->end_date?->toDateString(),
                'trial_fim' => $s->trial_end_date ? date('Y-m-d', strtotime((string) $s->trial_end_date)) : null,
                'preco' => $this->preco($s->package_price),
                'situacao' => RotuloAssinatura::de($s->status, $s->end_date),
            ])->values();

        return [
            'ativa' => $ativa === null ? null : [
                'pacote' => (string) ($detalhes['name'] ?? ''),
                'inicio' => $ativa->start_date?->toDateString(),
                'fim' => $ativa->end_date?->toDateString(),
                'trial_fim' => $ativa->trial_end_date ? date('Y-m-d', strtotime((string) $ativa->trial_end_date)) : null,
                'preco' => $this->preco($ativa->package_price),
                'situacao' => RotuloAssinatura::de($ativa->status, $ativa->end_date),
                'tem_juridico' => ! empty($detalhes[JuridicoAcesso::PACOTE_ESCRITORIO] ?? null),
            ],
            'uso' => [
                'usuarios' => $this->usuariosAtivos($biz),
                'usuarios_limite' => isset($detalhes['user_count']) ? (int) $detalhes['user_count'] : null,
                'casos' => $this->acesso->casosDoEscritorio()->count(),
            ],
            'pacotes' => $pacotes,
            'historico' => $historico,
        ];
    }

    /**
     * Texto do preço como a tela de assinatura do Superadmin mostra (o mesmo formatador). Nenhuma conta aqui.
     * Sem moeda configurada, o texto não aparece em vez de inventar um.
     */
    private function preco($valor): ?string
    {
        try {
            return app(SubscriptionController::class)->moedaComoBlade($valor);
        } catch (Throwable) {
            return null;
        }
    }

    // ── Equipe e acessos ────────────────────────────────────────────────────────────────────────────────────────

    public function equipe(Request $request): Response
    {
        abort_unless($request->user()->can(self::PERMISSAO_EQUIPE), 403);
        $biz = (int) $request->session()->get('user.business_id');
        $user = $request->user();

        return Inertia::render('Juridico/EscritorioEquipe', [
            'pessoas' => Inertia::defer(fn () => $this->pessoas($biz, (int) $user->getAuthIdentifier())),
            'limite' => fn () => $this->limiteDeUsuarios($biz),
            'pode' => ['convidar' => $user->can('user.create'), 'editar' => $user->can('user.update'), 'papeis' => $user->can('roles.view')],
            'urls' => ['convidar' => '/users?novo=1', 'usuarios' => '/users', 'papeis' => '/roles'],
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function pessoas(int $biz, int $eu): array
    {
        $oab = Advogado::query()->ativos()->get(['user_id', 'oab_numero', 'oab_uf'])
            ->mapWithKeys(fn (Advogado $a) => [(int) $a->user_id => "OAB {$a->oab_uf} {$a->oab_numero}"]);
        $ultimo = Acesso::query()->whereNotNull('user_id')->selectRaw('user_id, MAX(created_at) as em')->groupBy('user_id')
            ->pluck('em', 'user_id');
        $casos = $this->acesso->casosDoEscritorio()->count();

        return User::query()->where('business_id', $biz)->user()->where('is_cmmsn_agnt', 0)
            ->with('roles:id,name')->orderBy('first_name')
            ->get(['id', 'surname', 'first_name', 'last_name', 'email', 'status'])
            ->map(function (User $u) use ($oab, $ultimo, $casos, $eu) {
                $juridico = $u->can(JuridicoAcesso::PERMISSAO);

                return [
                    'id' => (int) $u->id,
                    'nome' => trim(implode(' ', array_filter([$u->surname, $u->first_name, $u->last_name]))),
                    'email' => (string) $u->email,
                    // "Advogado#98" → "Advogado", como a tela de usuários.
                    'papel' => ($r = $u->getRoleNames()->first()) ? explode('#', (string) $r, 2)[0] : null,
                    'juridico' => $juridico,
                    'casos' => $juridico ? $casos : 0,
                    'oab' => $oab[(int) $u->id] ?? null,
                    'ativo' => $u->status === 'active',
                    'ultimo_acesso' => isset($ultimo[$u->id]) ? date('Y-m-d H:i:s', strtotime((string) $ultimo[$u->id])) : null,
                    'voce' => (int) $u->id === $eu,
                ];
            })->values()->all();
    }

    /** @return array{usuarios: int, limite: int|null, pacote: string|null} */
    private function limiteDeUsuarios(int $biz): array
    {
        $detalhes = (array) data_get(\Modules\Superadmin\Services\LicencaDaEmpresa::vigente($biz), 'package_details', []);
        $limite = isset($detalhes['user_count']) ? (int) $detalhes['user_count'] : null;

        return [
            'usuarios' => $this->usuariosAtivos($biz),
            // 0 no pacote do Superadmin = sem limite.
            'limite' => $limite === 0 ? null : $limite,
            'pacote' => isset($detalhes['name']) ? (string) $detalhes['name'] : null,
        ];
    }

    private function usuariosAtivos(int $biz): int
    {
        return User::query()->where('business_id', $biz)->user()->where('is_cmmsn_agnt', 0)->where('status', 'active')->count();
    }

    // ── Auditoria ───────────────────────────────────────────────────────────────────────────────────────────────

    public function auditoria(Request $request): Response
    {
        abort_unless($request->user()->can(self::PERMISSAO_EQUIPE), 403);
        $filtro = $this->filtro($request);

        return Inertia::render('Juridico/EscritorioAuditoria', [
            'filtro' => $filtro,
            'filtros' => collect(['tudo' => ['rotulo' => 'Tudo']] + self::FILTROS)->map(fn ($f, $k) => ['chave' => $k, 'rotulo' => $f['rotulo']])->values(),
            'contagens' => Inertia::defer(fn () => $this->contagens()),
            'registros' => Inertia::defer(fn () => $this->registros($filtro, self::LIMITE_TELA)),
            'limite' => self::LIMITE_TELA,
            'urls' => ['exportar' => '/juridico/escritorio/auditoria/exportar'],
        ]);
    }

    public function exportarAuditoria(Request $request): StreamedResponse
    {
        abort_unless($request->user()->can(self::PERMISSAO_EQUIPE), 403);
        $filtro = $this->filtro($request);
        $linhas = $this->registros($filtro, self::LIMITE_CSV);

        Acesso::query()->create([
            'business_id' => (int) $request->session()->get('user.business_id'),
            'user_id' => (int) $request->user()->getAuthIdentifier(),
            'acao' => 'exportado',
            'detalhes' => ['formato' => 'auditoria_csv', 'filtro' => $filtro, 'linhas' => count($linhas)],
        ]);

        return response()->streamDownload(function () use ($linhas) {
            $saida = fopen('php://output', 'w');
            fwrite($saida, "\xEF\xBB\xBF");
            fputcsv($saida, ['Quando', 'Quem', 'Ação', 'Detalhe', 'Caso'], ';');
            foreach ($linhas as $l) {
                fputcsv($saida, [$l['quando'], $l['quem'], $l['acao'], $l['detalhe'], $l['caso'] ?? ''], ';');
            }
            fclose($saida);
        }, 'registro-de-acessos-'.now()->format('Ymd-Hi').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
    }

    private function filtro(Request $request): string
    {
        $f = (string) $request->query('filtro', 'tudo');

        return array_key_exists($f, self::FILTROS) ? $f : 'tudo';
    }

    /**
     * Registro do escritório: acessos aos casos do escritório e os da própria gestão (sem caso). O escopo global
     * de business_id já limita à empresa da sessão.
     *
     * @return Builder<Acesso>
     */
    private function doEscritorio(): Builder
    {
        $casos = $this->acesso->casosDoEscritorio()->select('id');

        return Acesso::query()->where(fn (Builder $q) => $q->whereIn('caso_id', $casos)
            ->orWhere(fn (Builder $s) => $s->whereNull('caso_id')->whereNull('autorizacao_id')));
    }

    /** @return array<string, int> */
    private function contagens(): array
    {
        $porAcao = $this->doEscritorio()->selectRaw('acao, COUNT(*) as n')->groupBy('acao')->pluck('n', 'acao')->map(fn ($n) => (int) $n);

        return ['tudo' => (int) $porAcao->sum()] + collect(self::FILTROS)
            ->map(fn ($f) => (int) $porAcao->only($f['acoes'])->sum())->all();
    }

    /** @return list<array{id: int, quando: string|null, quem: string, acao: string, detalhe: string, caso: string|null, caso_id: int|null}> */
    private function registros(string $filtro, int $limite): array
    {
        $q = $this->doEscritorio()->orderByDesc('id')->limit($limite);
        if ($filtro !== 'tudo') {
            $q->whereIn('acao', self::FILTROS[$filtro]['acoes']);
        }
        $linhas = $q->get();
        $biz = (int) session('user.business_id');

        $usuarios = User::query()->where('business_id', $biz)->whereIn('id', $linhas->pluck('user_id')->filter()->unique())
            ->get(['id', 'surname', 'first_name', 'last_name'])
            ->mapWithKeys(fn (User $u) => [(int) $u->id => trim(implode(' ', array_filter([$u->surname, $u->first_name, $u->last_name])))]);
        $casos = $this->clientesDosCasos($biz, $linhas->pluck('caso_id')->filter()->unique());

        return $linhas->map(fn (Acesso $a) => [
            'id' => (int) $a->id,
            'quando' => $a->created_at?->toDateTimeString(),
            'quem' => $a->user_id !== null ? ($usuarios[$a->user_id] ?? 'Usuário #'.$a->user_id) : 'Sistema',
            'acao' => self::ACOES[$a->acao] ?? $a->acao,
            'detalhe' => $this->detalhe((array) $a->detalhes),
            'caso' => $a->caso_id !== null ? ($casos[$a->caso_id] ?? 'Caso #'.$a->caso_id) : null,
            'caso_id' => $a->caso_id,
        ])->values()->all();
    }

    /**
     * Nome do cliente de cada caso, pelo Model do dono (contacts), na empresa da sessão.
     *
     * @param  Collection<int, int>  $casoIds
     * @return array<int, string>
     */
    private function clientesDosCasos(int $biz, Collection $casoIds): array
    {
        if ($casoIds->isEmpty()) {
            return [];
        }
        // Caso sigiloso ou atrás de barreira aparece só pelo número.
        $casos = $this->acesso->casosDoEscritorio()->whereIn('jr_casos.id', $casoIds)->get(['jr_casos.id', 'jr_casos.contact_id']);
        $nomes = Contact::query()->where('business_id', $biz)->whereIn('id', $casos->pluck('contact_id')->filter())->pluck('name', 'id');

        return $casos->mapWithKeys(fn (Caso $c) => [(int) $c->id => (string) ($nomes[$c->contact_id] ?? 'Caso #'.$c->id)])->all();
    }

    /**
     * Detalhe legível a partir dos ids e campos gravados. O registro nunca guarda conteúdo do dossiê.
     *
     * @param  array<string, mixed>  $d
     */
    private function detalhe(array $d): string
    {
        $partes = [];
        if (($d['formato'] ?? null) === 'dossie_pdf') {
            $partes[] = 'Dossiê em PDF';
        } elseif (($d['formato'] ?? null) === 'auditoria_csv') {
            $partes[] = 'Registro de acessos em CSV';
        }
        if (isset($d['versao'])) {
            $partes[] = 'Versão '.$d['versao'].(isset($d['paginas']) ? ' · '.$d['paginas'].' páginas' : '');
        }
        if (isset($d['prova_id'])) {
            $partes[] = 'Prova #'.$d['prova_id'];
        }
        if (isset($d['quesito_id'])) {
            $partes[] = 'Quesito #'.$d['quesito_id'].(isset($d['forca']) ? ' · '.$d['forca'] : '');
        }
        if (isset($d['tipo']) && is_string($d['tipo'])) {
            $partes[] = (string) (config('juridico.tipos_prova')[$d['tipo']] ?? $d['tipo']);
        }
        if (isset($d['linhas'])) {
            $partes[] = $d['linhas'].' linhas';
        }

        return $partes === [] ? '—' : implode(' · ', $partes);
    }
}

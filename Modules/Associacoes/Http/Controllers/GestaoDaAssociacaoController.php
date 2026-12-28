<?php

declare(strict_types=1);

namespace Modules\Associacoes\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\DocumentoAssociacao;
use Modules\Associacoes\Entities\Processo;
use Modules\Associacoes\Entities\ProcessoModelo;
use Modules\Associacoes\Services\CatalogoDeDocumentos;
use Modules\Associacoes\Services\MotorDeProcessos;
use Modules\Associacoes\Services\ProntidaoDasCertidoes;
use Modules\Associacoes\Entities\Lembrete;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\DocumentosDaAssociacao;
use Modules\Associacoes\Services\PendenciaDiretoria;

/**
 * Telas da associação que não são lista de associadas (ADR 0470 · canvas aprovado):
 *  - Documentos e diretoria (/associacoes/documentos): grade com validade, envio e "Trocar
 *    diretoria pela ata" (nomes confirmados à mão; leitura automática da ata fica fora).
 *  - Regra da mensalidade (valor, dia, conta que recebe e "gerar para novas") gravada pelo Painel.
 *  - Lembretes (/associacoes/mensalidades/lembretes): ligado, canal e texto de cada lembrete. O
 *    ENVIO não está ligado neste lote: só a configuração é gravada.
 *  - Dossiê (/associacoes/dossie): leva ao dossiê da ficha da associação, que já existe.
 *
 * Cada associação é uma empresa (ADR 0470 D0): a tela pega a ficha da empresa da sessão. Na empresa
 * da plataforma (legado), só as fichas que o usuário alcança (AssociacoesAcesso::restringir).
 */
class GestaoDaAssociacaoController extends Controller
{
    public const CARGOS = ['Presidente', 'Vice-presidente', 'Tesoureira', 'Secretária', 'Conselho fiscal', 'Outro'];

    /** Lembretes padrão (canvas AssocLembretes). O texto aceita {nome}, {valor}, {vencimento} e {associacao}. */
    public const LEMBRETES = [
        'antes_3' => ['rotulo' => '3 dias antes do vencimento', 'modelo' => 'Olá, {nome}! A mensalidade da {associacao} de {valor} vence em {vencimento}.'],
        'no_dia' => ['rotulo' => 'No dia do vencimento', 'modelo' => 'Olá, {nome}! Hoje vence a mensalidade da {associacao} ({valor}).'],
        'depois_7' => ['rotulo' => '7 dias depois, se não pagou', 'modelo' => 'Olá, {nome}. A mensalidade da {associacao} de {valor} venceu em {vencimento}. Precisa de ajuda? Fale com a gente.'],
        'assembleia' => ['rotulo' => 'Convocação de assembleia', 'modelo' => 'Olá, {nome}! A {associacao} convoca a assembleia. Veja data, local e pauta no portal.'],
    ];

    public function __construct(
        private readonly AssociacoesAcesso $acesso,
        private readonly DocumentosDaAssociacao $documentos,
        private readonly PendenciaDiretoria $pendencia,
    ) {}

    public function documentos(Request $request): Response
    {
        $a = $this->ficha($request);

        return Inertia::render('Associacoes/Documentos', [
            'pode_editar' => $this->podeEditar($request),
            'associacao' => $a === null ? null : [
                'id' => (int) $a->id,
                'nome' => $a->nome,
                'diretoria' => is_array($a->diretoria) ? $a->diretoria : [],
                'diretoria_atualizada_em' => $a->diretoria_atualizada_em?->toDateString(),
                'pendencia' => $this->pendencia->situacao($a),
            ],
            'documentos' => $a === null ? [] : $this->documentos->daFicha($a),
            'tipos' => array_values(array_filter(DocumentoAssociacao::TIPOS, static fn (string $t) => ! in_array($t, CatalogoDeDocumentos::daAssociada(), true))),
            'cargos' => self::CARGOS,
            // US-ASSOC-007/009: catálogo, aviso de vencimento, fila de conferência, prontidão por esfera e
            // cadastros oficiais como processo. Consultas extras: deferidas (Inertia::defer).
            'catalogo' => CatalogoDeDocumentos::paraTela(),
            'avisos' => $a === null ? [] : $this->documentos->avisosDeVencimento($a),
            'a_conferir' => Inertia::defer(fn () => $a === null ? [] : $this->documentos->aConferir($a)),
            'prontidao' => Inertia::defer(fn () => $a === null ? null : app(ProntidaoDasCertidoes::class)->calcular($a)),
            'cadastros_oficiais' => Inertia::defer(fn () => $a === null ? [] : $this->cadastrosOficiais($a)),
        ]);
    }

    /**
     * Cadastros oficiais (SIGEF, Transferegov, conselhos, utilidade pública) como processo (US-ASSOC-009):
     * por modelo da categoria, o processo mais recente da associação, a etapa e o que falta.
     *
     * @return list<array<string, mixed>>
     */
    private function cadastrosOficiais(Associacao $a): array
    {
        $biz = (int) $a->business_id;
        $motor = app(MotorDeProcessos::class);
        $saida = [];
        $modelos = ProcessoModelo::query()->where('business_id', $biz)->where('categoria', 'cadastro_oficial')->where('ativo', true)->orderBy('nome')->get();
        foreach ($modelos as $m) {
            /** @var ?Processo $p */
            $p = Processo::query()->where('business_id', $biz)->where('associacao_id', (int) $a->id)->where('modelo_id', (int) $m->id)
                ->with('modelo')->orderByDesc('id')->first();
            $tela = $p !== null ? $motor->paraTela($p) : null;
            $saida[] = [
                'modelo_id' => (int) $m->id,
                'nome' => (string) $m->nome,
                'processo' => $tela === null ? null : [
                    'id' => $tela['id'],
                    'situacao' => $tela['situacao'],
                    'etapa' => $tela['etapas'][$tela['etapa']]['nome'] ?? '',
                    'atraso' => $tela['atraso'],
                    'faltam' => array_values(array_map(static fn ($c) => $c['nome'], array_filter($tela['checklist'], static fn ($c) => $c['estado'] === 'falta'))),
                ],
            ];
        }

        return $saida;
    }

    /** "Trocar diretoria pela ata": os nomes lidos da ata, confirmados pela pessoa. */
    public function diretoria(Request $request, int $id): RedirectResponse
    {
        $a = $this->alcancada($request, $id);
        $this->exigirEdicao($request);
        $dados = $request->validate([
            'membros' => ['required', 'array', 'min:1', 'max:30'],
            'membros.*.cargo' => ['required', 'string', 'max:60'],
            'membros.*.nome' => ['required', 'string', 'min:2', 'max:191'],
        ], ['membros.required' => 'Informe ao menos um membro da diretoria.', 'membros.*.nome.required' => 'Informe o nome.']);
        $antes = (array) $a->diretoria;
        // Quem continua com o mesmo nome continua ligado ao usuário dele (Gestão › Números).
        $ligados = collect($antes)->filter(fn ($m) => ! empty($m['user_id']))->mapWithKeys(fn ($m) => [mb_strtolower(trim((string) ($m['nome'] ?? ''))) => (int) $m['user_id']]);
        $a->forceFill([
            'diretoria' => array_values(array_map(static fn ($m) => array_filter(['cargo' => trim((string) $m['cargo']), 'nome' => trim((string) $m['nome']), 'user_id' => $ligados[mb_strtolower(trim((string) $m['nome']))] ?? null], fn ($v) => $v !== null), $dados['membros'])),
        ])->save();

        $saiu = app(\Modules\Associacoes\Services\PerfisDaAssociacao::class)->aoTrocarDiretoria($a, $antes, (int) $request->user()->id);

        return back()->with('success', 'Diretoria atualizada.'.($saiu['cortados'] !== [] ? ' Sem acesso agora: '.implode(', ', $saiu['cortados']).'.' : ''))
            ->with('warning', implode(' ', array_filter([$saiu['ficaram'] !== [] ? 'Saíram da diretoria e ainda entram no sistema: '.implode(', ', $saiu['ficaram']).'. Confira em Usuários.' : null,
                $saiu['conferir'] !== [] ? 'Saíram e precisam de conferência em Usuários, porque o nome não é igual: '.implode('; ', $saiu['conferir']).'.' : null])) ?: null);
    }

    /**
     * Regra da mensalidade (Painel · canvas AssocFicha): valor, dia do vencimento, "Conta que recebe"
     * (conta do Financeiro DESTA empresa, usada pelo "Marcar como pago") e "Gerar para novas
     * associadas" (US-ASSOC-032). Conta e chave são opcionais no envio: quem manda só valor e dia
     * não mexe nelas.
     */
    public function regraMensalidade(Request $request, int $id): RedirectResponse
    {
        $a = $this->alcancada($request, $id);
        $this->exigirEdicao($request);
        $biz = $this->empresa($request);
        $dados = $request->validate([
            'mensalidade_valor' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'mensalidade_dia' => ['nullable', 'integer', 'between:1,28', 'required_with:mensalidade_valor'],
            'mensalidade_conta_id' => ['sometimes', 'nullable', 'integer', Rule::exists('fin_contas_bancarias', 'id')->where('business_id', $biz)->whereNull('deleted_at')],
            'mensalidade_auto' => ['sometimes', 'boolean'],
        ], [
            'mensalidade_valor.min' => 'A mensalidade não pode ser negativa.',
            'mensalidade_dia.between' => 'O dia do vencimento vai de 1 a 28.',
            'mensalidade_dia.required_with' => 'Informe o dia do vencimento da mensalidade.',
            'mensalidade_conta_id.exists' => 'Escolha uma conta do Financeiro desta associação.',
        ]);
        $campos = ['mensalidade_valor' => $dados['mensalidade_valor'] ?? null, 'mensalidade_dia' => $dados['mensalidade_dia'] ?? null];
        if (array_key_exists('mensalidade_conta_id', $dados)) {
            $campos['mensalidade_conta_id'] = $dados['mensalidade_conta_id'] !== null ? (int) $dados['mensalidade_conta_id'] : null;
        }
        if (array_key_exists('mensalidade_auto', $dados)) {
            $campos['mensalidade_auto'] = (bool) $dados['mensalidade_auto'];
        }
        $a->fill($campos)->save();

        return back()->with('success', 'Regra da mensalidade salva.');
    }

    public function lembretes(Request $request): Response
    {
        $biz = $this->empresa($request);
        $salvos = Lembrete::query()->where('business_id', $biz)->get()->keyBy('chave');

        return Inertia::render('Associacoes/Lembretes', [
            'pode_editar' => $this->podeEditar($request),
            'canais' => Lembrete::CANAIS,
            'lembretes' => collect(self::LEMBRETES)->map(fn ($p, $chave) => [
                'chave' => $chave,
                'rotulo' => $p['rotulo'],
                'ativo' => (bool) ($salvos[$chave]->ativo ?? false),
                'canal' => (string) ($salvos[$chave]->canal ?? 'whatsapp'),
                'modelo' => (string) ($salvos[$chave]->modelo ?? $p['modelo']),
            ])->values()->all(),
            // O envio não está ligado: a tela avisa (sem promessa de mensagem enviada).
            'envio_ligado' => false,
        ]);
    }

    public function salvarLembrete(Request $request, string $chave): RedirectResponse
    {
        abort_unless(isset(self::LEMBRETES[$chave]), 404);
        $this->exigirEdicao($request);
        $dados = $request->validate([
            'ativo' => ['required', 'boolean'],
            'canal' => ['required', Rule::in(Lembrete::CANAIS)],
            'modelo' => ['required', 'string', 'min:5', 'max:1000'],
        ], ['modelo.required' => 'Escreva o texto do lembrete.']);
        $biz = $this->empresa($request);
        Lembrete::query()->updateOrCreate(
            ['business_id' => $biz, 'chave' => $chave],
            ['ativo' => (bool) $dados['ativo'], 'canal' => $dados['canal'], 'modelo' => trim($dados['modelo']), 'updated_by' => (int) $request->user()->id]
        );

        return back()->with('success', 'Lembrete salvo.');
    }

    /** Aba "Dossiê": o dossiê da ficha da associação (DossieController), sem segundo dossiê. */
    public function dossie(Request $request): RedirectResponse
    {
        $a = $this->ficha($request);
        abort_if($a === null, 404);

        return redirect()->to("/associacoes/{$a->id}/dossie");
    }

    /** A ficha da associação desta empresa (a primeira no alcance). */
    private function ficha(Request $request): ?Associacao
    {
        /** @var Associacao|null $a */
        $a = $this->acesso->restringir(Associacao::query(), $request->user(), 'id')
            ->where('business_id', $this->empresa($request))->orderBy('id')->first();

        return $a;
    }

    private function alcancada(Request $request, int $id): Associacao
    {
        /** @var Associacao $a */
        $a = $this->acesso->restringir(Associacao::query(), $request->user(), 'id')
            ->where('business_id', $this->empresa($request))->findOrFail($id);

        return $a;
    }

    private function empresa(Request $request): int
    {
        return (int) $request->session()->get('user.business_id');
    }

    private function podeEditar(Request $request): bool
    {
        $u = $request->user();

        return (bool) ($u?->can(AssociacoesAcesso::PERMISSAO_EDITAR) || $u?->can('superadmin'));
    }

    private function exigirEdicao(Request $request): void
    {
        abort_unless($this->podeEditar($request), 403);
    }
}
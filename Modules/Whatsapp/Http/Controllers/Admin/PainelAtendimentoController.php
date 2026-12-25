<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Http\Controllers\Admin;

use App\Contracts\Artigos\ArtigosDaBase;
use App\Services\Envio\TravaDeEnvioAoCliente;
use App\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Whatsapp\Entities\Conversation;
use Modules\Whatsapp\Entities\WhatsappBroadcast;
use Modules\Whatsapp\Services\Atendimento\AcessoAoCanal;
use Modules\Whatsapp\Services\Atendimento\Avisos;
use Modules\Whatsapp\Services\Atendimento\Contratos;
use Modules\Whatsapp\Services\Atendimento\HorarioDeTrabalho;
use Modules\Whatsapp\Services\Atendimento\NumerosDoAtendimento;
use Modules\Whatsapp\Services\BotMenu\RegistrosDoAssistente;
use Modules\Whatsapp\Services\Recursos\RecursosDoAtendimento;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Supervisão do atendimento: agora, números, clientes em risco, qualidade, contratos e o que está ligado (US-WA-335). */
class PainelAtendimentoController extends Controller
{
    public function __construct(private readonly NumerosDoAtendimento $numeros, private readonly RecursosDoAtendimento $recursos) {}

    public function index(Request $r): Response
    {
        $biz = $this->biz();
        [$de, $ate] = $this->periodo($r, $biz);
        $por = in_array($r->query('por'), ['fila', 'assunto', 'responsavel_id', 'contact_id'], true) ? (string) $r->query('por') : 'fila';

        return Inertia::render('Atendimento/Painel/Index', [
            'de' => $de->toDateString(), 'ate' => $ate->toDateString(), 'por' => $por,
            'aoVivo' => fn () => $this->numeros->aoVivo($biz),
            'numeros' => Inertia::defer(fn () => $this->numeros->comparado($biz, $de, $ate)),
            'tabela' => Inertia::defer(fn () => $this->numeros->por($biz, $por, $de, $ate)),
            'emRisco' => Inertia::defer(fn () => $this->numeros->emRisco($biz, (int) $this->recursos->ajuste($biz, 'dias_de_silencio')), 'mais'),
            'amostra' => Inertia::defer(fn () => $this->amostra($biz, $de, $ate), 'mais'),
            'contratos' => Inertia::defer(fn () => $this->contratos($biz), 'mais'),
            'funcoes' => collect(RecursosDoAtendimento::RECURSOS)->map(fn (string $rotulo, string $chave) => ['chave' => $chave, 'rotulo' => $rotulo, 'ligada' => $this->recursos->ligado($biz, $chave), 'manda_mensagem' => in_array($chave, RecursosDoAtendimento::MANDAM_MENSAGEM, true)])->values(),
            'ajustes' => $this->recursos->ajustes($biz),
            'artigosParaRever' => Inertia::defer(fn () => $this->recursos->ligado($biz, 'rever_artigos') ? app(ArtigosDaBase::class)->paraRever($biz, (int) $this->recursos->ajuste($biz, 'meses_para_rever'), 30) : [], 'mais'),
            'canais' => app(RegistrosDoAssistente::class)->canais($biz),
            'envioTravado' => app(TravaDeEnvioAoCliente::class)->ligada(),
            'equipe' => $this->equipe($biz),
        ]);
    }

    public function aoVivo(): JsonResponse
    {
        return response()->json($this->numeros->aoVivo($this->biz()));
    }

    public function exportar(Request $r): StreamedResponse
    {
        $biz = $this->biz();
        [$de, $ate] = $this->periodo($r, $biz);
        $q = DB::table('whatsapp_atendimentos as a')->leftJoin('conversations as c', 'c.id', '=', 'a.conversation_id')->leftJoin('users as u', 'u.id', '=', 'a.responsavel_id')
            ->where('a.business_id', $biz)->whereBetween('a.aberto_em', [$de, $ate])->when($r->query('cliente'), fn ($w, $v) => $w->where('a.contact_id', (int) $v))
            ->select(['a.id', 'c.contact_name', 'a.fila', 'a.assunto', 'u.first_name', 'a.nivel', 'a.aberto_em', 'a.primeira_resposta_em', 'a.resolvido_em', 'a.cumpriu_prazo', 'a.solucao']);

        return response()->streamDownload(function () use ($q) {
            $f = fopen('php://output', 'w');
            fwrite($f, "\xEF\xBB\xBF");
            fputcsv($f, ['Atendimento', 'Cliente', 'Fila', 'Assunto', 'Responsável', 'Nível', 'Aberto em', 'Primeira resposta', 'Resolvido em', 'No prazo', 'Como resolveu'], ';', '"', '');
            // Célula que começa com = + - @ vira fórmula na planilha de quem abre.
            $limpo = fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v;
            $q->orderBy('a.id')->chunk(500, function ($linhas) use ($f, $limpo) {
                foreach ($linhas as $l) {
                    $l->cumpriu_prazo = $l->cumpriu_prazo === null ? '' : ($l->cumpriu_prazo ? 'Sim' : 'Não');
                    fputcsv($f, array_map($limpo, array_values((array) $l)), ';', '"', '');
                }
            });
            fclose($f);
        }, "atendimentos-{$de->toDateString()}-a-{$ate->toDateString()}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** O mês de um cliente, para mandar ou conversar com ele: atendimentos, prazo e horas. */
    public function doCliente(Request $r, int $contato, Contratos $contratos): JsonResponse
    {
        $biz = $this->biz();
        $cliente = DB::table('contacts')->where('business_id', $biz)->where('id', $contato)->first(['id', 'name', 'supplier_business_name']);
        abort_if($cliente === null, 404);
        $r->validate(['mes' => ['nullable', 'date_format:Y-m']]);
        $mes = Carbon::createFromFormat('!Y-m', (string) ($r->query('mes') ?: now()->format('Y-m')));
        $fim = $mes->copy()->endOfMonth();

        return response()->json([
            'cliente' => $cliente->name ?: $cliente->supplier_business_name, 'mes' => $mes->format('m/Y'),
            'numeros' => $this->numeros->resumo($biz, $mes, $fim, ['contato' => $contato]), 'contrato' => $contratos->situacao($biz, $contato, $mes),
            'atendimentos' => DB::table('whatsapp_atendimentos')->where('business_id', $biz)->where('contact_id', $contato)->whereBetween('aberto_em', [$mes, $fim])->orderBy('aberto_em')->limit(300)->get(['id', 'aberto_em', 'resolvido_em', 'assunto', 'solucao', 'cumpriu_prazo'])->all(),
            'horas' => DB::table('whatsapp_apontamentos')->where('business_id', $biz)->where('contact_id', $contato)->whereBetween('dia', [$mes->toDateString(), $fim->toDateString()])->orderBy('dia')->get(['dia', 'minutos', 'a_parte', 'descricao'])->all(),
        ]);
    }

    public function configurar(Request $r): RedirectResponse
    {
        $biz = $this->biz();
        $d = $r->validate([
            'funcoes' => ['sometimes', 'array'], 'funcoes.*' => ['string', Rule::in(array_keys(RecursosDoAtendimento::RECURSOS))],
            'ajustes' => ['sometimes', 'array'],
            'ajustes.horario' => ['sometimes', 'array', 'max:7'], 'ajustes.horario.*' => ['array', 'max:4'], 'ajustes.horario.*.*' => ['array', 'size:2'], 'ajustes.horario.*.*.*' => ['regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'ajustes.texto_fora_do_horario' => ['sometimes', 'required', 'string', 'max:500'], 'ajustes.texto_do_aviso' => ['sometimes', 'required', 'string', 'max:500'], 'ajustes.texto_do_chamado' => ['sometimes', 'required', 'string', 'max:500'],
            'ajustes.horas_do_aviso' => ['sometimes', 'integer', 'between:1,720'], 'ajustes.horas_para_encerrar' => ['sometimes', 'integer', 'between:2,1440', 'gt:ajustes.horas_do_aviso'],
            'ajustes.minutos_de_aviso' => ['sometimes', 'integer', 'between:1,1440'], 'ajustes.nota_baixa' => ['sometimes', 'integer', 'between:1,4'], 'ajustes.dias_de_silencio' => ['sometimes', 'integer', 'between:7,730'],
            'ajustes.meses_para_rever' => ['sometimes', 'integer', 'between:1,36'], 'ajustes.robo_canais' => ['sometimes', 'array', 'max:50'], 'ajustes.robo_canais.*' => ['integer', Rule::exists('channels', 'id')->where('business_id', $biz)],
            'ajustes.supervisor_id' => ['sometimes', 'nullable', 'integer', $this->daEmpresa($biz)], 'ajustes.em_treinamento' => ['sometimes', 'array'], 'ajustes.em_treinamento.*' => ['integer', $this->daEmpresa($biz)],
            'ajustes.assuntos' => ['sometimes', 'array', 'max:60'], 'ajustes.assuntos.*' => ['string', 'max:80'],
            'ajustes.formularios' => ['sometimes', 'array'], 'ajustes.formularios.*' => ['array', 'max:12'], 'ajustes.formularios.*.*' => ['string', 'max:60'],
            'ajustes.horas_do_chamado' => ['sometimes', 'array'], 'ajustes.horas_do_chamado.*' => ['integer', 'between:1,2160'],
        ]);
        foreach ($d['ajustes']['horario'] ?? [] as $dia => $faixas) {
            foreach ($faixas as [$abre, $fecha]) {
                if ($abre >= $fecha || ! in_array((string) $dia, ['0', '1', '2', '3', '4', '5', '6'], true)) {
                    throw ValidationException::withMessages(['ajustes.horario' => 'Em cada faixa, a hora de fechar vem depois da de abrir.']);
                }
            }
        }
        if (isset($d['ajustes'])) {
            $this->recursos->ajustar($biz, $d['ajustes']);
        }
        if (isset($d['funcoes'])) {
            $antes = $this->recursos->ligados($biz);
            $this->recursos->definir($biz, array_values($d['funcoes']));
            activity('atendimento')->causedBy(auth()->user())->withProperties(['business_id' => $biz, 'antes' => $antes, 'depois' => $this->recursos->ligados($biz)])->log('Funções do atendimento alteradas');
            if (in_array('artigos_publicos', $d['funcoes'], true) && ! $this->recursos->ajuste($biz, 'artigos_codigo')) {
                $this->recursos->ajustar($biz, ['artigos_codigo' => bin2hex(random_bytes(12))]);
            }
        }

        return back()->with('success', 'Salvo.');
    }

    public function revisar(Request $r, int $atendimento): JsonResponse
    {
        $biz = $this->biz();
        $d = $r->validate(['nota' => ['required', 'integer', 'between:1,5'], 'comentario' => ['nullable', 'string', 'max:500']]);
        $a = DB::table('whatsapp_atendimentos')->where('business_id', $biz)->where('id', $atendimento)->first();
        abort_if($a === null, 404);
        abort_if((int) $a->responsavel_id === (int) auth()->id(), 403, 'Quem atendeu não avalia o próprio atendimento.');
        DB::table('whatsapp_revisoes')->updateOrInsert(['business_id' => $biz, 'atendimento_id' => $atendimento], ['revisor_id' => (int) auth()->id(), 'nota' => $d['nota'], 'comentario' => $d['comentario'] ?? null, 'created_at' => now(), 'updated_at' => now()]);

        return response()->json(['ok' => true]);
    }

    /** Passa as conversas abertas de quem saiu. Só vai para quem enxerga o canal; o resto volta para a fila. */
    public function transferir(Request $r): RedirectResponse
    {
        $biz = $this->biz();
        $d = $r->validate(['de' => ['required', 'integer'], 'para' => ['nullable', 'integer', 'different:de', $this->daEmpresa($biz)]]);
        abort_unless(DB::table('users')->where('business_id', $biz)->where('id', $d['de'])->exists(), 404);
        $para = ($d['para'] ?? null) !== null ? User::query()->where('business_id', $biz)->find($d['para']) : null;
        $foi = $fila = 0;
        Conversation::query()->where('business_id', $biz)->where('assigned_user_id', $d['de'])->whereIn('status', [Conversation::STATUS_OPEN, Conversation::STATUS_AWAITING_HUMAN])->orderBy('id')
            ->chunkById(200, function ($lote) use ($para, $biz, &$foi, &$fila) {
                foreach ($lote as $c) {
                    $vai = $para !== null && AcessoAoCanal::enxerga($para, $biz, (int) $c->channel_id);
                    $c->forceFill(['assigned_user_id' => $vai ? $para->id : null])->save();
                    $vai ? $foi++ : $fila++;
                }
            });

        // As já encerradas mudam sem aviso nem conta: se o cliente voltar, não caem em quem saiu.
        $encerradas = fn () => Conversation::query()->where('business_id', $biz)->where('assigned_user_id', $d['de']);
        foreach ($encerradas()->distinct()->pluck('channel_id') as $canal) {
            $encerradas()->where('channel_id', $canal)->update(['assigned_user_id' => $para !== null && AcessoAoCanal::enxerga($para, $biz, (int) $canal) ? $para->id : null]);
        }

        return back()->with('success', trim(($foi > 0 ? "{$foi} conversa(s) passada(s). " : '').($fila > 0 ? "{$fila} voltou(aram) para a fila." : '')) ?: 'Nenhuma conversa aberta com esta pessoa.');
    }

    public function guardarContrato(Request $r): RedirectResponse
    {
        $biz = $this->biz();
        $d = $r->validate([
            'contact_id' => ['required', 'integer', Rule::exists('contacts', 'id')->where('business_id', $biz)], 'nome' => ['required', 'string', 'max:80'], 'horas_por_mes' => ['nullable', 'numeric', 'between:0,1000'],
            'prazo_minutos' => ['nullable', 'integer', 'between:1,43200'], 'inicio' => ['bail', 'required', 'string', 'date'], 'fim' => ['bail', 'nullable', 'string', 'date', is_string($r->input('inicio')) ? 'after_or_equal:inicio' : 'date'],
        ]);
        DB::transaction(function () use ($biz, $d) {
            DB::table('whatsapp_contratos_de_suporte')->where('business_id', $biz)->where('contact_id', $d['contact_id'])->where('ativo', true)->update(['ativo' => false, 'updated_at' => now()]);
            DB::table('whatsapp_contratos_de_suporte')->insert(['business_id' => $biz, 'contact_id' => $d['contact_id'], 'nome' => $d['nome'], 'minutos_por_mes' => ($d['horas_por_mes'] ?? null) === null ? null : (int) round((float) $d['horas_por_mes'] * 60),
                'prazo_minutos' => $d['prazo_minutos'] ?? null, 'inicio' => $d['inicio'], 'fim' => $d['fim'] ?? null, 'ativo' => true, 'created_at' => now(), 'updated_at' => now()]);
        });

        return back()->with('success', 'Contrato salvo.');
    }

    public function encerrarContrato(int $id): RedirectResponse
    {
        abort_if(DB::table('whatsapp_contratos_de_suporte')->where('business_id', $this->biz())->where('id', $id)->update(['ativo' => false, 'updated_at' => now()]) === 0, 404);

        return back()->with('success', 'Contrato encerrado.');
    }

    /** Problema geral: junta quem está com o mesmo assunto e prepara o aviso. Mandar é outro passo, no Broadcast. */
    public function problemaGeral(Request $r): JsonResponse
    {
        $biz = $this->biz();
        $d = $r->validate(['assunto' => ['nullable', 'required_without:chamado_id', 'string', 'max:80'], 'chamado_id' => ['nullable', 'integer'], 'texto' => ['required', 'string', 'min:10', 'max:1000']]);
        $conversas = DB::table('whatsapp_atendimentos as a')->join('conversations as c', 'c.id', '=', 'a.conversation_id')->where('a.business_id', $biz)->where('c.business_id', $biz)->whereNull('a.resolvido_em')->where('c.is_blocked', false)
            ->when($d['chamado_id'] ?? null, fn ($q, $v) => $q->where('a.chamado_id', $v), fn ($q) => $q->where('a.assunto', $d['assunto']))
            ->leftJoin('contacts as k', fn ($j) => $j->on('k.id', '=', 'c.contact_id')->where('k.business_id', $biz))->distinct()->get(['c.id', 'c.channel_id', 'k.whatsapp_opt_in_at']);
        $rascunhos = 0;
        foreach ($conversas->groupBy('channel_id') as $canal => $doCanal) {
            $podem = $doCanal->whereNotNull('whatsapp_opt_in_at')->pluck('id')->map(fn ($i) => (int) $i)->values()->all();
            if ($podem === []) {
                continue;
            }
            WhatsappBroadcast::query()->create(['business_id' => $biz, 'channel_id' => (int) $canal, 'created_by_user_id' => (int) auth()->id(), 'kind' => 'freeform', 'body' => $d['texto'], 'status' => 'draft',
                'audience_snapshot' => ['motivo' => 'problema_geral', 'total' => $doCanal->count(), 'with_opt_in' => count($podem)], 'recipient_conversation_ids' => $podem]);
            $rascunhos++;
        }

        return response()->json(['afetados' => $conversas->count(), 'podem_receber' => $conversas->whereNotNull('whatsapp_opt_in_at')->count(), 'rascunhos' => $rascunhos]);
    }

    public function presenca(Request $r): JsonResponse
    {
        $d = $r->validate(['ausente' => ['required', 'boolean'], 'motivo' => ['nullable', 'string', 'max:80']]);
        DB::table('whatsapp_presencas')->updateOrInsert(['business_id' => $this->biz(), 'user_id' => (int) auth()->id()], ['ausente' => $d['ausente'], 'motivo' => $d['ausente'] ? ($d['motivo'] ?? null) : null, 'visto_em' => now(), 'updated_at' => now()]);

        return response()->json(['ok' => true]);
    }

    public function lerAvisos(Request $r, Avisos $avisos): JsonResponse
    {
        $avisos->ler($this->biz(), (int) auth()->id(), $r->integer('id') ?: null);

        return response()->json(['ok' => true]);
    }

    public function conferirArtigo(int $id): JsonResponse
    {
        abort_unless(app(ArtigosDaBase::class)->conferir($this->biz(), $id), 404);
        activity('atendimento')->causedBy(auth()->user())->withProperties(['business_id' => $this->biz(), 'artigo_id' => $id])->log('Artigo conferido');

        return response()->json(['ok' => true]);
    }

    public function concluirLembrete(int $id): JsonResponse
    {
        abort_if(DB::table('whatsapp_reminders')->where('business_id', $this->biz())->where('atendente_user_id', (int) auth()->id())->where('id', $id)->update(['status' => 'completed', 'completed_at' => now()]) === 0, 404);

        return response()->json(['ok' => true]);
    }

    /** Dez resolvidos ao acaso (os mesmos durante o dia), sem os que já têm nota. @return list<array<string, mixed>> */
    private function amostra(int $biz, Carbon $de, Carbon $ate): array
    {
        return DB::table('whatsapp_atendimentos as a')->leftJoin('whatsapp_revisoes as r', 'r.atendimento_id', '=', 'a.id')->leftJoin('users as u', 'u.id', '=', 'a.responsavel_id')->leftJoin('conversations as c', 'c.id', '=', 'a.conversation_id')
            ->where('a.business_id', $biz)->whereNull('r.id')->whereNotNull('a.responsavel_id')->whereBetween('a.resolvido_em', [$de, $ate])->orderByRaw('CRC32(CONCAT(a.id, ?))', [now()->toDateString()])->limit(10)
            ->get(['a.id', 'a.conversation_id', 'c.contact_name', 'u.first_name as atendente', 'a.assunto', 'a.resolvido_em'])->map(fn (object $l) => (array) $l)->all();
    }

    /** @return list<array<string, mixed>> */
    private function contratos(int $biz): array
    {
        if (! $this->recursos->ligado($biz, 'contratos')) {
            return [];
        }
        $c = app(Contratos::class);

        return DB::table('whatsapp_contratos_de_suporte as t')->join('contacts as k', 'k.id', '=', 't.contact_id')->where('t.business_id', $biz)->where('k.business_id', $biz)->where('t.ativo', true)->orderBy('k.name')->limit(300)
            ->get(['t.id', 't.contact_id', 'k.name', 'k.supplier_business_name'])->map(fn (object $l) => ['id' => (int) $l->id, 'contact_id' => (int) $l->contact_id, 'cliente' => $l->name ?: $l->supplier_business_name] + $c->situacao($biz, (int) $l->contact_id))->all();
    }

    /** @return list<array{id: int, nome: string}> */
    private function equipe(int $biz): array
    {
        return DB::table('users')->where('business_id', $biz)->whereNull('deleted_at')->orderBy('first_name')->get(['id', 'first_name', 'last_name', 'status'])
            ->map(fn (object $u) => ['id' => (int) $u->id, 'nome' => trim($u->first_name.' '.$u->last_name).($u->status === 'active' ? '' : ' (inativo)')])->all();
    }

    private function biz(): int
    {
        return (int) session('user.business_id');
    }

    private function daEmpresa(int $biz): \Illuminate\Validation\Rules\Exists
    {
        return Rule::exists('users', 'id')->where('business_id', $biz)->whereNull('deleted_at');
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function periodo(Request $r, int $biz): array
    {
        $r->validate(['de' => ['nullable', 'date'], 'ate' => ['nullable', 'date', 'after_or_equal:de']]);
        $hoje = app(HorarioDeTrabalho::class)->agora($biz);
        $ate = $r->query('ate') ? Carbon::parse((string) $r->query('ate'), $hoje->tz) : $hoje->copy();
        $de = $r->query('de') ? Carbon::parse((string) $r->query('de'), $hoje->tz) : $ate->copy()->subDays(29);

        return [$de->startOfDay()->max($ate->copy()->subYears(2)), $ate->endOfDay()];
    }
}

<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Http\Controllers\Admin;

use App\Contracts\Artigos\ArtigosDaBase;
use App\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Entities\Conversation;
use Modules\Whatsapp\Entities\Message;
use Modules\Whatsapp\Services\Atendimento\AcessoAoCanal;
use Modules\Whatsapp\Services\Atendimento\Aprovacao;
use Modules\Whatsapp\Services\Atendimento\ChamadoDaConversa;
use Modules\Whatsapp\Services\Atendimento\Contratos;
use Modules\Whatsapp\Services\Atendimento\HorarioDeTrabalho;
use Modules\Whatsapp\Services\Atendimento\IaDoAtendimento;
use Modules\Whatsapp\Services\Atendimento\LadoDaConversa;
use Modules\Whatsapp\Services\Atendimento\RegistroDeAtendimento;
use Modules\Whatsapp\Services\Atendimento\RotinaDoAtendimento;
use Modules\Whatsapp\Services\Inbox\EnvioDeTextoNoCanal;
use Modules\Whatsapp\Services\Privacidade\ApagarDadosDaPessoa;
use Modules\Whatsapp\Services\Recursos\RecursosDoAtendimento;

/** O que se faz em uma conversa além de responder (US-WA-335). Tudo confere empresa e acesso ao canal. */
class ConversaAtendimentoController extends Controller
{
    public function __construct(private readonly RecursosDoAtendimento $recursos) {}

    public function lado(int $id, LadoDaConversa $lado): JsonResponse
    {
        return response()->json($lado->montar($this->conversa($id), (int) auth()->id()));
    }

    public function esperar(Request $r, int $id, RegistroDeAtendimento $registro): JsonResponse
    {
        $c = $this->conversa($id);
        $registro->esperarCliente((int) $c->business_id, $id, $r->boolean('espera'));

        return response()->json(['ok' => true]);
    }

    public function encerrar(Request $r, int $id, RegistroDeAtendimento $registro): JsonResponse
    {
        $c = $this->conversa($id);
        $biz = (int) $c->business_id;
        $assuntos = (array) $this->recursos->ajuste($biz, 'assuntos');
        $d = $r->validate([
            'assunto' => array_filter(['nullable', 'string', 'max:80', $assuntos !== [] ? Rule::in($assuntos) : null]),
            'solucao' => ['nullable', 'string', 'max:2000'], 'respostas' => ['nullable', 'array'], 'respostas.*' => ['nullable', 'string', 'max:500'],
        ]);
        $campos = (array) ($this->recursos->ajuste($biz, 'formularios')[$d['assunto'] ?? ''] ?? []);
        foreach ($campos as $campo) {
            if (trim((string) ($d['respostas'][$campo] ?? '')) === '') {
                throw ValidationException::withMessages(['respostas' => "Preencha \"{$campo}\"."]);
            }
        }
        $registro->encerrar($biz, $id, (int) auth()->id(), ['assunto' => $d['assunto'] ?? null, 'solucao' => $d['solucao'] ?? null, 'respostas' => array_intersect_key($d['respostas'] ?? [], array_flip($campos)) ?: null]);
        $mudou = $c->status !== Conversation::STATUS_RESOLVED;
        $c->forceFill(['status' => Conversation::STATUS_RESOLVED])->save();
        if ($mudou) {
            \Modules\Whatsapp\Jobs\DispatchCsatJob::dispatch(businessId: $biz, conversationId: $id, resolvedBy: (int) auth()->id());
        }

        return response()->json(['ok' => true]);
    }

    public function chamado(Request $r, int $id, ChamadoDaConversa $chamado): JsonResponse
    {
        $d = $r->validate(['texto' => ['required', 'string', 'min:5', 'max:4000'], 'tipo' => ['nullable', Rule::in(['problema', 'sugestao'])], 'gravidade' => ['nullable', 'integer', 'between:0,4']]);

        return response()->json($chamado->abrir($this->conversa($id), $d['texto'], $d['tipo'] ?? 'problema', $d['gravidade'] ?? null));
    }

    public function agendar(Request $r, int $id, HorarioDeTrabalho $horario): JsonResponse
    {
        $c = $this->conversa($id);
        $biz = (int) $c->business_id;
        $this->exigir($biz, 'agendar');
        abort_if(app(Aprovacao::class)->precisa($biz, (int) auth()->id()), 403, 'Em treinamento, a resposta passa antes pelo supervisor.');
        $d = $r->validate(['texto' => ['required', 'string', 'max:4096'], 'quando' => ['required', 'date']]);
        // A pessoa digita a hora da empresa; é nela que a rotina compara.
        $quando = $horario->ler($biz, $d['quando']);
        if ($quando === null || $quando->lte($horario->agora($biz)) || $quando->gt($horario->agora($biz)->addDays(90))) {
            throw ValidationException::withMessages(['quando' => 'Escolha uma hora daqui para a frente, em até 90 dias.']);
        }
        DB::table('whatsapp_mensagens_agendadas')->insert(['business_id' => $biz, 'conversation_id' => $id, 'user_id' => (int) auth()->id(), 'texto' => $d['texto'], 'enviar_em' => $quando, 'created_at' => now(), 'updated_at' => now()]);

        return response()->json(['ok' => true]);
    }

    public function cancelarAgendada(int $id, int $agendada): JsonResponse
    {
        $c = $this->conversa($id);
        $n = DB::table('whatsapp_mensagens_agendadas')->where('business_id', $c->business_id)->where('conversation_id', $id)->where('id', $agendada)
            ->whereIn('situacao', ['agendada', 'aprovar'])->update(['situacao' => 'cancelada', 'updated_at' => now()]);
        abort_if($n === 0, 409, 'Esta mensagem já saiu ou já foi cancelada.');

        return response()->json(['ok' => true]);
    }

    public function aprovar(Request $r, int $id, int $agendada, Aprovacao $aprovacao, RotinaDoAtendimento $rotina): JsonResponse
    {
        $c = $this->conversa($id);
        $biz = (int) $c->business_id;
        $quem = auth()->user();
        $podeAprovar = ($quem->can('whatsapp.settings.manage') || (int) $quem->id === $aprovacao->supervisor($biz, $c)) && ! $aprovacao->precisa($biz, (int) $quem->id);
        abort_unless($podeAprovar, 403, 'Só o supervisor aprova.');
        $d = $r->validate(['texto' => ['nullable', 'string', 'max:4096']]);
        $q = fn () => DB::table('whatsapp_mensagens_agendadas')->where('business_id', $biz)->where('conversation_id', $id)->where('id', $agendada);
        $n = $q()->where('situacao', 'aprovar')->update(['situacao' => 'agendada', 'updated_at' => now()] + (($d['texto'] ?? '') !== '' ? ['texto' => $d['texto']] : []));
        abort_if($n === 0, 409, 'Esta resposta já foi tratada.');
        $erro = $rotina->mandar($biz, $q()->first());
        abort_if($erro !== null, 422, (string) $erro);

        return response()->json(['ok' => true]);
    }

    /** Quem mais está escrevendo aqui agora. */
    public function digitando(int $id): JsonResponse
    {
        $c = $this->conversa($id);
        $eu = auth()->user();
        $chave = self::chaveDigitando((int) $c->business_id, $id);
        $todos = array_filter((array) Cache::get($chave, []), fn ($t) => $t['ate'] > now()->timestamp);
        $todos[(int) $eu->id] = ['nome' => (string) ($eu->first_name ?: $eu->username), 'ate' => now()->addSeconds(10)->timestamp];
        Cache::put($chave, $todos, 15);

        return response()->json(['outros' => self::outrosDigitando((int) $c->business_id, $id, (int) $eu->id)]);
    }

    /** @return list<string> */
    public static function outrosDigitando(int $biz, int $id, int $eu): array
    {
        return collect((array) Cache::get(self::chaveDigitando($biz, $id), []))->filter(fn ($t, $u) => (int) $u !== $eu && $t['ate'] > now()->timestamp)->pluck('nome')->values()->all();
    }

    public function guardarDado(Request $r, int $id): JsonResponse
    {
        $c = $this->conversa($id);
        abort_if($c->contact_id === null, 422, 'Ligue a conversa a um cliente antes.');
        $d = $r->validate(['tipo' => ['required', Rule::in(['telefone', 'acesso_remoto'])], 'rotulo' => ['nullable', 'string', 'max:60'], 'valor' => ['required', 'string', 'max:120']]);
        $valor = $d['tipo'] === 'telefone' ? (string) preg_replace('/\D/', '', $d['valor']) : trim($d['valor']);
        if ($d['tipo'] === 'telefone' && (strlen($valor) < 10 || strlen($valor) > 13)) {
            throw ValidationException::withMessages(['valor' => 'Telefone com DDD, só números.']);
        }
        // Só o número do acesso. Senha não se guarda aqui.
        if ($d['tipo'] === 'acesso_remoto' && ! preg_match('/^[\d .-]{6,20}$|^[\w.-]+@ad$/i', $valor)) {
            throw ValidationException::withMessages(['valor' => 'Guarde só o número do acesso remoto, sem senha.']);
        }
        DB::table('whatsapp_dados_do_cliente')->updateOrInsert(
            ['business_id' => (int) $c->business_id, 'contact_id' => (int) $c->contact_id, 'tipo' => $d['tipo'], 'valor' => $valor],
            ['rotulo' => $d['rotulo'] ?? null, 'criado_por' => (int) auth()->id(), 'created_at' => now(), 'updated_at' => now()],
        );

        return response()->json(['ok' => true]);
    }

    public function apagarDado(int $id, int $dado): JsonResponse
    {
        $c = $this->conversa($id);
        DB::table('whatsapp_dados_do_cliente')->where('business_id', (int) $c->business_id)->where('contact_id', (int) $c->contact_id)->where('id', $dado)->delete();

        return response()->json(['ok' => true]);
    }

    public function apontar(Request $r, int $id, RegistroDeAtendimento $registro, Contratos $contratos): JsonResponse
    {
        $c = $this->conversa($id);
        $biz = (int) $c->business_id;
        $this->exigir($biz, 'contratos');
        $d = $r->validate(['minutos' => ['required', 'integer', 'between:1,1440'], 'a_parte' => ['nullable', 'boolean'], 'descricao' => ['nullable', 'string', 'max:240']]);
        $a = $registro->aberto($biz, $id) ?? DB::table('whatsapp_atendimentos')->where('business_id', $biz)->where('conversation_id', $id)->orderByDesc('id')->first();
        abort_if($a === null, 422, 'Ainda não há atendimento nesta conversa.');
        DB::table('whatsapp_apontamentos')->insert(['business_id' => $biz, 'atendimento_id' => $a->id, 'contact_id' => $c->contact_id, 'user_id' => (int) auth()->id(), 'dia' => app(HorarioDeTrabalho::class)->agora($biz)->toDateString(),
            'minutos' => $d['minutos'], 'a_parte' => (bool) ($d['a_parte'] ?? false), 'descricao' => $d['descricao'] ?? null, 'created_at' => now(), 'updated_at' => now()]);

        return response()->json(['ok' => true, 'contrato' => $c->contact_id !== null ? $contratos->situacao($biz, (int) $c->contact_id) : null]);
    }

    /** Passa de nível com o motivo, que fica como nota interna para quem recebe. */
    public function nivel(Request $r, int $id, RegistroDeAtendimento $registro): JsonResponse
    {
        $c = $this->conversa($id);
        $biz = (int) $c->business_id;
        $d = $r->validate(['nivel' => ['required', 'integer', 'between:1,3'], 'motivo' => ['required', 'string', 'min:5', 'max:1000'], 'responsavel_id' => ['nullable', 'integer']]);
        $a = $registro->aberto($biz, $id);
        abort_if($a === null, 422, 'A conversa não tem atendimento aberto.');
        $novo = null;
        if (($d['responsavel_id'] ?? null) !== null) {
            // Escolher quem recebe é atribuir (US-WA-302); sem a permissão, dá para passar deixando na fila.
            abort_unless((bool) auth()->user()?->can('whatsapp.assign'), 403, 'Sem permissão para atribuir conversa.');
            $novo = User::query()->where('business_id', $biz)->whereNull('deleted_at')->find($d['responsavel_id']);
            if ($novo === null || ! AcessoAoCanal::enxerga($novo, $biz, (int) $c->channel_id)) {
                throw ValidationException::withMessages(['responsavel_id' => 'Esta pessoa não enxerga este canal.']);
            }
        }
        DB::transaction(function () use ($c, $biz, $a, $d, $novo) {
            DB::table('whatsapp_atendimentos')->where('id', $a->id)->update(['nivel' => $d['nivel'], 'updated_at' => now()]);
            Message::query()->create(['business_id' => $biz, 'conversation_id' => $c->id, 'direction' => 'outbound', 'provider' => (string) ($c->channel?->getAttribute('type') ?? 'whatsapp'), 'type' => 'text',
                'body' => "Passou do nível {$a->nivel} para o {$d['nivel']}: {$d['motivo']}", 'status' => 'sent', 'sender_user_id' => (int) auth()->id(), 'sender_kind' => 'human', 'is_internal_note' => true]);
            $c->forceFill(['assigned_user_id' => $novo?->id])->save();
        });

        return response()->json(['ok' => true]);
    }

    public function reenviar(int $id, int $mensagem, EnvioDeTextoNoCanal $envio): JsonResponse
    {
        $c = $this->conversa($id);
        $m = Message::query()->where('business_id', (int) $c->business_id)->where('conversation_id', $id)->findOrFail($mensagem);
        abort_unless($m->direction === 'outbound' && $m->type === 'text' && ! $m->is_internal_note, 422, 'Só dá para mandar de novo um texto seu que falhou.');
        abort_if((bool) $c->is_blocked, 422, 'Contato bloqueado. Desbloqueie para responder.');
        abort_if(app(Aprovacao::class)->precisa((int) $c->business_id, (int) auth()->id()), 403, 'Em treinamento, a resposta passa antes pelo supervisor.');
        $canal = $c->channel;
        abort_unless($canal instanceof Channel, 422, 'Canal não associado à conversa.');
        // Dois cliques: só o primeiro acha a mensagem como "falhou".
        abort_if(Message::query()->where('id', $m->id)->where('status', Message::STATUS_FAILED)->update(['status' => Message::STATUS_QUEUED, 'failed_reason' => null]) === 0, 409, 'Esta mensagem já foi enviada.');
        $feito = $envio->despachar($m->refresh(), $c, $canal, $m->body);
        abort_unless($feito['ok'], 422, (string) $feito['erro']);

        return response()->json(['ok' => true]);
    }

    /** Mensagens antes da mais antiga que está na tela. */
    public function antigas(Request $r, int $id): JsonResponse
    {
        $c = $this->conversa($id);
        $antes = Message::query()->where('business_id', (int) $c->business_id)->where('conversation_id', $id)->findOrFail((int) $r->query('antes'));
        $lista = Message::query()->where('business_id', (int) $c->business_id)->where('conversation_id', $id)->with('senderUser:id,first_name,surname,last_name')
            ->where(fn ($q) => $q->where('created_at', '<', $antes->created_at)->orWhere(fn ($i) => $i->where('created_at', $antes->created_at)->where('id', '<', $antes->id)))
            ->orderByDesc('created_at')->orderByDesc('id')->limit(100)->get()->reverse()->values();

        return response()->json(['mensagens' => $lista->map(fn (Message $m) => app(CaixaUnificadaController::class)->mensagemParaTela($m)), 'tem_mais' => $lista->count() === 100]);
    }

    public function artigos(Request $r, int $id, ArtigosDaBase $artigos): JsonResponse
    {
        $c = $this->conversa($id);

        return response()->json(['artigos' => $artigos->procurar((int) $c->business_id, is_string($r->query('q')) ? $r->query('q') : '', auth()->user(), 6)]);
    }

    public function classificar(int $id, IaDoAtendimento $ia, RegistroDeAtendimento $registro): JsonResponse
    {
        $c = $this->conversa($id);
        $this->exigirIa((int) $c->business_id);
        $r = $ia->classificar($c, (int) auth()->id());
        if ($r['assunto'] !== null && ($a = $registro->aberto((int) $c->business_id, $id)) !== null) {
            DB::table('whatsapp_atendimentos')->where('id', $a->id)->update(['assunto' => $r['assunto']]);
        }

        return response()->json($r);
    }

    public function rascunharArtigo(int $id, IaDoAtendimento $ia, ArtigosDaBase $artigos): JsonResponse
    {
        $c = $this->conversa($id);
        $this->exigirIa((int) $c->business_id);
        abort_unless($c->status === Conversation::STATUS_RESOLVED, 422, 'Resolva a conversa antes de transformá-la em artigo.');
        $r = $ia->rascunhoDeArtigo($c, (int) auth()->id());

        return response()->json(['artigo_id' => $artigos->rascunhar((int) $c->business_id, $r['titulo'], $r['texto'], (int) auth()->id()), 'titulo' => $r['titulo']]);
    }

    public function apagarPessoa(Request $r, int $id, ApagarDadosDaPessoa $apagar): JsonResponse
    {
        $c = $this->conversa($id);
        $r->validate(['confirmo' => ['required', Rule::in(['APAGAR'])]], ['confirmo.in' => 'Escreva APAGAR para confirmar.']);

        return response()->json($apagar->apagar((int) $c->business_id, $id, (int) auth()->id()));
    }

    private function conversa(int $id): Conversation
    {
        $biz = (int) session('user.business_id');
        $c = Conversation::query()->where('business_id', $biz)->with('channel')->findOrFail($id);
        abort_unless(AcessoAoCanal::enxerga(auth()->user(), $biz, (int) $c->channel_id), 403, 'Sem acesso ao canal desta conversa.');

        return $c;
    }

    private function exigir(int $biz, string $recurso): void
    {
        abort_unless($this->recursos->ligado($biz, $recurso), 403, 'Esta função está desligada nesta empresa.');
    }

    private function exigirIa(int $biz): void
    {
        $this->exigir($biz, 'ia');
        abort_if(\App\Support\Saude\AnaliseDeTerceiros::bloqueada($biz), 403, 'A IA fica desligada nesta empresa: ela guarda dado de saúde.');
    }

    private static function chaveDigitando(int $biz, int $id): string
    {
        return "atendimento:digitando:{$biz}:{$id}";
    }
}

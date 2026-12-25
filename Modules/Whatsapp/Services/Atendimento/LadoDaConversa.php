<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Atendimento;

use App\Contracts\Chamados\ChamadoDoAtendimento;
use App\Services\Support\SupportAccessService;
use App\User;
use Illuminate\Support\Facades\DB;
use Modules\Whatsapp\Entities\Conversation;
use Modules\Whatsapp\Services\Recursos\RecursosDoAtendimento;

/** O que aparece ao lado da conversa: prazo, contrato, chamado, acessos do cliente e o que já mudou. */
final class LadoDaConversa
{
    private const SITUACAO = ['open' => 'Aberta', 'awaiting_human' => 'Aguardando atendente', 'resolved' => 'Resolvida', 'archived' => 'Arquivada'];

    public function __construct(private readonly RecursosDoAtendimento $recursos, private readonly RegistroDeAtendimento $registro, private readonly Contratos $contratos,
        private readonly ChamadoDoAtendimento $chamados, private readonly Aprovacao $aprovacao) {}

    /** @return array<string, mixed> */
    public function montar(Conversation $c, int $eu): array
    {
        $biz = (int) $c->business_id;
        $contato = $c->contact_id !== null ? (int) $c->contact_id : null;
        $a = $this->registro->aberto($biz, (int) $c->id);
        $chamado = DB::table('whatsapp_atendimentos')->where('business_id', $biz)->where('conversation_id', $c->id)->whereNotNull('chamado_id')->orderByDesc('id')->value('chamado_id');

        return [
            'ligados' => $this->recursos->ligados($biz),
            'assuntos' => (array) $this->recursos->ajuste($biz, 'assuntos'), 'formularios' => (object) (array) $this->recursos->ajuste($biz, 'formularios'),
            'atendimento' => $a === null ? null : ['aberto_em' => $a->aberto_em, 'responder_ate' => $a->responder_ate, 'estourou' => $a->estourou_em !== null, 'esperando_cliente' => $a->esperando_cliente_desde !== null, 'nivel' => (int) $a->nivel, 'assunto' => $a->assunto],
            'orcamento' => $this->orcamento($biz, (int) $c->id),
            'anteriores' => DB::table('whatsapp_atendimentos')->where('business_id', $biz)->where('conversation_id', $c->id)->whereNotNull('resolvido_em')->orderByDesc('id')->limit(5)->get(['aberto_em', 'resolvido_em', 'assunto', 'solucao'])->all(),
            'chamado' => $chamado === null ? null : $this->chamados->situacao($biz, (int) $chamado),
            'contrato' => $contato === null || ! $this->recursos->ligado($biz, 'contratos') ? null : $this->contratos->situacao($biz, $contato),
            'dados' => $contato === null ? [] : DB::table('whatsapp_dados_do_cliente')->where('business_id', $biz)->where('contact_id', $contato)->orderBy('tipo')->orderBy('id')->get(['id', 'tipo', 'rotulo', 'valor'])->all(),
            'outras_conversas' => $contato === null ? [] : $this->outras($c, $biz, $contato, $eu),
            'sistema' => $contato === null ? null : $this->sistema($biz, $contato),
            'agendadas' => DB::table('whatsapp_mensagens_agendadas as m')->leftJoin('users as u', 'u.id', '=', 'm.user_id')->where('m.business_id', $biz)->where('m.conversation_id', $c->id)->whereIn('m.situacao', ['agendada', 'aprovar'])
                ->orderBy('m.enviar_em')->get(['m.id', 'm.texto', 'm.enviar_em', 'm.situacao', 'u.first_name as autor'])->all(),
            'posso_aprovar' => (auth()->user()?->can('whatsapp.settings.manage') || $eu === $this->aprovacao->supervisor($biz, $c)) && ! $this->aprovacao->precisa($biz, $eu),
            'lembretes' => DB::table('whatsapp_reminders')->where('business_id', $biz)->where('conversation_id', $c->id)->where('atendente_user_id', $eu)->whereIn('status', ['pending', 'notified'])->orderBy('due_at')->limit(5)->get(['id', 'body', 'due_at', 'status'])->all(),
            'historico' => $this->historico($c, $biz),
        ];
    }

    /**
     * Serviço cobrado à parte no último atendimento, e os orçamentos que já saíram dele (`transactions.origem`).
     *
     * @return array{origem: string, nota: string, feitos: list<array{id: int, numero: string, situacao: string}>}|null
     */
    private function orcamento(int $biz, int $conversaId): ?array
    {
        $a = DB::table('whatsapp_atendimentos')->where('business_id', $biz)->where('conversation_id', $conversaId)->orderByDesc('id')->value('id');
        if ($a === null || ! $this->recursos->ligado($biz, 'contratos')) {
            return null;
        }
        $itens = DB::table('whatsapp_apontamentos')->where('business_id', $biz)->where('atendimento_id', $a)->where('a_parte', true)->orderBy('id')->get(['minutos', 'descricao'])
            ->map(fn (object $p) => ($p->descricao ?: 'Serviço à parte').' ('.intdiv((int) $p->minutos, 60).' h '.str_pad((string) ((int) $p->minutos % 60), 2, '0', STR_PAD_LEFT).')');

        return [
            'origem' => 'atendimento:'.$a, 'nota' => $itens->isEmpty() ? '' : mb_substr("Atendimento {$a}: ".$itens->implode('; '), 0, 500),
            'feitos' => DB::table('transactions')->where('business_id', $biz)->where('type', 'sell')->where('origem', 'atendimento:'.$a)->orderBy('id')->get(['id', 'invoice_no', 'status'])
                ->map(fn (object $t) => ['id' => (int) $t->id, 'numero' => (string) $t->invoice_no, 'situacao' => $t->status === 'final' ? 'aprovado, virou venda' : 'esperando aprovação'])->all(),
        ];
    }

    /** @return list<array{id: int, nome: string, canal: ?string}> outros telefones do mesmo cliente que esta pessoa pode abrir */
    private function outras(Conversation $c, int $biz, int $contato, int $eu): array
    {
        $pessoa = User::query()->find($eu);

        return DB::table('conversations as c')->join('channels as ch', 'ch.id', '=', 'c.channel_id')->where('c.business_id', $biz)->where('c.contact_id', $contato)->where('c.id', '<>', $c->id)
            ->orderByDesc('c.last_message_at')->limit(10)->get(['c.id', 'c.contact_name', 'c.phone_e164', 'c.channel_id', 'ch.label'])
            ->filter(fn (object $o) => $pessoa !== null && AcessoAoCanal::enxerga($pessoa, $biz, (int) $o->channel_id))
            ->map(fn (object $o) => ['id' => (int) $o->id, 'nome' => (string) ($o->contact_name ?: $o->phone_e164), 'canal' => $o->label])->values()->all();
    }

    /** Cliente do sistema antigo ou de outra empresa nossa: versão em uso e validade do certificado. */
    private function sistema(int $biz, int $contato): ?array
    {
        $contratante = DB::table('contacts')->where('business_id', $biz)->where('id', $contato)->first(['id', 'cpf_cnpj', 'tax_number']);
        // Só quem dá suporte a várias empresas cruza com o cadastro delas; qualquer outra vê só o próprio cliente.
        $suporte = app(SupportAccessService::class);
        if ($contratante === null || $biz !== $suporte->operatorBusinessId()) {
            return null;
        }
        $cnpj = (string) preg_replace('/\D/', '', (string) ($contratante->cpf_cnpj ?: $contratante->tax_number));
        $empresa = strlen($cnpj) !== 14 ? null : DB::table('business')->whereIn('cnpj', [$cnpj, preg_replace('/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/', '$1.$2.$3/$4-$5', $cnpj)])->orderBy('id')->value('id');
        if ($empresa === null || ! $suporte->canAccessBusiness((int) auth()->id(), (int) $empresa)) {
            return null;
        }
        $maquina = DB::table('licenca_computador')->where('business_id', $empresa)->orderByDesc('dt_ultimo_acesso')->first(['versao_exe', 'dt_ultimo_acesso']);
        $certificado = DB::table('nfe_certificados')->where('business_id', $empresa)->where('ativo', true)->whereNull('deleted_at')->max('valido_ate');

        return ['empresa_id' => (int) $empresa, 'versao' => $maquina?->versao_exe, 'ultimo_acesso' => $maquina?->dt_ultimo_acesso, 'certificado_ate' => $certificado,
            'certificado_vencendo' => $certificado !== null && $certificado <= now()->addDays(30)->toDateString()];
    }

    /** @return list<array{quando: string, quem: string, o_que: string}> */
    private function historico(Conversation $c, int $biz): array
    {
        $linhas = DB::table('activity_log')->where('subject_type', Conversation::class)->where('subject_id', $c->id)->orderByDesc('id')->limit(40)->get(['causer_id', 'properties', 'created_at']);
        $ids = $linhas->pluck('causer_id')->filter();
        $partes = [];
        foreach ($linhas as $l) {
            $p = json_decode((string) $l->properties, true) ?: [];
            $novo = (array) ($p['attributes'] ?? []);
            if ($p['cliente_voltou'] ?? false) {
                $partes[] = [$l, 'cliente_voltou', true];
            }
            foreach (array_intersect_key($novo, ['status' => 1, 'assigned_user_id' => 1, 'queue_override' => 1, 'is_blocked' => 1]) as $campo => $v) {
                $partes[] = [$l, $campo, $v];
                if ($campo === 'assigned_user_id' && $v !== null) {
                    $ids->push($v);
                }
            }
        }
        $nomes = DB::table('users')->where('business_id', $biz)->whereIn('id', $ids->unique())->pluck('first_name', 'id');

        return array_map(fn (array $x) => [
            'quando' => (string) $x[0]->created_at, 'quem' => $x[1] === 'cliente_voltou' ? 'Cliente' : (string) ($nomes[$x[0]->causer_id] ?? 'Sistema'),
            'o_que' => match ($x[1]) {
                'cliente_voltou' => 'Voltou a escrever',
                'status' => 'Situação: '.(self::SITUACAO[$x[2]] ?? $x[2]),
                'assigned_user_id' => $x[2] === null ? 'Tirou o responsável' : 'Passou para '.($nomes[$x[2]] ?? 'outra pessoa'),
                'queue_override' => $x[2] === null ? 'Fila automática' : 'Moveu para a fila '.$x[2],
                default => $x[2] ? 'Bloqueou o contato' : 'Desbloqueou o contato',
            },
        ], array_slice($partes, 0, 20));
    }
}

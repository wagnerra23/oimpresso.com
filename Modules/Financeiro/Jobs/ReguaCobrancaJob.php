<?php

declare(strict_types=1);

namespace Modules\Financeiro\Jobs;

use App\Contact;
use App\Contracts\Crm\AgendaDeTarefas;
use App\Contracts\Financeiro\ClientesSemCobranca;
use App\Contracts\Financeiro\Nulo\CobraTodosOsClientes;
use App\Services\Envio\TravaDeEnvioAoCliente;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Mail\LembreteCobrancaMail;
use Modules\Financeiro\Services\CanaisDeCobranca;
use Modules\Financeiro\Services\EsperaDoBanco;
use Modules\Financeiro\Services\MeioDePagarDoTitulo;
use Modules\Financeiro\Services\Recursos\DiasDaReguaPorGrupo;
use Modules\Financeiro\Services\ReguaCobrancaConfig;

/**
 * Régua de cobrança do título vencido — US-FIN-071 · UC-FLX-29.
 *
 * Para UM business (Tier 0, ADR 0093 — `$businessId` no constructor; job não tem session):
 *  1. régua desligada (default) → não faz nada;
 *  2. pega os títulos a receber em aberto/parcial cujo vencimento caiu EXATAMENTE há D dias,
 *     para cada D da régua (padrão 1/5/15). D+2 não é etapa → nada. Com `dias_antes`
 *     (US-FIN-033, vazio por padrão) também os que vencem EXATAMENTE daqui a D dias — fase
 *     `antes`, só aviso: não cria tarefa;
 *  3. por (título, fase, etapa, canal) grava uma linha em `fin_titulo_lembretes` — o UNIQUE garante
 *     um envio só por canal, mesmo rodando duas vezes no dia;
 *  4. envia e-mail se `Contact::canReceiveEmailNotification()`; opt-out / sem e-mail / sem
 *     contato ficam como `nao_enviado` com o motivo (LGPD — proibicoes.md §FSM);
 *  5. com `whatsapp` ligado na régua (US-FIN-033 · US-RB-059, desligado por padrão) também avisa
 *     por WhatsApp, pela regra única `CanaisDeCobranca` (contrato `AvisaClienteCobrancaWhatsapp`,
 *     canal "atende cobrança"; opt-out,
 *     celular e canal conferidos por quem implementa). A preferência do cliente
 *     (`contacts.canal_cobranca`: whatsapp | email | ambos; NULL = ambos) escolhe os canais. Quem
 *     prefere só WhatsApp e não recebeu por ele recebe o e-mail, com motivo `fallback_whatsapp`
 *     (US-RB-061); quem prefere WhatsApp numa empresa sem WhatsApp na régua recebe o e-mail;
 *  6. na última etapa cria tarefa pelo contrato `App\Contracts\Crm\AgendaDeTarefas` (o Crm grava
 *     o follow-up) para o vendedor da venda de origem; sem vendedor, para o dono do business.
 *     Uma tarefa por etapa, não por canal.
 *
 * Com etapas declaradas (`ReguaCobrancaConfig::etapas()`, ausente por padrão) a régua segue a lista
 * delas em vez de `dias`/`dias_antes` — {@see self::porEtapas()}. Sem etapas, tudo acima vale igual.
 *
 * Boleto por arquivo: sem linha digitável, ou com o retorno do dia ainda não lido, o lembrete espera
 * ({@see EsperaDoBanco}). A linha fica com o motivo e volta a valer quando o job roda de novo no dia.
 *
 * Fora desta entrega (follow-up no SPEC): estado "em cobrança" no título, tela de configuração
 * com permissão.
 */
class ReguaCobrancaJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public readonly int $businessId,
        public readonly ?string $hoje = null,
    ) {}

    public function handle(ReguaCobrancaConfig $configs): void
    {
        $config = $configs->de($this->businessId);
        if (! $config['ativo'] || ! Schema::hasTable('fin_titulo_lembretes')) {
            return;
        }

        $hoje = Carbon::parse($this->hoje ?? now()->toDateString())->startOfDay();
        $etapas = $configs->etapas($this->businessId);
        if ($etapas !== null) {
            $this->porEtapas($etapas, $hoje);

            return;
        }
        $porGrupo = app(DiasDaReguaPorGrupo::class);
        $regraDosGrupos = $porGrupo->daEmpresa($this->businessId);
        $etapaPorData = [];
        foreach (array_unique(array_merge($config['dias'], ...array_values($regraDosGrupos))) as $d) {
            $etapaPorData[$hoje->copy()->subDays($d)->toDateString()] = ['apos', $d];
        }
        if (Schema::hasColumn('fin_titulo_lembretes', 'fase')) {
            foreach ($config['dias_antes'] as $d) {
                $etapaPorData[$hoje->copy()->addDays($d)->toDateString()] = ['antes', $d];
            }
        }

        $titulos = DB::table('fin_titulos')
            ->where('business_id', $this->businessId)
            ->where('tipo', 'receber')
            ->whereIn('status', ['aberto', 'parcial'])
            ->where('valor_aberto', '>', 0)
            ->whereNull('deleted_at')
            ->whereIn('vencimento', array_keys($etapaPorData))
            ->when($configs->soMensalidade($this->businessId), fn ($q) => $q->where('origem', 'recurring')->whereNull('metadata->migrado_da_empresa'))
            ->get(['id', 'numero', 'cliente_id', 'vencimento', 'valor_aberto', 'origem', 'origem_id']);

        $banco = app(EsperaDoBanco::class);
        $semCobranca = $this->clientesSemCobranca();
        $doGrupo = $porGrupo->dosClientes($this->businessId, $regraDosGrupos, $titulos->pluck('cliente_id'));
        foreach ($titulos as $titulo) {
            [$fase, $etapa] = $etapaPorData[Carbon::parse($titulo->vencimento)->toDateString()];
            $dias = $doGrupo[(int) $titulo->cliente_id] ?? $config['dias'];
            if ($dias === [] || ($fase === 'apos' && ! in_array($etapa, $dias, true))) {
                continue; // o grupo deste cliente tem outros dias, ou não recebe lembrete
            }
            if ($this->donoDissePraNaoCobrar($semCobranca, $titulo, $fase, $etapa)) {
                continue;
            }
            $espera = $banco->motivo($this->businessId, $titulo, $hoje);
            $this->processar($titulo, $fase, $etapa, $fase === 'apos' && $etapa === max($dias), $config['whatsapp'], $espera);
        }
    }

    private function processar(object $titulo, string $fase, int $etapa, bool $ultima, bool $whatsappLigado, ?string $espera): void
    {
        $temFase = Schema::hasColumn('fin_titulo_lembretes', 'fase');
        $jaHavia = DB::table('fin_titulo_lembretes')
            ->where('business_id', $this->businessId)
            ->where('titulo_id', $titulo->id)
            ->where('etapa_dias', $etapa)
            ->when($temFase, fn ($q) => $q->where('fase', $fase))
            ->where(fn ($q) => $q->whereNull('motivo')->orWhereNotIn('motivo', EsperaDoBanco::MOTIVOS))
            ->exists();

        $contato = $titulo->cliente_id
            ? Contact::withoutGlobalScopes() // SUPERADMIN: job sem session; business_id explícito abaixo
                ->where('business_id', $this->businessId)
                ->find($titulo->cliente_id)
            : null;

        $corpo = $contato !== null ? $this->corpo($titulo, $fase, $contato) : '';
        $tarefaFeita = $jaHavia;
        $whatsappFalhou = false;

        $canais = app(CanaisDeCobranca::class);
        foreach ($canais->para($contato, $whatsappLigado) as $canal) {
            $soSeFalhar = $canal === CanaisDeCobranca::EMAIL_SE_WHATSAPP_FALHAR;
            $canal = $soSeFalhar ? 'email' : $canal;
            if ($soSeFalhar && ! $whatsappFalhou) {
                continue;
            }

            if (! $this->novaLinha($titulo, $fase, $etapa, $canal)) {
                continue; // já processado nesta etapa e canal — idempotência
            }
            if ($espera !== null) {
                $this->fecharLinha($titulo, $fase, $etapa, $canal, 'nao_enviado', $espera, null);

                continue;
            }

            [$status, $motivo] = $canal === 'whatsapp'
                ? $canais->whatsapp($this->businessId, $contato, $corpo)
                : $this->enviarEmail($titulo, $fase, $etapa, $contato, $corpo);
            if ($canal === 'whatsapp') {
                $whatsappFalhou = $status !== 'enviado';
            } elseif ($soSeFalhar && $status === 'enviado') {
                $motivo = CanaisDeCobranca::MOTIVO_FALLBACK;
            }

            $tarefa = null;
            if ($ultima && ! $tarefaFeita) {
                $tarefa = $this->criarTarefa($titulo, $etapa, $contato);
                $tarefaFeita = true;
            }

            DB::table('fin_titulo_lembretes')
                ->where('business_id', $this->businessId)
                ->where('titulo_id', $titulo->id)
                ->where('etapa_dias', $etapa)
                ->where('canal', $canal)
                ->when($temFase, fn ($q) => $q->where('fase', $fase))
                ->update([
                    'status' => $status,
                    'motivo' => $motivo,
                    'enviado_em' => $status === 'enviado' ? now() : null,
                    'tarefa_id' => $tarefa,
                    'updated_at' => now(),
                ]);
        }
    }

    /**
     * Régua por etapas declaradas (atraso de mensalidade): cada etapa diz o canal, o texto e a ação.
     *
     *  - `aviso`: manda pelos canais da etapa que o cliente aceita (`CanaisDeCobranca`: quem prefere
     *    e-mail não recebe WhatsApp e vice-versa; o e-mail de reserva de quem prefere WhatsApp só sai
     *    se a etapa também tem e-mail). Modelo `conversar` oferece falar com o financeiro.
     *  - `tarefa_ligar`: tarefa para `responsavel_user_id` (se for da empresa), senão a regra de
     *    sempre (vendedor, depois o dono). Nenhuma mensagem ao cliente.
     *  - `caso_dono`: tarefa de decisão para o dono do business. Nenhuma mensagem ao cliente.
     *
     * Cliente com a regra do dono "não cobrar" (contrato `ClientesSemCobranca`) não recebe nada e não
     * gera tarefa: fica uma linha `regra_dono` / `nao_cobrar` por etapa, para a auditoria.
     * Idempotência: a mesma linha única (título, fase, etapa, canal) da régua; a tarefa usa canal `tarefa`.
     *
     * @param  list<array{fase: string, dias: int, canais: list<string>, modelo: string, acao: string, responsavel_user_id: ?int}>  $etapas
     */
    private function porEtapas(array $etapas, Carbon $hoje): void
    {
        $temFase = Schema::hasColumn('fin_titulo_lembretes', 'fase');
        $etapaPorData = [];
        foreach ($etapas as $e) {
            if ($e['fase'] === 'antes' && ! $temFase) {
                continue;
            }
            $data = $e['fase'] === 'antes' ? $hoje->copy()->addDays($e['dias']) : $hoje->copy()->subDays($e['dias']);
            $etapaPorData[$data->toDateString()] = $e;
        }

        $titulos = DB::table('fin_titulos')
            ->where('business_id', $this->businessId)
            ->where('tipo', 'receber')
            ->whereIn('status', ['aberto', 'parcial'])
            ->where('valor_aberto', '>', 0)
            ->whereNull('deleted_at')
            ->whereIn('vencimento', array_keys($etapaPorData))
            ->when(app(ReguaCobrancaConfig::class)->soMensalidade($this->businessId), fn ($q) => $q->where('origem', 'recurring')->whereNull('metadata->migrado_da_empresa'))
            ->get(['id', 'numero', 'cliente_id', 'vencimento', 'valor_aberto', 'origem', 'origem_id']);

        $semCobranca = $this->clientesSemCobranca();
        $banco = app(EsperaDoBanco::class);
        $porGrupo = app(DiasDaReguaPorGrupo::class);
        $doGrupo = $porGrupo->dosClientes($this->businessId, $porGrupo->daEmpresa($this->businessId), $titulos->pluck('cliente_id'));
        foreach ($titulos as $titulo) {
            $e = $etapaPorData[Carbon::parse($titulo->vencimento)->toDateString()];
            $dias = $doGrupo[(int) $titulo->cliente_id] ?? null;
            if ($dias !== null && ($dias === [] || ($e['fase'] === 'apos' && ! in_array($e['dias'], $dias, true)))) {
                continue; // o grupo deste cliente só recebe nas etapas dos dias dele
            }
            if ($this->donoDissePraNaoCobrar($semCobranca, $titulo, $e['fase'], $e['dias'])) {
                continue;
            }
            $contato = $titulo->cliente_id
                ? Contact::withoutGlobalScopes() // SUPERADMIN: job sem session; business_id explícito abaixo
                    ->where('business_id', $this->businessId)
                    ->find($titulo->cliente_id)
                : null;

            $espera = $banco->motivo($this->businessId, $titulo, $hoje);
            $e['acao'] === 'aviso' ? $this->avisarNaEtapa($titulo, $e, $contato, $espera) : $this->tarefaDaEtapa($titulo, $e, $contato, $espera);
        }
    }

    private function clientesSemCobranca(): ClientesSemCobranca
    {
        return app()->bound(ClientesSemCobranca::class) ? app(ClientesSemCobranca::class) : new CobraTodosOsClientes();
    }

    /** Regra do dono "não cobrar", pausa e promessa: nada ao cliente, e uma linha por etapa para a auditoria. */
    private function donoDissePraNaoCobrar(ClientesSemCobranca $semCobranca, object $titulo, string $fase, int $dias): bool
    {
        if (! $titulo->cliente_id || ! $semCobranca->naoCobrar($this->businessId, (int) $titulo->cliente_id)) {
            return false;
        }
        if ($this->novaLinha($titulo, $fase, $dias, 'regra_dono')) {
            $this->fecharLinha($titulo, $fase, $dias, 'regra_dono', 'nao_enviado', 'nao_cobrar', null);
        }

        return true;
    }

    /** @param  array{fase: string, dias: int, canais: list<string>, modelo: string}  $e */
    private function avisarNaEtapa(object $titulo, array $e, ?Contact $contato, ?string $espera): void
    {
        $extra = $e['modelo'] === 'conversar'
            ? "\n\nSe estiver com alguma dificuldade para pagar, responda esta mensagem: o nosso financeiro conversa com você para combinar a melhor forma de acertar."
            : '';
        $corpo = $contato !== null ? $this->corpo($titulo, $e['fase'], $contato, $extra) : '';
        $canais = app(CanaisDeCobranca::class);
        $whatsappFalhou = false;

        foreach ($canais->para($contato, true) as $canal) {
            $soSeFalhar = $canal === CanaisDeCobranca::EMAIL_SE_WHATSAPP_FALHAR;
            $canal = $soSeFalhar ? 'email' : $canal;
            if (! in_array($canal, $e['canais'], true) || ($soSeFalhar && ! $whatsappFalhou)) {
                continue;
            }
            if (! $this->novaLinha($titulo, $e['fase'], $e['dias'], $canal)) {
                continue; // já processado nesta etapa e canal — idempotência
            }
            if ($espera !== null) {
                $this->fecharLinha($titulo, $e['fase'], $e['dias'], $canal, 'nao_enviado', $espera, null);

                continue;
            }

            [$status, $motivo] = $canal === 'whatsapp'
                ? $canais->whatsapp($this->businessId, $contato, $corpo)
                : $this->enviarEmail($titulo, $e['fase'], $e['dias'], $contato, $corpo);
            if ($canal === 'whatsapp') {
                $whatsappFalhou = $status !== 'enviado';
            } elseif ($soSeFalhar && $status === 'enviado') {
                $motivo = CanaisDeCobranca::MOTIVO_FALLBACK;
            }
            $this->fecharLinha($titulo, $e['fase'], $e['dias'], $canal, $status, $motivo, null);
        }
    }

    /** @param  array{fase: string, dias: int, acao: string, responsavel_user_id: ?int}  $e */
    private function tarefaDaEtapa(object $titulo, array $e, ?Contact $contato, ?string $espera): void
    {
        if (! $this->novaLinha($titulo, $e['fase'], $e['dias'], 'tarefa')) {
            return; // uma tarefa por título e etapa
        }
        // Falta de linha digitável não impede a ligação; pagamento que ainda não apareceu, ou que espera destino, impede.
        if (in_array($espera, [EsperaDoBanco::SEM_RETORNO, EsperaDoBanco::PAGO], true)) {
            $this->fecharLinha($titulo, $e['fase'], $e['dias'], 'tarefa', 'nao_enviado', $espera, null);

            return;
        }
        if (! app()->bound(AgendaDeTarefas::class)) {
            $this->fecharLinha($titulo, $e['fase'], $e['dias'], 'tarefa', 'nao_enviado', 'sem_agenda', null);

            return;
        }

        $dono = (int) DB::table('business')->where('id', $this->businessId)->value('owner_id');
        $responsavel = $e['acao'] === 'tarefa_ligar'
            ? ($this->usuarioDaEmpresa($e['responsavel_user_id']) ?? $this->vendedor($titulo) ?? $dono)
            : $dono;
        $nome = $contato !== null ? (string) $contato->name : 'cliente sem cadastro';
        [$assunto, $descricao] = $e['acao'] === 'tarefa_ligar'
            ? ["Ligar para {$nome} — título {$titulo->numero} vencido há {$e['dias']} dias",
                'Régua de cobrança: ligar para combinar o pagamento. Nesta etapa nenhuma mensagem vai ao cliente.']
            : ["Decidir: {$nome} em atraso há {$e['dias']} dias (título {$titulo->numero})",
                'Régua de cobrança: o título segue em aberto. Decida o próximo passo com o cliente. Nesta etapa nenhuma mensagem vai ao cliente.'];

        $tarefa = $responsavel ? app(AgendaDeTarefas::class)->criarTarefa(
            $this->businessId,
            $responsavel,
            $assunto,
            $descricao,
            $contato?->id,
            $titulo->origem === 'venda' && $titulo->origem_id ? (int) $titulo->origem_id : null,
            now(),
        ) : null;

        $this->fecharLinha($titulo, $e['fase'], $e['dias'], 'tarefa', $tarefa ? 'enviado' : 'nao_enviado', $tarefa ? null : 'sem_responsavel', $tarefa);
    }

    private function usuarioDaEmpresa(?int $userId): ?int
    {
        if (! $userId) {
            return null;
        }

        return DB::table('users')->where('business_id', $this->businessId)->where('id', $userId)->exists() ? $userId : null;
    }

    /** Reserva a linha (título, fase, etapa, canal). False = já existia: nada a fazer. A que só esperava o banco volta a valer. */
    private function novaLinha(object $titulo, string $fase, int $etapa, string $canal): bool
    {
        $linha = [
            'business_id' => $this->businessId, 'titulo_id' => $titulo->id, 'etapa_dias' => $etapa, 'canal' => $canal,
            'status' => 'nao_enviado', 'motivo' => 'pendente', 'created_at' => now(), 'updated_at' => now(),
        ];
        if ($fase === 'antes') {
            $linha['fase'] = 'antes'; // `apos` é o default da coluna (e o único valor antes dela existir)
        }
        if (DB::table('fin_titulo_lembretes')->insertOrIgnore($linha) > 0) {
            return true;
        }

        return DB::table('fin_titulo_lembretes')
            ->where('business_id', $this->businessId)
            ->where('titulo_id', $titulo->id)
            ->where('etapa_dias', $etapa)
            ->where('canal', $canal)
            ->when(Schema::hasColumn('fin_titulo_lembretes', 'fase'), fn ($q) => $q->where('fase', $fase))
            ->whereIn('motivo', EsperaDoBanco::MOTIVOS)
            ->update(['motivo' => 'pendente', 'updated_at' => now()]) > 0;
    }

    private function fecharLinha(object $titulo, string $fase, int $etapa, string $canal, string $status, ?string $motivo, ?int $tarefa): void
    {
        DB::table('fin_titulo_lembretes')
            ->where('business_id', $this->businessId)
            ->where('titulo_id', $titulo->id)
            ->where('etapa_dias', $etapa)
            ->where('canal', $canal)
            ->when(Schema::hasColumn('fin_titulo_lembretes', 'fase'), fn ($q) => $q->where('fase', $fase))
            ->update([
                'status' => $status,
                'motivo' => $motivo,
                'enviado_em' => $status === 'enviado' ? now() : null,
                'tarefa_id' => $tarefa,
                'updated_at' => now(),
            ]);
    }

    private function corpo(object $titulo, string $fase, Contact $contato, string $extra = ''): string
    {
        $vencimento = Carbon::parse($titulo->vencimento)->format('d/m/Y');
        $corpo = $fase === 'antes'
            ? "Olá, {$contato->name}.\n\nO título {$titulo->numero} vence em {$vencimento}. "
                .'Se já pagou, desconsidere esta mensagem.'
            : "Olá, {$contato->name}.\n\nO título {$titulo->numero}, vencido em {$vencimento}, "
                .'segue em aberto. Se já pagou, desconsidere esta mensagem.';
        $meioDePagar = app(MeioDePagarDoTitulo::class);

        return $corpo.$extra.$meioDePagar->paragrafo($meioDePagar->de($this->businessId, $titulo));
    }

    /** @return array{0: string, 1: ?string} */
    private function enviarEmail(object $titulo, string $fase, int $etapa, ?Contact $contato, string $corpo): array
    {
        if ($contato === null) {
            return ['nao_enviado', 'sem_contato'];
        }
        if (! $contato->canReceiveEmailNotification()) {
            return ['nao_enviado', 'opt_out_email'];
        }
        $email = trim((string) $contato->email);
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['nao_enviado', 'sem_email'];
        }

        if (! app(TravaDeEnvioAoCliente::class)->permite($email, 'financeiro.regua_cobranca', $this->businessId)) {
            return ['nao_enviado', TravaDeEnvioAoCliente::MOTIVO];
        }

        try {
            Mail::to($email)->send(new LembreteCobrancaMail($this->businessId, (int) $titulo->id, $etapa, $corpo, $fase));
        } catch (\Throwable $e) {
            Log::error('[financeiro.regua_cobranca] falha no e-mail', [
                'business_id' => $this->businessId, 'titulo_id' => $titulo->id, 'error' => $e->getMessage(),
            ]);

            return ['nao_enviado', 'falha_envio'];
        }

        return ['enviado', null];
    }

    private function criarTarefa(object $titulo, int $etapa, ?Contact $contato): ?int
    {
        // A tarefa é do Crm (dono de crm_schedules): só pelo contrato do núcleo. Sem o módulo
        // ligado, não há agenda — o lembrete segue registrado, sem tarefa.
        if (! app()->bound(AgendaDeTarefas::class)) {
            return null;
        }
        $responsavel = $this->vendedor($titulo)
            ?? (int) DB::table('business')->where('id', $this->businessId)->value('owner_id');
        if (! $responsavel) {
            return null;
        }

        return app(AgendaDeTarefas::class)->criarTarefa(
            $this->businessId,
            $responsavel,
            "Cobrar título {$titulo->numero} — vencido há {$etapa} dias",
            'Régua de cobrança (US-FIN-071): última etapa sem pagamento.',
            $contato?->id,
            $titulo->origem === 'venda' && $titulo->origem_id ? (int) $titulo->origem_id : null,
            now(),
        );
    }

    /** Vendedor da venda de origem: comissionado, senão quem lançou a venda. */
    private function vendedor(object $titulo): ?int
    {
        if ($titulo->origem !== 'venda' || ! $titulo->origem_id) {
            return null;
        }
        $venda = DB::table('transactions')
            ->where('business_id', $this->businessId)
            ->where('id', $titulo->origem_id)
            ->first(['commission_agent', 'created_by']);

        $id = (int) ($venda->commission_agent ?? 0) ?: (int) ($venda->created_by ?? 0);

        return $id ?: null;
    }
}

<?php

/**
 * Teste dos avisos automáticos no WhatsApp do Wagner, com a trava do envio a cliente ligada
 * (pedidos [W] 2026-12-23: "Só teste para nossos números" e "envie as mensagens para o meu número").
 *
 * 1. Confere que a trava está ligada (config/envio_cliente.php).
 * 2. Acha o celular no cadastro do próprio Wagner na empresa 1 (dono ou usuário com esse nome) e
 *    confere que é o número que ele deu, por um resto de divisão: o número não está aqui nem sai no log.
 * 3. Libera SÓ esse número, e só neste processo (nada é gravado no .env), e prova que outro é barrado.
 * 4. Manda uma mensagem de cada tipo de aviso, marcada [TESTE], sem dado de cliente, e diz como cada
 *    uma terminou. Qualquer conferência que falhe para tudo, sem mandar.
 *
 * Só entre 9h e 19h, com Suporte ou Jana ligados. Depois que saiu uma vez, rodar de novo não repete.
 * Uso: php scripts/deploy/envio-teste-numero-do-dono.php · Tier 0: a empresa está escrita aqui (1).
 */

use App\Scopes\ScopeByBusiness;
use App\Services\Envio\TravaDeEnvioAoCliente;
use App\Services\Pessoa\CelularDoContato;
use Illuminate\Support\Facades\DB;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Entities\Conversation;
use Modules\Whatsapp\Entities\Message;
use Modules\Whatsapp\Jobs\DespacharMensagemDoSistemaJob;
use Modules\Whatsapp\Services\Drivers\WhatsmeowState;
use Modules\Whatsapp\Services\Notify\NotificadorClienteWhatsapp;
use Modules\Whatsapp\Services\Notify\NumerosInternos;
use Modules\Whatsapp\Services\WhatsmeowReconciler;

$base = dirname(__DIR__, 2);
require $base.'/vendor/autoload.php';
$app = require $base.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

// Log público: erro sai só com a classe e a linha. A mensagem de um erro de banco levaria o número junto.
ini_set('display_errors', '0');
set_exception_handler(function (Throwable $e): void {
    echo json_encode(['formato' => 'envio-teste-numero-do-dono/v1', 'erro' => $e::class, 'linha' => $e->getLine()])."\n";
    exit(1);
});

const EMPRESA = 1;
/** Resto de (DDD + número) por DIVISOR: confere o número sem o escrever. */
const DIVISOR = 9973;
const RESTO = 653;

$saida = ['formato' => 'envio-teste-numero-do-dono/v1', 'empresa' => EMPRESA, 'enviou' => 0];
$termina = function (?string $impede) use (&$saida): never {
    $saida['impede'] = $impede;
    echo json_encode($saida, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n";
    exit($impede === null ? 0 : 1);
};

/** Nada errado, só não é hora: a próxima rodada tenta de novo. */
$espera = function (string $porque) use (&$saida): never {
    $saida['espera'] = $porque;
    echo json_encode($saida, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n";
    exit(0);
};

$trava = app(TravaDeEnvioAoCliente::class);
$saida['trava_ligada'] = $trava->ligada();
if (! $trava->ligada()) {
    $termina('a trava do envio a cliente não está ligada');
}

// Uma vez só: a primeira mensagem do teste já saiu, acabou.
if (DB::table('messages')->where('business_id', EMPRESA)->where('direction', 'outbound')->where('created_at', '>=', '2026-12-23')
    ->where('body', 'like', '[TESTE 1 de 9] %')->whereNotIn('status', ['queued', 'failed'])->exists()) {
    $espera('o teste já saiu');
}

$hora = (int) now('America/Sao_Paulo')->format('G');
if ($hora < 9 || $hora >= 19) {
    $espera('fora do horário combinado (9h às 19h)');
}

$dono = (int) DB::table('business')->where('id', EMPRESA)->value('owner_id');
$candidatos = DB::table('users')->where('business_id', EMPRESA)->whereNull('deleted_at')
    ->where(fn ($q) => $q->where('id', $dono)->orWhere('first_name', 'like', 'Wagner%'))
    ->get(['contact_number', 'contact_no']);
$celular = null;
foreach ($candidatos as $u) {
    foreach ([$u->contact_number, $u->contact_no] as $campo) {
        $nacional = CelularDoContato::canonico((string) $campo);
        if (strlen($nacional) === 11 && ((int) $nacional) % DIVISOR === RESTO) {
            $celular = $nacional;
        }
    }
}
$saida['numero_confere'] = $celular !== null;
if ($celular === null) {
    $termina('nenhum cadastro do Wagner na empresa 1 tem o número que ele deu');
}

// Quem manda: as conexões que o [W] disse que são nossas (Suporte, depois Jana; 23/12, 11h48). Só as que
// o servidor do WhatsApp confirma ligadas agora: em 23/12 as duas estavam caídas e nada saiu.
$ordem = fn (Channel $c): array => [
    (int) ($c->status !== 'active' || in_array($c->channel_health, ['disconnected', 'banned'], true)),
    (int) (stripos((string) $c->label, 'suporte') === false),
    (int) $c->id,
];
// SUPERADMIN: script sem sessão; filtro explícito por business_id (ADR 0093).
$canais = Channel::query()->withoutGlobalScope(ScopeByBusiness::class)->where('business_id', EMPRESA)
    ->whereIn('type', [Channel::TYPE_WHATSAPP_WHATSMEOW, Channel::TYPE_WHATSAPP_BAILEYS])->get();
$saida['canais'] = $canais->map(fn (Channel $c) => [
    'id' => (int) $c->id, 'tipo' => (string) $c->type, 'status' => (string) $c->status, 'saude' => (string) $c->channel_health,
    'suporte' => stripos((string) $c->label, 'suporte') !== false, 'jana' => stripos((string) $c->label, 'jana') !== false,
    'saida_padrao' => (bool) $c->handles_outbound_default,
])->values()->all();
$canais = $canais->filter(fn (Channel $c) => preg_match('/suporte|jana/i', (string) $c->label) === 1)
    ->sort(fn (Channel $x, Channel $y) => $ordem($x) <=> $ordem($y))->values();
$canais = $canais->filter(fn (Channel $c) => app(WhatsmeowReconciler::class)->reconcile($c) === WhatsmeowState::PAIRED)->values();
$saida['ligados'] = $canais->pluck('id')->all();
if ($canais->isEmpty()) {
    $espera('Suporte e Jana estão desconectados');
}
// O destino não pode ser um dos nossos canais: Suporte e Jana responderiam um ao outro sem parar.
foreach (DB::table('channels')->pluck('display_identifier') as $nosso) {
    if (NumerosInternos::mesmoNumero($celular, (string) $nosso)) {
        $termina('o número é de um canal nosso');
    }
}

// Libera só este número, só neste processo, e prova que outro não passa.
config(['envio_cliente.destinos_permitidos' => [$celular]]);
$vizinho = substr($celular, 0, 10).(((int) $celular[10] + 1) % 10);
$prova = [
    'o_numero_passa' => $trava->permite($celular, 'teste'),
    'outro_numero_e_barrado' => ! $trava->permite($vizinho, 'teste'),
    'vazio_e_barrado' => ! $trava->permite('', 'teste'),
];
$saida['prova'] = $prova;
if (in_array(false, $prova, true)) {
    $termina('a trava não se comportou como esperado');
}

// Os mesmos textos dos avisos de verdade, com dado inventado.
$avisos = [
    'conserto_pronto' => 'Olá, Fulano! Sua OS nº 0001 está pronta para retirada.',
    'conserto_aguarda_peca' => 'Olá, Fulano! Sua OS nº 0001 está aguardando peça. Avisamos assim que chegar.',
    'instalacao_agendada' => 'Olá, Fulano! a instalação da OS 0001 está agendada para 04/01/2027 às 09:00. Se precisar mudar, responda esta mensagem.',
    'instalacao_concluida' => 'Olá, Fulano! a instalação da OS 0001 foi concluída em 04/01/2027 às 11:00. O protocolo com as fotos e a sua assinatura fica disponível no link que vai nesta mensagem.',
    'cobranca_emitida' => "Olá, Fulano.\n\nSegue a sua cobrança de R\$ 10,00, com vencimento em 04/01/2027.",
    'cobranca_vencida' => "Olá, Fulano.\n\nO título 0001, vencido em 04/01/2027, segue em aberto. Se já pagou, desconsidere esta mensagem.",
    'cobranca_a_vencer' => "Olá, Fulano.\n\nO título 0001 vence em 04/01/2027. Se já pagou, desconsidere esta mensagem.",
    'orcamento_oficina' => 'Olá! Sua Ordem de Serviço OS-00001 está pronta pra aprovação. O link e o PIN vão em mensagens separadas.',
    'pesquisa' => "Como voce avalia este atendimento? Responda com um numero de 1 a 5.\n\n1 = Ruim\n2 = Regular\n3 = Bom\n4 = Otimo\n5 = Excelente",
];
$total = count($avisos);
$numero = NotificadorClienteWhatsapp::numeroE164($celular);

/** Grava e manda na hora, pelo mesmo job dos avisos automáticos. Devolve como a mensagem terminou. */
$manda = function (Channel $canal, string $texto) use ($numero): Message {
    $conversa = Conversation::query()->withoutGlobalScope(ScopeByBusiness::class)->firstOrCreate(
        ['business_id' => EMPRESA, 'channel_id' => $canal->id, 'customer_external_id' => $numero],
        ['contact_name' => 'Teste de envio', 'status' => 'open', 'last_message_at' => now()],
    );
    $mensagem = Message::query()->create([
        'business_id' => EMPRESA, 'conversation_id' => $conversa->id, 'direction' => Message::DIRECTION_OUTBOUND,
        'provider' => $canal->type, 'type' => 'text', 'body' => $texto, 'status' => 'queued',
        'sender_kind' => 'system', 'is_internal_note' => false,
    ]);
    DespacharMensagemDoSistemaJob::dispatchSync(EMPRESA, (int) $mensagem->id);

    // SUPERADMIN: idem.
    return Message::query()->withoutGlobalScope(ScopeByBusiness::class)->where('business_id', EMPRESA)->findOrFail($mensagem->id);
};

$n = 0;
$canal = null;
$saida['mensagens'] = [];
foreach ($avisos as $tipo => $texto) {
    $n++;
    if (! $trava->permite($celular, 'teste.'.$tipo)) {
        $termina('barrado no meio do teste');
    }
    // A primeira escolhe a conexão: se a Suporte recusar, tenta a Jana. As outras seguem na que mandou.
    foreach ($canal === null ? $canais : [$canal] as $c) {
        $m = $manda($c, "[TESTE {$n} de {$total}] {$texto}");
        $foi = $m->status !== 'failed' && $m->status !== 'queued';
        // Motivo sem sequência de 4 algarismos ou mais: a resposta do servidor pode citar o número.
        $saida['mensagens'][$tipo][] = ['canal' => (int) $c->id, 'situacao' => (string) $m->status]
            + ($foi ? [] : ['motivo' => mb_substr((string) preg_replace('/\d{4,}/', '#', (string) $m->failed_reason), 0, 160)]);
        if ($foi) {
            $canal = $c;
            $saida['enviou']++;
            break;
        }
    }
    if ($canal === null) {
        $termina('nenhuma das conexões mandou');
    }
    sleep(3);
}
$termina($saida['enviou'] === $total ? null : 'nem todas saíram');

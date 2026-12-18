<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Celular;

use App\Contracts\Atendimento\AvisaUsuarioWhatsapp;
use App\Contracts\Atendimento\Nulo\SoRegistraAvisoAoUsuario;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Forja\Entities\Motor\Politica;
use Modules\Forja\Entities\Motor\Tarefa;

/**
 * Avisos do motor ao DONO da empresa no WhatsApp dele (US-FORJA-014, sobre a fase 4 / US-FORJA-013).
 * O dono não precisa abrir o sistema: o aviso traz um link assinado novo da tela do celular, onde
 * ele aprova pelo texto visto, e o código curto de cada cartão ({@see CodigoDoCartao}): responder o
 * código aprova aquele cartão, "desfaz <código>" desfaz na janela de desfazer. Cobrança e pagamento
 * só se aprovam pelo link. Os avisos:
 *
 *  - **Resumo da manhã** (`resumo`): na hora que o dono escolheu (`forja_motor_politicas.hora_resumo`,
 *    no fuso da empresa), uma vez por dia, só com cartão esperando: o que precisa dele primeiro e os
 *    totais. Ainda sai até `aviso_dono_resumo_janela_horas` depois da hora (rodada perdida).
 *  - **Check-in** (`checkin`): de 3 em 3 horas entre 09h e 22h no fuso da empresa, só quando há cartão
 *    URGENTE (`aviso = imediato`) que ainda não foi ao WhatsApp. Cada cartão vai uma vez só
 *    (`forja_motor_tarefas.avisada_dono_em`) e cada bloco de 3 horas manda no máximo um check-in.
 *  - **Resposta** (`resposta`): o dono escreveu do celular dele para o número da empresa e o texto não
 *    era código, resumo nem pergunta; volta um link novo ({@see RespostaDoDonoNoWhatsapp}).
 *  - **Conversa** (`conversa`): a resposta ao código, ao "resumo" ou à pergunta do dono
 *    ({@see responderTextoAoDono}), só para ele, pelo mesmo canal.
 *
 * Duas chaves: a do sistema (`projectmgmt.motor.aviso_dono_celular`, LIGADA, só emergência) e a da
 * empresa (`forja_motor_politicas.resumo_whatsapp`, DESLIGADA por padrão: o dono liga na tela). Com o
 * motor da empresa desligado, nada sai.
 *
 * O destinatário é usuário INTERNO (o dono cadastrado em `business.owner_id`, conferido como dono),
 * nunca cliente final: aqui não passa nada pelo envio ao cliente (`AcaoAoCliente`). O canal é o
 * contrato `AvisaUsuarioWhatsapp` (o Whatsapp o implementa; sem o módulo, só log). O link é credencial
 * de 12 h: não vai para o log nem para o banco, só para o canal (`$texto`); o `$gravado` leva um marcador.
 *
 * Tier 0 (ADR 0093): `business_id` vem do chamador (CLI não tem sessão) e entra em toda consulta.
 */
final class AvisoAoDonoNoCelular
{
    public const TABELA = 'forja_motor_avisos_dono';

    /** Ações que são cobrança (as mesmas de `ACOES_DE_COBRANCA` na tela). */
    public const COBRANCAS = ['cobrar_cliente', 'lembrar_titulo_grande', 'lembrar_antes_vencimento'];

    public const MARCA_LINK = '[link da tela do celular]';

    public const TIPO_RESUMO = 'resumo';

    public const TIPO_CHECKIN = 'checkin';

    public const TIPO_RESPOSTA = 'resposta';

    /** Lembretes, rotinas e vigias que o próprio dono pediu ao gerente (onda B). */
    public const TIPO_PEDIDO = 'pedido';

    /** Onda C (e-mail e agenda): compromisso que começa na próxima hora, se o dono ligou o aviso. */
    public const TIPO_COMPROMISSO = 'compromisso';

    /** Onda C (e-mail e agenda): o provedor recusou o acesso; o dono precisa conectar de novo (uma vez). */
    public const TIPO_RECONECTAR = 'reconectar';

    /** Resposta ao código, ao "resumo" ou à pergunta do dono (sem link, salvo quando pedido). */
    public const TIPO_CONVERSA = 'conversa';

    /** No máximo tantas respostas com link por dia, por dono (trava contra laço). */
    public const RESPOSTAS_POR_DIA = 30;

    /** No máximo tantas respostas de conversa por dia, por dono (trava contra laço). */
    public const CONVERSAS_POR_DIA = 60;

    /** Quantos cartões, no máximo, levam o código no texto do aviso. */
    public const CODIGOS_NO_AVISO = 3;

    /** Rodapé dos avisos com link: como decidir por aqui. */
    public const RODAPE = 'Para aprovar por aqui, responda o código do cartão. Cobrança e pagamento só pelo link.';

    /** Nome antigo do rodapé (antes do código do cartão); hoje é o mesmo texto de {@see RODAPE}. */
    public const NAO_APROVA = self::RODAPE;

    private const FUSO_PADRAO = 'America/Sao_Paulo';

    public function __construct(
        private readonly DonoDaEmpresa $dono,
        private readonly LinkDoCelular $link,
    ) {}

    /** Chave geral de emergência (padrão true): quem decide é a chave da empresa. */
    public static function sistemaLigado(): bool
    {
        return (bool) config('projectmgmt.motor.aviso_dono_celular', true);
    }

    /**
     * Os avisos no WhatsApp do dono estão valendo para a empresa (chave geral, chave da empresa e motor
     * ligados). É o que deixa o código do cartão aparecer e valer.
     */
    public static function ligadoNaEmpresa(int $businessId): bool
    {
        if ($businessId <= 0 || ! self::sistemaLigado()) {
            return false;
        }
        $politica = Politica::query()->where('business_id', $businessId)->first();

        return $politica !== null && (bool) $politica->resumo_whatsapp && (bool) $politica->ligado;
    }

    /** Fuso da empresa (`business.time_zone`); inválido ou vazio = Brasília. */
    public static function fusoDaEmpresa(int $businessId): string
    {
        $fuso = (string) DB::table('business')->where('id', $businessId)->value('time_zone');

        return $fuso !== '' && in_array($fuso, \DateTimeZone::listIdentifiers(), true) ? $fuso : self::FUSO_PADRAO;
    }

    /**
     * Horas que o dono pode escolher para o resumo, de 30 em 30 min, "06:00" … "11:30".
     *
     * @return list<string>
     */
    public static function horariosDoResumo(): array
    {
        $de = self::minutos((string) config('projectmgmt.motor.aviso_dono_resumo_de', '06:00')) ?? 360;
        $ate = self::minutos((string) config('projectmgmt.motor.aviso_dono_resumo_ate', '11:30')) ?? 690;
        $lista = [];
        for ($m = $de; $m <= $ate; $m += 30) {
            $lista[] = sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
        }

        return $lista;
    }

    /** A hora guardada, se ainda for uma das que a tela oferece; senão a primeira delas. */
    public static function horaDoResumo(?string $hora): string
    {
        $lista = self::horariosDoResumo();

        return $hora !== null && in_array($hora, $lista, true) ? $hora : ($lista[0] ?? '06:00');
    }

    /** Dia da semana permitido para avisos de rotina (`aviso_dono_horario.dias`). */
    public static function diaPermitido(CarbonImmutable $local): bool
    {
        $cfg = (array) config('projectmgmt.motor.aviso_dono_horario', []);
        $dias = array_map('intval', (array) ($cfg['dias'] ?? [1, 2, 3, 4, 5, 6, 7]));

        return in_array((int) $local->dayOfWeekIso, $dias, true);
    }

    /**
     * Início do bloco de check-in em que `$local` cai ("09:00", "12:00", …), ou null fora da faixa.
     */
    public static function blocoDoCheckIn(CarbonImmutable $local): ?string
    {
        $cfg = (array) config('projectmgmt.motor.aviso_dono_horario', []);
        $de = self::minutos((string) ($cfg['de'] ?? '09:00')) ?? 540;
        $ate = self::minutos((string) ($cfg['ate'] ?? '22:00')) ?? 1320;
        $passo = max(1, (int) config('projectmgmt.motor.aviso_dono_checkin_horas', 3)) * 60;
        $agora = (int) $local->hour * 60 + (int) $local->minute;
        if (! self::diaPermitido($local) || $agora < $de || $agora >= $ate) {
            return null;
        }
        $inicio = $de + intdiv($agora - $de, $passo) * $passo;

        return sprintf('%02d:%02d', intdiv($inicio, 60), $inicio % 60);
    }

    /**
     * Uma rodada do agendador (de 15 em 15 min): o resumo da manhã e, se ele não saiu agora, o check-in.
     *
     * @return array{resumo: array<string, mixed>, checkin: array<string, mixed>}
     */
    public function rodada(int $businessId, ?CarbonImmutable $agora = null): array
    {
        $resumo = $this->resumoDaManha($businessId, $agora);
        $checkin = $resumo['status'] === 'avisado' ? ['status' => 'resumo_no_lugar'] : $this->checkIn($businessId, $agora);

        return ['resumo' => $resumo, 'checkin' => $checkin];
    }

    /**
     * Resumo da manhã na hora escolhida pelo dono. Nunca lança por falta de canal.
     *
     * @return array{status: string, quantidade?: int, total?: float, resultado?: string}
     *   status: desligado_sistema | desligado_empresa | motor_desligado | fora_do_horario | sem_dono |
     *   ja_avisado | nada_pendente | avisado
     */
    public function resumoDaManha(int $businessId, ?CarbonImmutable $agora = null): array
    {
        $politica = $this->politicaLigada($businessId);
        if (is_string($politica)) {
            return ['status' => $politica];
        }
        $local = $this->agoraLocal($businessId, $agora);
        $hora = self::minutos(self::horaDoResumo($politica->hora_resumo ?? null)) ?? 360;
        $janela = max(1, (int) config('projectmgmt.motor.aviso_dono_resumo_janela_horas', 3)) * 60;
        $minuto = (int) $local->hour * 60 + (int) $local->minute;
        if (! self::diaPermitido($local) || $minuto < $hora || $minuto >= $hora + $janela) {
            return ['status' => 'fora_do_horario'];
        }
        $dono = $this->dono->doNegocio($businessId);
        if ($dono === null) {
            return ['status' => 'sem_dono'];
        }
        $data = $local->toDateString();
        if ($this->jaTem($businessId, $dono, $data, self::TIPO_RESUMO, '')) {
            return ['status' => 'ja_avisado'];
        }

        $pendentes = $this->pendentes($businessId);
        if ($pendentes->isEmpty()) {
            return ['status' => 'nada_pendente'];
        }
        $cobrancas = $pendentes->filter(fn (Tarefa $t) => in_array((string) $t->acao_tipo, self::COBRANCAS, true));
        $total = round((float) $cobrancas->sum(fn (Tarefa $t) => (float) $t->rs_em_jogo), 2);
        $frase = "Bom dia! Resumo do motor de hoje.\n".$this->corpoDoResumo($businessId, $pendentes, $agora);
        $urgentes = self::ids($pendentes->filter(fn (Tarefa $t) => $t->aviso === 'imediato'));

        $resultado = $this->mandarAoDono($businessId, $dono, self::TIPO_RESUMO, $data, '', $frase, $urgentes, $pendentes->count(), $total);
        if ($resultado === null) {
            return ['status' => 'ja_avisado'];
        }

        return ['status' => 'avisado', 'quantidade' => $pendentes->count(), 'total' => $total, 'resultado' => $resultado];
    }

    /**
     * Check-in de 3 em 3 horas: só cartão urgente que ainda não foi ao WhatsApp.
     *
     * @return array{status: string, quantidade?: int, resultado?: string, janela?: string}
     *   status: desligado_sistema | desligado_empresa | motor_desligado | fora_do_horario | sem_dono |
     *   ja_avisado | nada_novo | avisado
     */
    public function checkIn(int $businessId, ?CarbonImmutable $agora = null): array
    {
        $politica = $this->politicaLigada($businessId);
        if (is_string($politica)) {
            return ['status' => $politica];
        }
        $local = $this->agoraLocal($businessId, $agora);
        $bloco = self::blocoDoCheckIn($local);
        if ($bloco === null) {
            return ['status' => 'fora_do_horario'];
        }
        $dono = $this->dono->doNegocio($businessId);
        if ($dono === null) {
            return ['status' => 'sem_dono'];
        }
        $data = $local->toDateString();
        if ($this->jaTem($businessId, $dono, $data, self::TIPO_CHECKIN, $bloco)) {
            return ['status' => 'ja_avisado', 'janela' => $bloco];
        }

        $novos = $this->pendentes($businessId)
            ->filter(fn (Tarefa $t) => $t->aviso === 'imediato' && $t->getAttribute('avisada_dono_em') === null)
            ->values();
        $primeiro = $novos->first();
        if ($primeiro === null) {
            return ['status' => 'nada_novo', 'janela' => $bloco];
        }
        $mais = $novos->count() - 1;
        $frase = 'Novo e urgente no motor: '.self::rotulo($primeiro)
            .($mais > 0 ? '; e mais '.($mais === 1 ? '1 urgente' : $mais.' urgentes') : '').'.'
            .$this->linhasDeCodigo($businessId, $novos, $agora);
        $total = round((float) $novos->sum(fn (Tarefa $t) => (float) $t->rs_em_jogo), 2);

        $resultado = $this->mandarAoDono($businessId, $dono, self::TIPO_CHECKIN, $data, $bloco, $frase, self::ids($novos), $novos->count(), $total);
        if ($resultado === null) {
            return ['status' => 'ja_avisado', 'janela' => $bloco];
        }

        return ['status' => 'avisado', 'quantidade' => $novos->count(), 'resultado' => $resultado, 'janela' => $bloco];
    }

    /**
     * O dono escreveu do celular dele: volta um link novo. Qualquer hora; no máximo um a cada
     * `aviso_dono_resposta_minutos` e {@see RESPOSTAS_POR_DIA} por dia. Nunca decide nada.
     * `$antes` vai antes do link (ex.: "este cartão só se aprova pelo link").
     *
     * @return array{status: string, resultado?: string}
     *   status: desligado_sistema | desligado_empresa | motor_desligado | nao_e_o_dono | muito_cedo |
     *   limite_do_dia | avisado
     */
    public function responderAoDono(int $businessId, int $userId, ?CarbonImmutable $agora = null, ?string $antes = null): array
    {
        $politica = $this->politicaLigada($businessId);
        if (is_string($politica)) {
            return ['status' => $politica];
        }
        $dono = $this->dono->doNegocio($businessId);
        if ($dono === null || $dono !== $userId) {
            return ['status' => 'nao_e_o_dono'];
        }
        $local = $this->agoraLocal($businessId, $agora);
        $data = $local->toDateString();
        $hoje = DB::table(self::TABELA)->where('business_id', $businessId)->where('user_id', $dono)
            ->where('data', $data)->where('tipo', self::TIPO_RESPOSTA)->count();
        if ($hoje >= self::RESPOSTAS_POR_DIA) {
            return ['status' => 'limite_do_dia'];
        }
        $passo = max(1, (int) config('projectmgmt.motor.aviso_dono_resposta_minutos', 2));
        $minuto = (int) $local->hour * 60 + (int) $local->minute;
        $inicio = intdiv($minuto, $passo) * $passo;
        $janela = sprintf('%02d:%02d', intdiv($inicio, 60), $inicio % 60);

        $esperando = $this->pendentes($businessId)->count();
        $frase = $esperando === 0
            ? 'Aqui está o link novo. Nada esperando por você agora.'
            : 'Aqui está o link novo para os seus cartões: '.($esperando === 1 ? '1 esperando' : $esperando.' esperando').' por você.';
        if ($antes !== null && trim($antes) !== '') {
            $frase = mb_substr(trim($antes), 0, 1000)."\n".$frase;
        }

        $resultado = $this->mandarAoDono($businessId, $dono, self::TIPO_RESPOSTA, $data, $janela, $frase, [], $esperando, 0.0);
        if ($resultado === null) {
            return ['status' => 'muito_cedo'];
        }

        return ['status' => 'avisado', 'resultado' => $resultado];
    }

    /**
     * Resposta em texto ao dono (código do cartão, "resumo", pergunta), pelo mesmo canal dos avisos e
     * com as mesmas chaves: só com "Avisos no meu WhatsApp" ligado, só para o dono de agora. Sem link,
     * a não ser que `$comLink`. No máximo {@see CONVERSAS_POR_DIA} por dia. Nunca decide nada.
     *
     * @return array{status: string, resultado?: string}
     *   status: desligado_sistema | desligado_empresa | motor_desligado | nao_e_o_dono | limite_do_dia |
     *   ja_avisado | avisado
     */
    public function responderTextoAoDono(int $businessId, int $userId, string $frase, bool $comLink = false, ?CarbonImmutable $agora = null): array
    {
        $politica = $this->politicaLigada($businessId);
        if (is_string($politica)) {
            return ['status' => $politica];
        }
        $dono = $this->dono->doNegocio($businessId);
        if ($dono === null || $dono !== $userId) {
            return ['status' => 'nao_e_o_dono'];
        }
        if ($this->conversaNoLimiteDoDia($businessId, $dono, $agora)) {
            return ['status' => 'limite_do_dia'];
        }
        $data = $this->agoraLocal($businessId, $agora)->toDateString();
        $frase = mb_substr(trim($frase), 0, 1500);
        // A chave única (empresa, dono, dia, tipo, janela) não pode barrar duas respostas no mesmo minuto:
        // a janela da conversa é um sorteio curto, nunca repetido no dia.
        $resultado = null;
        for ($i = 0; $i < 3 && $resultado === null; $i++) {
            $resultado = $this->mandarAoDono($businessId, $dono, self::TIPO_CONVERSA, $data, Str::upper(Str::random(5)), $frase, [], 0, 0.0, $comLink);
        }

        return $resultado === null ? ['status' => 'ja_avisado'] : ['status' => 'avisado', 'resultado' => $resultado];
    }

    /**
     * O dono já usou hoje (no fuso da empresa) as {@see CONVERSAS_POR_DIA} respostas de conversa? É a
     * conta que {@see responderTextoAoDono} usa para devolver `limite_do_dia`; quem precisa saber antes
     * de gastar trabalho (ex.: a chamada à Jana) pergunta aqui, sem contar de novo.
     */
    public function conversaNoLimiteDoDia(int $businessId, int $userId, ?CarbonImmutable $agora = null): bool
    {
        $data = $this->agoraLocal($businessId, $agora)->toDateString();

        return DB::table(self::TABELA)->where('business_id', $businessId)->where('user_id', $userId)
            ->where('data', $data)->where('tipo', self::TIPO_CONVERSA)->count() >= self::CONVERSAS_POR_DIA;
    }

    /**
     * O resumo do dia para quem pede "resumo" no WhatsApp: o mesmo corpo do resumo da manhã (o que
     * precisa do dono primeiro, os totais) com os códigos dos primeiros cartões, ou o aviso de que não
     * há nada esperando. Os números saem do banco da empresa, como no resumo da manhã.
     */
    public function resumoDoDia(int $businessId, ?CarbonImmutable $agora = null): string
    {
        $pendentes = $this->pendentes($businessId);
        if ($pendentes->isEmpty()) {
            return 'Resumo do motor de hoje: nada esperando por você agora.';
        }

        return "Resumo do motor de hoje.\n".$this->corpoDoResumo($businessId, $pendentes, $agora);
    }

    /**
     * Avisos que o PRÓPRIO dono pediu ao gerente (lembrete, rotina, vigia), juntos numa mensagem por
     * rodada do agendador, pelo mesmo canal e com as mesmas chaves dos outros avisos: só sai com
     * "Avisos no meu WhatsApp" ligado na empresa. Uma linha por bloco de 15 min (`janela`), então
     * rodar de novo não repete. O aviso também fica na tela, em "Tarefas do gerente".
     *
     * @return array{status: string, resultado?: string}
     *   status: desligado_sistema | desligado_empresa | motor_desligado | sem_dono | ja_avisado | avisado
     */
    public function avisarPedidoDoDono(int $businessId, string $frase, ?CarbonImmutable $agora = null): array
    {
        $politica = $this->politicaLigada($businessId);
        if (is_string($politica)) {
            return ['status' => $politica];
        }
        $dono = $this->dono->doNegocio($businessId);
        if ($dono === null) {
            return ['status' => 'sem_dono'];
        }
        $local = $this->agoraLocal($businessId, $agora);
        $minuto = (int) $local->hour * 60 + intdiv((int) $local->minute, 15) * 15;
        $janela = sprintf('%02d:%02d', intdiv($minuto, 60), $minuto % 60);

        $resultado = $this->mandarAoDono($businessId, $dono, self::TIPO_PEDIDO, $local->toDateString(), $janela, mb_substr(trim($frase), 0, 1500), [], 1, 0.0);

        return $resultado === null ? ['status' => 'ja_avisado'] : ['status' => 'avisado', 'resultado' => $resultado];
    }

    /**
     * Onda C: aviso do e-mail e da agenda do dono (compromisso próximo ou "conecte de novo"), pelo
     * mesmo canal e com as mesmas chaves dos outros avisos. `janela` é a hora do compromisso ("14:00")
     * ou a marca do provedor no pedido de reconexão: a linha única não deixa repetir.
     *
     * @return array{status: string, resultado?: string}
     */
    public function avisarDaAgenda(int $businessId, string $tipo, string $janela, string $frase, ?CarbonImmutable $agora = null): array
    {
        if (! in_array($tipo, [self::TIPO_COMPROMISSO, self::TIPO_RECONECTAR], true)) {
            throw new \InvalidArgumentException('tipo de aviso da agenda desconhecido.');
        }
        $politica = $this->politicaLigada($businessId);
        if (is_string($politica)) {
            return ['status' => $politica];
        }
        $dono = $this->dono->doNegocio($businessId);
        if ($dono === null) {
            return ['status' => 'sem_dono'];
        }
        $local = $this->agoraLocal($businessId, $agora);
        $resultado = $this->mandarAoDono($businessId, $dono, $tipo, $local->toDateString(), mb_substr($janela, 0, 5), mb_substr(trim($frase), 0, 1500), [], 1, 0.0);

        return $resultado === null ? ['status' => 'ja_avisado'] : ['status' => 'avisado', 'resultado' => $resultado];
    }

    /**
     * "Primeiro: X." + os totais + os códigos dos primeiros cartões.
     *
     * @param  Collection<int, Tarefa>  $pendentes  não vazio, na ordem de {@see pendentes()}
     */
    private function corpoDoResumo(int $businessId, Collection $pendentes, ?CarbonImmutable $agora): string
    {
        $cobrancas = $pendentes->filter(fn (Tarefa $t) => in_array((string) $t->acao_tipo, self::COBRANCAS, true));
        $total = round((float) $cobrancas->sum(fn (Tarefa $t) => (float) $t->rs_em_jogo), 2);

        return 'Primeiro: '.self::rotulo($pendentes->first()).".\n"
            .self::frase($cobrancas->count(), $total, $pendentes->count() - $cobrancas->count()).'.'
            .$this->linhasDeCodigo($businessId, $pendentes, $agora);
    }

    /**
     * Uma linha por cartão (até {@see CODIGOS_NO_AVISO}) com o código curto: "ABC4: Repor papel" para
     * responder e aprovar, ou "ABC4: Cobrar João (valor), cobrança, só pelo link". Sem a tabela dos
     * códigos, ou com a chave desligada, nada muda no texto. Erro ao montar um código não derruba o aviso.
     *
     * @param  Collection<int, Tarefa>  $tarefas
     */
    private function linhasDeCodigo(int $businessId, Collection $tarefas, ?CarbonImmutable $agora): string
    {
        if (! CodigoDoCartao::ligado()) {
            return '';
        }
        $codigos = app(CodigoDoCartao::class);
        $linhas = [];
        foreach ($tarefas->take(self::CODIGOS_NO_AVISO) as $t) {
            try {
                $c = $codigos->paraCartaoAgora($businessId, $t, $agora);
            } catch (\Throwable $e) {
                Log::warning('forja.motor.aviso_celular.codigo_falhou', ['business_id' => $businessId, 'tarefa_id' => $t->id, 'erro' => $e->getMessage()]);
                $c = null;
            }
            if ($c !== null) {
                $linhas[] = $c['codigo'].': '.self::rotulo($t).($c['so_link'] ? ', cobrança ou pagamento, só pelo link' : '');
            }
        }
        if ($linhas === []) {
            return '';
        }

        return "\nResponda o código para aprovar:\n".implode("\n", $linhas);
    }

    /** Resultado do último aviso da empresa (ex.: `mesmo_numero_do_canal`), para a tela. */
    public static function ultimoResultado(int $businessId): ?string
    {
        $r = DB::table(self::TABELA)->where('business_id', $businessId)->orderByDesc('id')->value('resultado');

        return $r !== null ? (string) $r : null;
    }

    /**
     * "Você tem 3 cobranças para aprovar hoje, total R$ X", com "e mais N decisões" quando
     * há outras, ou "Você tem 2 decisões para tomar hoje" sem cobrança. Puro PHP.
     */
    public static function frase(int $cobrancas, float $total, int $outras): string
    {
        $mais = $outras === 1 ? '1 decisão' : $outras.' decisões';
        if ($cobrancas === 0) {
            return 'Você tem '.$mais.' para tomar hoje';
        }
        $frase = sprintf('Você tem %d %s para aprovar hoje, total %s', $cobrancas, $cobrancas === 1 ? 'cobrança' : 'cobranças', self::reais($total));

        return $outras > 0 ? $frase.', e mais '.$mais : $frase;
    }

    /** "Cobrar cliente 10 (valor em reais)": o título do cartão, com o valor em jogo quando há. */
    public static function rotulo(Tarefa $t): string
    {
        $titulo = mb_substr(trim((string) $t->titulo), 0, 80);
        $valor = (float) $t->rs_em_jogo;

        return $valor > 0 ? $titulo.' ('.self::reais($valor).')' : $titulo;
    }

    private static function reais(float $valor): string
    {
        return 'R$ '.number_format($valor, 2, ',', '.');
    }

    /**
     * @param  Collection<int, Tarefa>  $tarefas
     * @return list<int>
     */
    private static function ids(Collection $tarefas): array
    {
        $ids = [];
        foreach ($tarefas as $t) {
            $ids[] = (int) $t->id;
        }

        return $ids;
    }

    /** "08:30" → 510; formato inválido → null. */
    private static function minutos(string $hora): ?int
    {
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $hora, $m) !== 1) {
            return null;
        }

        return (int) $m[1] * 60 + (int) $m[2];
    }

    /** A política da empresa com as duas chaves e o motor ligados, ou o status que barra. */
    private function politicaLigada(int $businessId): Politica|string
    {
        if ($businessId <= 0) {
            throw new \InvalidArgumentException('business_id obrigatório no aviso ao dono.');
        }
        if (! self::sistemaLigado()) {
            return 'desligado_sistema';
        }
        $politica = Politica::query()->where('business_id', $businessId)->first();
        if ($politica === null || ! $politica->resumo_whatsapp) {
            return 'desligado_empresa';
        }

        return $politica->ligado ? $politica : 'motor_desligado';
    }

    private function agoraLocal(int $businessId, ?CarbonImmutable $agora): CarbonImmutable
    {
        return ($agora ?? CarbonImmutable::now())->setTimezone(self::fusoDaEmpresa($businessId));
    }

    private function jaTem(int $businessId, int $dono, string $data, string $tipo, string $janela): bool
    {
        return DB::table(self::TABELA)->where('business_id', $businessId)->where('user_id', $dono)
            ->where('data', $data)->where('tipo', $tipo)->where('janela', $janela)->exists();
    }

    /**
     * Cartões esperando o dono, o urgente primeiro e depois pela nota. Controle nunca entra.
     *
     * @return Collection<int, Tarefa>
     */
    private function pendentes(int $businessId): Collection
    {
        return Tarefa::query()
            ->where('business_id', $businessId)
            ->where('status', Tarefa::PROPOSTA)
            ->where('grupo', Tarefa::GRUPO_TRATADO)
            ->get()
            ->toBase()
            ->sortBy(fn (Tarefa $t) => [$t->aviso === 'imediato' ? 0 : 1, -(float) $t->pontuacao, (int) $t->id])
            ->values();
    }

    /**
     * Grava a linha do aviso ANTES de mandar (duas rodadas ao mesmo tempo não mandam duas vezes), manda
     * pelo canal e guarda o resultado. Cartões entregues ficam marcados. Null = a linha já existia.
     *
     * @param  list<int>  $tarefas
     */
    private function mandarAoDono(int $businessId, int $dono, string $tipo, string $data, string $janela, string $frase, array $tarefas, int $quantidade, float $total, bool $comLink = true): ?string
    {
        try {
            $linha = DB::table(self::TABELA)->insertGetId([
                'business_id' => $businessId,
                'user_id'     => $dono,
                'data'        => $data,
                'tipo'        => $tipo,
                'janela'      => $janela,
                'tarefas'     => $tarefas === [] ? null : json_encode($tarefas),
                'quantidade'  => min(65535, $quantidade),
                'total'       => $total,
                'resultado'   => 'enviando',
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);
        } catch (QueryException) {
            return null;
        }

        $canal = app()->bound(AvisaUsuarioWhatsapp::class) ? app(AvisaUsuarioWhatsapp::class) : new SoRegistraAvisoAoUsuario();
        if ($comLink) {
            $url = $this->link->gerar($businessId, $dono);
            $rodape = "\n".self::RODAPE;
            $texto = $frase."\nAbra os cartões: ".$url.$rodape;
            $gravado = $frase."\nAbra os cartões: ".self::MARCA_LINK.$rodape;
        } else {
            $texto = $frase;
            $gravado = $frase;
        }
        try {
            $r = $canal->avisarUsuario($businessId, $dono, $texto, $gravado);
            $resultado = $r['enviado'] ? 'enviado' : mb_substr((string) ($r['motivo'] ?? 'nao_enviado'), 0, 40);
        } catch (\Throwable $e) {
            Log::warning('forja.motor.aviso_celular.falhou', ['business_id' => $businessId, 'user_id' => $dono, 'tipo' => $tipo, 'erro' => $e->getMessage()]);
            $resultado = 'falhou';
        }

        DB::table(self::TABELA)->where('business_id', $businessId)->where('id', $linha)->update(['resultado' => $resultado, 'updated_at' => now()]);
        if ($resultado === 'enviado' && $tarefas !== []) {
            Tarefa::query()->where('business_id', $businessId)->whereIn('id', $tarefas)->whereNull('avisada_dono_em')
                ->update(['avisada_dono_em' => now()]);
        }
        Log::info('forja.motor.aviso_celular', ['business_id' => $businessId, 'user_id' => $dono, 'tipo' => $tipo, 'janela' => $janela, 'quantidade' => $quantidade, 'resultado' => $resultado]);

        return $resultado;
    }
}

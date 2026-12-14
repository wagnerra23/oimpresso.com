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
use Modules\Forja\Entities\Motor\Politica;
use Modules\Forja\Entities\Motor\Tarefa;

/**
 * Avisos do motor ao DONO da empresa no WhatsApp dele (US-FORJA-014, sobre a fase 4 / US-FORJA-013).
 * O dono não precisa abrir o sistema: o aviso traz um link assinado novo da tela do celular, onde
 * ele aprova pelo texto visto. Três avisos, nenhum aprova nada:
 *
 *  - **Resumo da manhã** (`resumo`): na hora que o dono escolheu (`forja_motor_politicas.hora_resumo`,
 *    no fuso da empresa), uma vez por dia, só com cartão esperando: o que precisa dele primeiro e os
 *    totais. Ainda sai até `aviso_dono_resumo_janela_horas` depois da hora (rodada perdida).
 *  - **Check-in** (`checkin`): de 3 em 3 horas entre 09h e 22h no fuso da empresa, só quando há cartão
 *    URGENTE (`aviso = imediato`) que ainda não foi ao WhatsApp. Cada cartão vai uma vez só
 *    (`forja_motor_tarefas.avisada_dono_em`) e cada bloco de 3 horas manda no máximo um check-in.
 *  - **Resposta** (`resposta`): o dono escreveu do celular dele para o número da empresa; volta um link
 *    novo. O texto dele nem chega aqui ({@see RespostaDoDonoNoWhatsapp}).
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

    /** No máximo tantas respostas com link por dia, por dono (trava contra laço). */
    public const RESPOSTAS_POR_DIA = 30;

    public const NAO_APROVA = 'Responder aqui não aprova nada: a decisão é só no cartão.';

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
        $primeiro = $pendentes->first();
        if ($primeiro === null) {
            return ['status' => 'nada_pendente'];
        }
        $cobrancas = $pendentes->filter(fn (Tarefa $t) => in_array((string) $t->acao_tipo, self::COBRANCAS, true));
        $total = round((float) $cobrancas->sum(fn (Tarefa $t) => (float) $t->rs_em_jogo), 2);
        $frase = "Bom dia! Resumo do motor de hoje.\n"
            .'Primeiro: '.self::rotulo($primeiro).".\n"
            .self::frase($cobrancas->count(), $total, $pendentes->count() - $cobrancas->count()).'.';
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
            .($mais > 0 ? '; e mais '.($mais === 1 ? '1 urgente' : $mais.' urgentes') : '').'.';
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
     *
     * @return array{status: string, resultado?: string}
     *   status: desligado_sistema | desligado_empresa | motor_desligado | nao_e_o_dono | muito_cedo |
     *   limite_do_dia | avisado
     */
    public function responderAoDono(int $businessId, int $userId, ?CarbonImmutable $agora = null): array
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

        $resultado = $this->mandarAoDono($businessId, $dono, self::TIPO_RESPOSTA, $data, $janela, $frase, [], $esperando, 0.0);
        if ($resultado === null) {
            return ['status' => 'muito_cedo'];
        }

        return ['status' => 'avisado', 'resultado' => $resultado];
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
    private function mandarAoDono(int $businessId, int $dono, string $tipo, string $data, string $janela, string $frase, array $tarefas, int $quantidade, float $total): ?string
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

        $url = $this->link->gerar($businessId, $dono);
        $canal = app()->bound(AvisaUsuarioWhatsapp::class) ? app(AvisaUsuarioWhatsapp::class) : new SoRegistraAvisoAoUsuario();
        $rodape = "\n".self::NAO_APROVA;
        try {
            $r = $canal->avisarUsuario(
                $businessId,
                $dono,
                $frase."\nAbra os cartões: ".$url.$rodape,
                $frase."\nAbra os cartões: ".self::MARCA_LINK.$rodape,
            );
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

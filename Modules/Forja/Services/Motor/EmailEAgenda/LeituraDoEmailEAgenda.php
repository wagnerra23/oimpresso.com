<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\EmailEAgenda;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\ContaDeEmail;
use Modules\Forja\Entities\Motor\Politica;
use Modules\Forja\Services\Motor\Celular\AvisoAoDonoNoCelular;
use Modules\Forja\Services\Motor\Celular\DonoDaEmpresa;

/**
 * Uma rodada de leitura do e-mail e da agenda do dono numa empresa (onda C, US-FORJA-018), de 15 em
 * 15 minutos pelo comando `forja:motor:email-agenda`.
 *
 * - Só conta ativa, de quem ainda é dono, com o provedor configurado e o motor ligado na empresa.
 * - Só o que mudou desde a última vez ({@see LeitorDoProvedor}); token vencido é renovado antes.
 * - Provedor fora do ar ou lento: a conta guarda o erro e a rodada segue (tempo curto em cada chamada).
 * - Provedor recusou o token: a conta vira `reconectar`, os tokens saem do banco e o dono recebe UM
 *   aviso para conectar de novo (tela sempre; WhatsApp se "Avisos no meu WhatsApp" estiver ligado).
 * - Guarda só o mínimo de cada e-mail (nunca o corpo) e apaga o que passou de `email_dias_guardar`.
 * - No fim, o aviso de compromisso que começa na próxima hora ({@see AgendaDoDono::avisarProximos}).
 *
 * Nunca envia e-mail, nunca cria nem muda evento: os leitores só fazem GET.
 * Tier 0 (ADR 0093): `business_id` vem do chamador e entra em toda consulta.
 */
class LeituraDoEmailEAgenda
{
    public const TABELA_EMAILS = 'forja_motor_emails';

    public const TABELA_COMPROMISSOS = 'forja_motor_compromissos';

    public function __construct(
        private readonly Provedores $provedores,
        private readonly DonoDaEmpresa $dono,
        private readonly AgendaDoDono $agenda,
    ) {}

    public static function instalada(): bool
    {
        return Schema::hasTable('forja_motor_contas_email') && Schema::hasTable(self::TABELA_EMAILS) && Schema::hasTable(self::TABELA_COMPROMISSOS);
    }

    /** @return list<int> empresas com alguma conta ativa */
    public static function empresasConectadas(): array
    {
        if (! self::instalada()) {
            return [];
        }

        return ContaDeEmail::query()->where('estado', ContaDeEmail::ATIVA)->distinct()->pluck('business_id')
            ->map(static fn ($id): int => (int) $id)->filter(static fn (int $id): bool => $id > 0)->sort()->values()->all();
    }

    /**
     * @return array{status: string, contas?: array<string, string>, mensagens?: int, compromissos?: int, aviso?: string}
     *   status: sem_tabela | desligado | motor_desligado | ok
     */
    public function rodar(int $businessId, CarbonImmutable $agora): array
    {
        if ($businessId <= 0) {
            throw new \InvalidArgumentException('business_id obrigatório na leitura do e-mail e da agenda.');
        }
        if (! self::instalada()) {
            return ['status' => 'sem_tabela'];
        }
        if (! (bool) config('projectmgmt.motor.email_agenda_ligado', true)) {
            return ['status' => 'desligado'];
        }
        $politica = Politica::query()->where('business_id', $businessId)->first();
        if ($politica !== null && ! $politica->ligado) {
            return ['status' => 'motor_desligado'];
        }

        $resultado = [];
        $mensagens = 0;
        $compromissos = 0;
        $contas = ContaDeEmail::query()->where('business_id', $businessId)->where('estado', ContaDeEmail::ATIVA)->orderBy('id')->get();
        foreach ($contas as $conta) {
            if (! Provedores::configurado($conta->provedor)) {
                $resultado[$conta->provedor] = 'sem_config';

                continue;
            }
            if (! $this->dono->confere($businessId, (int) $conta->user_id)) {
                $resultado[$conta->provedor] = 'nao_e_mais_dono';

                continue;
            }
            try {
                [$m, $c] = $this->lerConta($conta, $agora, true);
                $mensagens += $m;
                $compromissos += $c;
                $resultado[$conta->provedor] = 'lida';
            } catch (TokenRecusado $e) {
                $this->pedirReconexao($conta, $agora);
                $resultado[$conta->provedor] = 'reconectar';
            } catch (\Throwable $e) {
                // provedor fora do ar, lento ou com resposta estranha: fica para a próxima rodada
                $conta->forceFill(['ultimo_erro' => mb_substr('Não consegui ler agora: '.$e->getMessage(), 0, 120)])->save();
                Log::warning('forja.motor.email_agenda.leitura_falhou', ['business_id' => $businessId, 'conta_id' => $conta->id, 'provedor' => $conta->provedor, 'erro' => $e->getMessage()]);
                $resultado[$conta->provedor] = 'falhou';
            }
        }

        $this->marcarRespondidos($businessId);
        $this->apagarVelhos($businessId, $agora);

        $aviso = 'nada';
        try {
            $aviso = $this->agenda->avisarProximos($businessId, $agora);
        } catch (\Throwable $e) {
            Log::warning('forja.motor.email_agenda.aviso_falhou', ['business_id' => $businessId, 'erro' => $e->getMessage()]);
            $aviso = 'falhou';
        }

        return ['status' => 'ok', 'contas' => $resultado, 'mensagens' => $mensagens, 'compromissos' => $compromissos, 'aviso' => $aviso];
    }

    /**
     * Lê uma conta. 401 do provedor com um token que parecia bom: renova uma vez e tenta de novo.
     *
     * @return array{0: int, 1: int} mensagens e compromissos guardados
     */
    private function lerConta(ContaDeEmail $conta, CarbonImmutable $agora, bool $podeRenovar): array
    {
        $token = $this->token($conta, $agora, false);
        $leitor = $conta->provedor === ContaDeEmail::GOOGLE ? app(LeitorGoogle::class) : app(LeitorMicrosoft::class);
        $cursores = (array) ($conta->cursores ?? []);
        $mensagens = 0;
        $compromissos = 0;

        try {
            if ($conta->temEscopo($conta->provedor === ContaDeEmail::GOOGLE ? Provedores::GMAIL : Provedores::MAIL_MS)) {
                $r = $leitor->lerEmails($conta, $token, $cursores, $agora);
                $mensagens = $this->guardarEmails($conta, $r['mensagens']);
                $cursores = array_merge($cursores, $r['cursores']);
            }
            if ($conta->temEscopo($conta->provedor === ContaDeEmail::GOOGLE ? Provedores::AGENDA_GOOGLE : Provedores::AGENDA_MS)) {
                $fuso = AvisoAoDonoNoCelular::fusoDaEmpresa((int) $conta->business_id);
                $local = $agora->setTimezone($fuso);
                $inicio = $local->startOfDay();
                $r = $leitor->lerAgenda($conta, $token, $cursores, $inicio, $inicio->addDays(2), $local->toDateString(), $fuso);
                $compromissos = $this->guardarCompromissos($conta, $r);
                $cursores = array_merge($cursores, $r['cursores']);
            }
        } catch (TokenRecusado $e) {
            if (! $podeRenovar) {
                throw $e;
            }
            $this->token($conta, $agora, true);

            return $this->lerConta($conta, $agora, false);
        }

        $conta->forceFill(['cursores' => $cursores, 'ultima_leitura_em' => $agora, 'ultimo_erro' => null])->save();

        return [$mensagens, $compromissos];
    }

    /** Access token válido; renova quando venceu (ou quando o provedor acabou de recusar). */
    private function token(ContaDeEmail $conta, CarbonImmutable $agora, bool $forcar): string
    {
        $atual = (string) $conta->access_token;
        if (! $forcar && $atual !== '' && $conta->token_expira_em !== null && $agora->lessThan($conta->token_expira_em)) {
            return $atual;
        }
        $novo = $this->provedores->renovar($conta);
        if (! Provedores::soLeitura($conta->provedor, $novo['escopos'])) {
            throw new TokenRecusado('o provedor passou a conceder mais do que leitura');
        }
        $conta->forceFill([
            'access_token'    => $novo['access_token'],
            'refresh_token'   => $novo['refresh_token'] ?? $conta->refresh_token, // a Microsoft troca; o Google mantém
            'token_expira_em' => $novo['expira_em'],
            'escopos'         => $novo['escopos'] !== '' ? $novo['escopos'] : $conta->escopos,
        ])->save();

        return $novo['access_token'];
    }

    /**
     * @param  list<array{id: string, conversa: string, direcao: string, remetente: ?string, remetente_nome: ?string, assunto: ?string, data: CarbonImmutable}>  $mensagens
     */
    private function guardarEmails(ContaDeEmail $conta, array $mensagens): int
    {
        $limite = CarbonImmutable::now()->subDays(max(1, (int) config('projectmgmt.motor.email_dias_guardar', 14)));
        $n = 0;
        foreach ($mensagens as $m) {
            if ($m['data']->lessThan($limite) || ! in_array($m['direcao'], ['entrada', 'saida'], true)) {
                continue;
            }
            $entrada = $m['direcao'] === 'entrada';
            DB::table(self::TABELA_EMAILS)->updateOrInsert(
                ['business_id' => (int) $conta->business_id, 'conta_id' => (int) $conta->id, 'mensagem_hash' => sha1($m['id'])],
                [
                    'mensagem_id'    => mb_substr($m['id'], 0, 255),
                    'conversa'       => sha1($m['conversa']),
                    'direcao'        => $m['direcao'],
                    // só o mínimo: quem mandou e o assunto, e só de quem escreveu ao dono
                    'remetente'      => $entrada && $m['remetente'] !== null ? mb_substr($m['remetente'], 0, 190) : null,
                    'remetente_nome' => $entrada ? (DadoDeFora::limpar($m['remetente_nome'], 120) ?: null) : null,
                    'assunto'        => $entrada ? (DadoDeFora::limpar($m['assunto'], 200) ?: null) : null,
                    'data'           => $m['data']->utc()->format('Y-m-d H:i:s'),
                    'updated_at'     => now(),
                    'created_at'     => now(),
                ],
            );
            $n++;
        }

        return $n;
    }

    /**
     * @param  array{eventos: list<array{id: string, titulo: ?string, inicio: CarbonImmutable, fim: ?CarbonImmutable, dia_inteiro: bool}>, removidos: list<string>, reiniciou: bool, cursores: array<string, mixed>}  $r
     */
    private function guardarCompromissos(ContaDeEmail $conta, array $r): int
    {
        $base = DB::table(self::TABELA_COMPROMISSOS)->where('business_id', (int) $conta->business_id)->where('conta_id', (int) $conta->id);
        if ($r['reiniciou']) {
            (clone $base)->delete(); // janela nova (outro dia): começa do zero
        }
        if ($r['removidos'] !== []) {
            (clone $base)->whereIn('evento_hash', array_map('sha1', $r['removidos']))->delete();
        }
        foreach ($r['eventos'] as $e) {
            $chave = ['business_id' => (int) $conta->business_id, 'conta_id' => (int) $conta->id, 'evento_hash' => sha1($e['id'])];
            $antes = DB::table(self::TABELA_COMPROMISSOS)->where($chave)->first(['inicio', 'avisado_em']);
            $inicio = $e['inicio']->utc()->format('Y-m-d H:i:s');
            DB::table(self::TABELA_COMPROMISSOS)->updateOrInsert($chave, [
                'titulo'      => DadoDeFora::limpar($e['titulo'], 200) ?: null,
                'inicio'      => $inicio,
                'fim'         => $e['fim']?->utc()->format('Y-m-d H:i:s'),
                'dia_inteiro' => $e['dia_inteiro'],
                // compromisso que mudou de hora pode ser avisado de novo
                'avisado_em'  => $antes !== null && (string) $antes->inicio === $inicio ? $antes->avisado_em : null,
                'updated_at'  => now(),
                'created_at'  => now(),
            ]);
        }

        return count($r['eventos']);
    }

    /**
     * Entrada respondida = o dono mandou alguma mensagem na mesma conversa depois dela.
     * Compara dentro dos 14 dias guardados, conta por conta da própria empresa.
     */
    private function marcarRespondidos(int $businessId): void
    {
        $saidas = DB::table(self::TABELA_EMAILS)->where('business_id', $businessId)->where('direcao', 'saida')
            ->orderBy('data')->get(['conta_id', 'conversa', 'data']);
        if ($saidas->isEmpty()) {
            return;
        }
        $porConversa = [];
        foreach ($saidas as $s) {
            $porConversa[$s->conta_id.'|'.$s->conversa][] = (string) $s->data;
        }
        $abertas = DB::table(self::TABELA_EMAILS)->where('business_id', $businessId)->where('direcao', 'entrada')
            ->whereNull('respondido_em')->get(['id', 'conta_id', 'conversa', 'data']);
        foreach ($abertas as $e) {
            foreach ($porConversa[$e->conta_id.'|'.$e->conversa] ?? [] as $quando) {
                if ($quando >= (string) $e->data) {
                    DB::table(self::TABELA_EMAILS)->where('business_id', $businessId)->where('id', $e->id)->update(['respondido_em' => $quando, 'updated_at' => now()]);
                    break;
                }
            }
        }
    }

    /** Nada de e-mail com mais de N dias; compromisso que já acabou há mais de um dia também sai. */
    private function apagarVelhos(int $businessId, CarbonImmutable $agora): void
    {
        $dias = max(1, (int) config('projectmgmt.motor.email_dias_guardar', 14));
        DB::table(self::TABELA_EMAILS)->where('business_id', $businessId)->where('data', '<', $agora->utc()->subDays($dias)->format('Y-m-d H:i:s'))->delete();
        DB::table(self::TABELA_COMPROMISSOS)->where('business_id', $businessId)->where('inicio', '<', $agora->utc()->subDays(2)->format('Y-m-d H:i:s'))->delete();
    }

    /** Token recusado: para de ler, apaga os tokens e avisa o dono UMA vez para conectar de novo. */
    private function pedirReconexao(ContaDeEmail $conta, CarbonImmutable $agora): void
    {
        $jaAvisado = $conta->reconectar_avisado_em !== null;
        $conta->forceFill([
            'estado'          => ContaDeEmail::RECONECTAR,
            'access_token'    => null,
            'refresh_token'   => null,
            'token_expira_em' => null,
            'ultimo_erro'     => 'O '.(ContaDeEmail::ROTULOS[$conta->provedor] ?? $conta->provedor).' recusou o acesso: conecte de novo.',
            'reconectar_avisado_em' => $conta->reconectar_avisado_em ?? $agora,
        ])->save();
        Log::info('forja.motor.email_agenda.reconectar', ['business_id' => $conta->business_id, 'conta_id' => $conta->id, 'provedor' => $conta->provedor]);
        if ($jaAvisado) {
            return;
        }
        $rotulo = ContaDeEmail::ROTULOS[$conta->provedor] ?? $conta->provedor;
        try {
            app(AvisoAoDonoNoCelular::class)->avisarDaAgenda(
                (int) $conta->business_id,
                AvisoAoDonoNoCelular::TIPO_RECONECTAR,
                'rc-'.substr($conta->provedor, 0, 1),
                'Seu gerente perdeu o acesso ao seu e-mail e agenda do '.$rotulo.'. Para ele voltar a ler, abra o motor e clique em Conectar '.$rotulo.'.',
                $agora,
            );
        } catch (\Throwable $e) {
            // a tela já mostra "conecte de novo"; o WhatsApp é só um canal a mais
            Log::warning('forja.motor.email_agenda.aviso_reconectar_falhou', ['business_id' => $conta->business_id, 'erro' => $e->getMessage()]);
        }
    }
}

<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Acoes;

use App\Contracts\Atendimento\AvisaClienteCobrancaWhatsapp;
use App\Contracts\Atendimento\AvisaClienteWhatsapp;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\RegraCliente;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Escrita\JeitoDoDono;
use Modules\Forja\Services\Motor\RegrasDoDono;

/**
 * Base das ações que falam com o cliente final (ADR 0497, aceita em 2026-12-12).
 *
 * Este é o ÚNICO ponto do motor que toca num canal de envio, e só pelos contratos do núcleo
 * (`AvisaClienteWhatsapp` / `AvisaClienteCobrancaWhatsapp`, ligados pelo Modules/Whatsapp), que
 * conferem cliente da mesma empresa, opt-out (LGPD), celular e canal. Antes de tocar no canal,
 * confere de novo as duas chaves (`envio_cliente` do sistema e da empresa) e a lista de ações
 * que podem enviar (`envio_cliente_acoes`): o executor já conferiu, mas a trava fica também
 * aqui, ao lado do envio (MotorAcoesArquiteturaTest).
 *
 * Destinatário e valores saem do banco da própria empresa; o texto é montado por regra, no tom
 * que o dono escolheu para o cliente (regra `tom`: formal | amigavel; sem regra = padrão).
 */
abstract class AcaoAoCliente implements AcaoExecutavel
{
    public const CANAL = 'whatsapp';

    public const FORA_DA_LISTA = 'Esta ação ainda não manda mensagem ao cliente: só a mensagem ficou pronta.';

    public function __construct(protected readonly ChaveDeEnvio $chave) {}

    public function chegaAoCliente(): bool
    {
        return true;
    }

    /** Usa o canal de cobrança da empresa (`handles_billing`) em vez do de saída padrão. */
    protected function canalDeCobranca(): bool
    {
        return false;
    }

    public function executar(int $businessId, Tarefa $t, array $preparado): array
    {
        if (($preparado['status'] ?? null) !== 'pronto') {
            return ['status' => 'nao_enviada', 'motivo' => (string) ($preparado['motivo'] ?? 'mensagem não ficou pronta')];
        }
        $clienteId = (int) ($preparado['destinatario']['cliente_id'] ?? 0);

        return $this->enviarPeloWhatsapp($businessId, $clienteId, (string) $preparado['mensagem']);
    }

    /**
     * O único envio do motor. Ordem: chaves de envio → contrato ligado → contrato.
     *
     * @return array{status: string, motivo: ?string, canal: string}
     */
    final protected function enviarPeloWhatsapp(int $businessId, int $clienteId, string $texto): array
    {
        $estado = $this->chave->estado($businessId); // envio_cliente: sistema + empresa
        if (! $estado['ligado']) {
            return ['status' => 'preparada_sem_envio', 'motivo' => (string) $estado['motivo'], 'canal' => self::CANAL];
        }
        if (! $this->chave->acaoNaListaDaEmpresa($this->acaoTipo(), $businessId)) { // envio_cliente_acoes (+ chave por empresa): ação fora da lista nunca envia
            return ['status' => 'preparada_sem_envio', 'motivo' => self::FORA_DA_LISTA, 'canal' => self::CANAL];
        }
        if ($clienteId <= 0 || trim($texto) === '') {
            return ['status' => 'nao_enviada', 'motivo' => 'sem destinatário ou sem texto', 'canal' => self::CANAL];
        }

        $contrato = $this->canalDeCobranca() ? AvisaClienteCobrancaWhatsapp::class : AvisaClienteWhatsapp::class;
        if (! app()->bound($contrato)) {
            return ['status' => 'sem_canal', 'motivo' => 'Nenhum canal de WhatsApp ligado nesta instalação (contrato do núcleo sem implementação).', 'canal' => self::CANAL];
        }

        try {
            $r = $this->canalDeCobranca()
                ? app($contrato)->avisarCobranca($businessId, $clienteId, $texto)
                : app($contrato)->avisar($businessId, $clienteId, $texto);
        } catch (\Throwable $e) {
            Log::error('[forja-motor] envio ao cliente falhou', ['business_id' => $businessId, 'acao' => $this->acaoTipo(), 'erro' => $e->getMessage()]);

            return ['status' => 'nao_enviada', 'motivo' => 'falha_envio', 'canal' => self::CANAL];
        }

        if ($r['enviado']) {
            return ['status' => 'enviada', 'motivo' => null, 'canal' => self::CANAL] + ExecutorDeAcoes::naFila($r);
        }
        $motivo = $r['motivo'];

        return ['status' => 'nao_enviada', 'motivo' => $motivo !== null && $motivo !== '' ? $motivo : 'falha_envio', 'canal' => self::CANAL];
    }

    // ── montagem por regra ────────────────────────────────────────────────

    /**
     * Contato da própria empresa. Nunca devolve o celular inteiro: só os 4 últimos dígitos,
     * para o dono reconhecer o destinatário na tela.
     *
     * @return array{cliente_id: int, nome: string, celular_final: ?string, opt_out: bool}|null
     */
    protected function contato(int $businessId, ?int $clienteId): ?array
    {
        if ($businessId <= 0 || $clienteId === null || $clienteId <= 0 || ! Schema::hasTable('contacts')) {
            return null;
        }
        $colunas = ['id', 'name'];
        foreach (['mobile', 'whatsapp_consent', 'deleted_at'] as $c) {
            if (Schema::hasColumn('contacts', $c)) {
                $colunas[] = $c;
            }
        }
        $c = DB::table('contacts')->where('business_id', $businessId)->where('id', $clienteId)->first($colunas);
        if ($c === null || isset($c->deleted_at)) {
            return null;
        }
        $digitos = preg_replace('/\D+/', '', (string) ($c->mobile ?? ''));

        return [
            'cliente_id'    => (int) $c->id,
            'nome'          => trim((string) $c->name),
            'celular_final' => $digitos !== '' ? substr($digitos, -4) : null,
            'opt_out'       => property_exists($c, 'whatsapp_consent') && $c->whatsapp_consent !== null && ! (bool) $c->whatsapp_consent,
        ];
    }

    /**
     * Com a tarefa, o texto sai do jeito do dono (onda C, US-FORJA-016): os traços aprendidos das edições
     * dele, sem mexer em número, valor, data nem no marcador do link ({@see JeitoDoDono::noJeito}).
     *
     * @param  array<string, mixed>|null  $contato
     * @param  array<string, mixed>  $campos  valores do banco citados no texto
     * @return array<string, mixed>
     */
    protected function pronto(?array $contato, string $mensagem, array $campos, ?Tarefa $t = null): array
    {
        if ($contato === null) {
            return $this->dispensada('sem_destinatario', 'Cliente sem cadastro nesta empresa: não há para quem mandar.');
        }
        if ($contato['opt_out']) {
            return $this->dispensada('dispensada', 'O cliente pediu para não receber mensagens (LGPD).');
        }
        if ($contato['celular_final'] === null) {
            return $this->dispensada('sem_destinatario', 'Cliente sem celular cadastrado.');
        }
        $destinatario = ['cliente_id' => $contato['cliente_id'], 'nome' => $contato['nome'], 'celular_final' => $contato['celular_final']];
        $jeito = [];
        if ($t !== null) {
            $noJeito = app(JeitoDoDono::class)->noJeito((int) $t->business_id, $this->acaoTipo(), $t, $mensagem, $contato['nome']);
            $mensagem = $noJeito['texto'];
            $jeito = $noJeito['jeito'];
        }

        return [
            'acao'         => $this->acaoTipo(),
            'status'       => 'pronto',
            'motivo'       => null,
            'canal'        => self::CANAL,
            'destinatario' => $destinatario,
            'mensagem'     => $mensagem,
            'campos'       => $campos,
            'hash'         => self::hash($this->acaoTipo(), self::CANAL, $contato['cliente_id'], $mensagem),
            'preparado_em' => Carbon::now()->toIso8601String(),
            'jeito'        => $jeito,
        ];
    }

    /** @return array<string, mixed> */
    protected function dispensada(string $status, string $motivo): array
    {
        return ['acao' => $this->acaoTipo(), 'status' => $status, 'motivo' => $motivo, 'canal' => self::CANAL, 'destinatario' => null, 'mensagem' => null, 'campos' => [], 'hash' => null, 'preparado_em' => Carbon::now()->toIso8601String()];
    }

    /** O que o dono aprova: destinatário + canal + texto. Mudou um, muda o hash. */
    public static function hash(string $acao, string $canal, int $clienteId, string $mensagem): string
    {
        return hash('sha256', $acao.'|'.$canal.'|'.$clienteId.'|'.$mensagem);
    }

    protected static function rs(float $v): string
    {
        return 'R$ '.number_format($v, 2, ',', '.');
    }

    protected static function data(?string $iso): string
    {
        return $iso !== null && $iso !== '' ? Carbon::parse($iso)->format('d/m/Y') : '';
    }

    /**
     * Saudação no tom do cliente. Padrão e amigável: só o primeiro nome, como uma pessoa
     * escreveria. Formal: o nome como está no cadastro.
     */
    protected static function saudacao(string $nome, string $tom = self::TOM_PADRAO): string
    {
        $nome = trim($nome);
        $primeiro = trim((string) strtok($nome, ' '));

        return match ($tom) {
            'formal'   => $nome !== '' ? 'Olá, '.$nome.'.' : 'Olá.',
            'amigavel' => $primeiro !== '' ? 'Oi, '.$primeiro.'! Tudo bem?' : 'Oi! Tudo bem?',
            default    => $primeiro !== '' ? 'Olá, '.$primeiro.'!' : 'Olá!',
        };
    }

    public const TOM_PADRAO = 'padrao';

    /**
     * Tom que o dono escolheu para este cliente (regra `tom` em `forja_motor_regras_cliente`).
     * Sem regra, sem tabela ou valor desconhecido = padrão.
     */
    protected function tom(int $businessId, ?int $clienteId): string
    {
        if ($businessId <= 0 || $clienteId === null || $clienteId <= 0) {
            return self::TOM_PADRAO;
        }
        $valor = RegrasDoDono::tomDoCliente($businessId, $clienteId);

        return in_array($valor, RegraCliente::TONS, true) ? (string) $valor : self::TOM_PADRAO;
    }

    /** Nome da empresa para assinar a mensagem. */
    protected static function empresa(int $businessId): string
    {
        if (! Schema::hasTable('business')) {
            return '';
        }

        return trim((string) DB::table('business')->where('id', $businessId)->value('name'));
    }

    /** @param  mixed  $v */
    protected static function arr($v): array
    {
        if (is_array($v)) {
            return $v;
        }
        if (is_string($v) && $v !== '') {
            $d = json_decode($v, true);

            return is_array($d) ? $d : [];
        }

        return [];
    }
}

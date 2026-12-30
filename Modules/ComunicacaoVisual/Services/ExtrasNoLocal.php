<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\ComunicacaoVisual\Entities\ExtraNoLocal;
use Modules\ComunicacaoVisual\Entities\MudancaDaOs;
use Modules\ComunicacaoVisual\Entities\Os;

/**
 * Serviço a mais pedido no local (US-COMVIS-065): a equipe só faz depois do sim do cliente pelo link. O sim vira uma
 * linha de cobrança da OS, que entra na venda como serviço; esperando ou recusado, nada é cobrado.
 *
 * Só o sha256 do token fica no banco, e a empresa vem dele. Vale 48 horas. Link perdido se gera de novo, e o antigo deixa de
 * valer; pedido que não vai mais acontecer se cancela, com o nome de quem cancelou. Tier 0 (ADR 0093).
 *
 * Com a função `extras_no_local` desligada na empresa do token, o link responde como se não existisse, para abrir e para
 * responder (UC-CVRUA-35). O que o cliente já aceitou continua na cobrança da OS, e ligar de novo devolve o link dentro do prazo.
 */
final class ExtrasNoLocal
{
    /** @return array{id: int, link: string, expira_em: string} o link só aparece aqui */
    public function pedir(int $businessId, int $osId, ?int $instalacaoId, string $descricao, string|int|float $valor, ?int $userId): array
    {
        $this->exigirAberta($businessId, $osId);
        $valor = round((float) $valor, 2);
        if (trim($descricao) === '' || $valor <= 0 || $valor > 9999999) {
            throw new \DomainException('Diga o serviço e o valor.');
        }
        if ($instalacaoId !== null) {
            DB::table('cv_instalacoes')->where('business_id', $businessId)->where('id', $instalacaoId)->where('os_id', $osId)->exists() || throw (new ModelNotFoundException)->setModel(ExtraNoLocal::class, [$instalacaoId]);
        }
        $token = Str::random(48);
        $e = ExtraNoLocal::create(['business_id' => $businessId, 'os_id' => $osId, 'instalacao_id' => $instalacaoId, 'descricao' => mb_substr(trim($descricao), 0, 255), 'valor' => $valor,
            'token_hash' => hash('sha256', $token), 'expira_em' => now()->addHours(48), 'situacao' => 'esperando', 'user_id' => $userId]);

        return ['id' => (int) $e->id, 'link' => url("/extra-cv/{$token}"), 'expira_em' => $e->expira_em->toIso8601String()];
    }

    /** O link se perdeu ou venceu: sai outro para o mesmo pedido, e o de antes deixa de abrir. @return array{id: int, link: string, expira_em: string} */
    public function novoLink(int $businessId, int $id): array
    {
        return DB::transaction(function () use ($businessId, $id) {
            $e = $this->esperando($businessId, $id);
            $this->exigirAberta($businessId, (int) $e->os_id);
            $token = Str::random(48);
            $e->forceFill(['token_hash' => hash('sha256', $token), 'expira_em' => now()->addHours(48)])->save();

            return ['id' => (int) $e->id, 'link' => url("/extra-cv/{$token}"), 'expira_em' => $e->expira_em->toIso8601String()];
        });
    }

    public function cancelar(int $businessId, int $id, ?int $userId): ExtraNoLocal
    {
        return DB::transaction(function () use ($businessId, $id, $userId) {
            $e = $this->esperando($businessId, $id);
            $quem = DB::table('users')->where('business_id', $businessId)->where('id', $userId)->first(['first_name', 'last_name']);
            $e->forceFill(['situacao' => 'cancelado', 'decidido_por' => $quem === null ? null : mb_substr(trim($quem->first_name.' '.$quem->last_name), 0, 120), 'decidido_em' => now()])->save();

            return $e;
        });
    }

    /** Nulo = pedido que não é desta empresa, ou feito fora de uma instalação. */
    public function instalacaoDoPedido(int $businessId, int $id): ?int
    {
        $i = DB::table('comvis_extras')->where('business_id', $businessId)->where('id', $id)->value('instalacao_id');

        return $i === null ? null : (int) $i;
    }

    private function esperando(int $businessId, int $id): ExtraNoLocal
    {
        $e = ExtraNoLocal::query()->where('comvis_extras.business_id', $businessId)->whereKey($id)->lockForUpdate()->first() ?? throw (new ModelNotFoundException)->setModel(ExtraNoLocal::class, [$id]);
        if ($e->situacao !== 'esperando') {
            throw new \DomainException($e->situacao === 'cancelado' ? 'Este pedido já foi cancelado.' : 'O cliente já respondeu este pedido.');
        }

        return $e;
    }

    private function exigirAberta(int $businessId, int $osId): void
    {
        $os = Os::query()->where('comvis_os.business_id', $businessId)->whereKey($osId)->first(['id', 'numero', 'transaction_id', 'status_etapa']) ?? throw (new ModelNotFoundException)->setModel(Os::class, [$osId]);
        if ($os->transaction_id !== null || in_array($os->status_etapa, ['concluida', 'cancelada'], true)) {
            throw new \DomainException('A '.NumeroDaOs::com($os->numero).' já foi encerrada: faça outro orçamento.');
        }
    }

    /** O que o cliente vê. Nulo = token que não existe, ou função desligada na empresa dele. @return array{empresa: string, os: string, descricao: string, valor: float, situacao: string}|null */
    public function paraCliente(string $token): ?array
    {
        $e = $this->doToken($token);
        if ($e === null) {
            return null;
        }

        return ['empresa' => (string) DB::table('business')->where('id', $e->business_id)->value('name'), 'os' => (string) DB::table('comvis_os')->where('business_id', $e->business_id)->where('id', $e->os_id)->value('numero'),
            'descricao' => $e->descricao, 'valor' => (float) $e->valor, 'situacao' => $e->situacao === 'esperando' && $e->expira_em->isPast() ? 'vencido' : $e->situacao];
    }

    public function decidir(string $token, bool $aceita, string $nome, ?string $ip): void
    {
        $nome = trim($nome);
        if ($nome === '') {
            throw new \DomainException('Escreva seu nome.');
        }
        DB::transaction(function () use ($token, $aceita, $nome, $ip) {
            $e = $this->doToken($token, true) ?? throw new \DomainException('Este link não existe.');
            if ($e->situacao !== 'esperando') {
                throw new \DomainException($e->situacao === 'cancelado' ? 'A empresa cancelou este pedido.' : 'Este pedido já foi respondido.');
            }
            if ($e->expira_em->isPast()) {
                throw new \DomainException('Este link venceu. Peça outro à empresa.');
            }
            $os = DB::table('comvis_os')->where('business_id', $e->business_id)->where('id', $e->os_id)->lockForUpdate()->first(['transaction_id', 'status_etapa']);
            if ($aceita && ($os === null || $os->transaction_id !== null || in_array($os->status_etapa, ['concluida', 'cancelada'], true))) {
                throw new \DomainException('O pedido já foi encerrado. Fale com a empresa.');
            }
            $e->forceFill(['situacao' => $aceita ? 'aceito' : 'recusado', 'decidido_por' => mb_substr($nome, 0, 120), 'decidido_em' => now(), 'ip' => $ip])->save();
            if ($aceita) {
                MudancaDaOs::create(['business_id' => $e->business_id, 'os_id' => $e->os_id, 'instalacao_id' => $e->instalacao_id, 'tipo' => 'extra_no_local', 'responsavel' => 'cliente',
                    'motivo' => $e->descricao, 'valor_cobrar' => $e->valor, 'dados_json' => ['extra_id' => (int) $e->id, 'aceito_por' => mb_substr($nome, 0, 120)], 'user_id' => $e->user_id]);
            }
        });
    }

    /** @return list<array<string, mixed>> */
    public function daOs(int $businessId, int $osId, bool $veValor): array
    {
        return ExtraNoLocal::query()->where('comvis_extras.business_id', $businessId)->where('os_id', $osId)->orderBy('id')->get()
            ->map(fn (ExtraNoLocal $e) => ['id' => (int) $e->id, 'descricao' => $e->descricao, 'valor' => $veValor ? (float) $e->valor : null, 'decidido_por' => $e->decidido_por,
                'situacao' => $e->situacao === 'esperando' && $e->expira_em->isPast() ? 'vencido' : $e->situacao])->all();
    }

    /** O pedido do token, só enquanto a empresa dele tem a função ligada: é por aqui que a página pública abre e responde. */
    private function doToken(string $token, bool $travar = false): ?ExtraNoLocal
    {
        // SUPERADMIN: withoutGlobalScopes pois a página é pública e a empresa vem do próprio token.
        $q = ExtraNoLocal::query()->withoutGlobalScopes()->where('token_hash', hash('sha256', $token));
        $e = ($travar ? $q->lockForUpdate() : $q)->first();

        return $e !== null && app(RecursosDaGrafica::class)->ligado((int) $e->business_id, 'extras_no_local') ? $e : null;
    }
}

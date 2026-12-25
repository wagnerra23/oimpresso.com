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
 * Só o sha256 do token fica no banco, e a empresa vem dele. Vale 48 horas. Tier 0 (ADR 0093).
 */
final class ExtrasNoLocal
{
    /** @return array{id: int, link: string, expira_em: string} o link só aparece aqui */
    public function pedir(int $businessId, int $osId, ?int $instalacaoId, string $descricao, string|int|float $valor, ?int $userId): array
    {
        $os = Os::query()->where('comvis_os.business_id', $businessId)->whereKey($osId)->first(['id', 'numero', 'transaction_id', 'status_etapa']) ?? throw (new ModelNotFoundException)->setModel(Os::class, [$osId]);
        if ($os->transaction_id !== null || in_array($os->status_etapa, ['concluida', 'cancelada'], true)) {
            throw new \DomainException("A ".NumeroDaOs::com($os->numero)." já foi encerrada: faça outro orçamento.");
        }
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

    /** O que o cliente vê. Nulo = token que não existe. @return array{empresa: string, os: string, descricao: string, valor: float, situacao: string}|null */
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
                throw new \DomainException('Este pedido já foi respondido.');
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

    private function doToken(string $token, bool $travar = false): ?ExtraNoLocal
    {
        // SUPERADMIN: withoutGlobalScopes pois a página é pública e a empresa vem do próprio token.
        $q = ExtraNoLocal::query()->withoutGlobalScopes()->where('token_hash', hash('sha256', $token));

        return ($travar ? $q->lockForUpdate() : $q)->first();
    }
}

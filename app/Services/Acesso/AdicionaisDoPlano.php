<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\Business;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Adicional do plano, como a Jana Pro: a empresa pede na tela, a plataforma confirma o pagamento e liga. Só depois disso
 * ele vale, e só então alguma tela diz "ativo". Pedir não cobra nem liga nada.
 */
final class AdicionaisDoPlano
{
    public const JANA_PRO = 'jana_pro';

    public const NOMES = [self::JANA_PRO => 'Jana Pro'];

    private const ACOES = ['ligar' => ['pedido', 'ativo'], 'recusar' => ['pedido', 'recusado'], 'desligar' => ['ativo', 'desligado']];

    public function __construct(private readonly RegistroDeAcesso $registro) {}

    /** Vale para a empresa agora? A licença em vigor é conferida por quem pergunta. */
    public function ativo(int $businessId, string $adicional): bool
    {
        return $this->situacao($businessId, $adicional)['situacao'] === 'ativo';
    }

    /** @return array{situacao: string, quando: ?string, motivo: ?string} o estado mais recente, para a tela dizer a verdade */
    public function situacao(int $businessId, string $adicional): array
    {
        $r = $businessId > 0 && Schema::hasTable('plano_adicionais')
            ? DB::table('plano_adicionais')->where('business_id', $businessId)->where('adicional', $adicional)->orderByDesc('id')->first(['situacao', 'created_at', 'decidido_em', 'motivo'])
            : null;

        return ['situacao' => $r->situacao ?? 'nenhum', 'quando' => $r === null ? null : (string) ($r->decidido_em ?? $r->created_at), 'motivo' => $r->motivo ?? null];
    }

    /** Um pedido por vez: pedir de novo com um em aberto, ou com o adicional ligado, não cria outro. */
    public function pedir(int $businessId, string $adicional, int $userId): void
    {
        abort_unless(isset(self::NOMES[$adicional]), 404);
        DB::transaction(function () use ($businessId, $adicional, $userId): void {
            DB::table('business')->where('id', $businessId)->lockForUpdate()->value('id');
            if (in_array($this->situacao($businessId, $adicional)['situacao'], ['pedido', 'ativo'], true)) {
                return;
            }
            $id = DB::table('plano_adicionais')->insertGetId(['business_id' => $businessId, 'adicional' => $adicional, 'situacao' => 'pedido', 'pedido_por' => $userId, 'created_at' => now(), 'updated_at' => now()]);
            $this->registrar('adicional_pedido', $businessId, $id, $adicional, null);
        });
    }

    public function desistir(int $businessId, string $adicional): void
    {
        $mudou = DB::table('plano_adicionais')->where('business_id', $businessId)->where('adicional', $adicional)->where('situacao', 'pedido')
            ->update(['situacao' => 'desistiu', 'decidido_por' => auth()->id(), 'decidido_em' => now(), 'updated_at' => now()]);
        $mudou > 0 && $this->registrar('adicional_desistiu', $businessId, null, $adicional, null);
    }

    /** A plataforma decide. O estado de antes entra na condição: dois cliques não ligam duas vezes nem ligam o que a empresa desistiu. */
    public function decidir(int $id, string $acao, int $userId, ?string $motivo): string
    {
        [$de, $para] = self::ACOES[$acao] ?? throw ValidationException::withMessages(['acao' => 'Escolha ligar, recusar ou desligar.']);
        // SUPERADMIN: a plataforma decide pedido de qualquer empresa; a rota exige superadmin.
        $linha = DB::table('plano_adicionais')->where('id', $id)->first(['business_id', 'adicional']);
        abort_if($linha === null, 404);
        $mudou = DB::table('plano_adicionais')->where('id', $id)->where('situacao', $de)
            ->update(['situacao' => $para, 'decidido_por' => $userId, 'decidido_em' => now(), 'motivo' => $motivo, 'updated_at' => now()]);
        if ($mudou === 0) {
            throw ValidationException::withMessages(['acao' => 'Este pedido já mudou. Atualize a tela.']);
        }
        $this->registrar('adicional_'.$para, (int) $linha->business_id, $id, (string) $linha->adicional, $motivo);

        return $para;
    }

    /** @return list<array{id: int, empresa: string, adicional: string, situacao: string, quando: string, quem: string}> pedidos em aberto primeiro, depois os ligados */
    public function daPlataforma(): array
    {
        if (! Schema::hasTable('plano_adicionais')) {
            return [];
        }

        // SUPERADMIN: leitura de todas as empresas, para a tela de assinaturas da plataforma.
        return DB::table('plano_adicionais as a')->join('business as b', 'b.id', '=', 'a.business_id')->leftJoin('users as u', 'u.id', '=', 'a.pedido_por')
            ->whereIn('a.situacao', ['pedido', 'ativo'])->orderByRaw("a.situacao = 'pedido' desc")->orderBy('a.id')->limit(200)
            ->get(['a.id', 'b.name as empresa', 'a.adicional', 'a.situacao', 'a.created_at', 'a.decidido_em', 'u.first_name', 'u.last_name'])
            ->map(fn ($r) => ['id' => (int) $r->id, 'empresa' => (string) $r->empresa, 'adicional' => self::NOMES[$r->adicional] ?? (string) $r->adicional, 'situacao' => (string) $r->situacao,
                'quando' => (string) ($r->decidido_em ?? $r->created_at), 'quem' => trim($r->first_name.' '.$r->last_name)])->values()->all();
    }

    private function registrar(string $evento, int $businessId, ?int $id, string $adicional, ?string $motivo): void
    {
        $empresa = Business::query()->find($businessId);
        if ($empresa instanceof Business) {
            $this->registro->aconteceu($empresa, $evento, $businessId, array_filter(['pedido' => $id, 'adicional' => $adicional, 'motivo' => $motivo]));
        }
    }
}

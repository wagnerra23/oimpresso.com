<?php

declare(strict_types=1);

namespace Modules\Clinica\Services;

use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Pedido do titular dos dados (LGPD, art. 18) e relatório de quem abriu o prontuário. A declaração
 * completa de acesso tem prazo de 15 dias (art. 19, II); o sistema usa esse prazo para todos os tipos.
 */
final class PedidosDoTitular
{
    public const PRAZO_DIAS = 15;

    public const TIPOS = ['acesso' => 'Ver os dados', 'correcao' => 'Corrigir os dados', 'exportacao' => 'Levar os dados', 'informacao' => 'Saber com quem foram compartilhados'];

    public function __construct(private readonly PacientesDaClinica $pacientes) {}

    public function abrir(int $businessId, int $autorId, int $contactId, string $tipo, ?string $texto, ?Carbon $quando = null): int
    {
        if (! isset(self::TIPOS[$tipo]) || ! $this->pacientes->existe($businessId, $contactId)) {
            throw new DomainException('Escolha o paciente e o que ele pediu.');
        }
        $dia = ($quando ?? now())->copy()->startOfDay();

        return (int) DB::table('clinica_pedidos_titular')->insertGetId(['business_id' => $businessId, 'contact_id' => $contactId, 'tipo' => $tipo,
            'pedido' => $texto ? Crypt::encryptString($texto) : null, 'pedido_em' => $dia->toDateString(), 'prazo_em' => $dia->copy()->addDays(self::PRAZO_DIAS)->toDateString(),
            'created_by' => $autorId, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function responder(int $businessId, int $autorId, int $id, string $resposta): void
    {
        if (mb_strlen(trim($resposta)) < 5) {
            throw new DomainException('Escreva o que foi feito.');
        }
        $n = DB::table('clinica_pedidos_titular')->where('business_id', $businessId)->where('id', $id)->whereNull('respondido_em')
            ->update(['resposta' => Crypt::encryptString(trim($resposta)), 'respondido_em' => now(), 'respondido_por' => $autorId, 'updated_at' => now()]);
        if ($n === 0) {
            throw new DomainException('Este pedido já foi respondido.');
        }
    }

    /** @return list<array<string, mixed>> os abertos primeiro, o prazo mais perto no topo */
    public function lista(int $businessId): array
    {
        $hoje = now()->toDateString();

        return DB::table('clinica_pedidos_titular as t')->join('contacts as c', 'c.id', '=', 't.contact_id')->where('t.business_id', $businessId)
            ->orderByRaw('t.respondido_em is not null')->orderBy('t.prazo_em')->limit(200)->get(['t.*', 'c.name'])
            ->map(fn ($p) => ['id' => (int) $p->id, 'paciente' => $p->name, 'tipo' => self::TIPOS[$p->tipo], 'pedido_em' => $p->pedido_em, 'prazo_em' => $p->prazo_em,
                'situacao' => $p->respondido_em !== null ? (substr((string) $p->respondido_em, 0, 10) <= $p->prazo_em ? 'respondido no prazo' : 'respondido fora do prazo') : ($p->prazo_em < $hoje ? 'atrasado' : 'aberto')])->all();
    }

    /** Toda abertura e todo registro no prontuário entram aqui; o banco não deixa alterar nem apagar. */
    public static function registrarAcesso(int $businessId, int $contactId, ?int $userId, string $acao, string $origem = 'clinica'): void
    {
        DB::table('clinica_acessos')->insert(['business_id' => $businessId, 'contact_id' => $contactId, 'user_id' => $userId, 'acao' => $acao, 'origem' => $origem, 'created_at' => now()]);
    }

    /** @return \Illuminate\Contracts\Pagination\LengthAwarePaginator<int, object> */
    public function acessos(int $businessId, Carbon $de, Carbon $ate, ?int $contactId = null, ?int $userId = null, int $porPagina = 50)
    {
        return DB::table('clinica_acessos as a')->join('contacts as c', 'c.id', '=', 'a.contact_id')->leftJoin('users as u', 'u.id', '=', 'a.user_id')->where('a.business_id', $businessId)
            ->whereBetween('a.created_at', [$de->copy()->startOfDay(), $ate->copy()->endOfDay()])->when($contactId, fn ($q) => $q->where('a.contact_id', $contactId))->when($userId, fn ($q) => $q->where('a.user_id', $userId))
            ->orderByDesc('a.id')->paginate($porPagina, ['a.id', 'a.acao', 'a.origem', 'a.created_at', 'c.name as paciente', 'u.first_name', 'u.last_name']);
    }
}

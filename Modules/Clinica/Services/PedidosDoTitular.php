<?php

declare(strict_types=1);

namespace Modules\Clinica\Services;

use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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

    /**
     * Uma lista de pacientes foi aberta: uma linha por paciente. Recarregar a mesma lista em até 30 minutos
     * entra na mesma abertura; baixar arquivo tem sempre a própria linha.
     *
     * @param  list<int>  $contatos
     */
    public static function registrarLista(int $businessId, array $contatos, int $userId, string $acao): void
    {
        $contatos = array_values(array_unique($contatos));
        if ($contatos === []) {
            return;
        }
        if (! str_starts_with($acao, 'baixou ')) {
            $ja = DB::table('clinica_acessos')->where('business_id', $businessId)->where('user_id', $userId)->where('acao', $acao)
                ->where('created_at', '>=', now()->subMinutes(30))->whereIn('contact_id', $contatos)->pluck('contact_id')->map(fn ($i) => (int) $i)->all();
            $contatos = array_diff($contatos, $ja);
        }
        foreach (array_chunk($contatos, 500) as $parte) {
            DB::table('clinica_acessos')->insert(array_map(fn (int $c) => ['business_id' => $businessId, 'contact_id' => $c, 'user_id' => $userId, 'acao' => $acao, 'origem' => 'clinica', 'created_at' => now()], $parte));
        }
    }

    /** Registro próprio de cada profissão: tabela → [como chega ao paciente, área]. */
    private const DE_CADA_AREA = [
        'med_acessos' => ['paciente', 'medicina'], 'psi_acessos' => ['paciente', 'psicologia'],
        'lc_acessos' => ['plano', 'linha_cuidado'], 'ss_auditoria' => ['plano', 'servico_social'],
    ];

    /**
     * Tudo o que foi aberto, baixado ou gravado no prontuário, em todas as profissões, do mais novo ao mais antigo.
     *
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator<int, object>
     */
    public function acessos(int $businessId, Carbon $de, Carbon $ate, ?int $contactId = null, ?int $userId = null, int $porPagina = 50)
    {
        $corta = fn ($q, string $contato) => $q->where('a.business_id', $businessId)->whereBetween('a.created_at', [$de->copy()->startOfDay(), $ate->copy()->endOfDay()])
            ->when($contactId, fn ($w) => $w->where($contato, $contactId))->when($userId, fn ($w) => $w->where('a.user_id', $userId));
        $todos = $corta(DB::table('clinica_acessos as a'), 'a.contact_id')->select(['a.id', 'a.contact_id', 'a.user_id', 'a.acao', 'a.origem', 'a.created_at']);
        foreach (self::DE_CADA_AREA as $tabela => [$por, $area]) {
            if (! Schema::hasTable($tabela)) {
                continue;
            }
            $q = DB::table($tabela.' as a');
            $por === 'plano' && $q->join('lc_planos as pl', 'pl.id', '=', 'a.plano_id');
            $q->join('np_pacientes as np', 'np.id', '=', $por === 'plano' ? 'pl.paciente_id' : 'a.paciente_id');
            $todos->unionAll($corta($q, 'np.contact_id')->select(['a.id', 'np.contact_id', 'a.user_id', DB::raw("REPLACE(a.acao, '_', ' ') as acao"), DB::raw("'{$area}' as origem"), 'a.created_at']));
        }

        return DB::query()->fromSub($todos, 'a')->join('contacts as c', 'c.id', '=', 'a.contact_id')->leftJoin('users as u', 'u.id', '=', 'a.user_id')->where('c.business_id', $businessId)
            ->orderByDesc('a.created_at')->orderBy('a.origem')->orderByDesc('a.id')->paginate($porPagina, ['a.id', 'a.acao', 'a.origem', 'a.created_at', 'c.name as paciente', 'u.first_name', 'u.last_name']);
    }
}

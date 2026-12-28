<?php

declare(strict_types=1);

namespace Modules\Clinica\Services;

use App\Services\Funcoes\FuncoesDaEmpresa;
use App\User;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Central de marcação: a fila de quem pediu consulta, quem está atendendo e quanto demorou. */
final class CentralDeMarcacao
{
    public const CANAIS = ['telefone' => 'Telefone', 'whatsapp' => 'WhatsApp', 'site' => 'Site', 'balcao' => 'Balcão'];

    public function __construct(private readonly FuncoesDaEmpresa $funcoes, private readonly AgendaDaClinica $agenda) {}

    /** @param  array{nome: string, celular?: ?string, canal: string, unidade_id?: ?int, contact_id?: ?int}  $d */
    public function entrar(int $businessId, int $autorId, array $d): int
    {
        $this->funcoes->exigir($businessId, 'clinica', 'marcacoes');
        if (mb_strlen(trim($d['nome'])) < 2 || ! isset(self::CANAIS[$d['canal']])) {
            throw new DomainException('Informe o nome e por onde a pessoa pediu.');
        }

        return (int) DB::table('clinica_marcacoes')->insertGetId(['business_id' => $businessId, 'nome' => trim($d['nome']), 'celular' => $d['celular'] ?? null, 'canal' => $d['canal'],
            'unidade_id' => $d['unidade_id'] ?? null, 'contact_id' => $d['contact_id'] ?? null, 'pedido_em' => now(), 'created_by' => $autorId, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Pega o próximo da fila. Dois atendentes ao mesmo tempo pegam pessoas diferentes. */
    public function proximo(int $businessId, int $userId, ?int $unidadeId = null): ?object
    {
        return DB::transaction(function () use ($businessId, $userId, $unidadeId) {
            $meu = DB::table('clinica_marcacoes')->where('business_id', $businessId)->where('assumido_por', $userId)->whereNull('resolvido_em')->orderBy('assumido_em')->first();
            if ($meu !== null) {
                return $meu; // termina o que já começou
            }
            $p = DB::table('clinica_marcacoes')->where('business_id', $businessId)->whereNull('assumido_por')->whereNull('resolvido_em')
                ->when($unidadeId !== null, fn ($q) => $q->where(fn ($w) => $w->whereNull('unidade_id')->orWhere('unidade_id', $unidadeId)))
                ->orderBy('pedido_em')->orderBy('id')->lock('for update skip locked')->first();
            if ($p === null) {
                return null;
            }
            DB::table('clinica_marcacoes')->where('id', $p->id)->update(['assumido_por' => $userId, 'assumido_em' => now(), 'updated_at' => now()]);

            return DB::table('clinica_marcacoes')->where('id', $p->id)->first();
        });
    }

    /** Marca a consulta e encerra o pedido na mesma hora. @param array<string, mixed> $consulta */
    public function marcar(User $quem, int $businessId, int $id, array $consulta): int
    {
        return DB::transaction(function () use ($quem, $businessId, $id, $consulta) {
            $p = $this->aberto($businessId, $id);
            $c = $this->agenda->marcar($quem, $businessId, $consulta + ($p->contact_id !== null ? ['paciente_id' => (int) $p->contact_id] : ['paciente_nome' => $p->nome, 'paciente_celular' => $p->celular]));
            $this->fechar($p, (int) $quem->id, 'marcada', (int) $c->id);

            return (int) $c->id;
        });
    }

    public function encerrar(int $businessId, int $userId, int $id, string $resultado): void
    {
        if (! in_array($resultado, ['desistiu', 'sem_vaga'], true)) {
            throw new DomainException('Escolha como terminou.');
        }
        DB::transaction(fn () => $this->fechar($this->aberto($businessId, $id), $userId, $resultado, null));
    }

    /** @return array{fila: int, espera_agora_min: int, resposta_media_min: ?int, marcadas: int, conversao: ?int} */
    public function tempos(int $businessId, Carbon $de, Carbon $ate): array
    {
        $aberta = DB::table('clinica_marcacoes')->where('business_id', $businessId)->whereNull('assumido_em')->whereNull('resolvido_em');
        $primeiro = (clone $aberta)->min('pedido_em');
        $r = DB::table('clinica_marcacoes')->where('business_id', $businessId)->whereBetween('pedido_em', [$de->copy()->startOfDay(), $ate->copy()->endOfDay()])->get(['pedido_em', 'assumido_em', 'resultado', 'resolvido_em']);
        $resp = $r->whereNotNull('assumido_em')->map(fn ($x) => Carbon::parse($x->pedido_em)->diffInMinutes(Carbon::parse($x->assumido_em)));
        $fim = $r->whereNotNull('resolvido_em');

        return ['fila' => $aberta->count(), 'espera_agora_min' => $primeiro !== null ? (int) Carbon::parse($primeiro)->diffInMinutes(now()) : 0, 'resposta_media_min' => $resp->isEmpty() ? null : (int) round($resp->avg()),
            'marcadas' => $r->where('resultado', 'marcada')->count(), 'conversao' => $fim->isEmpty() ? null : (int) round($fim->where('resultado', 'marcada')->count() * 100 / $fim->count())];
    }

    private function aberto(int $businessId, int $id): object
    {
        $p = DB::table('clinica_marcacoes')->where('business_id', $businessId)->where('id', $id)->lockForUpdate()->first();
        if ($p === null || $p->resolvido_em !== null) {
            throw new DomainException('Este pedido já foi encerrado.');
        }

        return $p;
    }

    private function fechar(object $p, int $userId, string $resultado, ?int $consultaId): void
    {
        DB::table('clinica_marcacoes')->where('id', $p->id)->update(['resultado' => $resultado, 'consulta_id' => $consultaId, 'resolvido_em' => now(),
            'assumido_por' => $p->assumido_por ?? $userId, 'assumido_em' => $p->assumido_em ?? now(), 'updated_at' => now()]);
    }
}

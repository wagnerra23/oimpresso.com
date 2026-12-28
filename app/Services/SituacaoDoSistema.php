<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** O que a página pública /situacao mostra: se cada parte responde agora, os avisos e os últimos 30 dias. */
final class SituacaoDoSistema
{
    public const DIAS = 30;

    /** Um batimento por minuto, dado pelo agendador. */
    public function bater(): void
    {
        DB::table('sistema_batimentos')->insertOrIgnore(['dia' => now()->toDateString(), 'minutos' => 0, 'ultimo' => now()]);
        DB::table('sistema_batimentos')->where('dia', now()->toDateString())
            ->update(['minutos' => DB::raw('LEAST(1440, minutos + 1)'), 'ultimo' => now()]);
    }

    /** @return array{tudo_certo: bool, partes: array<int, array{nome: string, ok: bool}>, avisos: array<int, array<string, mixed>>, dias: array<int, array{dia: string, pct: float|null}>, conferido_em: string} */
    public function agora(): array
    {
        return Cache::remember('sistema.situacao', 30, function (): array {
            $partes = [['nome' => 'Sistema', 'ok' => true], ['nome' => 'Banco de dados', 'ok' => $this->tenta(fn () => DB::select('select 1') !== [])],
                ['nome' => 'Tarefas automáticas', 'ok' => $this->tenta(fn () => (string) DB::table('sistema_batimentos')->max('ultimo') >= now()->subMinutes(10)->toDateTimeString())],
                ['nome' => 'Fila de trabalhos', 'ok' => $this->tenta(fn () => ! DB::table('jobs')->whereNull('reserved_at')->where('available_at', '<', now()->subMinutes(30)->getTimestamp())->exists())]];
            $avisos = $this->avisos();

            return ['tudo_certo' => ! in_array(false, array_column($partes, 'ok'), true) && ! collect($avisos)->contains('resolvido_em', null),
                'partes' => $partes, 'avisos' => $avisos, 'dias' => $this->dias(), 'conferido_em' => now()->toDateTimeString()];
        });
    }

    /** O aviso aberto mais novo, para a faixa dentro do sistema. @return array{titulo: string, texto: string|null}|null */
    public function avisoAberto(): ?array
    {
        return Cache::remember('sistema.aviso', 60, function () {
            try {
                $a = DB::table('sistema_avisos')->whereNull('resolvido_em')->orderByDesc('id')->first(['titulo', 'texto']);
            } catch (\Illuminate\Database\QueryException) {
                return false; // tabela ainda não migrada
            }

            return $a ? ['titulo' => (string) $a->titulo, 'texto' => $a->texto] : false;
        }) ?: null;
    }

    public function publicar(string $titulo, ?string $texto, int $quem): void
    {
        DB::table('sistema_avisos')->insert(['titulo' => $titulo, 'texto' => $texto, 'comecou_em' => now(), 'criado_por' => $quem]);
        $this->esquecer();
    }

    public function resolver(int $id): bool
    {
        $ok = DB::table('sistema_avisos')->where('id', $id)->whereNull('resolvido_em')->update(['resolvido_em' => now()]) > 0;
        $this->esquecer();

        return $ok;
    }

    /** @return array{perda_horas: int, parada_horas: int, ultimo: array<string, mixed>|null} só para a equipe da plataforma */
    public function ensaio(): array
    {
        $u = DB::table('sistema_ensaios')->orderByDesc('id')->first();

        return ['perda_horas' => (int) config('backup.objetivo.perda_horas'), 'parada_horas' => (int) config('backup.objetivo.parada_horas'),
            'ultimo' => $u ? ['quando' => (string) $u->created_at, 'ok' => (bool) $u->ok, 'restaurou' => (bool) $u->restaurou, 'segundos' => (int) $u->segundos, 'copia_de' => $u->copia_de] : null];
    }

    /** @return array<int, array<string, mixed>> os abertos e os resolvidos há menos de 30 dias */
    private function avisos(): array
    {
        return DB::table('sistema_avisos')->where(fn ($q) => $q->whereNull('resolvido_em')->orWhere('resolvido_em', '>=', now()->subDays(self::DIAS)))
            ->orderByRaw('resolvido_em IS NULL DESC')->orderByDesc('id')->limit(20)->get(['id', 'titulo', 'texto', 'comecou_em', 'resolvido_em'])->map(fn ($a) => (array) $a)->all();
    }

    /** Dia sem contagem fica sem número, em vez de parecer parada. @return array<int, array{dia: string, pct: float|null}> */
    private function dias(): array
    {
        $minutos = DB::table('sistema_batimentos')->where('dia', '>=', now()->subDays(self::DIAS - 1)->toDateString())->pluck('minutos', 'dia');
        $primeiro = (string) $minutos->keys()->min();
        $dias = [];
        for ($i = self::DIAS - 1; $i >= 0; $i--) {
            $dia = now()->subDays($i)->toDateString();
            // Hoje e o dia em que a contagem começou não têm 1.440 minutos para comparar.
            $dias[] = ['dia' => $dia, 'pct' => $primeiro === '' || $dia <= $primeiro || $i === 0 ? null : round(100 * min(1440, (int) ($minutos[$dia] ?? 0) + 5) / 1440, 1)];
        }

        return $dias;
    }

    private function tenta(\Closure $f): bool
    {
        try {
            return (bool) $f();
        } catch (\Throwable) {
            return false;
        }
    }

    private function esquecer(): void
    {
        Cache::forget('sistema.situacao');
        Cache::forget('sistema.aviso');
    }
}

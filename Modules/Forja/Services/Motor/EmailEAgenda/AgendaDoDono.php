<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\EmailEAgenda;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\ContaDeEmail;
use Modules\Forja\Services\Motor\Celular\AvisoAoDonoNoCelular;
use Modules\Forja\Services\Motor\Celular\DonoDaEmpresa;

/**
 * A agenda do dono, já lida pela rodada ({@see LeituraDoEmailEAgenda}), por regra:
 *
 * - {@see linhasDoResumo}: uma ou duas linhas no resumo da manhã: os compromissos de hoje e o
 *   primeiro choque de horário. Os títulos são dado de fora: vão entre «» e entram no resumo DEPOIS
 *   da IA (nunca vão ao redator).
 * - {@see avisarProximos}: compromisso que começa na próxima hora, no WhatsApp do dono, pelo mesmo
 *   canal e na mesma faixa de horário do check-in, só com "Avisar compromisso próximo" ligado pelo
 *   dono (desligado por padrão) e "Avisos no meu WhatsApp" ligado na empresa. Cada compromisso uma vez.
 *
 * Só as contas de quem ainda é dono. Tier 0: `business_id` em toda consulta.
 */
class AgendaDoDono
{
    public function __construct(private readonly DonoDaEmpresa $dono) {}

    /**
     * Compromissos de hoje no fuso da empresa, em ordem, sem duplicar o mesmo evento nas duas agendas.
     *
     * @return list<array{inicio: CarbonImmutable, fim: ?CarbonImmutable, titulo: string, dia_inteiro: bool}>
     */
    public function hoje(int $businessId, CarbonImmutable $dia): array
    {
        $contas = $this->contasComAgenda($businessId);
        if ($contas === []) {
            return [];
        }
        $fuso = AvisoAoDonoNoCelular::fusoDaEmpresa($businessId);
        $inicio = CarbonImmutable::parse($dia->toDateString(), $fuso)->startOfDay();
        $fim = $inicio->addDay();

        $linhas = DB::table(LeituraDoEmailEAgenda::TABELA_COMPROMISSOS)
            ->where('business_id', $businessId)
            ->whereIn('conta_id', array_keys($contas))
            ->where('inicio', '<', $fim->utc()->format('Y-m-d H:i:s'))
            ->where(function ($q) use ($inicio): void {
                $q->where('inicio', '>=', $inicio->utc()->format('Y-m-d H:i:s'))
                    ->orWhere('fim', '>', $inicio->utc()->format('Y-m-d H:i:s'));
            })
            ->orderBy('inicio')->orderBy('id')
            ->get(['titulo', 'inicio', 'fim', 'dia_inteiro']);

        $vistos = [];
        $saida = [];
        foreach ($linhas as $l) {
            $titulo = DadoDeFora::limpar((string) $l->titulo, 80);
            $comeca = CarbonImmutable::parse((string) $l->inicio, 'UTC')->setTimezone($fuso);
            $chave = mb_strtolower($titulo).'|'.$comeca->format('YmdHi');
            if (isset($vistos[$chave])) {
                continue;
            }
            $vistos[$chave] = true;
            $saida[] = [
                'inicio'      => $comeca,
                'fim'         => $l->fim !== null ? CarbonImmutable::parse((string) $l->fim, 'UTC')->setTimezone($fuso) : null,
                'titulo'      => $titulo !== '' ? $titulo : 'sem título',
                'dia_inteiro' => (bool) $l->dia_inteiro,
            ];
        }

        return $saida;
    }

    /**
     * Pares de compromissos com hora marcada que se cruzam (dia inteiro não conta).
     *
     * @param  list<array{inicio: CarbonImmutable, fim: ?CarbonImmutable, titulo: string, dia_inteiro: bool}>  $compromissos
     * @return list<array{0: array{inicio: CarbonImmutable, fim: ?CarbonImmutable, titulo: string, dia_inteiro: bool}, 1: array{inicio: CarbonImmutable, fim: ?CarbonImmutable, titulo: string, dia_inteiro: bool}}>
     */
    public static function choques(array $compromissos): array
    {
        $comHora = array_values(array_filter($compromissos, static fn (array $c): bool => ! $c['dia_inteiro']));
        $pares = [];
        $n = count($comHora);
        for ($i = 0; $i < $n; $i++) {
            for ($j = $i + 1; $j < $n; $j++) {
                $a = $comHora[$i];
                $b = $comHora[$j];
                // sem fim informado, vale meia hora
                $fimA = $a['fim'] ?? $a['inicio']->addMinutes(30);
                $fimB = $b['fim'] ?? $b['inicio']->addMinutes(30);
                if ($a['inicio']->lessThan($fimB) && $b['inicio']->lessThan($fimA)) {
                    $pares[] = [$a, $b];
                }
            }
        }

        return $pares;
    }

    /**
     * A agenda de hoje na tela única da Jana (UC-JUNICA-22), em Tarefas. `null` quando o dono não
     * conectou agenda: a tela não mostra o que não existe. Título é dado de fora, só para mostrar.
     *
     * @return array{compromissos: list<array{hora: ?string, ate: ?string, titulo: string, choque: bool}>}|null
     */
    public function paraTela(int $businessId, CarbonImmutable $dia): ?array
    {
        try {
            if ($this->contasComAgenda($businessId) === []) {
                return null;
            }
            $hoje = $this->hoje($businessId, $dia);
        } catch (\Throwable $e) {
            Log::warning('forja.motor.email_agenda.tela_falhou', ['business_id' => $businessId, 'erro' => $e->getMessage()]);

            return null;
        }

        return ['compromissos' => self::linhasDaTela($hoje)];
    }

    /**
     * Puro PHP: cada compromisso com a hora e se cruza com outro.
     *
     * @param  list<array{inicio: CarbonImmutable, fim: ?CarbonImmutable, titulo: string, dia_inteiro: bool}>  $hoje
     * @return list<array{hora: ?string, ate: ?string, titulo: string, choque: bool}>
     */
    public static function linhasDaTela(array $hoje): array
    {
        $chocam = [];
        foreach (self::choques($hoje) as [$a, $b]) {
            $chocam[spl_object_id($a['inicio'])] = true;
            $chocam[spl_object_id($b['inicio'])] = true;
        }

        return array_map(static fn (array $c): array => [
            'hora'   => $c['dia_inteiro'] ? null : $c['inicio']->format('H:i'),
            'ate'    => $c['dia_inteiro'] || $c['fim'] === null ? null : $c['fim']->format('H:i'),
            'titulo' => $c['titulo'],
            'choque' => isset($chocam[spl_object_id($c['inicio'])]),
        ], $hoje);
    }

    /**
     * As linhas do resumo da manhã. Vazio quando o dono não conectou agenda (o resumo fica como era).
     *
     * @return list<string>
     */
    public function linhasDoResumo(int $businessId, CarbonImmutable $dia): array
    {
        try {
            if ($this->contasComAgenda($businessId) === []) {
                return [];
            }
            $hoje = $this->hoje($businessId, $dia);
        } catch (\Throwable $e) {
            Log::warning('forja.motor.email_agenda.resumo_falhou', ['business_id' => $businessId, 'erro' => $e->getMessage()]);

            return [];
        }

        return self::textoDoResumo($hoje);
    }

    /**
     * Puro PHP: a mesma agenda dá as mesmas linhas.
     *
     * @param  list<array{inicio: CarbonImmutable, fim: ?CarbonImmutable, titulo: string, dia_inteiro: bool}>  $hoje
     * @return list<string>
     */
    public static function textoDoResumo(array $hoje): array
    {
        if ($hoje === []) {
            return ['Agenda de hoje: nada marcado.'];
        }
        $itens = [];
        foreach (array_slice($hoje, 0, 3) as $c) {
            $itens[] = ($c['dia_inteiro'] ? 'o dia todo' : $c['inicio']->format('H:i')).' '.DadoDeFora::marcar($c['titulo'], 60);
        }
        $resto = count($hoje) - count($itens);
        $lista = count($itens) > 1 ? implode(', ', array_slice($itens, 0, -1)).' e '.end($itens) : $itens[0];
        $linhas = [sprintf(
            'Agenda de hoje: %d %s: %s%s.',
            count($hoje), count($hoje) === 1 ? 'compromisso' : 'compromissos', $lista,
            $resto > 0 ? sprintf(' e mais %d', $resto) : '',
        )];

        $choques = self::choques($hoje);
        if ($choques !== []) {
            [$a, $b] = $choques[0];
            $linhas[] = sprintf(
                'Choque de horário: %s às %s e %s às %s%s.',
                DadoDeFora::marcar($a['titulo'], 60), $a['inicio']->format('H:i'),
                DadoDeFora::marcar($b['titulo'], 60), $b['inicio']->format('H:i'),
                count($choques) > 1 ? sprintf(' (e mais %d)', count($choques) - 1) : '',
            );
        }

        return $linhas;
    }

    /**
     * Compromisso que começa na próxima hora (`compromisso_aviso_minutos`), uma mensagem por rodada.
     *
     * @return string nada | desligado | fora_do_horario | o status do canal (avisado, ja_avisado, desligado_empresa…)
     */
    public function avisarProximos(int $businessId, CarbonImmutable $agora): string
    {
        $contas = array_filter($this->contasComAgenda($businessId), static fn (ContaDeEmail $c): bool => $c->aviso_compromisso);
        if ($contas === []) {
            return 'desligado';
        }
        $fuso = AvisoAoDonoNoCelular::fusoDaEmpresa($businessId);
        $local = $agora->setTimezone($fuso);
        if (AvisoAoDonoNoCelular::blocoDoCheckIn($local) === null) {
            return 'fora_do_horario'; // mesma faixa do check-in: nada de madrugada
        }
        $minutos = max(15, min(180, (int) config('projectmgmt.motor.compromisso_aviso_minutos', 60)));
        $proximos = DB::table(LeituraDoEmailEAgenda::TABELA_COMPROMISSOS)
            ->where('business_id', $businessId)
            ->whereIn('conta_id', array_keys($contas))
            ->where('dia_inteiro', false)
            ->whereNull('avisado_em')
            ->where('inicio', '>', $agora->utc()->format('Y-m-d H:i:s'))
            ->where('inicio', '<=', $agora->utc()->addMinutes($minutos)->format('Y-m-d H:i:s'))
            ->orderBy('inicio')->orderBy('id')
            ->get(['id', 'titulo', 'inicio']);
        if ($proximos->isEmpty()) {
            return 'nada';
        }

        $itens = [];
        foreach ($proximos as $p) {
            $itens[] = CarbonImmutable::parse((string) $p->inicio, 'UTC')->setTimezone($fuso)->format('H:i').' '.DadoDeFora::marcar((string) $p->titulo, 60);
        }
        $primeiro = CarbonImmutable::parse((string) $proximos->first()->inicio, 'UTC')->setTimezone($fuso)->format('H:i');
        $r = app(AvisoAoDonoNoCelular::class)->avisarDaAgenda(
            $businessId,
            AvisoAoDonoNoCelular::TIPO_COMPROMISSO,
            $primeiro,
            'Daqui a pouco na sua agenda: '.implode('; ', array_unique($itens)).'.',
            $agora,
        );
        if (in_array($r['status'], ['avisado', 'ja_avisado'], true)) {
            DB::table(LeituraDoEmailEAgenda::TABELA_COMPROMISSOS)->where('business_id', $businessId)
                ->whereIn('id', $proximos->pluck('id')->all())->update(['avisado_em' => now(), 'updated_at' => now()]);
        }

        return (string) $r['status'];
    }

    /** @return array<int, ContaDeEmail> contas (de quem ainda é dono) que deram acesso à agenda, por id */
    private function contasComAgenda(int $businessId): array
    {
        if (! Schema::hasTable('forja_motor_contas_email') || ! Schema::hasTable(LeituraDoEmailEAgenda::TABELA_COMPROMISSOS)) {
            return [];
        }
        $saida = [];
        foreach (ContaDeEmail::query()->where('business_id', $businessId)->where('estado', ContaDeEmail::ATIVA)->orderBy('id')->get() as $c) {
            $escopo = $c->provedor === ContaDeEmail::GOOGLE ? Provedores::AGENDA_GOOGLE : Provedores::AGENDA_MS;
            if ($c->temEscopo($escopo) && $this->dono->confere($businessId, (int) $c->user_id)) {
                $saida[(int) $c->id] = $c;
            }
        }

        return $saida;
    }
}

<?php

declare(strict_types=1);

namespace Modules\Crm\Services\Vendas;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/** A história do negócio (US-CRM-100): o que mudou, quando e quem mudou. Só acrescenta; ninguém apaga nem edita. */
final class HistoriaDoNegocio
{
    /** @param array<string, mixed>|null $dados antes e depois */
    public static function anotar(int $businessId, int $dealId, string $tipo, string $texto, ?array $dados = null, ?int $userId = null): void
    {
        DB::table('crm_negocio_eventos')->insert([
            'business_id' => $businessId, 'deal_id' => $dealId, 'tipo' => $tipo, 'texto' => mb_substr($texto, 0, 1000),
            'dados' => $dados === null ? null : json_encode($dados, JSON_UNESCAPED_UNICODE), 'user_id' => $userId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * Passagens antigas (gravadas no próprio negócio antes desta função) e os eventos novos, do mais novo ao mais velho.
     *
     * @return list<array{tipo: string, texto: string, dados: array<string, mixed>|null, mudancas: list<array{campo: string, de: string, para: string}>, quem: string|null, quando: string}>
     */
    public static function do(int $businessId, object $deal): array
    {
        $eventos = DB::table('crm_negocio_eventos as e')->leftJoin('users as u', 'u.id', '=', 'e.user_id')
            ->where('e.business_id', $businessId)->where('e.deal_id', $deal->id)->orderByDesc('e.id')->limit(300)
            ->get(['e.tipo', 'e.texto', 'e.dados', 'e.created_at', 'u.first_name'])
            ->map(fn ($e) => ['tipo' => (string) $e->tipo, 'texto' => (string) $e->texto, 'dados' => $e->dados ? (array) json_decode($e->dados, true) : null,
                'quem' => $e->first_name, 'quando' => Carbon::parse($e->created_at)->toIso8601String()])->all();

        $meta = (array) json_decode((string) ($deal->metadata ?? ''), true);
        $antigas = array_map(fn ($t) => ['tipo' => 'etapa', 'texto' => 'Mudou de etapa', 'dados' => ['de' => $t['from'] ?? null, 'para' => $t['to'] ?? null], 'quem' => null, 'quando' => (string) ($t['at'] ?? '')],
            array_filter((array) ($meta['transitions'] ?? []), fn ($t) => empty($t['no_historico'])));
        $tudo = [...$eventos, ...$antigas, ['tipo' => 'criado', 'texto' => 'Negócio criado', 'dados' => null, 'quem' => null, 'quando' => Carbon::parse($deal->created_at)->toIso8601String()]];
        usort($tudo, fn ($a, $b) => strtotime($b['quando']) <=> strtotime($a['quando']));

        $nomes = self::nomes($businessId, $tudo);

        return array_map(fn ($e) => $e + ['mudancas' => self::mudancas($e, $nomes)], $tudo);
    }

    private const CAMPOS = ['titulo' => 'Título', 'valor_estimado' => 'Valor', 'data_fechamento_prevista' => 'Previsão', 'owner_user_id' => 'Responsável', 'contact_id' => 'Cliente', 'indicado_por_id' => 'Quem indicou', 'valor_confirmado' => 'Valor confirmado',
        'ramo' => 'Ramo', 'porte' => 'Tamanho', 'urgencia' => 'Quando quer'];

    /** As respostas prontas, como a tela mostra (as mesmas de `Negocio/_components/tipos.ts`). */
    private const RESPOSTAS = [
        'ramo' => [],
        'porte' => ['micro' => 'Até 5 pessoas', 'pequena' => 'De 6 a 20', 'media' => 'De 21 a 100', 'grande' => 'Mais de 100'],
        'urgencia' => ['agora' => 'Agora', 'este_mes' => 'Este mês', 'trimestre' => 'Até três meses', 'sem_pressa' => 'Sem pressa'],
    ];

    /**
     * Antes e depois de cada campo, no jeito que a pessoa lê.
     *
     * @param  array{pessoas: array<int, string>, contatos: array<int, string>}  $nomes
     * @return list<array{campo: string, de: string, para: string}>
     */
    private static function mudancas(array $e, array $nomes): array
    {
        $d = (array) ($e['dados'] ?? []);
        if ($e['tipo'] === 'responsavel' && isset($d['de'], $d['para'])) {
            $d = ['antes' => ['owner_user_id' => $d['de']], 'depois' => ['owner_user_id' => $d['para']]];
        }
        $antes = (array) ($d['antes'] ?? []);
        $depois = (array) ($d['depois'] ?? []);
        if (array_key_exists('qualificacao', $antes)) { // cada pergunta é uma linha
            $a = (array) json_decode((string) $antes['qualificacao'], true);
            $b = (array) json_decode((string) ($depois['qualificacao'] ?? ''), true);
            foreach (array_unique([...array_keys($a), ...array_keys($b)]) as $k) {
                if (($a[$k] ?? null) !== ($b[$k] ?? null)) {
                    $antes[$k] = $a[$k] ?? null;
                    $depois[$k] = $b[$k] ?? null;
                }
            }
            unset($antes['qualificacao'], $depois['qualificacao']);
        }
        $texto = fn (string $campo, mixed $v): string => match (true) {
            $v === null || $v === '' => 'vazio',
            isset(self::RESPOSTAS[$campo]) && is_string($v) => self::RESPOSTAS[$campo][$v] ?? (ModelosDeImplantacao::RAMOS[$v] ?? $v),
            $campo === 'valor_estimado' => 'R$ '.number_format((float) $v, 2, ',', '.'),
            $campo === 'data_fechamento_prevista' => Carbon::parse((string) $v)->format('d/m/Y'),
            $campo === 'owner_user_id' => $nomes['pessoas'][(int) $v] ?? 'pessoa de fora',
            in_array($campo, ['contact_id', 'indicado_por_id'], true) => $nomes['contatos'][(int) $v] ?? 'cliente apagado',
            is_bool($v) => $v ? 'sim' : 'não',
            default => is_scalar($v) ? (string) $v : (string) json_encode($v, JSON_UNESCAPED_UNICODE),
        };

        return array_map(fn ($c) => ['campo' => self::CAMPOS[$c] ?? \Illuminate\Support\Str::ucfirst(str_replace('_', ' ', preg_replace('/^p_/', '', (string) $c) ?? '')), 'de' => $texto((string) $c, $antes[$c] ?? null), 'para' => $texto((string) $c, $depois[$c] ?? null)], array_keys($antes + $depois));
    }

    /** @return array{pessoas: array<int, string>, contatos: array<int, string>} */
    private static function nomes(int $businessId, array $eventos): array
    {
        $p = $c = [];
        foreach ($eventos as $e) {
            $d = (array) ($e['dados'] ?? []);
            foreach ([(array) ($d['antes'] ?? []), (array) ($d['depois'] ?? [])] as $l) {
                $p[] = (int) ($l['owner_user_id'] ?? 0);
                array_push($c, (int) ($l['contact_id'] ?? 0), (int) ($l['indicado_por_id'] ?? 0));
            }
            if ($e['tipo'] === 'responsavel') {
                array_push($p, (int) ($d['de'] ?? 0), (int) ($d['para'] ?? 0));
            }
        }
        $p = array_values(array_unique(array_filter($p)));
        $c = array_values(array_unique(array_filter($c)));

        return [
            'pessoas' => $p === [] ? [] : DB::table('users')->where('business_id', $businessId)->whereIn('id', $p)->get(['id', 'first_name', 'last_name'])->mapWithKeys(fn ($u) => [(int) $u->id => trim($u->first_name.' '.$u->last_name)])->all(),
            'contatos' => $c === [] ? [] : DB::table('contacts')->where('business_id', $businessId)->whereIn('id', $c)->get(['id', 'name', 'supplier_business_name'])->mapWithKeys(fn ($x) => [(int) $x->id => trim((string) ($x->supplier_business_name ?: $x->name))])->all(),
        ];
    }
}

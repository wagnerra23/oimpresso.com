<?php

declare(strict_types=1);

namespace Modules\Crm\Services\Vendas;

use Illuminate\Support\Facades\DB;

/**
 * Ajustes de venda da empresa (US-CRM-099): quem recebe contato novo, equipes, metas, limites de desconto,
 * regras, trilhas. Um registro por assunto em `crm_vendas_ajustes`; sem registro, vale o PADRAO.
 */
final class AjustesDeVendas
{
    /** @var array<string, array<string, mixed>> */
    public const PADRAO = [
        // quem: [{user_id, ramos: [], regioes: [], portes: []}] ; ultimo = quem recebeu por último
        'rodizio' => ['quem' => [], 'ultimo' => null],
        'retorno' => ['horas' => 2, 'abre' => '08:00', 'fecha' => '18:00', 'dias' => [1, 2, 3, 4, 5]],
        // equipes: [{nome, gerente_id, membros: []}]
        'equipes' => ['equipes' => []],
        // metas: {"2026-12": {"<user_id>": valor}}
        'metas' => ['meses' => []],
        'desconto' => ['limite' => 10, 'limite_2' => 20, 'aprovadores_2' => []],
        // regras: [{quando, etapa, fazer, titulo, dias}]
        'regras' => ['regras' => []],
        'comissao' => ['pct' => 0],
        'capacidade' => ['por_mes' => 0, 'custo_hora' => 0, 'suporte_id' => null],
        'migracao' => ['por_semana' => 2, 'parada' => false, 'motivo' => null],
        'trilhas' => ['trilhas' => []],
        'mensagens' => ['por_etapa' => []],
        // ramos: [{ramo, perguntas: [{chave, texto}]}]
        'perguntas' => ['ramos' => []],
        // ramos: [{ramo, mostrar: [], nao_prometer: []}]
        'roteiros' => ['ramos' => []],
    ];

    /** @return array<string, mixed> */
    public function ler(int $businessId, string $chave): array
    {
        $padrao = self::PADRAO[$chave] ?? throw new \DomainException('Ajuste desconhecido.');
        $valor = DB::table('crm_vendas_ajustes')->where('business_id', $businessId)->where('chave', $chave)->value('valor');

        return array_merge($padrao, is_string($valor) ? (array) json_decode($valor, true) : []);
    }

    /** @param array<string, mixed> $valor */
    public function gravar(int $businessId, string $chave, array $valor, ?int $userId): void
    {
        $padrao = self::PADRAO[$chave] ?? throw new \DomainException('Ajuste desconhecido.');
        $valor = $this->conferir($businessId, $chave, array_merge($this->ler($businessId, $chave), array_intersect_key($valor, $padrao)));
        DB::table('crm_vendas_ajustes')->upsert(
            [['business_id' => $businessId, 'chave' => $chave, 'valor' => json_encode($valor, JSON_UNESCAPED_UNICODE), 'user_id' => $userId, 'created_at' => now(), 'updated_at' => now()]],
            ['business_id', 'chave'],
            ['valor', 'user_id', 'updated_at'],
        );
    }

    /** Pessoa que entra num ajuste é sempre da própria empresa; número fora da faixa é recusado. */
    private function conferir(int $businessId, string $chave, array $v): array
    {
        $daqui = DB::table('users')->where('business_id', $businessId)->whereNull('deleted_at')->pluck('id')->map(fn ($i) => (int) $i)->all();
        $pessoa = function ($id) use ($daqui): int {
            if (! in_array((int) $id, $daqui, true)) {
                throw new \DomainException('Escolha pessoas desta empresa.');
            }

            return (int) $id;
        };
        $lista = fn ($x): array => array_values(array_filter(array_map(fn ($i) => trim((string) $i), (array) $x), fn ($i) => $i !== ''));
        $faixa = function ($n, float $de, float $ate, string $oQue): float {
            if (! is_numeric($n) || (float) $n < $de || (float) $n > $ate) {
                throw new \DomainException("{$oQue}: use um número de {$de} a {$ate}.");
            }

            return round((float) $n, 2);
        };

        switch ($chave) {
            case 'rodizio':
                $v['quem'] = array_map(fn ($q) => ['user_id' => $pessoa($q['user_id'] ?? 0), 'ramos' => $lista($q['ramos'] ?? []), 'regioes' => $lista($q['regioes'] ?? []), 'portes' => $lista($q['portes'] ?? [])], array_values((array) $v['quem']));
                break;
            case 'equipes':
                $v['equipes'] = array_map(fn ($e) => ['nome' => mb_substr(trim((string) ($e['nome'] ?? '')) ?: throw new \DomainException('Dê um nome à equipe.'), 0, 80),
                    'gerente_id' => $pessoa($e['gerente_id'] ?? 0), 'membros' => array_values(array_unique(array_map($pessoa, (array) ($e['membros'] ?? []))))], array_values((array) $v['equipes']));
                break;
            case 'metas':
                foreach ((array) $v['meses'] as $mes => $porPessoa) {
                    if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $mes)) {
                        throw new \DomainException('Mês da meta inválido.');
                    }
                    foreach ((array) $porPessoa as $id => $valor) {
                        $pessoa($id);
                        $v['meses'][$mes][$id] = $faixa($valor, 0, 999999999, 'Meta');
                    }
                }
                break;
            case 'desconto':
                $v['limite'] = $faixa($v['limite'], 0, 100, 'Limite de desconto');
                $v['limite_2'] = $faixa($v['limite_2'], 0, 100, 'Segundo limite');
                if ($v['limite_2'] < $v['limite']) {
                    throw new \DomainException('O segundo limite não pode ser menor que o primeiro.');
                }
                $v['aprovadores_2'] = array_values(array_unique(array_map($pessoa, (array) $v['aprovadores_2'])));
                break;
            case 'retorno':
                $v['horas'] = $faixa($v['horas'], 0.25, 72, 'Prazo do primeiro retorno');
                foreach (['abre', 'fecha'] as $h) {
                    if (! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $v[$h])) {
                        throw new \DomainException('Horário inválido.');
                    }
                }
                $v['dias'] = array_values(array_unique(array_filter(array_map('intval', (array) $v['dias']), fn ($d) => $d >= 1 && $d <= 7)));
                if ($v['fecha'] <= $v['abre'] || $v['dias'] === []) {
                    throw new \DomainException('Confira o horário e os dias de atendimento.');
                }
                break;
            case 'comissao':
                $v['pct'] = $faixa($v['pct'], 0, 100, 'Comissão');
                break;
            case 'capacidade':
                $v['por_mes'] = (int) $faixa($v['por_mes'], 0, 10000, 'Implantações por mês');
                $v['custo_hora'] = $faixa($v['custo_hora'], 0, 100000, 'Custo da hora');
                $v['suporte_id'] = empty($v['suporte_id']) ? null : $pessoa($v['suporte_id']);
                break;
            case 'migracao':
                $v['por_semana'] = (int) $faixa($v['por_semana'], 1, 100, 'Viradas por semana');
                $v['parada'] = (bool) $v['parada'];
                break;
            case 'regras':
                $v['regras'] = array_map(function ($r) {
                    $quando = (string) ($r['quando'] ?? '');
                    $fazer = (string) ($r['fazer'] ?? '');
                    if (! isset(RegrasDeVendas::QUANDO[$quando], RegrasDeVendas::FAZER[$fazer]) || trim((string) ($r['titulo'] ?? '')) === '') {
                        throw new \DomainException('Regra incompleta.');
                    }

                    return ['quando' => $quando, 'etapa' => (string) ($r['etapa'] ?? ''), 'fazer' => $fazer, 'titulo' => mb_substr(trim((string) $r['titulo']), 0, 191), 'dias' => max(0, min(365, (int) ($r['dias'] ?? 1)))];
                }, array_values((array) $v['regras']));
                break;
            case 'perguntas':
                // A resposta fica guardada pela chave, então mudar a ordem das perguntas não troca resposta de lugar.
                $v['ramos'] = array_map(fn ($r) => ['ramo' => isset(ModelosDeImplantacao::RAMOS[$r['ramo'] ?? '']) ? $r['ramo'] : throw new \DomainException('Escolha o ramo das perguntas.'),
                    'perguntas' => array_map(fn ($t) => ['chave' => 'p_'.mb_substr(\Illuminate\Support\Str::slug($t, '_'), 0, 60), 'texto' => mb_substr($t, 0, 160)], array_slice($lista(array_map(fn ($p) => is_array($p) ? ($p['texto'] ?? '') : $p, (array) ($r['perguntas'] ?? []))), 0, 20))], array_values((array) $v['ramos']));
                if (count(array_unique(array_column($v['ramos'], 'ramo'))) !== count($v['ramos'])) {
                    throw new \DomainException('Cada ramo entra uma vez só.');
                }
                break;
            case 'roteiros':
                $v['ramos'] = array_values(array_filter(array_map(fn ($r) => ['ramo' => isset(ModelosDeImplantacao::RAMOS[$r['ramo'] ?? '']) ? $r['ramo'] : throw new \DomainException('Escolha o ramo do roteiro.'),
                    'mostrar' => array_map(fn ($t) => mb_substr($t, 0, 300), array_slice($lista($r['mostrar'] ?? []), 0, 40)), 'nao_prometer' => array_map(fn ($t) => mb_substr($t, 0, 300), array_slice($lista($r['nao_prometer'] ?? []), 0, 40))], (array) $v['ramos']), fn ($r) => $r['mostrar'] !== [] || $r['nao_prometer'] !== []));
                break;
            case 'mensagens':
                $v['por_etapa'] = array_filter(array_map(fn ($t) => mb_substr(trim((string) $t), 0, 1000), (array) $v['por_etapa']), fn ($t) => $t !== '');
                break;
            case 'trilhas':
                $v['trilhas'] = array_map(fn ($t) => ['funcao' => mb_substr(trim((string) ($t['funcao'] ?? '')) ?: throw new \DomainException('Diga a função da trilha.'), 0, 60),
                    'aulas' => array_map(fn ($a) => ['titulo' => mb_substr(trim((string) ($a['titulo'] ?? '')), 0, 160), 'ajuda' => $this->ajuda($a['ajuda'] ?? null),
                        'perguntas' => array_values(array_filter(array_map(fn ($q) => ['pergunta' => mb_substr(trim((string) ($q['pergunta'] ?? '')), 0, 200), 'resposta' => mb_substr(trim((string) ($q['resposta'] ?? '')), 0, 1000)], array_slice(array_values((array) ($a['perguntas'] ?? [])), 0, 40)), fn ($q) => $q['pergunta'] !== '' && $q['resposta'] !== ''))], array_values((array) ($t['aulas'] ?? [])))], array_values((array) $v['trilhas']));
                break;
        }

        return $v;
    }

    /** A aula gravada fica na base de conhecimento do sistema ou num endereço https. */
    private function ajuda(mixed $endereco): ?string
    {
        $e = trim((string) $endereco);
        if ($e === '') {
            return null;
        }
        if (! preg_match('#^(https://|/)[^\s<>"\']+$#', $e) || str_starts_with($e, '//')) {
            throw new \DomainException('O endereço da aula precisa começar com https:// ou ser uma página do sistema.');
        }

        return mb_substr($e, 0, 500);
    }
}

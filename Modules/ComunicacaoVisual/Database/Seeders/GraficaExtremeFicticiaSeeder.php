<?php

namespace Modules\ComunicacaoVisual\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gráfica "Extreme" FICTÍCIA — catálogo para os casos reais do piloto (CR-EXT-*).
 *
 * Semeia, numa empresa, o catálogo que uma gráfica industrial de comunicação visual usa no dia a
 * dia: materiais (lona, vinil impresso, vinil de recorte, ACM, lona backlight), acabamentos
 * (bainha, ilhós, recorte, aplicação, estrutura), tipos de instalação (com e sem altura/NR-35)
 * e as máquinas como postos do PCP (`pcp_postos`, do Modules/Producao, só se a tabela existir).
 *
 * Os TIPOS de serviço e de máquina vêm da pesquisa do cliente legado (perfil 03-extreme-grafica:
 * Roland / Mimaki / HP Latex, PCP por centro de trabalho) e do agente de domínio; medidas e
 * acabamentos são ESTIMADOS. Os PREÇOS são FICTÍCIOS e redondos — nenhum valor real da Extreme
 * entra aqui (regra BRL, proibicoes.md). Doc: memory/requisitos/ComunicacaoVisual/CASOS-REAIS-EXTREME.md.
 *
 * Idempotente por (business_id, nome) — ou (business_id, codigo) no posto: rodar de novo não
 * duplica e NÃO sobrescreve o que a empresa já editou. Devolve os ids por chave.
 *
 * Tier 0 (ADR 0093): `business_id` explícito em toda linha, sem sessão. Nunca a empresa 4
 * (cliente piloto real de outro vertical). Em produção só roda com autorização explícita
 * (`$autorizadoEmProducao = true`), que é a ordem do [W] para o piloto real.
 */
class GraficaExtremeFicticiaSeeder extends Seeder
{
    public const PREFIXO = 'EXT · ';

    /** chave => [nome, categoria, custo/m², venda/m², mínimo/peça m², perda %, bobina m, solda por metro] */
    public const MATERIAIS = [
        'lona_440'        => ['Lona frontlight 440g', 'lona', 20, 50, null, null, 1.60, 10],
        'lona_backlight'  => ['Lona backlight 510g', 'lona', 30, 80, null, null, 3.20, 10],
        'vinil_impresso'  => ['Vinil adesivo impresso', 'vinil_adesivo', 25, 70, 0.25, 10, null, null],
        'vinil_recorte'   => ['Vinil de recorte', 'plotter_vinil', 20, 60, null, null, null, null],
        'acm_3mm'         => ['ACM 3mm', 'acm', 90, 200, 0.50, null, null, null],
    ];

    /** chave => [nome, tipo (m_linear|unitario|m2|fixo), preço] */
    public const ACABAMENTOS = [
        'bainha'     => ['Bainha (solda de borda)', 'm_linear', 3],
        'ilhos'      => ['Ilhós', 'unitario', 1],
        'recorte'    => ['Recorte eletrônico', 'm2', 15],
        'aplicacao'  => ['Aplicação de adesivo', 'm2', 20],
        'estrutura'  => ['Estrutura metálica da placa', 'fixo', 300],
    ];

    /** chave => [nome, exige NR-35, preço base, preço/m², itens de verificação] */
    public const TIPOS_INSTALACAO = [
        'fachada_altura' => ['Fachada em altura', true, 300, 30, ['EPI e cinto', 'Ponto de ancoragem', 'Permissão de trabalho', 'Foto antes e depois']],
        'vitrine_terreo' => ['Vitrine no térreo', false, 100, 0, ['Superfície limpa', 'Foto antes e depois']],
    ];

    /** chave => [código, nome, custo da hora] — máquinas como postos do PCP (tipo_custo = maquina) */
    public const MAQUINAS = [
        'eco_solvente' => ['EXT-ECO', 'Plotter eco-solvente 1,60 m', 40],
        'latex'        => ['EXT-LTX', 'Plotter latex 1,60 m', 50],
        'recorte'      => ['EXT-REC', 'Plotter de recorte', 20],
        'router'       => ['EXT-CNC', 'Router CNC', 60],
    ];

    /**
     * @return array{materiais: array<string,int>, acabamentos: array<string,int>, tipos_instalacao: array<string,int>, maquinas: array<string,int>}
     */
    public function run(int $businessId, bool $autorizadoEmProducao = false): array
    {
        if ($businessId === 4) {
            throw new \RuntimeException('A gráfica fictícia nunca entra na empresa 4 (cliente piloto real de outro vertical).');
        }
        if (app()->environment(['production', 'live']) && ! $autorizadoEmProducao) {
            throw new \RuntimeException('Em produção a gráfica fictícia só roda com ordem explícita (autorizadoEmProducao).');
        }
        if (! DB::table('business')->where('id', $businessId)->exists()) {
            throw new \RuntimeException("Empresa {$businessId} não existe.");
        }

        $agora = now();
        $ids = ['materiais' => [], 'acabamentos' => [], 'tipos_instalacao' => [], 'maquinas' => []];

        foreach (self::MATERIAIS as $chave => [$nome, $categoria, $custo, $venda, $minimo, $perda, $bobina, $solda]) {
            $linha = [
                'categoria' => $categoria, 'unidade' => 'm2', 'preco_custo_m2' => $custo, 'preco_venda_m2' => $venda,
                'ativo' => true, 'observacoes' => 'Catálogo fictício do piloto (preço fictício)',
            ];
            foreach (['minimo_m2' => $minimo, 'perda_pct' => $perda, 'largura_bobina_m' => $bobina, 'preco_solda_m' => $solda] as $col => $v) {
                if (Schema::hasColumn('comvis_materiais', $col)) {
                    $linha[$col] = $v;
                }
            }
            $ids['materiais'][$chave] = $this->achaOuCria('comvis_materiais', $businessId, self::PREFIXO.$nome, $linha, $agora);
        }

        foreach (self::ACABAMENTOS as $chave => [$nome, $tipo, $preco]) {
            $ids['acabamentos'][$chave] = $this->achaOuCria('cv_acabamentos', $businessId, self::PREFIXO.$nome, [
                'tipo' => $tipo, 'preco' => $preco, 'ativo' => true,
            ], $agora);
        }

        foreach (self::TIPOS_INSTALACAO as $chave => [$nome, $nr35, $base, $m2, $itens]) {
            $linha = ['exige_nr35' => $nr35, 'preco_base' => $base, 'preco_m2' => $m2, 'ativo' => true];
            if (Schema::hasColumn('cv_instalacoes_catalogo', 'itens_verificacao_json')) {
                $linha['itens_verificacao_json'] = json_encode($itens, JSON_UNESCAPED_UNICODE);
            }
            $ids['tipos_instalacao'][$chave] = $this->achaOuCria('cv_instalacoes_catalogo', $businessId, self::PREFIXO.$nome, $linha, $agora);
        }

        // Máquinas: o dono do cadastro é o Modules/Producao. Sem a tabela, a gráfica segue sem custo de máquina.
        if (Schema::hasTable('pcp_postos')) {
            foreach (self::MAQUINAS as $chave => [$codigo, $nome, $hora]) {
                $id = DB::table('pcp_postos')->where('business_id', $businessId)->where('codigo', $codigo)->value('id');
                $ids['maquinas'][$chave] = (int) ($id ?? DB::table('pcp_postos')->insertGetId([
                    'business_id' => $businessId, 'codigo' => $codigo, 'nome' => self::PREFIXO.$nome,
                    'tipo_custo' => 'maquina', 'custo_hora' => $hora, 'created_at' => $agora, 'updated_at' => $agora,
                ]));
            }
        }

        $this->command?->info("GraficaExtremeFicticiaSeeder [biz={$businessId}]: catálogo pronto.");

        return $ids;
    }

    private function achaOuCria(string $tabela, int $businessId, string $nome, array $linha, $agora): int
    {
        $id = DB::table($tabela)->where('business_id', $businessId)->where('nome', $nome)->whereNull('deleted_at')->value('id');

        return (int) ($id ?? DB::table($tabela)->insertGetId($linha + [
            'business_id' => $businessId, 'nome' => $nome, 'created_at' => $agora, 'updated_at' => $agora,
        ]));
    }
}

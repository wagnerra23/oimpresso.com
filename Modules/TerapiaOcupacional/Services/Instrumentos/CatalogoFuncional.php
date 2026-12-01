<?php

declare(strict_types=1);

namespace Modules\TerapiaOcupacional\Services\Instrumentos;

/**
 * Catálogo dos instrumentos funcionais da TO (US-TO-002/003 · ADR 0461) — serviço PURO: sem DB, sem sessão.
 *
 * ⚠️ CONTEÚDO CLÍNICO AGUARDA REVISÃO DA RESPONSÁVEL TÉCNICA (mesma regra do motor de questionários do Fisio,
 * ADR 0437). O que está aqui:
 *  - ESTRUTURA publicada: código e domínio de cada item, valores aceitos, regra de soma e direção;
 *  - o CÓDIGO CIF ligado a cada item (US-TO-003), para a seção funcional do laudo — mapa a conferir pela TO;
 *  - NENHUM enunciado. O texto dos itens é o da versão brasileira validada, que a TO aplica no formulário
 *    impresso; aqui se transcrevem as respostas pelo código do item. Inventar ou parafrasear o enunciado é
 *    proibido.
 *
 * Fontes da estrutura:
 *  - WHODAS 2.0 (Üstün et al., OMS 2010): 36 itens em 6 domínios, ou 12 itens (2 por domínio); cada item
 *    de 1 (nenhuma dificuldade) a 5 (extrema ou não consegue). Pontuação simples = soma. No de 36, quem não
 *    trabalha nem estuda não responde D5.5 a D5.8.
 *  - Índice de Barthel (Mahoney e Barthel 1965): 10 atividades, valores 0/5/10/15 conforme o item, 0 a 100.
 *  - Escala de Lawton (Lawton e Brody 1969): 8 atividades instrumentais, 0 ou 1 cada, 0 a 8.
 *
 * COPM e MIF não entram (licença — US-TO-006). O software soma; não interpreta, não classifica e não calcula
 * a deficiência (ADR 0437 §5 · SCOPE).
 */
final class CatalogoFuncional
{
    public const INSTRUMENTOS = ['whodas12', 'whodas36', 'barthel', 'lawton'];

    /** Domínios do WHODAS 2.0. */
    public const DOMINIOS_WHODAS = [
        'D1' => 'Cognição',
        'D2' => 'Mobilidade',
        'D3' => 'Autocuidado',
        'D4' => 'Relações interpessoais',
        'D5' => 'Atividades de vida',
        'D6' => 'Participação',
    ];

    /** Itens do WHODAS 36 que só responde quem trabalha ou estuda. */
    public const WHODAS_TRABALHO = ['D5.5', 'D5.6', 'D5.7', 'D5.8'];

    /** WHODAS 36: item => código CIF (a conferir pela TO). */
    public const WHODAS36 = [
        'D1.1' => 'd160', 'D1.2' => 'b144', 'D1.3' => 'd175', 'D1.4' => 'd155', 'D1.5' => 'd310', 'D1.6' => 'd350',
        'D2.1' => 'd4154', 'D2.2' => 'd4104', 'D2.3' => 'd4600', 'D2.4' => 'd4602', 'D2.5' => 'd4501',
        'D3.1' => 'd5101', 'D3.2' => 'd540', 'D3.3' => 'd550', 'D3.4' => 'd230',
        'D4.1' => 'd730', 'D4.2' => 'd7500', 'D4.3' => 'd760', 'D4.4' => 'd7200', 'D4.5' => 'd7702',
        'D5.1' => 'd640', 'D5.2' => 'd640', 'D5.3' => 'd640', 'D5.4' => 'd640',
        'D5.5' => 'd850', 'D5.6' => 'd850', 'D5.7' => 'd850', 'D5.8' => 'd850',
        'D6.1' => 'd910', 'D6.2' => 'e460', 'D6.3' => 'e460', 'D6.4' => 'd570', 'D6.5' => 'b152', 'D6.6' => 'd870',
        'D6.7' => 'd760', 'D6.8' => 'd920',
    ];

    /** WHODAS 12: item => item equivalente do WHODAS 36 (dá o domínio e o código CIF). */
    public const WHODAS12 = [
        'S1' => 'D2.1', 'S2' => 'D5.1', 'S3' => 'D1.4', 'S4' => 'D6.1', 'S5' => 'D6.5', 'S6' => 'D1.1',
        'S7' => 'D2.5', 'S8' => 'D3.1', 'S9' => 'D3.2', 'S10' => 'D4.1', 'S11' => 'D4.2', 'S12' => 'D5.5',
    ];

    /** Barthel: item => [rótulo, valores aceitos, código CIF]. */
    public const BARTHEL = [
        'alimentacao' => ['Alimentação', [0, 5, 10], 'd550'],
        'banho' => ['Banho', [0, 5], 'd5101'],
        'higiene' => ['Higiene pessoal', [0, 5], 'd520'],
        'vestir' => ['Vestir-se', [0, 5, 10], 'd540'],
        'intestino' => ['Controle intestinal', [0, 5, 10], 'b525'],
        'bexiga' => ['Controle vesical', [0, 5, 10], 'b620'],
        'sanitario' => ['Uso do sanitário', [0, 5, 10], 'd530'],
        'transferencia' => ['Transferência cadeira-cama', [0, 5, 10, 15], 'd420'],
        'mobilidade' => ['Mobilidade', [0, 5, 10, 15], 'd450'],
        'escadas' => ['Escadas', [0, 5, 10], 'd4551'],
    ];

    /** Lawton: item => [rótulo, código CIF]. 0 = dependente, 1 = independente. */
    public const LAWTON = [
        'telefone' => ['Usar o telefone', 'd3600'],
        'compras' => ['Fazer compras', 'd6200'],
        'refeicoes' => ['Preparar refeições', 'd630'],
        'casa' => ['Cuidar da casa', 'd640'],
        'roupa' => ['Lavar a roupa', 'd6400'],
        'transporte' => ['Usar transporte', 'd470'],
        'medicacao' => ['Tomar os medicamentos', 'd5702'],
        'financas' => ['Cuidar das finanças', 'd860'],
    ];

    /** Título curto das categorias CIF usadas (OMS, versão em português). */
    public const CIF = [
        'b144' => 'Funções da memória', 'b152' => 'Funções emocionais', 'b525' => 'Funções de defecação',
        'b620' => 'Funções urinárias', 'd155' => 'Adquirir habilidades', 'd160' => 'Concentrar a atenção',
        'd175' => 'Resolver problemas', 'd230' => 'Realizar a rotina diária', 'd310' => 'Comunicar e receber mensagens orais',
        'd350' => 'Conversação', 'd3600' => 'Usar dispositivos de telecomunicação', 'd4104' => 'Pôr-se em pé',
        'd4154' => 'Permanecer em pé', 'd420' => 'Transferir a própria posição', 'd450' => 'Andar',
        'd4501' => 'Andar distâncias longas', 'd4551' => 'Subir e descer escadas', 'd4600' => 'Deslocar-se dentro de casa',
        'd4602' => 'Deslocar-se fora de casa', 'd470' => 'Usar transporte', 'd5101' => 'Lavar todo o corpo',
        'd520' => 'Cuidar de partes do corpo', 'd530' => 'Cuidados relacionados à excreção', 'd540' => 'Vestir-se',
        'd550' => 'Comer', 'd570' => 'Cuidar da própria saúde', 'd5702' => 'Manter a própria saúde (medicação)',
        'd6200' => 'Fazer compras', 'd630' => 'Preparar refeições', 'd640' => 'Realizar as tarefas domésticas',
        'd6400' => 'Lavar e secar roupas', 'd7200' => 'Estabelecer relacionamentos', 'd730' => 'Relacionar-se com estranhos',
        'd7500' => 'Relacionamentos informais com amigos', 'd760' => 'Relações familiares', 'd7702' => 'Relações sexuais',
        'd850' => 'Trabalho remunerado', 'd860' => 'Transações econômicas básicas', 'd870' => 'Autossuficiência econômica',
        'd910' => 'Vida comunitária', 'd920' => 'Recreação e lazer', 'e460' => 'Atitudes sociais',
    ];

    public static function rotulo(string $instrumento): string
    {
        return match ($instrumento) {
            'whodas12' => 'WHODAS 2.0 (12 itens)',
            'whodas36' => 'WHODAS 2.0 (36 itens)',
            'barthel' => 'Índice de Barthel',
            'lawton' => 'Escala de Lawton',
            default => $instrumento,
        };
    }

    /** @return list<string> instrumentos liberados nesta instalação */
    public static function liberados(): array
    {
        $lista = config('terapiaocupacional.instrumentos_liberados', []);

        return array_values(array_intersect(self::INSTRUMENTOS, is_array($lista) ? $lista : []));
    }

    /**
     * Itens do instrumento na ordem de aplicação, com domínio, valores aceitos e código CIF. Sem enunciado.
     *
     * @return list<array{codigo: string, dominio: string, rotulo: string, valores: list<int>, cif: string, so_quem_trabalha: bool}>
     */
    public static function itens(string $instrumento): array
    {
        $itens = [];
        if ($instrumento === 'whodas36' || $instrumento === 'whodas12') {
            $mapa = $instrumento === 'whodas36' ? array_combine(array_keys(self::WHODAS36), array_keys(self::WHODAS36)) : self::WHODAS12;
            foreach ($mapa as $codigo => $equivalente) {
                $dominio = substr($equivalente, 0, 2);
                $itens[] = [
                    'codigo' => $codigo,
                    'dominio' => $dominio,
                    'rotulo' => $instrumento === 'whodas12' ? "{$codigo} · {$equivalente}" : $codigo,
                    'valores' => [1, 2, 3, 4, 5],
                    'cif' => self::WHODAS36[$equivalente],
                    'so_quem_trabalha' => $instrumento === 'whodas36' && in_array($codigo, self::WHODAS_TRABALHO, true),
                ];
            }

            return $itens;
        }
        if ($instrumento === 'barthel') {
            foreach (self::BARTHEL as $codigo => [$rotulo, $valores, $cif]) {
                $itens[] = ['codigo' => $codigo, 'dominio' => 'AVD', 'rotulo' => $rotulo, 'valores' => $valores, 'cif' => $cif, 'so_quem_trabalha' => false];
            }

            return $itens;
        }
        if ($instrumento === 'lawton') {
            foreach (self::LAWTON as $codigo => [$rotulo, $cif]) {
                $itens[] = ['codigo' => $codigo, 'dominio' => 'AIVD', 'rotulo' => $rotulo, 'valores' => [0, 1], 'cif' => $cif, 'so_quem_trabalha' => false];
            }
        }

        return $itens;
    }

    /** Maior escore = mais dificuldade (WHODAS) ou mais independência (Barthel, Lawton). */
    public static function maiorEPior(string $instrumento): bool
    {
        return str_starts_with($instrumento, 'whodas');
    }
}
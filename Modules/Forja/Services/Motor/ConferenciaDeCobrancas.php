<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

use Carbon\CarbonImmutable;
use App\Services\Pessoa\CelularDoContato;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Models\TituloBaixa;

/**
 * Conferência das cobranças antes de cobrar (motor fase 4; ADR 0496 item 2, ADR 0497 item 2).
 *
 * Lista os títulos A RECEBER em aberto (`fin_titulos`, status aberto|parcial, sem apagados)
 * que parecem errados, cada um com o motivo em palavras simples, para quem cuida do
 * financeiro arrumar antes de o motor cobrar. Regra medida, sem IA. Motivos:
 *
 *  - vencido há mais de 365 dias e ainda em aberto;
 *  - possível duplicado: mesmo cliente, mesmo valor, vencimentos a até 3 dias, os dois abertos;
 *  - pagamentos lançados (`fin_titulo_baixas`, soma líquida com estornos) já cobrem o valor;
 *  - um pagamento sozinho maior que o valor do título (sem contar estorno nem baixa estornada);
 *  - cliente sem celular válido em `contacts.mobile` (o mesmo campo que o envio usa), ou
 *    título sem cliente cadastrado: não dá para cobrar por mensagem;
 *  - valor zero ou negativo;
 *  - vencimento fora do normal: mais de 2 anos à frente, antes da emissão ou antes da venda.
 *
 * O dono pode marcar um par título + motivo como "conferido, está certo"
 * (`forja_motor_conferencias`): aquele motivo some daquele título, os outros seguem.
 * Quem cuida do financeiro arruma o dado: o celular do cliente direto na linha
 * (`salvarCelular`, grava em `contacts.mobile`) e o resto na Visão Unificada (`hrefDoTitulo`).
 * Nada fica guardado: a lista é recalculada a cada leitura, então o título arrumado sai
 * sozinho e volta para a cobrança no próximo ciclo.
 * `idsBloqueados()` devolve os títulos que ainda têm motivo sem conferir: as fontes de
 * cobrança não cobram nenhum deles.
 *
 * Consultas: 1 nos títulos (com cliente e venda por join), 1 agregada nas baixas, 1 nas
 * conferências. Sem N+1, para qualquer quantidade de títulos. Tabela ou coluna ausente
 * desliga só o motivo que depende dela, nunca vira exceção (empresa sem o Financeiro).
 *
 * Tier 0 (ADR 0093/0141): `business_id` vem de quem chama e entra em TODA tabela lida,
 * inclusive nos joins de `contacts` e `transactions`.
 */
final class ConferenciaDeCobrancas
{
    public const VENCIDO_HA_MAIS_DE_UM_ANO = 'vencido_ha_mais_de_um_ano';
    public const POSSIVEL_DUPLICADO = 'possivel_duplicado';
    public const BAIXAS_COBREM_VALOR = 'baixas_cobrem_valor';
    public const BAIXA_MAIOR_QUE_VALOR = 'baixa_maior_que_valor';
    public const SEM_CELULAR = 'sem_celular';
    public const VALOR_ZERO_OU_NEGATIVO = 'valor_zero_ou_negativo';
    public const VENCIMENTO_FORA_DO_NORMAL = 'vencimento_fora_do_normal';
    public const VALOR_ERRADO_PELO_DONO = 'valor_errado_pelo_dono';
    /** O dono recusou a cobrança dizendo que o cliente já pagou (onda C, motivo do não). */
    public const JA_PAGO_PELO_DONO = 'ja_pago_pelo_dono';

    /** Dias em que a recusa "valor errado" ou "já pagou" do dono continua marcando o título. */
    public const DIAS_VALOR_ERRADO = 180;

    /** Motivos na ordem da tela, com o rótulo curto de cada um. */
    public const MOTIVOS = [
        self::VALOR_ERRADO_PELO_DONO    => 'O dono disse que o valor está errado',
        self::JA_PAGO_PELO_DONO         => 'O dono disse que o cliente já pagou',
        self::BAIXAS_COBREM_VALOR       => 'Pagamentos já cobrem o valor',
        self::BAIXA_MAIOR_QUE_VALOR     => 'Pagamento maior que o título',
        self::POSSIVEL_DUPLICADO        => 'Pode estar repetido',
        self::VALOR_ZERO_OU_NEGATIVO    => 'Valor zero ou negativo',
        self::VENCIMENTO_FORA_DO_NORMAL => 'Vencimento fora do normal',
        self::VENCIDO_HA_MAIS_DE_UM_ANO => 'Vencido há mais de um ano',
        self::SEM_CELULAR               => 'Cliente sem celular',
    ];

    /** Dias de atraso a partir dos quais o título aberto é suspeito. */
    public const DIAS_VENCIDO_SUSPEITO = 365;

    /** Diferença máxima, em dias, entre vencimentos de dois títulos iguais. */
    public const DIAS_DUPLICADO = 3;

    /** Anos à frente a partir dos quais o vencimento é suspeito. */
    public const ANOS_FUTURO_SUSPEITO = 2;

    /** Celular com menos dígitos que isso não recebe mensagem (DDD + número). */
    private const MIN_DIGITOS_CELULAR = 10;

    /** @var array<string, bool> cache das checagens de tabela/coluna nesta instância */
    private array $esquema = [];

    /**
     * Os títulos suspeitos da empresa, já sem os motivos conferidos, com totais por motivo.
     *
     * @return array{
     *     titulos: list<array{id: int, numero: ?string, cliente_id: ?int, cliente: string, vencimento: string, valor_total: float, valor_aberto: float, status: string, href: string, celular_editavel: bool, motivos: list<array{motivo: string, rotulo: string, explicacao: string}>}>,
     *     totais: list<array{motivo: string, rotulo: string, quantidade: int, valor: float}>,
     *     geral: array{quantidade: int, valor: float},
     *     conferidos: int
     * }
     */
    public function conferir(int $businessId, CarbonImmutable $hoje): array
    {
        $analise = $this->analisar($businessId, $hoje);
        $conferidos = $this->conferidos($businessId);

        $titulos = [];
        $totais = [];
        foreach (self::MOTIVOS as $motivo => $rotulo) {
            $totais[$motivo] = ['motivo' => $motivo, 'rotulo' => $rotulo, 'quantidade' => 0, 'valor' => 0.0];
        }
        $geralValor = 0.0;
        $jaConferidos = 0;

        foreach ($analise as $t) {
            $motivos = [];
            foreach ($t['motivos'] as $motivo => $explicacao) {
                if (isset($conferidos[$t['id'].'|'.$motivo])) {
                    $jaConferidos++;

                    continue;
                }
                $motivos[] = ['motivo' => $motivo, 'rotulo' => self::MOTIVOS[$motivo], 'explicacao' => $explicacao];
                $totais[$motivo]['quantidade']++;
                $totais[$motivo]['valor'] = round($totais[$motivo]['valor'] + $t['valor_aberto'], 2);
            }
            if ($motivos === []) {
                continue;
            }
            $geralValor = round($geralValor + $t['valor_aberto'], 2);
            $titulos[] = [
                'id'           => $t['id'],
                'numero'       => $t['numero'],
                'cliente_id'   => $t['cliente_id'],
                'cliente'      => $t['cliente'],
                'vencimento'   => $t['vencimento'],
                'valor_total'  => $t['valor_total'],
                'valor_aberto' => $t['valor_aberto'],
                'status'       => $t['status'],
                'href'         => self::hrefDoTitulo($t['numero'], $t['vencimento']),
                // O celular só se digita aqui quando o título tem cliente cadastrado nesta empresa.
                'celular_editavel' => $t['cliente_id'] !== null && $t['cliente_existe'],
                'motivos'      => $motivos,
            ];
        }

        return [
            'titulos'    => $titulos,
            'totais'     => array_values($totais),
            'geral'      => ['quantidade' => count($titulos), 'valor' => $geralValor],
            'conferidos' => $jaConferidos,
        ];
    }

    /**
     * Ids dos títulos que ainda têm motivo sem conferir: o motor não cobra nenhum deles.
     * Os motivos que bloqueiam vêm de `projectmgmt.motor.conferencia_bloqueia` (padrão: todos).
     *
     * @return array<int, true>
     */
    public function idsBloqueados(int $businessId, CarbonImmutable $hoje): array
    {
        $analise = $this->analisar($businessId, $hoje);
        if ($analise === []) {
            return [];
        }
        $bloqueiam = self::motivosQueBloqueiam();
        $conferidos = $this->conferidos($businessId);

        $saida = [];
        foreach ($analise as $t) {
            foreach (array_keys($t['motivos']) as $motivo) {
                if (isset($bloqueiam[$motivo]) && ! isset($conferidos[$t['id'].'|'.$motivo])) {
                    $saida[$t['id']] = true;
                    break;
                }
            }
        }
        ksort($saida);

        return $saida;
    }

    /**
     * Por que o motor não cobra UM título: os motivos que ainda bloqueiam a cobrança dele
     * (sem os já conferidos e só os de `projectmgmt.motor.conferencia_bloqueia`), na ordem da
     * tela. Lista vazia = o motor pode cobrar. Usado pelo cartão dentro do título no financeiro.
     *
     * @return list<array{motivo: string, rotulo: string, explicacao: string}>
     */
    public function motivosDoTitulo(int $businessId, int $tituloId, CarbonImmutable $hoje): array
    {
        if ($tituloId <= 0) {
            return [];
        }
        $titulo = null;
        foreach ($this->analisar($businessId, $hoje) as $t) {
            if ($t['id'] === $tituloId) {
                $titulo = $t;
                break;
            }
        }
        if ($titulo === null) {
            return [];
        }
        $bloqueiam = self::motivosQueBloqueiam();
        $conferidos = $this->conferidos($businessId);

        $saida = [];
        foreach ($titulo['motivos'] as $motivo => $explicacao) {
            if (isset($bloqueiam[$motivo]) && ! isset($conferidos[$tituloId.'|'.$motivo])) {
                $saida[] = ['motivo' => $motivo, 'rotulo' => self::MOTIVOS[$motivo], 'explicacao' => $explicacao];
            }
        }

        return $saida;
    }

    /**
     * Motivos que impedem a cobrança, de `projectmgmt.motor.conferencia_bloqueia` (padrão: todos).
     *
     * @return array<string, int>
     */
    private static function motivosQueBloqueiam(): array
    {
        return array_flip(array_values(array_filter(
            (array) config('projectmgmt.motor.conferencia_bloqueia', array_keys(self::MOTIVOS)),
            static fn ($m): bool => is_string($m) && isset(self::MOTIVOS[$m]),
        )));
    }

    /**
     * O dono diz "conferido, está certo" para um título por um motivo. Só vale para um
     * título desta empresa que hoje está na conferência por esse motivo e ainda não foi
     * conferido por ele (marcar de novo não troca quem conferiu nem a nota).
     *
     * @throws \InvalidArgumentException motivo desconhecido ou nota longa demais
     * @throws \DomainException título fora da conferência por esse motivo
     */
    public function marcar(int $businessId, int $tituloId, string $motivo, int $userId, ?string $nota, CarbonImmutable $hoje): void
    {
        if ($businessId <= 0 || $userId <= 0) {
            throw new \InvalidArgumentException('Empresa e usuário são obrigatórios.');
        }
        if (! isset(self::MOTIVOS[$motivo])) {
            throw new \InvalidArgumentException('Motivo desconhecido.');
        }
        $nota = $nota !== null ? trim($nota) : null;
        if ($nota !== null && mb_strlen($nota) > 500) {
            throw new \InvalidArgumentException('A nota pode ter até 500 caracteres.');
        }
        if (! Schema::hasTable('forja_motor_conferencias')) {
            throw new \DomainException('A conferência ainda não foi instalada nesta empresa.');
        }

        $titulo = null;
        foreach ($this->analisar($businessId, $hoje) as $t) {
            if ($t['id'] === $tituloId) {
                $titulo = $t;
                break;
            }
        }
        if ($titulo === null || ! isset($titulo['motivos'][$motivo])) {
            throw new \DomainException('Este título não está mais na conferência por este motivo.');
        }
        if (isset($this->conferidos($businessId)[$tituloId.'|'.$motivo])) {
            throw new \DomainException('Este título já foi conferido por este motivo.');
        }

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito abaixo
        DB::table('forja_motor_conferencias')->updateOrInsert(
            ['business_id' => $businessId, 'titulo_id' => $tituloId, 'motivo' => $motivo],
            ['conferido_por' => $userId, 'nota' => $nota === '' ? null : $nota, 'created_at' => now(), 'updated_at' => now()],
        );
    }

    /**
     * Link para abrir o título na Visão Unificada do financeiro, com os filtros que ela já
     * aceita (`UnificadoController::parseFilters`): a aba "A receber", a busca pelo número e o
     * intervalo de um dia no vencimento (o período padrão é o mês corrente e esconderia título
     * de outro mês). Título sem número abre só pelo dia do vencimento, na aba "A receber": a
     * lista fica curta e o título está nela. Mesmo formato de `PagamentosSemDestinoAbertos`.
     */
    public static function hrefDoTitulo(?string $numero, string $vencimento): string
    {
        $venc = substr($vencimento, 0, 10);
        $filtros = ['lente' => 'receber'];
        if ($numero !== null && trim($numero) !== '') {
            $filtros['busca'] = trim($numero);
        }

        return '/financeiro/unificado?'.http_build_query($filtros + [
            'data_campo' => 'vencimento', 'data_inicio' => $venc, 'data_fim' => $venc,
        ]);
    }

    /**
     * Celular brasileiro digitado na conferência, no formato que o envio usa: DDD + número,
     * só dígitos, sempre com o nono dígito. Aceita com ou sem pontuação, DDI 55 e zero de
     * operadora (normalização de `CelularDoContato`). Fixo (número que começa por 2 a 5) não
     * serve: mensagem não chega em telefone fixo. Devolve null quando não é celular.
     */
    public static function celularBrasileiro(string $digitado): ?string
    {
        $nacional = CelularDoContato::nacional($digitado);
        if ($nacional === '' || $nacional[0] === '0' || $nacional[1] === '0') {
            return null; // DDD vai de 11 a 99
        }
        $celular = strlen($nacional) === 11
            ? ($nacional[2] === '9' ? $nacional : null)
            : (in_array($nacional[2], ['6', '7', '8', '9'], true) ? CelularDoContato::canonico($nacional) : null);

        return $celular !== null && self::celularValido($celular) ? $celular : null;
    }

    /**
     * Quem cuida do financeiro digita o celular do cliente de um título que está na conferência
     * por "Cliente sem celular". Grava em `contacts.mobile` do cliente DESTA empresa (o campo que
     * o envio lê) e devolve o número gravado. Vale para todos os títulos do cliente. Título sem
     * cliente cadastrado não serve: ali o conserto é ligar o título a um cliente no financeiro.
     *
     * @throws \InvalidArgumentException número que não é celular brasileiro
     * @throws \DomainException título fora da conferência por esse motivo ou sem cliente
     */
    public function salvarCelular(int $businessId, int $tituloId, string $digitado, CarbonImmutable $hoje): string
    {
        if ($businessId <= 0 || $tituloId <= 0) {
            throw new \InvalidArgumentException('Empresa e título são obrigatórios.');
        }
        $celular = self::celularBrasileiro($digitado);
        if ($celular === null) {
            throw new \InvalidArgumentException('Digite um celular com DDD, por exemplo (48) 99999-1234.');
        }

        $titulo = null;
        foreach ($this->analisar($businessId, $hoje) as $t) {
            if ($t['id'] === $tituloId) {
                $titulo = $t;
                break;
            }
        }
        if ($titulo === null || ! isset($titulo['motivos'][self::SEM_CELULAR])) {
            throw new \DomainException('Este título não está mais na conferência por falta de celular.');
        }
        if ($titulo['cliente_id'] === null || ! $titulo['cliente_existe']) {
            throw new \DomainException('Este título não tem cliente cadastrado. Ligue o título a um cliente no financeiro.');
        }

        $mudanca = ['mobile' => $celular];
        if ($this->temColuna('contacts', 'updated_at')) {
            $mudanca['updated_at'] = now();
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito abaixo
        DB::table('contacts')
            ->where('business_id', $businessId)
            ->where('id', $titulo['cliente_id'])
            ->update($mudanca);

        return $celular;
    }

    /** Celular que o envio aceita: ao menos DDD + número, só os dígitos. */
    public static function celularValido(?string $celular): bool
    {
        $digitos = preg_replace('/\D+/', '', (string) $celular) ?? '';

        return strlen($digitos) >= self::MIN_DIGITOS_CELULAR;
    }

    /**
     * Todos os títulos abertos a receber com TODOS os motivos que acendem, antes de olhar
     * as conferências. Chave dos motivos = código, valor = explicação.
     *
     * @return list<array{id: int, numero: ?string, cliente_id: ?int, cliente: string, cliente_existe: bool, vencimento: string, valor_total: float, valor_aberto: float, status: string, motivos: array<string, string>}>
     */
    private function analisar(int $businessId, CarbonImmutable $hoje): array
    {
        if ($businessId <= 0 || ! $this->temBase()) {
            return [];
        }
        $hoje = $hoje->startOfDay();
        $linhas = $this->titulosAbertos($businessId);
        if ($linhas === []) {
            return [];
        }
        $temValorTotal = $this->temColuna('fin_titulos', 'valor_total');
        $baixas = $temValorTotal ? $this->baixas($businessId) : [];
        $checaCelular = $this->temColuna('contacts', 'mobile');
        $limiteVencido = $hoje->subDays(self::DIAS_VENCIDO_SUSPEITO);
        $limiteFuturo = $hoje->addYears(self::ANOS_FUTURO_SUSPEITO);

        $titulos = [];
        foreach ($linhas as $l) {
            $venc = CarbonImmutable::parse($l['vencimento'])->startOfDay();
            $valorTotal = $l['valor_total'];
            $motivos = [];

            if ($venc->lessThan($limiteVencido)) {
                $motivos[self::VENCIDO_HA_MAIS_DE_UM_ANO] = sprintf(
                    'Venceu há %d dias e continua em aberto. Pode ser um título que já foi pago ou cancelado e ficou sem baixa.',
                    (int) $venc->diffInDays($hoje),
                );
            }

            if ($temValorTotal && $valorTotal > 0 && isset($baixas[$l['id']])) {
                $b = $baixas[$l['id']];
                if ($b['soma'] >= $valorTotal - 0.005) {
                    $motivos[self::BAIXAS_COBREM_VALOR] = sprintf(
                        'Os pagamentos lançados somam %s e já cobrem o valor de %s, mas o título continua em aberto.',
                        self::brl($b['soma']),
                        self::brl($valorTotal),
                    );
                }
                if ($b['maior'] !== null && $b['maior'] > $valorTotal + 0.005) {
                    $motivos[self::BAIXA_MAIOR_QUE_VALOR] = sprintf(
                        'Um pagamento de %s foi lançado num título de %s. Confira se o pagamento entrou no título certo.',
                        self::brl($b['maior']),
                        self::brl($valorTotal),
                    );
                }
            }

            if ($checaCelular) {
                if ($l['cliente_id'] === null) {
                    $motivos[self::SEM_CELULAR] = 'O título não está ligado a um cliente cadastrado, então não dá para cobrar por mensagem.';
                } elseif (! $l['cliente_existe']) {
                    $motivos[self::SEM_CELULAR] = 'O cliente deste título não foi encontrado no cadastro, então não dá para cobrar por mensagem.';
                } elseif (! self::celularValido($l['celular'])) {
                    $motivos[self::SEM_CELULAR] = 'O cliente não tem celular cadastrado, então não dá para cobrar por mensagem.';
                }
            }

            if (($temValorTotal && $valorTotal <= 0) || $l['valor_aberto'] < 0) {
                $motivos[self::VALOR_ZERO_OU_NEGATIVO] = $temValorTotal && $valorTotal <= 0
                    ? sprintf('O valor do título é %s. Título a receber precisa ter valor maior que zero.', self::brl($valorTotal))
                    : sprintf('O saldo em aberto está negativo (%s). Pode ter pagamento lançado a mais.', self::brl($l['valor_aberto']));
            }

            $foraDoNormal = null;
            if ($venc->greaterThan($limiteFuturo)) {
                $foraDoNormal = sprintf('Vence em %s, mais de %d anos à frente. Pode ser erro de digitação na data.', $venc->format('d/m/Y'), self::ANOS_FUTURO_SUSPEITO);
            } elseif ($l['emissao'] !== null && $venc->lessThan(CarbonImmutable::parse($l['emissao'])->startOfDay())) {
                $foraDoNormal = sprintf('Vence em %s, antes da data de emissão (%s).', $venc->format('d/m/Y'), CarbonImmutable::parse($l['emissao'])->format('d/m/Y'));
            } elseif ($l['venda_data'] !== null && $venc->lessThan(CarbonImmutable::parse($l['venda_data'])->startOfDay())) {
                $foraDoNormal = sprintf('Vence em %s, antes da data da venda (%s).', $venc->format('d/m/Y'), CarbonImmutable::parse($l['venda_data'])->format('d/m/Y'));
            }
            if ($foraDoNormal !== null) {
                $motivos[self::VENCIMENTO_FORA_DO_NORMAL] = $foraDoNormal;
            }

            $titulos[$l['id']] = [
                'id'           => $l['id'],
                'numero'       => $l['numero'],
                'cliente_id'   => $l['cliente_id'],
                'cliente'      => $l['cliente'],
                'cliente_existe' => $l['cliente_existe'],
                'vencimento'   => $venc->toDateString(),
                'valor_total'  => $temValorTotal ? $valorTotal : $l['valor_aberto'],
                'valor_aberto' => $l['valor_aberto'],
                'status'       => $l['status'],
                'motivos'      => $motivos,
                'chave_cliente' => $l['chave_cliente'],
            ];
        }

        foreach (self::duplicados($titulos) as $id => $outros) {
            $nomes = array_map(static fn (int $o): string => $titulos[$o]['numero'] !== null && $titulos[$o]['numero'] !== '' ? 'nº '.$titulos[$o]['numero'] : '#'.$o, $outros);
            $titulos[$id]['motivos'][self::POSSIVEL_DUPLICADO] = sprintf(
                'Parece repetido: %s %s do mesmo cliente, com o mesmo valor (%s) e vencimento a até %d dias deste.',
                count($nomes) === 1 ? 'o título' : 'os títulos',
                self::lista($nomes).(count($nomes) === 1 ? ' é' : ' são'),
                self::brl($titulos[$id]['valor_total']),
                self::DIAS_DUPLICADO,
            );
        }

        foreach ($this->recusasDoDono($businessId, $hoje) as $id => $porMotivo) {
            if (! isset($titulos[$id])) {
                continue;
            }
            if (isset($porMotivo['valor_errado'])) {
                $titulos[$id]['motivos'][self::VALOR_ERRADO_PELO_DONO] = sprintf(
                    'Em %s o dono recusou a cobrança deste título dizendo que o valor está errado. Corrija o valor no financeiro ou marque como certo.',
                    $porMotivo['valor_errado'],
                );
            }
            if (isset($porMotivo['ja_pagou'])) {
                $titulos[$id]['motivos'][self::JA_PAGO_PELO_DONO] = sprintf(
                    'Em %s o dono recusou a cobrança deste título dizendo que o cliente já pagou. Dê baixa no financeiro ou marque como conferido.',
                    $porMotivo['ja_pagou'],
                );
            }
        }

        $saida = [];
        foreach ($titulos as $t) {
            if ($t['motivos'] === []) {
                continue;
            }
            unset($t['chave_cliente']);
            // Ordem fixa dos motivos, a mesma da tela.
            $t['motivos'] = array_intersect_key(array_merge(array_fill_keys(array_keys(self::MOTIVOS), null), $t['motivos']), $t['motivos']);
            $saida[] = $t;
        }

        return $saida;
    }

    /**
     * Pares de títulos iguais: mesmo cliente, mesmo valor (em centavos), vencimentos a até
     * DIAS_DUPLICADO dias. Conta pura, sem banco.
     *
     * @param  array<int, array{id: int, vencimento: string, valor_total: float, chave_cliente: ?string}>  $titulos
     * @return array<int, list<int>> id => ids dos parecidos
     */
    private static function duplicados(array $titulos): array
    {
        $grupos = [];
        foreach ($titulos as $t) {
            if ($t['chave_cliente'] === null || $t['valor_total'] <= 0) {
                continue;
            }
            $grupos[$t['chave_cliente'].'|'.(int) round($t['valor_total'] * 100)][] = $t;
        }

        $pares = [];
        foreach ($grupos as $lista) {
            if (count($lista) < 2) {
                continue;
            }
            usort($lista, static fn (array $a, array $b): int => [$a['vencimento'], $a['id']] <=> [$b['vencimento'], $b['id']]);
            $n = count($lista);
            for ($i = 0; $i < $n; $i++) {
                $vi = CarbonImmutable::parse($lista[$i]['vencimento']);
                for ($j = $i + 1; $j < $n; $j++) {
                    if ((int) $vi->diffInDays(CarbonImmutable::parse($lista[$j]['vencimento'])) > self::DIAS_DUPLICADO) {
                        break;
                    }
                    $pares[$lista[$i]['id']][] = $lista[$j]['id'];
                    $pares[$lista[$j]['id']][] = $lista[$i]['id'];
                }
            }
        }
        foreach ($pares as $id => $outros) {
            $outros = array_values(array_unique($outros));
            sort($outros);
            $pares[$id] = $outros;
        }
        ksort($pares);

        return $pares;
    }

    /**
     * Títulos a receber em aberto, com nome e celular do cliente e a data da venda. Uma consulta.
     *
     * @return list<array{id: int, numero: ?string, cliente_id: ?int, cliente: string, chave_cliente: ?string, cliente_existe: bool, celular: ?string, valor_total: float, valor_aberto: float, emissao: ?string, vencimento: string, venda_data: ?string, status: string}>
     */
    private function titulosAbertos(int $businessId): array
    {
        $temContatos = $this->temColuna('contacts', 'business_id');
        $temCelular = $this->temColuna('contacts', 'mobile');
        $temVenda = $this->temColuna('fin_titulos', 'origem') && $this->temColuna('fin_titulos', 'origem_id')
            && $this->temColuna('transactions', 'transaction_date') && $this->temColuna('transactions', 'business_id');

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito em toda tabela (CLI, sem sessão)
        $q = DB::table('fin_titulos as t')
            ->where('t.business_id', $businessId)
            ->where('t.tipo', 'receber')
            ->whereIn('t.status', ['aberto', 'parcial'])
            ->orderBy('t.id')
            ->select(['t.id', 't.cliente_id', 't.valor_aberto', 't.vencimento', 't.status']);

        if ($this->temColuna('fin_titulos', 'deleted_at')) {
            $q->whereNull('t.deleted_at');
        }
        foreach (['numero', 'cliente_descricao', 'valor_total', 'emissao'] as $col) {
            if ($this->temColuna('fin_titulos', $col)) {
                $q->addSelect('t.'.$col);
            }
        }
        if ($temContatos) {
            $q->leftJoin('contacts as c', static function ($j) use ($businessId): void {
                $j->on('c.id', '=', 't.cliente_id')->where('c.business_id', '=', $businessId);
            })->addSelect(['c.id as contato_id', 'c.name as contato_nome']);
            if ($temCelular) {
                $q->addSelect('c.mobile as contato_celular');
            }
        }
        if ($temVenda) {
            $q->leftJoin('transactions as v', static function ($j) use ($businessId): void {
                $j->on('v.id', '=', 't.origem_id')
                    ->where('v.business_id', '=', $businessId)
                    ->where('t.origem', '=', 'venda');
            })->addSelect('v.transaction_date as venda_data');
        }

        $saida = [];
        foreach ($q->get() as $l) {
            $clienteId = $l->cliente_id !== null ? (int) $l->cliente_id : null;
            $descricao = trim((string) ($l->cliente_descricao ?? ''));
            $nomeContato = isset($l->contato_nome) ? trim((string) $l->contato_nome) : '';
            $chave = $clienteId !== null ? 'cliente:'.$clienteId : ($descricao !== '' ? 'avulso:'.mb_strtolower($descricao) : null);
            $saida[] = [
                'id'             => (int) $l->id,
                'numero'         => isset($l->numero) ? (string) $l->numero : null,
                'cliente_id'     => $clienteId,
                'cliente'        => $nomeContato !== '' ? $nomeContato : ($descricao !== '' ? $descricao : 'Cliente sem nome'),
                'chave_cliente'  => $chave,
                'cliente_existe' => isset($l->contato_id),
                'celular'        => isset($l->contato_celular) ? (string) $l->contato_celular : null,
                'valor_total'    => isset($l->valor_total) ? round((float) $l->valor_total, 2) : round((float) $l->valor_aberto, 2),
                'valor_aberto'   => round((float) $l->valor_aberto, 2),
                'emissao'        => isset($l->emissao) ? substr((string) $l->emissao, 0, 10) : null,
                'vencimento'     => substr((string) $l->vencimento, 0, 10),
                'venda_data'     => isset($l->venda_data) ? substr((string) $l->venda_data, 0, 10) : null,
                'status'         => (string) $l->status,
            ];
        }

        return $saida;
    }

    /**
     * Pagamentos dos títulos abertos a receber: soma líquida (estorno entra negativo, como no
     * recálculo do Financeiro) e o maior pagamento válido (sem estorno nem baixa estornada).
     * Uma consulta agregada.
     *
     * @return array<int, array{soma: float, maior: ?float}>
     */
    private function baixas(int $businessId): array
    {
        if (! $this->temColuna('fin_titulo_baixas', 'titulo_id') || ! $this->temColuna('fin_titulo_baixas', 'valor_baixa')) {
            return [];
        }

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito nas duas tabelas (CLI, sem sessão)
        $abertos = DB::table('fin_titulos')
            ->select('id')
            ->where('business_id', $businessId)
            ->where('tipo', 'receber')
            ->whereIn('status', ['aberto', 'parcial']);
        if ($this->temColuna('fin_titulos', 'deleted_at')) {
            $abertos->whereNull('deleted_at');
        }

        $maior = $this->temColuna('fin_titulo_baixas', 'estorno_de_id')
            ? 'MAX(CASE WHEN b.estorno_de_id IS NULL AND NOT EXISTS (SELECT 1 FROM fin_titulo_baixas e WHERE e.estorno_de_id = b.id AND e.business_id = b.business_id) THEN b.valor_baixa END) as maior'
            : 'MAX(b.valor_baixa) as maior';

        $linhas = DB::table('fin_titulo_baixas as b')
            ->where('b.business_id', $businessId)
            ->whereIn('b.titulo_id', $abertos)
            // A perda não é pagamento lançado (a compensação segue como antes).
            ->when($this->temColuna('fin_titulo_baixas', 'meio_pagamento'), fn ($q) => TituloBaixa::semPerda($q, 'b.meio_pagamento'))
            ->groupBy('b.titulo_id')
            ->select('b.titulo_id')
            ->selectRaw('SUM(b.valor_baixa) as soma')
            ->selectRaw($maior)
            ->get();

        $saida = [];
        foreach ($linhas as $l) {
            $saida[(int) $l->titulo_id] = [
                'soma'  => round((float) $l->soma, 2),
                'maior' => $l->maior !== null ? round((float) $l->maior, 2) : null,
            ];
        }

        return $saida;
    }

    /**
     * Pares título + motivo já conferidos pelo dono. Uma consulta.
     *
     * @return array<string, true> chave "titulo_id|motivo"
     */
    private function conferidos(int $businessId): array
    {
        if (! Schema::hasTable('forja_motor_conferencias')) {
            return [];
        }

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $saida = [];
        foreach (DB::table('forja_motor_conferencias')->where('business_id', $businessId)->get(['titulo_id', 'motivo']) as $l) {
            $saida[(int) $l->titulo_id.'|'.(string) $l->motivo] = true;
        }

        return $saida;
    }

    /**
     * Títulos que o dono recusou cobrar com o motivo "valor errado" ou "já pagou" (DecisaoDoDono
     * grava as linhas em `explicacao.recusa.conferencia`). Uma consulta, filtrada por empresa.
     *
     * @return array<int, array<string, string>> titulo_id => [motivo da recusa => data (d/m/Y)]
     */
    private function recusasDoDono(int $businessId, CarbonImmutable $hoje): array
    {
        if (! Schema::hasTable('forja_motor_tarefas')) {
            return [];
        }

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $linhas = DB::table('forja_motor_tarefas')
            ->where('business_id', $businessId)
            ->where('status', 'recusada')
            ->where('decidida_em', '>=', $hoje->subDays(self::DIAS_VALOR_ERRADO)->toDateTimeString())
            ->where(static function ($q): void {
                $q->where('explicacao', 'like', '%valor_errado%')->orWhere('explicacao', 'like', '%ja_pagou%');
            })
            ->get(['explicacao', 'decidida_em']);

        $saida = [];
        foreach ($linhas as $l) {
            $exp = json_decode((string) $l->explicacao, true);
            $recusa = is_array($exp) ? ($exp['recusa'] ?? null) : null;
            $tipo = is_array($recusa) ? ($recusa['tipo'] ?? null) : null;
            if (! in_array($tipo, ['valor_errado', 'ja_pagou'], true)) {
                continue;
            }
            $quando = CarbonImmutable::parse((string) $l->decidida_em)->format('d/m/Y');
            foreach ((array) ($recusa['conferencia'] ?? []) as $c) {
                $id = (int) (is_array($c) ? ($c['titulo_id'] ?? 0) : 0);
                if ($id > 0 && (int) ($c['business_id'] ?? $businessId) === $businessId) {
                    $saida[$id][(string) $tipo] = $quando;
                }
            }
        }

        return $saida;
    }

    private static function brl(float $valor): string
    {
        return 'R$ '.number_format($valor, 2, ',', '.');
    }

    /** @param  list<string>  $itens */
    private static function lista(array $itens): string
    {
        if (count($itens) <= 1) {
            return $itens[0] ?? '';
        }
        $ultimo = array_pop($itens);

        return implode(', ', $itens).' e '.$ultimo;
    }

    private function temBase(): bool
    {
        return $this->temColuna('fin_titulos', 'business_id')
            && $this->temColuna('fin_titulos', 'tipo')
            && $this->temColuna('fin_titulos', 'status')
            && $this->temColuna('fin_titulos', 'cliente_id')
            && $this->temColuna('fin_titulos', 'valor_aberto')
            && $this->temColuna('fin_titulos', 'vencimento');
    }

    private function temColuna(string $tabela, string $coluna): bool
    {
        $chave = $tabela.'.'.$coluna;
        if (! array_key_exists($chave, $this->esquema)) {
            $this->esquema[$chave] = Schema::hasTable($tabela) && Schema::hasColumn($tabela, $coluna);
        }

        return $this->esquema[$chave];
    }
}
